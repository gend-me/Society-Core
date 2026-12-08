<?php
/**
 * Every dashboard tab editable (owner 2026-12-01: "none of the wallet tabs are editable").
 *
 * The dashboards with tabs (wallet, points wallet, vendor, project manager, affiliate; inc/dashboard-pages.php)
 * get an Edit button per tab in their Design Studio panel. Edit makes a page for that tab (post type
 * gs_dash_page, meta _gs_dash_tab = "<shortcode>|<tab>") opened in the GenD Builder; it starts with the
 * Dashboard Tab block ([gend_dash_tab]) that shows exactly what the tab shows. On the site the tab's own area
 * shows the page instead, so the dashboard's buttons and forms around it keep working.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The page made for a dashboard tab.
 *
 * @param string $tag Dashboard shortcode.
 * @param string $tab Tab key.
 * @param bool   $any Drafts too.
 * @return WP_Post|null
 */
function gend_society_dtp_page( $tag, $tab, $any = false ) {
	static $cache = array();
	$key = $tag . '|' . $tab . '|' . (int) $any;
	if ( array_key_exists( $key, $cache ) ) {
		return $cache[ $key ];
	}
	$ids           = get_posts(
		array(
			'post_type'      => 'gs_dash_page',
			'post_status'    => $any ? array( 'publish', 'draft' ) : 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a handful of posts.
			'meta_query'     => array(
				array(
					'key'   => '_gs_dash_tab',
					'value' => $tag . '|' . $tab,
				),
				array(
					'key'     => '_gs_dash_aud',
					'compare' => 'NOT EXISTS',
				),
			),
		)
	);
	$cache[ $key ] = $ids ? get_post( (int) $ids[0] ) : null;
	return $cache[ $key ];
}

/**
 * A regex for the opening tag a simple selector (#id, .class[attr="v"], [attr="v"]) names.
 *
 * @param string $sel Selector.
 * @return string|null
 */
function gend_society_dtp_open_re( $sel ) {
	if ( ! preg_match( '/^(?:#([\w-]+))?(?:\.([\w-]+))?(?:\[([\w-]+)="([^"]*)"\])?$/', $sel, $m ) || '' === $sel ) {
		return null;
	}
	$re = '<([a-z0-9]+)\b';
	if ( ! empty( $m[1] ) ) {
		$re .= '(?=[^>]*\bid="' . preg_quote( $m[1], '#' ) . '")';
	}
	if ( ! empty( $m[2] ) ) {
		$re .= '(?=[^>]*\bclass="[^"]*\b' . preg_quote( $m[2], '#' ) . '\b)';
	}
	if ( ! empty( $m[3] ) ) {
		$re .= '(?=[^>]*\b' . preg_quote( $m[3], '#' ) . '="' . preg_quote( $m[4], '#' ) . '")';
	}
	return $re . '[^>]*>';
}

/**
 * Where a tab's panel is in a dashboard's HTML: [ start, end, inner start, inner end ].
 *
 * @param string $html Dashboard HTML.
 * @param array  $d    Dashboard config (inc/dashboard-pages.php).
 * @param string $tab  Tab key.
 * @return array|null
 */
