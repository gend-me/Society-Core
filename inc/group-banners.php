<?php
/**
 * Group header banners (Design Studio › Social › Group Banners) and the builder's example group.
 *
 * The group header's top banner (projects plugin gdc_gs_render_group_top_banner) asks this first
 * (filter gdc_gs_top_banner_pre):
 *  - banners made here (post type gs_banner, designed in the GenD Builder) show when their rules match: who
 *    (group organizers, members, signed-in non-members, signed-out visitors, everyone), when (web app needs
 *    moving, payments off/on, has or has no web app, always), dates, priority; they can be dismissible;
 *  - the built-in banners (Move to its own storage, Switch on Payments, Group Token) can be turned off;
 *    "Edit design" makes an editable copy of one with the same rules, whose buttons keep working.
 * A migration in progress always shows its live progress card.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_GB_TYPE = 'gs_banner';
const GEND_SOCIETY_GB_OFF  = 'gend_society_gb_off';

add_action(
	'init',
	static function () {
		$caps = array();
		foreach ( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ) as $cap ) {
			$caps[ $cap ] = 'edit_theme_options';
		}
		register_post_type(
			GEND_SOCIETY_GB_TYPE,
			array(
				'label'        => __( 'Group Banners', 'gend-society' ),
				'labels'       => array(
					'name'          => __( 'Group Banners', 'gend-society' ),
					'singular_name' => __( 'Group Banner', 'gend-society' ),
					'edit_item'     => __( 'Edit Group Banner', 'gend-society' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => false,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'editor', 'revisions' ),
				'capabilities' => $caps,
				'map_meta_cap' => false,
				'rewrite'      => false,
			)
		);
	},
	5
);
add_filter(
	'gend_builder_post_types',
	static function ( $types ) {
		$types[] = GEND_SOCIETY_GB_TYPE;
		return array_values( array_unique( (array) $types ) );
	}
);

/* ── The group's state ─────────────────────────────────────────────────── */

/**
 * What a group's banners can depend on, for the viewer.
 *
 * @param int $gid Group.
 * @return array
 */
function gend_society_gb_state( $gid ) {
	static $cache = array();
	$uid = get_current_user_id();
	$key = $gid . ':' . $uid;
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}
	$pm   = (int) groups_get_groupmeta( $gid, '_psoo_project_manager_id', true );
	$st   = array(
		'manage'    => $uid && ( ( is_super_admin() || ( is_main_site() && current_user_can( 'manage_options' ) ) ) || ( function_exists( 'groups_is_user_admin' ) && groups_is_user_admin( $uid, $gid ) ) || ( $pm && $pm === $uid ) ),
		'member'    => $uid && function_exists( 'groups_is_user_member' ) && groups_is_user_member( $uid, $gid ),
		'in'        => (bool) $uid,
		'has_app'   => false,
		'migrating' => false,
		'needs'     => false,
		'migrated'  => false,
		'payments'  => (bool) groups_get_groupmeta( $gid, '_psoo_group_payments_active', true ),
		'mid'       => 0,
	);
	$mid = (int) groups_get_groupmeta( $gid, 'gdc_membership_id', true );
	if ( $mid && function_exists( 'wu_get_membership' ) ) {
		$m = wu_get_membership( $mid );
		if ( $m && method_exists( $m, 'get_sites' ) ) {
			foreach ( (array) $m->get_sites() as $s ) {
				if ( $s && method_exists( $s, 'get_blog_id' ) && (int) $s->get_blog_id() > 0 ) {
					$st['has_app']   = true;
					$st['mid']       = (int) $m->get_id();
					$state           = (string) $s->get_meta( 'gdc_migration_state', 'idle' );
					$self            = (int) $s->get_meta( 'gdc_self_hosted', 0 ) === 1;
					$st['migrating'] = ! $self && in_array( $state, array( 'preparing', 'exporting', 'provisioning', 'importing', 'verifying', 'failed' ), true );
					$st['migrated']  = (int) $s->get_meta( 'gdc_container', 0 ) === 1 || $self;
					$st['needs']     = ! $st['migrated'] && function_exists( 'gdc_membership_needs_container_migration' ) && gdc_membership_needs_container_migration( $m, $s );
					break;
				}
			}
		}
	}
	$cache[ $key ] = $st;
	return $st;
}