function gend_society_dtp_find_panel( $html, array $d, $tab ) {
	$re = gend_society_dtp_open_re( sprintf( $d['panel'], $tab ) );
	if ( ! $re || ! function_exists( 'gend_society_ldp_find' ) || ! preg_match( '#' . $re . '#', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		return null;
	}
	$el = gend_society_ldp_find( $html, $re );
	if ( ! $el ) {
		return null;
	}
	$open  = strlen( $m[0][0] );
	$close = strlen( '</' . $m[1][0] . '>' );
	return array( $el[0], $el[1], $el[0] + $open, $el[1] - $close );
}

/**
 * The original dashboard, without tab pages (cached per request).
 *
 * @param string $tag Dashboard shortcode.
 * @return string
 */
function gend_society_dtp_original( $tag, $set = null ) {
	static $cache = array();
	if ( null !== $set ) {
		$cache[ $tag ] = (string) $set;
	}
	if ( ! isset( $cache[ $tag ] ) ) {
		$GLOBALS['gend_society_dtp_off'] = ( $GLOBALS['gend_society_dtp_off'] ?? 0 ) + 1;
		$cache[ $tag ]                   = (string) do_shortcode( '[' . $tag . ']' );
		--$GLOBALS['gend_society_dtp_off'];
	}
	return $cache[ $tag ];
}

/**
 * [gend_dash_tab tag="gend_wallet" tab="overview"] - what a dashboard tab shows.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_dtp_shortcode( $atts ) {
	$a    = shortcode_atts( array( 'tag' => 'gend_wallet', 'tab' => 'overview' ), $atts, 'gend_dash_tab' );
	$tag  = sanitize_key( $a['tag'] );
	$tab  = sanitize_key( $a['tab'] );
	$all  = function_exists( 'gend_society_dp_dashboards' ) ? gend_society_dp_dashboards() : array();
	if ( ! isset( $all[ $tag ] ) || ! shortcode_exists( $tag ) ) {
		return '';
	}
	$d    = $all[ $tag ];
	$html = gend_society_dtp_original( $tag );
	$edit = function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing();
	if ( $edit ) {
		// Editors: the whole dashboard (its styles and frame) showing only this tab.
		$css = '';
		foreach ( array_keys( $d['tabs'] ) as $k ) {
			$css .= '.gs-dt-prev ' . sprintf( $d['button'], $k ) . '{display:none!important}';
			$css .= '.gs-dt-prev ' . sprintf( $d['panel'], $k ) . '{display:' . ( $k === $tab ? 'block' : 'none' ) . '!important' . ( $k === $tab ? ';opacity:1!important;visibility:visible!important' : '' ) . '}';
		}
		// The account menu some dashboards print would make the builder show a placeholder; the tab is what matters here.
		while ( function_exists( 'gend_society_ldp_find' ) && ( $nav = gend_society_ldp_find( $html, '<(?:nav|div)\b[^>]*class="[^"]*\bwoocommerce-MyAccount-navigation\b[^"]*"[^>]*>' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$html = substr( $html, 0, $nav[0] ) . substr( $html, $nav[1] );
		}
		$html = str_replace( 'woocommerce-MyAccount-navigation', 'gs-acct-nav', $html );
		return '<style>' . $css . '</style><div class="gs-dt-prev">' . $html . '</div>';
	}
	$p = gend_society_dtp_find_panel( $html, $d, $tab );
	return $p ? substr( $html, $p[2], $p[3] - $p[2] ) : '';
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_dash_tab', 'gend_society_dtp_shortcode' );
	},
	5
);

// On the site: a tab with a page shows the page inside its own area.
add_filter(
	'do_shortcode_tag',
	static function ( $out, $tag ) {
		if ( ! empty( $GLOBALS['gend_society_dtp_off'] ) || ! is_string( $out ) || '' === $out || ! function_exists( 'gend_society_dp_dashboards' ) ) {
			return $out;
		}
		$all = gend_society_dp_dashboards();
		if ( ! isset( $all[ $tag ] ) ) {
			return $out;
		}
		$d = $all[ $tag ];
		gend_society_dtp_original( $tag, $out ); // Parts on the tab pages read this render.
		foreach ( array_keys( $d['tabs'] ) as $k ) {
			$page = gend_society_dtp_pick( $tag, $k );
			// Only the starting block (nothing designed yet): the tab stays exactly as it is.
			if ( ! $page || preg_match( '#^\s*<!-- wp:gend-society/live-dash-tab \{[^}]*\}\} /-->\s*$#', (string) $page->post_content ) ) {
				continue;
			}
			$p = gend_society_dtp_find_panel( $out, $d, $k );
			if ( ! $p ) {
				continue;
			}
			$GLOBALS['gend_society_dtp_off'] = ( $GLOBALS['gend_society_dtp_off'] ?? 0 ) + 1;
			$inner                           = do_shortcode( do_blocks( $page->post_content ) );
			--$GLOBALS['gend_society_dtp_off'];
			$out = substr( $out, 0, $p[2] ) . '<div class="gs-dash-tab-page" data-page="' . (int) $page->ID . '">' . $inner . '</div>' . substr( $out, $p[3] );
		}
		return $out;
	},
	40,
	2
);

add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['dash-tab'] = array(
			'tag'      => 'gend_dash_tab',
			'category' => 'gend-dashboards',
		);
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_dash_tab'] = array(
			'label'       => __( 'Dashboard Tab', 'gend-society' ),
			'description' => __( 'What one tab of a dashboard (wallet, points wallet, vendor, project manager, affiliate) shows, as it is.', 'gend-society' ),
			'shows'       => array(),
			'audience'    => '',
		);
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return 'gend_dash_tab' === $tag ? array( array( 'name' => 'tag', 'default' => 'gend_wallet' ), array( 'name' => 'tab', 'default' => 'overview' ) ) : $atts;
	},
	10,
	2
);

// The panels: each tab of these dashboards gets its page (and its Edit link).
add_filter(
	'gend_society_dp_area_data',
	static function ( $out ) {
		foreach ( isset( $out['dashboards'] ) ? (array) $out['dashboards'] : array() as $i => $d ) {
			foreach ( (array) $d['tabs'] as $j => $t ) {
				$p = gend_society_dtp_page( $d['tag'], $t['key'], true );
				$out['dashboards'][ $i ]['tabs'][ $j ]['pageId']  = $p ? (int) $p->ID : 0;
				$out['dashboards'][ $i ]['tabs'][ $j ]['pageUrl'] = $p ? admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ) : '';
				$out['dashboards'][ $i ]['tabs'][ $j ]['variants'] = array_map( 'gend_society_dtp_variant_row', gend_society_dtp_variants( $d['tag'], $t['key'], true ) );
			}
		}
		$out['audienceOptions'] = gend_society_dtp_aud_options();
		return $out;
	},
	20
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-society/v1',
			'/dashboard-tab-page',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'edit_theme_options' );
				},
				'callback'            => static function ( WP_REST_Request $r ) {
					$tag = sanitize_key( (string) $r->get_param( 'tag' ) );
					$tab = sanitize_key( (string) $r->get_param( 'tab' ) );
					$all = function_exists( 'gend_society_dp_dashboards' ) ? gend_society_dp_dashboards() : array();
					if ( ! isset( $all[ $tag ]['tabs'][ $tab ] ) ) {
						return new WP_Error( 'gs_dtp', __( 'Unknown dashboard tab.', 'gend-society' ), array( 'status' => 400 ) );
					}
					if ( is_array( $r->get_param( 'audience' ) ) ) {
						// A page for one audience (owner 2026-12-01: "the different menu pages by user").
						$aud  = gend_society_dtp_clean_aud( $r->get_param( 'audience' ) );
						$from = gend_society_dtp_page( $tag, $tab, true );
						$id   = wp_insert_post(
							wp_slash(
								array(
									'post_type'    => 'gs_dash_page',
									'post_status'  => 'publish',
									/* translators: 1: dashboard, 2: tab, 3: audience */
									'post_title'   => sprintf( __( '%1$s — %2$s (%3$s)', 'gend-society' ), $all[ $tag ]['title'], $all[ $tag ]['tabs'][ $tab ], gend_society_dtp_aud_label( $aud ) ),
									'post_content' => $from ? $from->post_content : '<!-- wp:gend-society/live-dash-tab ' . wp_json_encode( array( 'atts' => array( 'tag' => $tag, 'tab' => $tab ) ) ) . ' /-->',
									'menu_order'   => count( gend_society_dtp_variants( $tag, $tab, true ) ),
								)
							),
							true
						);
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						update_post_meta( $id, '_gs_dash_tab', $tag . '|' . $tab );
						update_post_meta( $id, '_gs_dash_aud', wp_slash( wp_json_encode( $aud ) ) );
						return rest_ensure_response( gend_society_dtp_variant_row( get_post( $id ) ) + array( 'editUrl' => admin_url( 'post.php?post=' . (int) $id . '&action=edit&gs_studio_embed=1' ) ) );
					}
					$p = gend_society_dtp_page( $tag, $tab, true );
					if ( ! $p ) {
						$id = wp_insert_post(
							wp_slash(
								array(
									'post_type'    => 'gs_dash_page',
									'post_status'  => 'publish',
									/* translators: 1: dashboard, 2: tab */
									'post_title'   => sprintf( __( '%1$s — %2$s', 'gend-society' ), $all[ $tag ]['title'], $all[ $tag ]['tabs'][ $tab ] ),
									'post_content' => '<!-- wp:gend-society/live-dash-tab ' . wp_json_encode( array( 'atts' => array( 'tag' => $tag, 'tab' => $tab ) ) ) . ' /-->',
								)
							),
							true
						);
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						update_post_meta( $id, '_gs_dash_tab', $tag . '|' . $tab );
						$p = get_post( $id );
					}
					// Still only the starting block: becomes its wording + one block per live part (2026-12-01).
					$strip = static function ( $c ) {
						return preg_replace( '#\s+#', '', preg_replace( '# data-gsb-name="[^"]*"#', '', (string) $c ) );
					};
					$was_generic = $p && false !== strpos( (string) $p->post_content, 'live-dash-part' ) && $strip( $p->post_content ) === $strip( gend_society_dtp_split_content( $tag, $tab, true ) );
					if ( gend_society_dtp_untouched( $p ) || $was_generic ) {
						$split = gend_society_dtp_split_content( $tag, $tab );
						if ( '' !== $split ) {
							wp_update_post( wp_slash( array( 'ID' => $p->ID, 'post_content' => $split ) ) );
							$p = get_post( $p->ID );
						}
					}
					return rest_ensure_response( array( 'pageId' => (int) $p->ID, 'editUrl' => admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ) ) );
				},
			)
		);
			register_rest_route(
				'gend-society/v1',
				'/dashboard-tab-page/(?P<id>\d+)',
				array(
					array(
						'methods'             => 'POST',
						'permission_callback' => static function () {
							return current_user_can( 'edit_theme_options' );
						},
						'callback'            => static function ( WP_REST_Request $r ) {
							$p = get_post( (int) $r['id'] );
							if ( ! $p || 'gs_dash_page' !== $p->post_type || '' === (string) get_post_meta( $p->ID, '_gs_dash_aud', true ) ) {
								return new WP_Error( 'gs_dtp', __( 'That page was not found.', 'gend-society' ), array( 'status' => 404 ) );
							}
							if ( is_array( $r->get_param( 'audience' ) ) ) {
								update_post_meta( $p->ID, '_gs_dash_aud', wp_slash( wp_json_encode( gend_society_dtp_clean_aud( $r->get_param( 'audience' ) ) ) ) );
							}
							if ( null !== $r->get_param( 'order' ) ) {
								wp_update_post( array( 'ID' => $p->ID, 'menu_order' => (int) $r->get_param( 'order' ) ) );
							}
							return rest_ensure_response( gend_society_dtp_variant_row( get_post( $p->ID ) ) );
						},
					),
					array(
						'methods'             => 'DELETE',
						'permission_callback' => static function () {
							return current_user_can( 'edit_theme_options' );
						},
						'callback'            => static function ( WP_REST_Request $r ) {
							$p = get_post( (int) $r['id'] );
							if ( ! $p || 'gs_dash_page' !== $p->post_type || '' === (string) get_post_meta( $p->ID, '_gs_dash_aud', true ) ) {
								return new WP_Error( 'gs_dtp', __( 'That page was not found.', 'gend-society' ), array( 'status' => 404 ) );
							}
							wp_trash_post( $p->ID );
							return rest_ensure_response( array( 'deleted' => true ) );
						},
					),
				)
			);
	}
);

/* ── Pages per audience ────────────────────────────────────────────────── */

/**
 * A clean audience: who (all|in|out), roles (site roles), memberTypes.
 *
 * @param mixed $raw Raw.
 * @return array
 */
function gend_society_dtp_clean_aud( $raw ) {
	$raw  = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
	$raw  = is_array( $raw ) ? $raw : array();
	$list = static function ( $k ) use ( $raw ) {
		return isset( $raw[ $k ] ) && is_array( $raw[ $k ] ) ? array_values( array_unique( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', $raw[ $k ] ) ) ) ) ) : array();
	};
	return array(
		'who'         => isset( $raw['who'] ) && in_array( $raw['who'], array( 'all', 'in', 'out' ), true ) ? $raw['who'] : 'in',
		'roles'       => $list( 'roles' ),
		'memberTypes' => $list( 'memberTypes' ),
	);
}

/**
 * Whether the viewer is in an audience.
 *
 * @param array $aud Audience.
 * @return bool
 */
function gend_society_dtp_aud_matches( array $aud ) {
	$user = wp_get_current_user();
	$uid  = (int) $user->ID;
	if ( 'out' === $aud['who'] ) {
		return ! $uid;
	}
	if ( 'in' === $aud['who'] && ! $uid ) {
		return false;
	}
	if ( $aud['roles'] && ! array_intersect( $aud['roles'], (array) $user->roles ) ) {
		return false;
	}
	if ( $aud['memberTypes'] ) {
		$types = function_exists( 'bp_get_member_type' ) && $uid ? (array) bp_get_member_type( $uid, false ) : array();
		if ( ! array_intersect( array_map( 'sanitize_key', $aud['memberTypes'] ), array_map( 'sanitize_key', array_map( 'strval', $types ) ) ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Words for an audience.
 *
 * @param array $aud Audience.
 * @return string
 */
function gend_society_dtp_aud_label( array $aud ) {
	$o     = gend_society_dtp_aud_options();
	$parts = array();
	foreach ( $aud['roles'] as $r ) {
		$parts[] = isset( $o['roles'][ $r ] ) ? $o['roles'][ $r ] : $r;
	}
	foreach ( $aud['memberTypes'] as $t ) {
		$parts[] = isset( $o['memberTypes'][ $t ] ) ? $o['memberTypes'][ $t ] : $t;
	}
	if ( 'out' === $aud['who'] ) {
		return __( 'Signed-out visitors', 'gend-society' );
	}
	return $parts ? implode( ', ', $parts ) : __( 'Signed-in members', 'gend-society' );
}

/**
 * The choices: site roles and member types.
 *
 * @return array
 */
function gend_society_dtp_aud_options() {
	static $o = null;
	if ( null === $o ) {
		$roles = array();
		foreach ( wp_roles()->get_names() as $k => $n ) {
			$roles[ $k ] = translate_user_role( $n );
		}
		$types = array();
		if ( function_exists( 'bp_get_member_types' ) ) {
			foreach ( (array) bp_get_member_types( array(), 'objects' ) as $k => $t ) {
				$types[ $k ] = isset( $t->labels['singular_name'] ) ? (string) $t->labels['singular_name'] : (string) $k;
			}
		}
		$o = array(
			'roles'       => $roles,
			'memberTypes' => $types,
		);
	}
	return $o;
}

/**
 * A tab's audience pages, in order.
 *
 * @param string $tag Dashboard.
 * @param string $tab Tab.
 * @param bool   $any Drafts too.
 * @return WP_Post[]
 */
function gend_society_dtp_variants( $tag, $tab, $any = false ) {
	static $cache = array();
	$key = $tag . '|' . $tab . '|' . (int) $any;
	if ( ! isset( $cache[ $key ] ) || $any ) {
		$cache[ $key ] = get_posts(
			array(
				'post_type'      => 'gs_dash_page',
				'post_status'    => $any ? array( 'publish', 'draft' ) : 'publish',
				'posts_per_page' => 50,
				'orderby'        => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a handful of posts.
				'meta_query'     => array(
					array(
						'key'   => '_gs_dash_tab',
						'value' => $tag . '|' . $tab,
					),
					array(
						'key'     => '_gs_dash_aud',
						'compare' => 'EXISTS',
					),
				),
			)
		);
	}
	return $cache[ $key ];
}

/**
 * The page a tab shows this viewer: the first audience page that matches, else the default page.
 *
 * @param string $tag Dashboard.
 * @param string $tab Tab.
 * @return WP_Post|null
 */
function gend_society_dtp_pick( $tag, $tab ) {
	foreach ( gend_society_dtp_variants( $tag, $tab ) as $p ) {
		if ( gend_society_dtp_aud_matches( gend_society_dtp_clean_aud( get_post_meta( $p->ID, '_gs_dash_aud', true ) ) ) ) {
			return $p;
		}
	}
	return gend_society_dtp_page( $tag, $tab );
}

/**
 * An audience page for the panel.
 *
 * @param WP_Post $p Page.
 * @return array
 */
function gend_society_dtp_variant_row( $p ) {
	$aud = gend_society_dtp_clean_aud( get_post_meta( $p->ID, '_gs_dash_aud', true ) );
	return array(
		'id'       => (int) $p->ID,
		'audience' => $aud,
		'label'    => gend_society_dtp_aud_label( $aud ),
		'editUrl'  => admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ),
	);
}


/* ── A tab's parts (owner 2026-12-01: "none of the wallet tabs are editable") ─────────────────────── */

/**
 * The top-level parts of a tab's panel: [ html, label, static ].
 *
 * @param string $tag Dashboard.
 * @param string $tab Tab.
 * @return array[]
 */
function gend_society_dtp_parts( $tag, $tab ) {
	static $cache = array();
	$key = $tag . '|' . $tab;
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$cache[ $key ] = array();
	$all           = function_exists( 'gend_society_dp_dashboards' ) ? gend_society_dp_dashboards() : array();
	if ( ! isset( $all[ $tag ] ) || ! function_exists( 'gend_society_ldp_find' ) ) {
		return array();
	}
	$html = gend_society_dtp_original( $tag );
	$p    = gend_society_dtp_find_panel( $html, $all[ $tag ], $tab );
	if ( ! $p ) {
		return array();
	}
	// The panel's elements; a lone wrapper is looked through (kept as a container) until there are several parts.
	$wraps = array();
	$list  = gend_society_dtp_scan( $html, $p[2], $p[3] );
	for ( $depth = 0; $depth < 6; $depth++ ) {
		$big   = array();
		$small = '';
		foreach ( $list as $it ) {
			if ( $it[1] - $it[0] > 300 ) {
				$big[] = $it;
			} else {
				$small .= substr( $html, $it[0], $it[1] - $it[0] );
			}
		}
		if ( 1 !== count( $big ) ) {
			break;
		}
		$one = $big[0];
		$sub = gend_society_dtp_scan( $html, $one[0] + strlen( $one[2] ), $one[1] - strlen( '</' . $one[3] . '>' ) );
		if ( count( $sub ) < 2 && ! ( 1 === count( $sub ) && $sub[0][1] - $sub[0][0] > 300 ) ) {
			break;
		}
		// The small siblings (a toast area…) are kept, after the parts, inside the wrapper above.
		if ( $wraps ) {
			$wraps[ count( $wraps ) - 1 ][1] .= $small;
		} else {
			$GLOBALS['gend_society_dtp_tail'][ $key ] = $small;
		}
		$wraps[] = array( $one[2], '' );
		$list    = $sub;
	}
	$GLOBALS['gend_society_dtp_wraps'][ $key ] = $wraps;
	foreach ( $list as $it ) {
		$el   = array( $it[0], $it[1] );
		$open = $it[2];
		$tag0 = $it[3];
		$part = substr( $html, $el[0], $el[1] - $el[0] );
		$cls  = preg_match( '#class="([^"]*)"#', $open, $cm ) ? $cm[1] : '';
		// A section with no form, field or button of its own is fixed wording (a heading card): editable as text.
		$static = ! preg_match( '#<(form|input|select|textarea|button|table|canvas)\b#i', $part ) && (bool) preg_match( '#<h[1-6]\b#i', $part );
		// Numbers in its text are usually the member's own (rates, balances, counts): then it stays live (2026-12-01,
		// the Sales Team commission timeline showed one member's rate as fixed text).
		if ( $static && preg_match( '#>[^<>]*\d[^<>]*<#', preg_replace( '#<(script|style|svg)\b.*?</\1>#is', '', $part ) ) ) {
			$static = false;
		}
		$first  = $cls ? preg_split( '/\s+/', trim( $cls ) )[0] : $tag0;
		$label  = trim( preg_replace( '/\s+/', ' ', str_replace( array( '-', '_' ), ' ', preg_replace( '/^(gend-wallet__|gw-|psoo-pm-|psoo-|aas-|gend-|gs-)/', '', $first ) ) ) );
		$label  = trim( preg_replace( '/\b(wrap|wrapper|section|container)\b/i', '', $label ) );
		$tabname = isset( $all[ $tag ]['tabs'][ $tab ] ) ? (string) $all[ $tag ]['tabs'][ $tab ] : ucfirst( $tab );
		// Wrappers are often named after another tab (the transfer form sits in a "withdraw" wrapper): name it after its tab.
		foreach ( array_keys( $all[ $tag ]['tabs'] ) as $other ) {
			if ( $other !== $tab && 0 === stripos( $label, $other ) ) {
				$label = '';
			}
		}
		$label = '' === $label || 0 === strcasecmp( $label, $tab ) ? sprintf( /* translators: %s: tab name */ __( '%s area', 'gend-society' ), $tabname ) : $tabname . ' ' . strtolower( $label );
		if ( preg_match( '#<h[1-5]\b[^>]*>(.*?)</h[1-5]>#is', $part, $hm ) ) {
			$ht = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $hm[1] ), ENT_QUOTES ) ) );
			if ( '' !== $ht && mb_strlen( $ht ) <= 48 ) {
				$label = $tabname . ': ' . $ht;
			}
		}
		$cache[ $key ][] = array( $part, $label ? $label : __( 'Part', 'gend-society' ), $static );
	}
	if ( function_exists( 'gend_society_dsec_record' ) ) {
		gend_society_dsec_record( $tag, $tab, $cache[ $key ] );
	}
	return $cache[ $key ];
}

/**
 * The elements directly between two offsets (scripts, styles and links skipped): [ start, end, open tag, name ].
 *
 * @param string $html  HTML.
 * @param int    $start From.
 * @param int    $end   To.
 * @return array[]
 */
function gend_society_dtp_scan( $html, $start, $end ) {
	$out = array();
	$pos = $start;
	while ( $pos < $end && preg_match( '#<([a-z][a-z0-9]*)\b[^>]*>#i', $html, $m, PREG_OFFSET_CAPTURE, $pos ) && $m[0][1] < $end ) {
		$open = $m[0][0];
		$tag0 = strtolower( $m[1][0] );
		if ( in_array( $tag0, array( 'script', 'style', 'link', 'br', 'hr', 'img', 'input', 'meta' ), true ) ) {
			$close = in_array( $tag0, array( 'script', 'style' ), true ) ? strpos( $html, '</' . $tag0 . '>', $m[0][1] ) : false;
			$pos   = false === $close ? $m[0][1] + strlen( $open ) : $close + strlen( '</' . $tag0 . '>' );
			continue;
		}
		$el = gend_society_ldp_find( $html, preg_quote( $open, '#' ), $m[0][1] );
		if ( ! $el || $el[0] !== $m[0][1] ) {
			break;
		}
		$out[] = array( $el[0], $el[1], $open, $tag0 );
		$pos   = $el[1];
	}
	return $out;
}

/**
 * [gend_dash_part tag tab part] - one part of a dashboard tab, as the dashboard shows it.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_dtp_part_shortcode( $atts ) {
	$a     = shortcode_atts( array( 'tag' => 'gend_wallet', 'tab' => 'overview', 'part' => 1 ), $atts, 'gend_dash_part' );
	$parts = gend_society_dtp_parts( sanitize_key( $a['tag'] ), sanitize_key( $a['tab'] ) );
	$i     = max( 1, (int) $a['part'] ) - 1;
	return isset( $parts[ $i ] ) ? $parts[ $i ][0] : '';
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_dash_part', 'gend_society_dtp_part_shortcode' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['dash-part'] = array(
			'tag'      => 'gend_dash_part',
			'category' => 'gend-dashboards',
		);
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_dash_part'] = array(
			'label'       => __( 'Dashboard Part', 'gend-society' ),
			'description' => __( 'One part of a dashboard tab (balances, a form, a list), live for each member.', 'gend-society' ),
			'shows'       => array(),
			'audience'    => '',
		);
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return 'gend_dash_part' === $tag ? array( array( 'name' => 'tag', 'default' => 'gend_wallet' ), array( 'name' => 'tab', 'default' => 'overview' ), array( 'name' => 'part', 'default' => '1' ) ) : $atts;
	},
	10,
	2
);

/**
 * A tab page's starting content: its wording as editable text, each live part as its own block.
 *
 * @param string $tag Dashboard.
 * @param string $tab Tab.
 * @return string Block markup ('' when the tab cannot be split).
 */
function gend_society_dtp_split_content( $tag, $tab, $generic = false ) {
	// A tab whose content is one feature (the contract tabs, inc/contracts-blocks.php) starts from its own blocks.
	$pre = apply_filters( 'gend_society_dtp_split_pre', null, $tag, $tab, $generic );
	if ( null !== $pre ) {
		return (string) $pre;
	}
	$parts = gend_society_dtp_parts( $tag, $tab );
	if ( ! $parts ) {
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
		if ( ! $generic && in_array( gend_society_dsec_sig( $p[0] ), gend_society_dtp_convert_sigs(), true ) ) {
			$html .= gend_society_dtp_editable_part( $p[0], $ctx );
			continue;
		}
		$named = ! $generic && function_exists( 'gend_society_dsec_slug_for' ) ? gend_society_dsec_slug_for( $tag, $tab, $p[0] ) : '';
		if ( '' !== $named ) {
			$list  = gend_society_dsec_list();
			$html .= '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $list[ $named ][3] ) . '"><div data-gs-live-block="gend-society/live-' . esc_attr( $named ) . '"></div></div>';
			continue;
		}
		$attrs = wp_json_encode( array( 'atts' => array( 'tag' => $tag, 'tab' => $tab, 'part' => (string) ( $i + 1 ) ) ) );
		$html .= '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $p[1] ) . '"><div data-gs-live-block="gend-society/live-dash-part" data-gs-attrs=\'' . str_replace( "'", '&#39;', $attrs ) . '\'></div></div>';
	}
	$wraps = isset( $GLOBALS['gend_society_dtp_wraps'][ $tag . '|' . $tab ] ) ? (array) $GLOBALS['gend_society_dtp_wraps'][ $tag . '|' . $tab ] : array();
	foreach ( array_reverse( $wraps ) as $w ) {
		list( $open, $extra ) = is_array( $w ) ? $w : array( $w, '' );
		$name = preg_match( '#^<([a-z0-9]+)#i', $open, $nm ) ? strtolower( $nm[1] ) : 'div';
		$keep = '' !== $extra ? '<div data-gsb="html" style="display:contents">' . $extra . '</div>' : '';
		$html = preg_replace( '#^<([a-z0-9]+)#i', '<$1 data-gsb="container"', $open ) . $html . $keep . '</' . $name . '>';
	}
	$tail = isset( $GLOBALS['gend_society_dtp_tail'][ $tag . '|' . $tab ] ) ? (string) $GLOBALS['gend_society_dtp_tail'][ $tag . '|' . $tab ] : '';
	if ( '' !== $tail ) {
		$html .= '<div data-gsb="html" style="display:contents">' . $tail . '</div>';
	}
	return "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->";
}

/**
 * Whether a tab page still holds only its starting Dashboard Tab block.
 *
 * @param WP_Post $p Page.
 * @return bool
 */
function gend_society_dtp_untouched( $p ) {
	if ( ! $p ) {
		return false;
	}
	$c = (string) $p->post_content;
	// The starting block, or (2026-12-01) a first split that came out as one lone part, never designed since.
	return (bool) preg_match( '#^\s*<!-- wp:gend-society/live-dash-tab \{[^}]*\}\} /-->\s*$#', $c )
		|| (bool) preg_match( '#^\s*<!-- wp:html -->\s*<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="[^"]*"><div data-gs-live-block="gend-society/live-dash-part" data-gs-attrs=\'[^\']*\'></div></div>\s*<!-- /wp:html -->\s*$#', $c );
}

// The builder canvas of a tab page sits inside the dashboard itself (its wrappers, styles, the panel), so every
// part looks as it does on the site; the other tabs and the tab bar are hidden.
add_filter(
	'gend_builder_canvas_frame',
	static function ( $frame, $post ) {
		$key = $post && 'gs_dash_page' === $post->post_type ? (string) get_post_meta( $post->ID, '_gs_dash_tab', true ) : '';
		if ( '' === $key || false !== strpos( (string) $post->post_content, 'live-dash-tab' ) ) {
			return $frame;
		}
		list( $tag, $tab ) = array_pad( explode( '|', $key, 2 ), 2, '' );
		$all = function_exists( 'gend_society_dp_dashboards' ) ? gend_society_dp_dashboards() : array();
		if ( ! isset( $all[ $tag ] ) ) {
			return $frame;
		}
		$d    = $all[ $tag ];
		$html = gend_society_dtp_original( $tag );
		$p    = gend_society_dtp_find_panel( $html, $d, $tab );
		if ( ! $p ) {
			return $frame;
		}
		$css = '';
		foreach ( array_keys( $d['tabs'] ) as $k ) {
			$css .= '.gs-dt-frame ' . sprintf( $d['button'], $k ) . '{display:none!important}';
			$css .= '.gs-dt-frame ' . sprintf( $d['panel'], $k ) . '{display:' . ( $k === $tab ? 'block' : 'none' ) . '!important' . ( $k === $tab ? ';opacity:1!important;visibility:visible!important' : '' ) . '}';
		}
		$css   .= '.gs-dt-frame #gsb-root{max-width:none;margin:0;padding:0}.gs-dt-frame .woocommerce-MyAccount-navigation,.gs-dt-frame .gs-acct-nav{display:none!important}';
		// Popups of the tab (email / social invites…) show in the page while editing, labelled, so they can be designed.
		$css   .= '.gs-dt-frame #gsb-root [role=dialog][hidden],.gs-dt-frame #gsb-root [role=dialog]{display:block!important;position:relative!important;inset:auto!important;transform:none!important;opacity:1!important;visibility:visible!important;z-index:auto!important;margin:28px 0!important;background:none!important;backdrop-filter:none!important}'
			. '.gs-dt-frame #gsb-root [role=dialog]::before{content:"Popup \2014  opens when its button is clicked";display:block;margin:0 0 8px;font:600 12px/1.4 Inter,system-ui,sans-serif;letter-spacing:.04em;text-transform:uppercase;color:#c084fc}';
		$strip  = static function ( $s ) {
			return preg_replace( '#<script\b.*?</script>#is', '', $s );
		};
		return array( '<style>' . $css . '</style><div class="gs-dt-frame">' . $strip( substr( $html, 0, $p[2] ) ), $strip( substr( $html, $p[3] ) ) . '</div>' );
	},
	10,
	2
);


/* ── A dashboard's page layout in pieces (owner 2026-12-01: "none of the affiliate dashboard pages are editable") ──
 * The one-piece dashboard block splits, when the builder opens it, into the dashboard's own wrapper holding:
 * its header pieces (the Sales Manager card…) and its tabs area (tab bar + panels; they switch together, and each
 * tab's contents are designed as tab pages). */

/** tag => [ block name, root class ] for dashboards whose page layout splits. */
function gend_society_dtp_piece_dashboards() {
	return (array) apply_filters(
		'gend_society_dtp_piece_dashboards',
		array(
			'affiliate_sales_dashboard' => array( 'gend-society/sales-affiliate-dashboard', 'aas-affiliate-dashboard' ),
		)
	);
}

/**
 * The pieces of a dashboard (as the site shows it, tab pages included): header pieces, then 'tabs'.
 *
 * @param string $tag Dashboard.
 * @return array { pieces: [ [label, html] ], tabs: html, assets: html, scripts: html }
 */
function gend_society_dtp_pieces( $tag ) {
	static $cache = array();
	if ( isset( $cache[ $tag ] ) ) {
		return $cache[ $tag ];
	}
	$cache[ $tag ] = array( 'pieces' => array(), 'tabs' => '', 'assets' => '', 'scripts' => '' );
	$defs          = gend_society_dtp_piece_dashboards();
	$all           = function_exists( 'gend_society_dp_dashboards' ) ? gend_society_dp_dashboards() : array();
	if ( ! isset( $defs[ $tag ], $all[ $tag ] ) || ! shortcode_exists( $tag ) || ! function_exists( 'gend_society_ldp_find' ) ) {
		return $cache[ $tag ];
	}
	$html = (string) do_shortcode( '[' . $tag . ']' );
	$root = gend_society_ldp_find( $html, '<div\b[^>]*class="[^"]*\b' . preg_quote( $defs[ $tag ][1], '#' ) . '\b[^"]*"[^>]*>' );
	if ( ! $root || ! preg_match( '#^<div\b[^>]*>#', substr( $html, $root[0] ), $ro ) ) {
		return $cache[ $tag ];
	}
	preg_match_all( '#<style\b.*?</style>|<link\b[^>]*rel=["\']stylesheet["\'][^>]*>#is', $html, $st );
	preg_match_all( '#<script\b.*?</script>#is', $html, $sc );
	$cache[ $tag ]['assets']  = implode( "\n", $st[0] );
	$cache[ $tag ]['scripts'] = implode( "\n", $sc[0] );
	$items = gend_society_dtp_scan( $html, $root[0] + strlen( $ro[0] ), $root[1] - 6 );
	$btn   = sprintf( $all[ $tag ]['button'], '' );
	$attr  = $all[ $tag ]['attr'];
	foreach ( $items as $i => $it ) {
		$part = substr( $html, $it[0], $it[1] - $it[0] );
		// The tab bar starts the tabs area: everything from it to the end stays together.
		if ( false !== strpos( $it[2], 'role="tablist"' ) || false !== strpos( $part, $attr . '="' ) ) {
			$cache[ $tag ]['tabs'] = substr( $html, $it[0], $items[ count( $items ) - 1 ][1] - $it[0] );
			break;
		}
		$cls   = preg_match( '#class="([^"]*)"#', $it[2], $cm ) ? $cm[1] : '';
		$first = $cls ? preg_split( '/\s+/', trim( $cls ) )[0] : $it[3];
		$plabel = ucfirst( trim( str_replace( array( '-', '_' ), ' ', preg_replace( '/^(aas-|gend-|gw-|psoo-)/', '', $first ) ) ) );
		if ( preg_match( '#<h[1-5]\b[^>]*>(.*?)</h[1-5]>#is', $part, $hm ) ) {
			$ht = trim( preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $hm[1] ), ENT_QUOTES ) ) );
			$plabel = '' !== $ht && mb_strlen( $ht ) <= 48 ? $ht : $plabel;
		}
		$cache[ $tag ]['pieces'][] = array( $plabel, $part );
	}
	unset( $btn );
	return $cache[ $tag ];
}