/* ── Banner settings ───────────────────────────────────────────────────── */

/** Defaults. */
function gend_society_gb_defaults() {
	return array(
		'scope'       => 'group',
		'kind'        => 'custom',
		'who'         => 'managers',
		'when'        => 'always',
		'start'       => '',
		'end'         => '',
		'dismissible' => 'no',
		'priority'    => 10,
	);
}

/**
 * Clean settings.
 *
 * @param mixed $in Raw.
 * @return array
 */
function gend_society_gb_clean( $in ) {
	$d   = gend_society_gb_defaults();
	$in  = is_array( $in ) ? $in : array();
	$one = static function ( $k, $allowed ) use ( $in, $d ) {
		return isset( $in[ $k ] ) && in_array( (string) $in[ $k ], $allowed, true ) ? (string) $in[ $k ] : $d[ $k ];
	};
	$day = static function ( $k ) use ( $in ) {
		return isset( $in[ $k ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $in[ $k ] ) ? (string) $in[ $k ] : '';
	};
	return array(
		'scope'       => $one( 'scope', array( 'group', 'profile' ) ),
		'kind'        => $one( 'kind', array( 'custom', 'migrate', 'payments', 'token' ) ),
		'who'         => $one( 'who', array( 'managers', 'members', 'nonmembers', 'visitors', 'everyone', 'owner', 'others' ) ),
		'when'        => $one( 'when', array( 'always', 'needs_migration', 'payments_off', 'payments_on', 'migrated', 'has_app', 'no_app' ) ),
		'start'       => $day( 'start' ),
		'end'         => $day( 'end' ),
		'dismissible' => $one( 'dismissible', array( 'yes', 'no' ) ),
		'priority'    => isset( $in['priority'] ) && is_numeric( $in['priority'] ) ? max( 0, min( 99, (int) $in['priority'] ) ) : $d['priority'],
	);
}

/**
 * A banner's settings.
 *
 * @param int $id Banner.
 * @return array
 */
function gend_society_gb_get( $id ) {
	$raw = get_post_meta( (int) $id, '_gs_banner', true );
	return gend_society_gb_clean( is_string( $raw ) ? json_decode( $raw, true ) : $raw );
}

/**
 * Whether a banner shows for this group and viewer now.
 *
 * @param array $s  Settings.
 * @param array $st Group state.
 * @return bool
 */
function gend_society_gb_matches( array $s, array $st ) {
	$today = current_time( 'Y-m-d' );
	if ( ( '' !== $s['start'] && $today < $s['start'] ) || ( '' !== $s['end'] && $today > $s['end'] ) ) {
		return false;
	}
	$who = array(
		'managers'   => $st['manage'],
		'members'    => $st['member'] || $st['manage'],
		'nonmembers' => $st['in'] && ! $st['member'],
		'visitors'   => ! $st['in'],
		'everyone'   => true,
		'owner'      => ! empty( $st['owner'] ),
		'others'     => $st['in'] && empty( $st['owner'] ),
	);
	if ( empty( $who[ $s['who'] ] ) ) {
		return false;
	}
	$when = array(
		'always'          => true,
		'needs_migration' => $st['has_app'] && $st['needs'],
		'payments_off'    => $st['has_app'] && $st['migrated'] && ! $st['payments'],
		'payments_on'     => $st['payments'],
		'migrated'        => $st['has_app'] && $st['migrated'],
		'has_app'         => $st['has_app'],
		'no_app'          => ! $st['has_app'],
	);
	return ! empty( $when[ $s['when'] ] );
}

/**
 * A banner's markup for the group being viewed.
 *
 * @param WP_Post $p Banner.
 * @param array   $s Settings.
 * @return string
 */
function gend_society_gb_render( $p, array $s ) {
	$html = do_blocks( $p->post_content );
	if ( function_exists( 'gend_society_lh_fill' ) && false !== strpos( $html, '{{' ) ) {
		$html = gend_society_lh_fill( $html, gend_society_lh_context( 0 ) );
	}
	if ( 'yes' !== $s['dismissible'] ) {
		return '<div class="gs-gb" data-gs-gb="' . (int) $p->ID . '">' . $html . '</div>';
	}
	$k = 'gs_gb_' . (int) $p->ID . '_' . get_post_modified_time( 'U', true, $p );
	return '<div class="gs-gb is-dismissible" data-gs-gb-key="' . esc_attr( $k ) . '">' . $html
		. '<button type="button" class="gs-gb__x" aria-label="' . esc_attr__( 'Dismiss', 'gend-society' ) . '">&times;</button></div>'
		. '<script>(function(){var s=document.currentScript,b=s&&s.previousElementSibling;if(!b)return;var k=b.getAttribute("data-gs-gb-key");try{if(localStorage.getItem(k)){b.remove();return;}}catch(e){}b.querySelector(".gs-gb__x").addEventListener("click",function(){try{localStorage.setItem(k,"1");}catch(e){}b.remove();});})();</script>'
		. '<style>.gs-gb{position:relative}.gs-gb__x{position:absolute;top:10px;right:12px;z-index:3;width:32px;height:32px;border:0;border-radius:50%;background:rgba(255,255,255,.1);color:inherit;font-size:20px;line-height:32px;cursor:pointer}</style>';
}

/** The built-in banners. */
function gend_society_gb_builtins() {
	return array(
		'migrate'  => array( __( 'Go Live on your own hosting', 'gend-society' ), __( 'Shown to the group’s organizers while its web app is on shared hosting and would benefit from its own storage.', 'gend-society' ), 'managers', 'needs_migration' ),
		'payments' => array( __( 'Switch on gend.me Payments', 'gend-society' ), __( 'Shown to organizers once the web app has its own storage, until payments are switched on.', 'gend-society' ), 'managers', 'payments_off' ),
		'token'    => array( __( 'Group Token', 'gend-society' ), __( 'Shown to everyone once payments are on: the group’s own token and its price.', 'gend-society' ), 'everyone', 'payments_on' ),
	);
}

// The header asks here first.
add_filter(
	'gdc_gs_top_banner_pre',
	static function ( $pre, $gid ) {
		$gid = (int) $gid;
		if ( ! $gid || ! function_exists( 'groups_get_groupmeta' ) ) {
			return $pre;
		}
		$st = gend_society_gb_state( $gid );
		if ( $st['migrating'] ) {
			return null; // The live migration progress card.
		}
		$banners = get_posts( array( 'post_type' => GEND_SOCIETY_GB_TYPE, 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'date', 'order' => 'DESC' ) );
		$rows    = array();
		foreach ( $banners as $b ) {
			$s = gend_society_gb_get( $b->ID );
			if ( 'group' === $s['scope'] ) {
				$rows[] = array( $b, $s );
			}
		}
		usort(
			$rows,
			static function ( $x, $y ) {
				return $x[1]['priority'] - $y[1]['priority'];
			}
		);
		foreach ( $rows as $r ) {
			if ( gend_society_gb_matches( $r[1], $st ) ) {
				return gend_society_gb_render( $r[0], $r[1] );
			}
		}
		// A built-in banner turned off: the next one that applies, or nothing.
		$off  = (array) get_option( GEND_SOCIETY_GB_OFF, array() );
		$kind = $st['manage'] && $st['has_app'] && ! $st['migrated'] && $st['needs'] ? 'migrate' : ( $st['manage'] && $st['has_app'] && $st['migrated'] && ! $st['payments'] ? 'payments' : 'token' );
		if ( ! empty( $off[ $kind ] ) ) {
			return 'token' !== $kind && empty( $off['token'] ) && function_exists( 'gdc_gs_render_group_token_banner' ) ? (string) gdc_gs_render_group_token_banner( $gid ) : '';
		}
		return null;
	},
	10,
	2
);

// Tokens the built-in banners' buttons use (migrate link with the web app's membership, payments security code).
add_filter(
	'gend_society_lh_context',
	static function ( $ctx ) {
		$gid = isset( $ctx['group.id'] ) ? (int) $ctx['group.id'] : 0;
		if ( $gid && function_exists( 'groups_get_groupmeta' ) ) {
			$mid     = (int) groups_get_groupmeta( $gid, 'gdc_membership_id', true );
			$account = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'memberships' ) : home_url( '/my-account/memberships/' );
			$ctx['group.migrate_url']    = add_query_arg( array( 'gdc_open_modal' => $mid, 'gdc_auto_migrate' => 1 ), $account );
			$ctx['group.mid']            = $mid; // the Go Live popup's membership (mu-plugins/gend-go-live.php, 2026-12-07)
			$ctx['group.payments_nonce'] = wp_create_nonce( 'psoo_bp' );
			$ctx['group.payments_url']   = ( isset( $ctx['group.url'] ) ? $ctx['group.url'] : '' ) . 'payments/';
		}
		return $ctx;
	}
);