/**
 * [gend_dash_piece tag piece] - one piece of a dashboard (1, 2… header pieces, or "tabs").
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_dtp_piece_shortcode( $atts ) {
	static $assets_done = array();
	$a   = shortcode_atts( array( 'tag' => 'affiliate_sales_dashboard', 'piece' => 'tabs' ), $atts, 'gend_dash_piece' );
	$tag = sanitize_key( $a['tag'] );
	$p   = gend_society_dtp_pieces( $tag );
	$out = '';
	if ( 'tabs' === $a['piece'] ) {
		$out = $p['tabs'] . $p['scripts']; // The dashboard's script comes after its tabs (it wires them on load).
	} else {
		$i   = max( 1, (int) $a['piece'] ) - 1;
		$out = isset( $p['pieces'][ $i ] ) ? $p['pieces'][ $i ][1] : '';
	}
	if ( '' !== $out && empty( $assets_done[ $tag ] ) ) {
		$assets_done[ $tag ] = true;
		$out                 = $p['assets'] . $out;
	}
	return $out;
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_dash_piece', 'gend_society_dtp_piece_shortcode' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['dash-piece'] = array(
			'tag'      => 'gend_dash_piece',
			'category' => 'gend-dashboards',
		);
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_dash_piece'] = array(
			'label'       => __( 'Dashboard Piece', 'gend-society' ),
			'description' => __( 'One piece of a dashboard page: a header card, or its tabs area (tab bar and tabs).', 'gend-society' ),
			'shows'       => array(),
			'audience'    => '',
		);
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return 'gend_dash_piece' === $tag ? array( array( 'name' => 'tag', 'default' => 'affiliate_sales_dashboard' ), array( 'name' => 'piece', 'default' => 'tabs' ) ) : $atts;
	},
	10,
	2
);

// The one-piece dashboard block becomes its pieces when the builder opens it.
add_filter(
	'gend_society_lf_layouts_extra',
	static function ( $layouts ) {
		foreach ( gend_society_dtp_piece_dashboards() as $tag => $d ) {
			$ph  = static function ( $piece, $label ) use ( $tag ) {
				$attrs = wp_json_encode( array( 'atts' => array( 'tag' => $tag, 'piece' => (string) $piece ) ) );
				return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $label ) . '"><div data-gs-live-block="gend-society/live-dash-piece" data-gs-attrs=\'' . $attrs . '\'></div></div>';
			};
			// Header pieces are counted when the layout is used (the editor's render): two slots cover the usual header.
			$layouts[ $d[0] ] = '<div data-gsb="container" class="' . esc_attr( $d[1] ) . ' gs-dash-split">' . $ph( 1, __( 'Dashboard header', 'gend-society' ) ) . $ph( 'tabs', __( 'Dashboard tabs', 'gend-society' ) ) . '</div>';
		}
		return $layouts;
	},
	30
);
add_filter(
	'gend_society_lb_auto_split',
	static function ( $names ) {
		foreach ( gend_society_dtp_piece_dashboards() as $d ) {
			$names[] = $d[0];
		}
		return $names;
	}
);


// Dashboard parts and pieces: every label renamable and general colour roles (owner 2026-12-01: affiliate
// dashboard parts "can't make them editable").
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$colors = array(
			'text'    => array( __( 'Text', 'gend-society' ), array(), array( '&,& :is(p,li,span,label,td){color:%c!important}' ) ),
			'heading' => array( __( 'Headings', 'gend-society' ), array(), array( '& :is(h1,h2,h3,h4,h5){color:%c!important}' ) ),
			'link'    => array( __( 'Links', 'gend-society' ), array(), array( '& a:not([class*="btn"]):not([class*="button"]){color:%c!important}' ) ),
			'button'  => array( __( 'Buttons', 'gend-society' ), array(), array( '& :is(button,.button,a[class*="btn"],a[class*="button"],input[type=submit]){background:%c!important;border-color:%c!important}' ) ),
			'btntxt'  => array( __( 'Button text', 'gend-society' ), array(), array( '& :is(button,.button,a[class*="btn"],a[class*="button"],input[type=submit]){color:%c!important}' ) ),
			'card'    => array( __( 'Cards', 'gend-society' ), array(), array( '& :is([class*="card"],[class*="panel"],[class*="box"]):not(button):not(a){background:%c!important}' ) ),
			'border'  => array( __( 'Borders', 'gend-society' ), array(), array( '& :is([class*="card"],[class*="panel"],[class*="box"],input,select,textarea){border-color:%c!important}' ) ),
			'field'   => array( __( 'Fields', 'gend-society' ), array(), array( '& :is(input:not([type=submit]),select,textarea){background:%c!important}' ) ),
		);
		foreach ( array( 'gend_dash_part', 'gend_dash_piece' ) as $t ) {
			$schema[ $t ] = array(
				'textNodes' => true,
				'colors'    => $colors,
				'sections'  => array(),
			);
		}
		return $schema;
	},
	40
);


/* ── Every live dashboard section is a named GenD block (owner 2026-12-01: "all of the live sections under the tabs
 * that are live should be using the blocks") ────────────────────────────────────────────────────────────────
 * Each live part of a dashboard tab gets its own block in the library (e.g. "Affiliate: Grow your network",
 * category Sales / Wallet / Projects), usable on tab pages and on any page or custom dashboard. The list is kept
 * in an option (filled when an editor's request reads the dashboards), so registering costs nothing per request. */