/**
 * Starting design of a banner (built-in look, buttons with tokens).
 *
 * @param string $kind custom|migrate|payments|token.
 * @param string $title Name.
 * @return string
 */
function gend_society_gb_template( $kind, $title, $scope = 'group' ) {
	$cta = static function ( $a ) {
		return function_exists( 'gdc_gs_render_top_cta' ) ? (string) gdc_gs_render_top_cta( $a ) : '';
	};
	$html = '';
	if ( 'migrate' === $kind ) {
		$html = $cta(
			array(
				'variant' => 'migrate',
				'eyebrow' => __( 'Ready to go live?', 'gend-society' ),
				'title'   => __( 'Go Live on your own hosting', 'gend-society' ),
				'text'    => __( 'Move this web app off shared hosting in one guided checkout: your domain, compute, dedicated storage, backups and email. Everything is copied over for you automatically.', 'gend-society' ),
				'chips'   => array( array( __( 'Own domain', 'gend-society' ), '#e6cf9a' ), array( __( 'Dedicated storage', 'gend-society' ), '#c9ad78' ), array( __( 'Backups & email', 'gend-society' ), '#a88b57' ) ),
				'actions' => '<button type="button" class="gdc-gs-cta__btn" data-gend-golive="{{group.mid}}" data-gdc-migrate-overlay data-url="{{group.migrate_url}}"><span>' . esc_html__( 'Go Live', 'gend-society' ) . '</span><span class="gdc-gs-cta__arrow" aria-hidden="true">&rarr;</span></button>',
			)
		);
	} elseif ( 'payments' === $kind ) {
		$html = $cta(
			array(
				'variant' => 'payments',
				'eyebrow' => __( 'Payments are not switched on yet', 'gend-society' ),
				'title'   => __( 'Switch on gend.me Payments', 'gend-society' ),
				'text'    => __( 'Turn on the gend.me Payments gateway to collect revenue, pay vendors and sales teams automatically, and pay out in DGEN with 0% network transfer fees.', 'gend-society' ),
				'chips'   => array( array( __( 'Automated payouts', 'gend-society' ), '#facc15' ), array( __( 'Vendor & sales splits', 'gend-society' ), '#f472b6' ), array( __( 'Zero-fee growth', 'gend-society' ), '#34d399' ) ),
				'actions' => '<a class="gdc-gs-cta__link" href="{{group.payments_url}}">' . esc_html__( 'Learn more', 'gend-society' ) . '</a><button type="button" class="gdc-gs-cta__btn psoo-activate-payments-btn" data-group-id="{{group.id}}" data-nonce="{{group.payments_nonce}}"><span>' . esc_html__( 'Activate Payments Gateway', 'gend-society' ) . '</span><span class="gdc-gs-cta__arrow" aria-hidden="true">&rarr;</span></button>',
			)
		);
	} elseif ( 'token' === $kind && function_exists( 'gend_society_mk_convert' ) && function_exists( 'gend_society_pv_group_id' ) ) {
		$gid = (int) gend_society_pv_group_id( 0 );
		$raw = $gid && function_exists( 'gdc_gs_render_group_token_banner' ) ? (string) gdc_gs_render_group_token_banner( $gid ) : '';
		if ( '' !== trim( $raw ) ) {
			$html = $raw;
		}
	}
	if ( '' === $html ) {
		$html = $cta(
			array(
				'variant' => 'migrate',
				'eyebrow' => __( 'Announcement', 'gend-society' ),
				'title'   => $title,
				'text'    => 'profile' === $scope ? __( 'Tell members what is new and what to do next.', 'gend-society' ) : __( 'Tell the group what is new and what to do next.', 'gend-society' ),
				'chips'   => array(),
				'actions' => '<a class="gdc-gs-cta__btn" href="' . ( 'profile' === $scope ? esc_url( home_url( '/' ) ) : '{{group.url}}' ) . '"><span>' . esc_html__( 'Open', 'gend-society' ) . '</span><span class="gdc-gs-cta__arrow" aria-hidden="true">&rarr;</span></a>',
			)
		);
	}
	return "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->";
}

/* ── The builder's example group ───────────────────────────────────────── */

add_filter(
	'gend_builder_config',
	static function ( $config, $post ) {
		if ( ! $post || ! in_array( $post->post_type, array( 'gdc_group_header', 'gdc_group_page', 'gdc_bp_layout', GEND_SOCIETY_GB_TYPE ), true ) || ! class_exists( 'BP_Groups_Group' ) ) {
			return $config;
		}
		$list = array();
		$args = array( 'type' => 'active', 'per_page' => 40, 'show_hidden' => true );
		if ( ! current_user_can( 'manage_options' ) ) {
			$args['user_id'] = get_current_user_id();
		}
		$got = BP_Groups_Group::get( $args );
		foreach ( (array) $got['groups'] as $g ) {
			$list[] = array( (int) $g->id, (string) $g->name );
		}
		$config['exampleGroups']   = $list;
		$config['exampleGroup']    = function_exists( 'gend_society_pv_group_id' ) ? (int) gend_society_pv_group_id( 0 ) : 0;
		$config['exampleGroupUrl'] = rest_url( 'gend-society/v1/preview-group' );
		return $config;
	},
	10,
	2
);

/* ── Design Studio: Social › Group Banners ─────────────────────────────── */

add_filter(
	'gend_society_studio_sections',
	static function ( $sections ) {
		foreach ( $sections as $i => $sec ) {
			if ( isset( $sec['id'] ) && 'social' === $sec['id'] && ! empty( $sec['groups'] ) ) {
				// Owner 2026-12-01: banners are managed inside Group Pages and Profile Pages (section "Banners"); the
				// old Social > Group Banners link still opens (hidden from the menu).
				$last = count( $sec['groups'] ) - 1;
				$sections[ $i ]['groups'][ $last ]['items'][] = array(
					'id'     => 'group-banners',
					'label'  => __( 'Group Banners', 'gend-society' ),
					'kind'   => 'panel',
					'panel'  => 'group-banners',
					'hidden' => true,
				);
			}
		}
		return $sections;
	}
);
add_action(
	'admin_enqueue_scripts',
	static function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page routing.
		if ( ! isset( $_GET['page'] ) || 'gs-design-studio' !== $_GET['page'] ) {
			return;
		}
		$js = 'assets/group-banners-panel.js';
		wp_enqueue_script( 'gs-group-banners-panel', GEND_SOCIETY_URL . $js, array( 'wp-i18n' ), GEND_SOCIETY_VERSION . '.' . (int) @filemtime( GEND_SOCIETY_DIR . $js ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	},
	5
);

/**
 * A banner for the panel.
 *
 * @param WP_Post $p Banner.
 * @return array
 */
function gend_society_gb_row( $p ) {
	return array(
		'id'       => (int) $p->ID,
		'title'    => get_the_title( $p ),
		'status'   => $p->post_status,
		'settings' => gend_society_gb_get( $p->ID ),
		'editUrl'  => admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ),
	);
}