const GEND_SOCIETY_DSEC_OPTION = 'gend_society_dash_sections';

/** slug => [ tag, tab, signature, label, category ]. */
function gend_society_dsec_list() {
	$l = get_option( GEND_SOCIETY_DSEC_OPTION, array() );
	return is_array( $l ) ? $l : array();
}

/**
 * The root signature of a part (element + id + first classes): stable when the dashboard's data changes.
 *
 * @param string $html Part.
 * @return string
 */
function gend_society_dsec_sig( $html ) {
	if ( ! preg_match( '#<([a-z0-9]+)\b([^>]*)>#i', ltrim( preg_replace( '#<(script|style)\b.*?</\1>#is', '', (string) $html ) ), $m ) ) {
		return '';
	}
	$cls = preg_match( '#class="([^"]*)"#', $m[2], $c ) ? preg_split( '/\s+/', trim( $c[1] ) ) : array();
	$cls = array_values( array_filter( $cls, static function ( $x ) { return '' !== $x && ! in_array( $x, array( 'is-active', 'active', 'gs-vbg-keep' ), true ); } ) );
	$id  = preg_match( '#\bid="([a-z][\w-]*)"#i', $m[2], $i ) && ! preg_match( '/\d{3,}/', $i[1] ) ? '#' . $i[1] : '';
	return strtolower( $m[1] ) . $id . ( $cls ? '.' . implode( '.', array_slice( $cls, 0, 2 ) ) : '' );
}