add_action(
	'rest_api_init',
	static function () {
		$can  = static function () {
			return current_user_can( 'edit_theme_options' );
		};
		$list = static function ( $scope = 'group' ) {
			$rows = array();
			foreach ( get_posts( array( 'post_type' => GEND_SOCIETY_GB_TYPE, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 100, 'orderby' => 'modified', 'order' => 'DESC' ) ) as $p ) {
				$row = gend_society_gb_row( $p );
				if ( $row['settings']['scope'] === $scope ) {
					$rows[] = $row;
				}
			}
			if ( 'profile' === $scope ) {
				return array(
					'banners'  => $rows,
					'builtins' => array(),
				);
			}
			$off = (array) get_option( GEND_SOCIETY_GB_OFF, array() );
			$bi  = array();
			foreach ( gend_society_gb_builtins() as $k => $b ) {
				$bi[] = array(
					'kind'  => $k,
					'title' => $b[0],
					'about' => $b[1],
					'off'   => ! empty( $off[ $k ] ),
				);
			}
			return array(
				'banners'  => $rows,
				'builtins' => $bi,
			);
		};
		register_rest_route(
			'gend-society/v1',
			'/group-banners',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) use ( $list ) {
						return rest_ensure_response( $list( 'profile' === $r->get_param( 'scope' ) ? 'profile' : 'group' ) );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) use ( $list ) {
						$kind  = sanitize_key( (string) $r->get_param( 'kind' ) );
						$bis   = gend_society_gb_builtins();
						$title = mb_substr( sanitize_text_field( (string) $r->get_param( 'title' ) ), 0, 80 );
						if ( '' === $title ) {
							$title = isset( $bis[ $kind ] ) ? $bis[ $kind ][0] : '';
						}
						if ( '' === $title ) {
							return new WP_Error( 'gs_gb_title', __( 'Give the banner a name.', 'gend-society' ), array( 'status' => 400 ) );
						}
						$s          = gend_society_gb_defaults();
						$s['scope'] = 'profile' === $r->get_param( 'scope' ) ? 'profile' : 'group';
						if ( 'profile' === $s['scope'] ) {
							$s['who'] = 'owner';
							$kind     = 'custom';
						}
						if ( isset( $bis[ $kind ] ) ) {
							$s['kind'] = $kind;
							$s['who']  = $bis[ $kind ][2];
							$s['when'] = $bis[ $kind ][3];
						}
						$id = wp_insert_post( wp_slash( array( 'post_type' => GEND_SOCIETY_GB_TYPE, 'post_status' => 'draft', 'post_title' => $title, 'post_content' => gend_society_gb_template( $s['kind'], $title, $s['scope'] ) ) ), true );
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						update_post_meta( $id, '_gs_banner', wp_slash( wp_json_encode( $s ) ) );
						$data           = $list( $s['scope'] );
						$data['banner'] = gend_society_gb_row( get_post( $id ) );
						return rest_ensure_response( $data );
					},
				),
			)
		);
		register_rest_route(
			'gend-society/v1',
			'/group-banners/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) {
						$p = get_post( (int) $r['id'] );
						if ( ! $p || GEND_SOCIETY_GB_TYPE !== $p->post_type ) {
							return new WP_Error( 'gs_gb_id', __( 'That banner was not found.', 'gend-society' ), array( 'status' => 404 ) );
						}
						$upd = array( 'ID' => $p->ID );
						if ( null !== $r->get_param( 'title' ) && '' !== trim( (string) $r->get_param( 'title' ) ) ) {
							$upd['post_title'] = mb_substr( sanitize_text_field( (string) $r->get_param( 'title' ) ), 0, 80 );
						}
						if ( in_array( $r->get_param( 'status' ), array( 'publish', 'draft' ), true ) ) {
							$upd['post_status'] = $r->get_param( 'status' );
						}
						if ( count( $upd ) > 1 ) {
							wp_update_post( wp_slash( $upd ) );
						}
						if ( is_array( $r->get_param( 'settings' ) ) ) {
							$was        = gend_society_gb_get( $p->ID );
							$s          = gend_society_gb_clean( $r->get_param( 'settings' ) );
							$s['kind']  = $was['kind'];
							$s['scope'] = $was['scope'];
							update_post_meta( $p->ID, '_gs_banner', wp_slash( wp_json_encode( $s ) ) );
						}
						return rest_ensure_response( array( 'banner' => gend_society_gb_row( get_post( $p->ID ) ) ) );
					},
				),
				array(
					'methods'             => 'DELETE',
					'permission_callback' => $can,
					'callback'            => static function ( WP_REST_Request $r ) {
						$p = get_post( (int) $r['id'] );
						if ( ! $p || GEND_SOCIETY_GB_TYPE !== $p->post_type ) {
							return new WP_Error( 'gs_gb_id', __( 'That banner was not found.', 'gend-society' ), array( 'status' => 404 ) );
						}
						wp_trash_post( $p->ID );
						return rest_ensure_response( array( 'deleted' => true ) );
					},
				),
			)
		);
		register_rest_route(
			'gend-society/v1',
			'/group-banners/builtin',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $r ) use ( $list ) {
					$kind = sanitize_key( (string) $r->get_param( 'kind' ) );
					if ( ! isset( gend_society_gb_builtins()[ $kind ] ) ) {
						return new WP_Error( 'gs_gb_kind', __( 'Unknown banner.', 'gend-society' ), array( 'status' => 400 ) );
					}
					$off = (array) get_option( GEND_SOCIETY_GB_OFF, array() );
					if ( $r->get_param( 'off' ) ) {
						$off[ $kind ] = 1;
					} else {
						unset( $off[ $kind ] );
					}
					update_option( GEND_SOCIETY_GB_OFF, $off, false );
					return rest_ensure_response( $list() );
				},
			)
		);
		// The builder's example group (for group headers, group pages and banners).
		register_rest_route(
			'gend-society/v1',
			'/preview-group',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $r ) {
					$gid = absint( $r->get_param( 'group_id' ) );
					$g   = $gid && function_exists( 'groups_get_group' ) ? groups_get_group( $gid ) : null;
					if ( $gid && ( ! $g || empty( $g->id ) ) ) {
						return new WP_Error( 'gs_pg', __( 'That group was not found.', 'gend-society' ), array( 'status' => 404 ) );
					}
					if ( $gid ) {
						update_user_meta( get_current_user_id(), 'gs_preview_group', $gid );
					} else {
						delete_user_meta( get_current_user_id(), 'gs_preview_group' );
					}
					return rest_ensure_response( array( 'saved' => true ) );
				},
			)
		);
	}
);


/* ── Profile banners (owner 2026-12-01: "profile pages need the same") ─── */

/**
 * What a profile's banners can depend on, for the viewer.
 *
 * @param int $uid The member shown.
 * @return array
 */
function gend_society_gb_profile_state( $uid ) {
	$me  = get_current_user_id();
	$app = false;
	if ( $uid && function_exists( 'get_blogs_of_user' ) ) {
		foreach ( (array) get_blogs_of_user( $uid ) as $b ) {
			if ( (int) $b->userblog_id !== (int) get_main_site_id() ) {
				$app = true;
				break;
			}
		}
	}
	return array(
		'owner'     => $me && $me === (int) $uid,
		'manage'    => $me && $me === (int) $uid,
		'member'    => (bool) $me,
		'in'        => (bool) $me,
		'has_app'   => $app,
		'migrating' => false,
		'needs'     => false,
		'migrated'  => $app,
		'payments'  => false,
		'mid'       => 0,
	);
}

/**
 * The profile banner that applies to the member shown and the viewer ('' when none).
 *
 * @param int $uid Member.
 * @return string
 */
function gend_society_gb_profile_banner( $uid ) {
	$uid = (int) $uid;
	if ( ! $uid ) {
		return '';
	}
	$rows = array();
	foreach ( get_posts( array( 'post_type' => GEND_SOCIETY_GB_TYPE, 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'date', 'order' => 'DESC' ) ) as $b ) {
		$s = gend_society_gb_get( $b->ID );
		if ( 'profile' === $s['scope'] ) {
			$rows[] = array( $b, $s );
		}
	}
	if ( ! $rows ) {
		return '';
	}
	usort(
		$rows,
		static function ( $x, $y ) {
			return $x[1]['priority'] - $y[1]['priority'];
		}
	);
	$st = gend_society_gb_profile_state( $uid );
	foreach ( $rows as $r ) {
		if ( gend_society_gb_matches( $r[1], $st ) ) {
			return '<div class="gs-pb">' . gend_society_gb_render( $r[0], $r[1] ) . '</div>';
		}
	}
	return '';
}

// Above the profile header (printed on the same action, just before it).
add_action(
	'youzify_profile_before_header',
	static function () {
		if ( function_exists( 'bp_is_user' ) && bp_is_user() ) {
			echo gend_society_gb_profile_banner( (int) bp_displayed_user_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks of an admin-made banner.
		}
	},
	0
);