/**
 * Records a tab's live parts as named blocks (editors only; one option write when something is new).
 *
 * @param string $tag   Dashboard.
 * @param string $tab   Tab.
 * @param array  $parts Parts.
 */
function gend_society_dsec_record( $tag, $tab, array $parts ) {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	$short = array(
		'affiliate_sales_dashboard'   => array( __( 'Affiliate', 'gend-society' ), 'gend-sales', 'aff' ),
		'gend_wallet'                 => array( __( 'Wallet', 'gend-society' ), 'gend-wallet', 'wal' ),
		'psoo_wallet_dashboard'       => array( __( 'Points wallet', 'gend-society' ), 'gend-wallet', 'pts' ),
		'psoo_vendor_dashboard'       => array( __( 'Vendor', 'gend-society' ), 'gend-projects', 'ven' ),
		'psoo_project_manager_groups' => array( __( 'Project manager', 'gend-society' ), 'gend-projects', 'pm' ),
	);
	if ( ! isset( $short[ $tag ] ) ) {
		return;
	}
	$list    = gend_society_dsec_list();
	$changed = false;
	foreach ( $parts as $p ) {
		if ( $p[2] ) {
			continue; // Fixed wording is edited as text, not a block.
		}
		$sig = gend_society_dsec_sig( $p[0] );
		if ( '' === $sig ) {
			continue;
		}
		$slug = 'dash-' . $short[ $tag ][2] . '-' . substr( sanitize_title( $tab . '-' . preg_replace( '/^[a-z0-9]+[#.]?/', '', str_replace( array( '#', '.' ), '-', $sig ) ) ), 0, 40 );
		$slug = trim( preg_replace( '/-+/', '-', $slug ), '-' );
		$name = preg_replace( '/^[^:]+:\s*/', '', $p[1] );
		$row  = array( $tag, $tab, $sig, $short[ $tag ][0] . ': ' . $name, $short[ $tag ][1] );
		if ( ! isset( $list[ $slug ] ) || $list[ $slug ] !== $row ) {
			$list[ $slug ] = $row;
			$changed       = true;
		}
	}
	if ( $changed ) {
		update_option( GEND_SOCIETY_DSEC_OPTION, $list, true );
	}
}

/**
 * A recorded section's HTML (as the dashboard shows it for the viewer).
 *
 * @param string $slug Block slug.
 * @return string
 */
function gend_society_dsec_render( $slug ) {
	$list = gend_society_dsec_list();
	if ( ! isset( $list[ $slug ] ) ) {
		return '';
	}
	list( $tag, $tab, $sig ) = $list[ $slug ];
	foreach ( gend_society_dtp_parts( $tag, $tab ) as $p ) {
		if ( gend_society_dsec_sig( $p[0] ) === $sig ) {
			return $p[0];
		}
	}
	return '';
}

add_action(
	'init',
	static function () {
		foreach ( gend_society_dsec_list() as $slug => $row ) {
			add_shortcode(
				'gend_' . str_replace( '-', '_', $slug ),
				static function () use ( $slug ) {
					return gend_society_dsec_render( $slug );
				}
			);
		}
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		foreach ( gend_society_dsec_list() as $slug => $row ) {
			$blocks[ $slug ] = array(
				'tag'      => 'gend_' . str_replace( '-', '_', $slug ),
				'category' => $row[4],
			);
		}
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		foreach ( gend_society_dsec_list() as $slug => $row ) {
			$info[ 'gend_' . str_replace( '-', '_', $slug ) ] = array(
				'label'       => $row[3],
				/* translators: %s: dashboard tab */
				'description' => sprintf( __( 'This section of the dashboard (%s tab), live for each member.', 'gend-society' ), $row[1] ),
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
		if ( ! isset( $schema['gend_dash_part'] ) ) {
			return $schema;
		}
		foreach ( gend_society_dsec_list() as $slug => $row ) {
			$schema[ 'gend_' . str_replace( '-', '_', $slug ) ] = $schema['gend_dash_part'];
		}
		return $schema;
	},
	50
);

/**
 * The named block for a part, if recorded.
 *
 * @param string $tag  Dashboard.
 * @param string $tab  Tab.
 * @param string $html Part.
 * @return string Slug ('' when none).
 */
function gend_society_dsec_slug_for( $tag, $tab, $html ) {
	$sig = gend_society_dsec_sig( $html );
	foreach ( gend_society_dsec_list() as $slug => $row ) {
		if ( $row[0] === $tag && $row[1] === $tab && $row[2] === $sig ) {
			return $slug;
		}
	}
	return '';
}


/* ── Sections that become editable blocks (wording, buttons, cards and their popups) ─────────────────── */

/** Root signatures of sections that are safe to edit as blocks: their per-member values are tokens / live blocks. */
function gend_society_dtp_convert_sigs() {
	return (array) apply_filters(
		'gend_society_dtp_convert_sigs',
		array(
			'div.aas-grow',                       // Affiliate › Tracking: Grow your network.
			'div#aas-grow-invite.aas-grow-modal', // Its email invite popup.
			'div#aas-grow-social.aas-grow-modal', // Its social posts popup.
		)
	);
}

/**
 * A section as editable builder HTML: the member's invite link stays live (Invite Link block where it shows, a
 * token in links and buttons), other member/group values become tokens.
 *
 * @param string $html Section.
 * @param array  $ctx  Live-html context.
 * @return string
 */
function gend_society_dtp_editable_part( $html, array $ctx ) {
	$uid = get_current_user_id();
	if ( $uid ) {
		$url  = home_url( '/?ref=' . $uid );
		$live = '<span data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr__( 'Invite link', 'gend-society' ) . '" style="display:inline-block"><div data-gs-live-block="gend-society/live-invite-link"></div></span>';
		$html = str_replace( rawurlencode( $url ), '{{member.ref_url_enc}}', $html );
		$html = str_replace( '>' . $url . '<', '>' . $live . '<', $html );
		$html = str_replace( $url, '{{member.ref_url}}', $html );
	}
	return function_exists( 'gend_society_mk_tokenize' ) ? gend_society_mk_tokenize( $html, $ctx ) : $html;
}

// The member's invite link, for the tokens above.
add_filter(
	'gend_society_lh_context',
	static function ( $ctx ) {
		$uid = get_current_user_id();
		if ( $uid ) {
			$ctx['member.ref_url']     = home_url( '/?ref=' . $uid );
			$ctx['member.ref_url_enc'] = rawurlencode( home_url( '/?ref=' . $uid ) );
		}
		return $ctx;
	}
);

/** [gend_invite_link] - the viewer's invite (referral) link. */
add_action(
	'init',
	static function () {
		add_shortcode(
			'gend_invite_link',
			static function () {
				$uid = get_current_user_id();
				return $uid ? esc_html( home_url( '/?ref=' . $uid ) ) : '';
			}
		);
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['invite-link'] = array(
			'tag'      => 'gend_invite_link',
			'category' => 'gend-sales',
		);
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_invite_link'] = array(
			'label'       => __( 'Invite Link', 'gend-society' ),
			'description' => __( 'The member’s own invite link: every visit and sign-up through it is credited to them.', 'gend-society' ),
			'shows'       => array(),
			'audience'    => '',
		);
		return $info;
	}
);
