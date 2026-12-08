<?php
/**
 * Custom team dashboards in the GenD Builder, and the Projects popups' look.
 *
 * Custom dashboards (Projects › Dashboards, and the ones the chat onboarding builds) are lists of
 * sections in the psoo_dashboards option. "Edit" in Design Studio › Store › Project Pages turns one
 * into a builder page (post type gs_dash_page) the first time: each [gs_live] widget becomes a Live
 * Data block with its settings, other shortcodes become their own blocks, HTML stays as it is. The
 * dashboard then shows that page through one section, [gs_dashboard_page id="…"], and its old
 * sections are kept so Undo puts them back. When the chat saves new sections for a converted
 * dashboard, the next Edit converts those into the same page.
 *
 * The workspace popup and the task popup take option-backed styling (background, accent, corners,
 * width, backdrop, opening animation), set in the same panel.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_DB_TYPE   = 'gs_dash_page';
const GEND_SOCIETY_DB_BACKUP = 'gend_society_dash_backup';
const GEND_SOCIETY_DB_POPUPS = 'gend_society_dash_popups';

/* ── Post type ─────────────────────────────────────────────────────────── */

add_action(
	'init',
	static function () {
		$caps = array();
		foreach ( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ) as $cap ) {
			$caps[ $cap ] = 'edit_theme_options';
		}
		register_post_type(
			GEND_SOCIETY_DB_TYPE,
			array(
				'label'        => __( 'Dashboard Pages', 'gend-society' ),
				'labels'       => array(
					'name'          => __( 'Dashboard Pages', 'gend-society' ),
					'singular_name' => __( 'Dashboard Page', 'gend-society' ),
					'edit_item'     => __( 'Edit Dashboard Page', 'gend-society' ),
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
		$types[] = GEND_SOCIETY_DB_TYPE;
		return array_values( array_unique( (array) $types ) );
	}
);

/* ── Rendering ─────────────────────────────────────────────────────────── */

add_action(
	'init',
	static function () {
		add_shortcode( 'gs_dashboard_page', 'gend_society_db_shortcode' );
	}
);

/**
 * [gs_dashboard_page id="…"]: a dashboard's builder page. The dashboard's own access rules already ran.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_db_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'gs_dashboard_page' );
	$post = get_post( absint( $atts['id'] ) );
	if ( ! $post || GEND_SOCIETY_DB_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
		return '';
	}
	static $depth = array();
	if ( ! empty( $depth[ $post->ID ] ) ) {
		return '';
	}
	// The dashboard's own access rules (team, member types, group consultant), wherever the shortcode is placed.
	$dash_id = (string) get_post_meta( $post->ID, '_gs_dash_id', true );
	$dash    = '' !== $dash_id && function_exists( 'psoo_dash_get' ) ? psoo_dash_get( $dash_id ) : null;
	if ( ! current_user_can( 'edit_theme_options' ) && ( ! $dash || ! function_exists( 'psoo_dash_user_can_view' ) || ! psoo_dash_user_can_view( $dash ) ) ) {
		return '';
	}
	$depth[ $post->ID ] = true;
	if ( defined( 'PSOO_FILE' ) && defined( 'PSOO_PATH' ) && defined( 'PSOO_VER' ) ) {
		wp_enqueue_style( 'psoo-dashboards', plugin_dir_url( PSOO_FILE ) . 'assets/psoo-dashboards.css', array(), PSOO_VER . '-' . (int) @filemtime( PSOO_PATH . 'assets/psoo-dashboards.css' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}
	$html = do_shortcode( do_blocks( $post->post_content ) );
	unset( $depth[ $post->ID ] );
	return '<div class="gs-dash-page" data-dash-page="' . (int) $post->ID . '">' . $html . '</div>';
}

/* ── Converting a dashboard ────────────────────────────────────────────── */

/**
 * The builder page id a dashboard shows, when its sections are just that page.
 *
 * @param array $dash Normalised dashboard.
 * @return int
 */
function gend_society_db_page_of( array $dash ) {
	$s = isset( $dash['sections'] ) ? (array) $dash['sections'] : array();
	if ( 1 !== count( $s ) || ! preg_match( '/^\s*\[gs_dashboard_page\s+id="?(\d+)"?\s*\]\s*$/', (string) $s[0]['content'], $m ) ) {
		return 0;
	}
	$post = get_post( (int) $m[1] );
	return $post && GEND_SOCIETY_DB_TYPE === $post->post_type && 'trash' !== $post->post_status ? (int) $post->ID : 0;
}

/**
 * A Live Data block placeholder for one [gs_live …] (days becomes the block's range).
 *
 * @param string $attr_text The shortcode's attribute text.
 * @return string
 */
function gend_society_db_live_placeholder( $attr_text ) {
	$a = array();
	foreach ( (array) shortcode_parse_atts( trim( (string) $attr_text ) ) as $k => $v ) {
		$k = sanitize_key( (string) $k );
		$k = 'days' === $k ? 'range' : $k;
		if ( in_array( $k, array( 'type', 'view', 'range', 'compare', 'refresh', 'title' ), true ) ) {
			$a[ $k ] = sanitize_text_field( (string) $v );
		}
	}
	$json  = wp_json_encode( array( 'atts' => (object) $a ), JSON_HEX_TAG | JSON_HEX_AMP );
	$block = function_exists( 'gend_society_lb_block_for_tag' ) ? gend_society_lb_block_for_tag( 'gend_live_data' ) : '';
	if ( ! $block ) {
		return '<div>[gs_live ' . esc_html( trim( (string) $attr_text ) ) . ']</div>';
	}
	return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr__( 'Live data', 'gend-society' ) . '">'
		. '<div data-gs-live-block="' . esc_attr( $block ) . '" data-gs-attrs=\'' . str_replace( "'", '&#39;', (string) $json ) . '\'></div></div>';
}

/**
 * One dashboard section as builder HTML.
 *
 * @param array $s Section.
 * @return string
 */
function gend_society_db_section_html( array $s ) {
	$content = (string) $s['content'];
	if ( 'code' !== $s['mode'] ) {
		$content = shortcode_unautop( wpautop( $content ) );
	}
	if ( function_exists( 'gend_society_ldp_expand' ) ) {
		$content = gend_society_ldp_expand( $content, 'blocks' );
	}
	$content = preg_replace_callback(
		'/\[gs_live\b([^\]]*)\]/i',
		static function ( $m ) {
			return gend_society_db_live_placeholder( $m[1] );
		},
		$content
	);
	// Other shortcodes go in an element of their own, so the builder makes each a block with settings.
	global $shortcode_tags;
	$tags = array_diff( array_keys( (array) $shortcode_tags ), array( 'gs_live', 'gs_dashboard_page' ) );
	if ( $tags ) {
		$src     = $content;
		$content = preg_replace_callback(
			'/' . get_shortcode_regex( $tags ) . '/',
			static function ( $m ) use ( $src ) {
				$before = substr( $src, 0, $m[0][1] );
				// Escaped [[tag]], or inside an HTML tag (an attribute value): leave as it is.
				if ( '[' === $m[1][0] || strrpos( $before, '<' ) > strrpos( $before, '>' ) ) {
					return $m[0][0];
				}
				return '<div class="gs-dash-sc">' . $m[0][0] . '</div>';
			},
			$content,
			-1,
			$count,
			PREG_OFFSET_CAPTURE
		);
	}
	$width   = in_array( $s['width'], array( 'full', 'two-thirds', 'half', 'third' ), true ) ? $s['width'] : 'full';
	$classes = 'psoo-dashboard__section psoo-dashboard__section--' . $width . ' psoo-dashboard__section--' . ( 'code' === $s['mode'] ? 'code' : 'text' );
	if ( '' !== trim( (string) $s['css_class'] ) ) {
		$classes .= ' ' . implode( ' ', array_filter( array_map( 'sanitize_html_class', preg_split( '/\s+/', (string) $s['css_class'] ) ) ) );
	}
	$title = ! empty( $s['show_title'] ) && '' !== $s['title'] ? '<h2 class="psoo-dashboard__section-title">' . esc_html( $s['title'] ) . '</h2>' : '';
	return '<section class="' . esc_attr( $classes ) . '" data-section="' . esc_attr( $s['id'] ) . '">' . $title . "\n" . $content . "\n</section>";
}

/**
 * A dashboard's sections as builder content (one Custom HTML block, the builder's own format).
 *
 * @param array $dash Normalised dashboard.
 * @return string
 */
function gend_society_db_markup( array $dash ) {
	$html = '';
	foreach ( (array) $dash['sections'] as $s ) {
		$html .= gend_society_db_section_html( $s ) . "\n";
	}
	$html = '<div class="psoo-dashboard psoo-dashboard--' . esc_attr( $dash['id'] ) . '"><div class="psoo-dashboard__grid">' . "\n" . $html . '</div></div>';
	return "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->";
}

/**
 * Sets a dashboard's sections in the psoo option (keeps every other field).
 *
 * @param string $id       Dashboard id.
 * @param array  $sections Sections.
 * @return bool
 */
function gend_society_db_set_sections( $id, array $sections ) {
	$all = get_option( PSOO_DASH_OPTION, array() );
	if ( ! is_array( $all ) || ! isset( $all[ $id ] ) || ! is_array( $all[ $id ] ) ) {
		return false;
	}
	$all[ $id ]['sections'] = $sections;
	$all[ $id ]['updated']  = time();
	update_option( PSOO_DASH_OPTION, $all, false );
	return true;
}

/**
 * Converts a dashboard to a builder page (or reuses the one it already shows). Returns the page id.
 *
 * @param string $id Dashboard id.
 * @return int|WP_Error
 */
function gend_society_db_convert( $id ) {
	if ( ! function_exists( 'psoo_dash_get' ) || ! defined( 'PSOO_DASH_OPTION' ) ) {
		return new WP_Error( 'gs_db_none', __( 'Dashboards are not available on this site.', 'gend-society' ), array( 'status' => 400 ) );
	}
	$dash = psoo_dash_get( $id );
	if ( ! $dash ) {
		return new WP_Error( 'gs_db_id', __( 'There is no dashboard with that id.', 'gend-society' ), array( 'status' => 404 ) );
	}
	$page = gend_society_db_page_of( $dash );
	if ( $page ) {
		return $page;
	}
	// The page made for it before (sections since saved by the chat or in Projects): refill it with them.
	$prev = get_posts(
		array(
			'post_type'      => GEND_SOCIETY_DB_TYPE,
			'post_status'    => array( 'publish', 'draft' ),
			'meta_key'       => '_gs_dash_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a handful of posts.
			'meta_value'     => $dash['id'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	$post = array(
		'post_type'    => GEND_SOCIETY_DB_TYPE,
		'post_status'  => 'publish',
		'post_title'   => '' !== $dash['title'] ? $dash['title'] : $dash['id'],
		'post_content' => gend_society_db_markup( $dash ),
	);
	if ( $prev ) {
		$post['ID'] = (int) $prev[0];
		$page       = wp_update_post( wp_slash( $post ), true );
	} else {
		$page = wp_insert_post( wp_slash( $post ), true );
	}
	if ( is_wp_error( $page ) ) {
		return $page;
	}
	update_post_meta( $page, '_gs_dash_id', $dash['id'] );
	$backup                = get_option( GEND_SOCIETY_DB_BACKUP, array() );
	$backup                = is_array( $backup ) ? $backup : array();
	$backup[ $dash['id'] ] = array(
		'sections' => $dash['sections'],
		'page'     => (int) $page,
		'time'     => time(),
	);
	update_option( GEND_SOCIETY_DB_BACKUP, $backup, false );
	gend_society_db_set_sections(
		$dash['id'],
		array(
			array(
				'id'         => 'page',
				'title'      => '',
				'show_title' => 0,
				'mode'       => 'code',
				'width'      => 'full',
				'css_class'  => '',
				'content'    => '[gs_dashboard_page id="' . (int) $page . '"]',
			),
		)
	);
	return (int) $page;
}

/**
 * The builder's edit URL for a page.
 *
 * @param int $page Post id.
 * @return string
 */
function gend_society_db_edit_url( $page ) {
	return admin_url( 'post.php?post=' . (int) $page . '&action=edit&gs_studio_embed=1' );
}

/**
 * Every custom dashboard, for the panel.
 *
 * @return array[]
 */
function gend_society_db_list() {
	if ( ! function_exists( 'psoo_dash_get_all' ) ) {
		return array();
	}
	$marks  = defined( 'GEND_SOCIETY_SB_DASH_AUDIENCE' ) ? get_option( GEND_SOCIETY_SB_DASH_AUDIENCE, array() ) : array();
	$marks  = is_array( $marks ) ? $marks : array();
	$backup = get_option( GEND_SOCIETY_DB_BACKUP, array() );
	$backup = is_array( $backup ) ? $backup : array();
	$out    = array();
	foreach ( (array) psoo_dash_get_all() as $id => $d ) {
		if ( ! is_array( $d ) ) {
			continue;
		}
		$page  = gend_society_db_page_of( $d );
		$out[] = array(
			'id'          => (string) $id,
			'title'       => (string) $d['title'],
			'description' => (string) $d['description'],
			'audience'    => isset( $marks[ $id ] ) ? (string) $marks[ $id ] : '',
			'fromChat'    => isset( $marks[ $id ] ),
			'onDashboard' => ! empty( $d['show_on_dashboard'] ),
			'sections'    => count( (array) $d['sections'] ),
			'inBuilder'   => (bool) $page,
			'canUndo'     => $page && isset( $backup[ $id ] ),
			'editUrl'     => $page ? gend_society_db_edit_url( $page ) : '',
		);
	}
	return $out;
}

/* ── Starting points for a new dashboard (owner 2026-12-01: "build and customize new dashboards needed") ── */

/**
 * Templates a new dashboard can start from: key => [ label, what it holds, content (HTML + shortcodes; each
 * shortcode becomes its own block in the builder), needs (shortcode that must exist) ].
 *
 * @return array[]
 */
function gend_society_db_templates() {
	$t = array(
		'numbers'   => array( __( 'Live numbers', 'gend-society' ), __( 'Sales and orders for the last 30 days.', 'gend-society' ), '[gs_live type="sales" range="30"][gs_live type="orders" range="30"]', 'gs_live' ),
		'contracts' => array( __( 'Contracts & payments', 'gend-society' ), __( 'Approvals (approve & release payment), active projects, open contracts and completed, paid work.', 'gend-society' ), '<h3>' . esc_html__( 'Waiting on you', 'gend-society' ) . '</h3>[gend_contracts view="approvals"]<h3>' . esc_html__( 'Active projects', 'gend-society' ) . '</h3>[gend_contracts view="active"]<h3>' . esc_html__( 'Open contracts', 'gend-society' ) . '</h3>[gend_contracts view="open"]<h3>' . esc_html__( 'Completed & paid', 'gend-society' ) . '</h3>[gend_contracts view="completed"]', 'gend_contracts' ),
		'projects'  => array( __( 'Projects', 'gend-society' ), __( 'Projects, tasks, workload, pipeline and proposals.', 'gend-society' ), '[gend_live_projects][gend_live_tasks][gend_live_workload][gend_live_pipeline][gend_live_proposals]', 'gend_live_projects' ),
		'sales'     => array( __( 'Sales', 'gend-society' ), __( 'Revenue, top products, customers, refunds and commissions.', 'gend-society' ), '[gend_live_sales][gend_live_revenue_by_product][gend_live_top_products][gend_live_customers][gend_live_refunds][gend_live_commissions]', 'gend_live_sales' ),
		'sequences' => array( __( 'Sequences', 'gend-society' ), __( 'The group sequence builder and its tasks.', 'gend-society' ), '[gend_sequences][gend_live_tasks]', 'gend_sequences' ),
		'member'    => array( __( 'Member home', 'gend-society' ), __( 'A member’s orders, projects, contracts waiting on them and rewards.', 'gend-society' ), '[gend_live_my_orders][gend_live_my_projects][gend_contracts view="approvals"][gend_live_rewards]', 'gend_live_my_orders' ),
		'blank'     => array( __( 'Blank', 'gend-society' ), __( 'Just a heading: add blocks in the builder.', 'gend-society' ), '', '' ),
	);
	foreach ( $t as $k => $v ) {
		if ( '' !== $v[3] && ! shortcode_exists( $v[3] ) ) {
			unset( $t[ $k ] );
		}
	}
	return (array) apply_filters( 'gend_society_db_templates', $t );
}

/** Who a new dashboard is for: key => label. */
function gend_society_db_audiences() {
	return array(
		'team'       => __( 'Your team', 'gend-society' ),
		'members'    => __( 'Every signed-in member', 'gend-society' ),
		'consultant' => __( 'The group’s Project Consultant', 'gend-society' ),
	);
}

/* ── Popups ────────────────────────────────────────────────────────────── */

/**
 * The popups and their settings' defaults.
 *
 * @return array
 */
function gend_society_db_popup_defs() {
	$base = array(
		'background' => '',
		'accent'     => '',
		'radius'     => '',
		'width'      => '',
		'backdrop'   => '',
		'blur'       => '',
		'animation'  => '',
	);
	// Filterable: other popups join the quick style (2026-12-01, inc/sequence-builder.php).
	return apply_filters(
		'gend_society_db_popup_defs',
		array(
		'workspace' => array(
			'title'    => __( 'Workspace popup', 'gend-society' ),
			'about'    => __( 'The project workspace that opens over the Projects dashboard.', 'gend-society' ),
			'root'     => '.psoo-gd-workspace-modal',
			'backdrop' => '.psoo-gd-workspace-modal__backdrop',
			'box'      => '.psoo-gd-workspace-modal__content',
			'values'   => $base,
		),
		'task'      => array(
			'title'    => __( 'Task popup', 'gend-society' ),
			'about'    => __( 'The task scheduling popup (Schedule Task Execution) and the other Projects popups.', 'gend-society' ),
			'root'     => '#psoo-task-orchestration-modal, .psoo-pm-modal',
			'backdrop' => '#psoo-task-orchestration-modal, .psoo-pm-modal',
			'box'      => '#psoo-task-orchestration-modal .psoo-pm-modal-glass, .psoo-pm-modal .psoo-pm-modal-glass, .psoo-modal__dialog, .psoo-pm-order-modal__dialog',
			'values'   => $base,
		),
		)
	);
}

/**
 * Saved popup settings.
 *
 * @return array
 */
function gend_society_db_popups() {
	$saved = get_option( GEND_SOCIETY_DB_POPUPS, array() );
	$saved = is_array( $saved ) ? $saved : array();
	$out   = array();
	foreach ( gend_society_db_popup_defs() as $k => $d ) {
		$out[ $k ] = array_merge( $d['values'], isset( $saved[ $k ] ) ? array_intersect_key( (array) $saved[ $k ], $d['values'] ) : array() );
	}
	return $out;
}

/**
 * One cleaned popup value (colours, sizes from fixed lists) or ''.
 *
 * @param string $key Setting.
 * @param mixed  $v   Value.
 * @return string
 */
function gend_society_db_popup_clean( $key, $v ) {
	$v = trim( (string) $v );
	switch ( $key ) {
		case 'background':
		case 'accent':
			return preg_match( '/^(#[0-9a-f]{3,8}|rgba?\(\s*[\d.\s,%]+\))$/i', $v ) ? $v : '';
		case 'radius':
			return preg_match( '/^\d{1,2}$/', $v ) ? $v : '';
		case 'width':
			return preg_match( '/^\d{3,4}$/', $v ) && (int) $v >= 360 && (int) $v <= 1800 ? $v : '';
		case 'backdrop':
			return preg_match( '/^(0|[1-9]\d?)$/', $v ) ? $v : '';
		case 'blur':
			return preg_match( '/^\d{1,2}$/', $v ) ? $v : '';
		case 'animation':
			return in_array( $v, array( 'none', 'fade', 'rise', 'zoom', 'slide' ), true ) ? $v : '';
	}
	return '';
}

/**
 * The CSS for the saved popup settings.
 *
 * @return string
 */
function gend_society_db_popup_css() {
	$css  = '';
	$defs = gend_society_db_popup_defs();
	foreach ( gend_society_db_popups() as $k => $v ) {
		$d   = $defs[ $k ];
		$box = array();
		if ( '' !== $v['background'] ) {
			$box[] = 'background:' . $v['background'] . '!important';
		}
		if ( '' !== $v['accent'] ) {
			$box[] = '--psoo-accent:' . $v['accent'] . ';--psoo-primary:' . $v['accent'] . ';border-top:3px solid ' . $v['accent'] . '!important';
		}
		if ( '' !== $v['radius'] ) {
			$box[] = 'border-radius:' . (int) $v['radius'] . 'px!important';
		}
		if ( '' !== $v['width'] ) {
			$box[] = 'width:min(' . (int) $v['width'] . 'px,calc(100vw - 32px))!important;max-width:min(' . (int) $v['width'] . 'px,calc(100vw - 32px))!important';
		}
		$anim = array(
			'fade'  => 'opacity:0',
			'rise'  => 'opacity:0;transform:translateY(24px)',
			'zoom'  => 'opacity:0;transform:scale(.94)',
			'slide' => 'opacity:0;transform:translateX(40px)',
		);
		if ( isset( $anim[ $v['animation'] ] ) ) {
			$css  .= '@keyframes gs-pop-' . $k . '{from{' . $anim[ $v['animation'] ] . '}to{opacity:1;transform:none}}';
			$box[] = 'animation:gs-pop-' . $k . ' .32s cubic-bezier(.2,.8,.2,1) both';
		} elseif ( 'none' === $v['animation'] ) {
			$box[] = 'animation:none!important';
		}
		if ( $box ) {
			$css .= $d['box'] . '{' . implode( ';', $box ) . '}';
		}
		$bd = array();
		if ( '' !== $v['backdrop'] ) {
			$bd[] = 'background:rgba(6,8,20,' . ( (int) $v['backdrop'] / 100 ) . ')!important';
		}
		if ( '' !== $v['blur'] ) {
			$bd[] = 'backdrop-filter:blur(' . (int) $v['blur'] . 'px);-webkit-backdrop-filter:blur(' . (int) $v['blur'] . 'px)';
		}
		if ( $bd ) {
			$css .= $d['backdrop'] . '{' . implode( ';', $bd ) . '}';
		}
	}
	return $css;
}

add_action(
	'wp_enqueue_scripts',
	static function () {
		$css = gend_society_db_popup_css();
		if ( '' !== $css ) {
			wp_register_style( 'gend-society-dash-popups', false, array(), GEND_SOCIETY_VERSION );
			wp_enqueue_style( 'gend-society-dash-popups' );
			wp_add_inline_style( 'gend-society-dash-popups', $css );
		}
	},
	30
);

/* ── Panel data + REST ─────────────────────────────────────────────────── */

// Project Pages: the custom dashboards and the popups.
add_filter(
	'gend_society_dp_area_data',
	static function ( $out, $key ) {
		if ( 'projects' !== $key ) {
			return $out;
		}
		$out['teamDashboards'] = gend_society_db_list();
		$out['dashTemplates']  = array();
		foreach ( gend_society_db_templates() as $k => $v ) {
			$out['dashTemplates'][] = array( 'key' => $k, 'label' => $v[0], 'about' => $v[1] );
		}
		$out['dashAudiences'] = array();
		foreach ( gend_society_db_audiences() as $k => $v ) {
			$out['dashAudiences'][] = array( 'key' => $k, 'label' => $v );
		}
		$out['popups']         = array();
		$vals                  = gend_society_db_popups();
		foreach ( gend_society_db_popup_defs() as $k => $d ) {
			$out['popups'][] = array(
				'key'    => $k,
				'title'  => $d['title'],
				'about'  => $d['about'],
				'values' => (object) array_filter( $vals[ $k ], 'strlen' ),
			);
		}
		return $out;
	},
	10,
	2
);

add_action(
	'rest_api_init',
	static function () {
		$can = static function () {
			return current_user_can( 'edit_theme_options' );
		};
		register_rest_route(
			'gend-society/v1',
			'/team-dashboards/(?P<id>[a-z0-9_-]+)/edit',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $r ) {
					$page = gend_society_db_convert( sanitize_title( (string) $r['id'] ) );
					if ( is_wp_error( $page ) ) {
						return $page;
					}
					return rest_ensure_response(
						array(
							'page'       => $page,
							'editUrl'    => gend_society_db_edit_url( $page ),
							'dashboards' => gend_society_db_list(),
						)
					);
				},
			)
		);
		register_rest_route(
			'gend-society/v1',
			'/team-dashboards/(?P<id>[a-z0-9_-]+)/undo',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $r ) {
					$id     = sanitize_title( (string) $r['id'] );
					$backup = get_option( GEND_SOCIETY_DB_BACKUP, array() );
					if ( ! is_array( $backup ) || empty( $backup[ $id ]['sections'] ) ) {
						return new WP_Error( 'gs_db_undo', __( 'There is nothing to undo for this dashboard.', 'gend-society' ), array( 'status' => 400 ) );
					}
					gend_society_db_set_sections( $id, (array) $backup[ $id ]['sections'] );
					unset( $backup[ $id ] );
					update_option( GEND_SOCIETY_DB_BACKUP, $backup, false );
					return rest_ensure_response( array( 'dashboards' => gend_society_db_list() ) );
				},
			)
		);
		register_rest_route(
			'gend-society/v1',
			'/team-dashboards',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $r ) {
					if ( ! function_exists( 'psoo_dash_normalize' ) || ! defined( 'PSOO_DASH_OPTION' ) ) {
						return new WP_Error( 'gs_db_none', __( 'Dashboards are not available on this site.', 'gend-society' ), array( 'status' => 400 ) );
					}
					$title = mb_substr( sanitize_text_field( (string) $r->get_param( 'title' ) ), 0, 80 );
					if ( '' === $title ) {
						return new WP_Error( 'gs_db_title', __( 'Give the dashboard a name.', 'gend-society' ), array( 'status' => 400 ) );
					}
					psoo_dash_get_all(); // Seeds the option on first use.
					$all  = get_option( PSOO_DASH_OPTION, array() );
					$all  = is_array( $all ) ? $all : array();
					$base = sanitize_title( $title );
					$base = '' !== $base ? $base : 'dashboard';
					$id   = $base;
					for ( $n = 2; isset( $all[ $id ] ); $n++ ) {
						$id = $base . '-' . $n;
					}
					// Starts from a template (live numbers by default); the team sees it unless another audience is picked.
					$tpls   = gend_society_db_templates();
					$tkey   = sanitize_key( (string) $r->get_param( 'template' ) );
					$tpl    = isset( $tpls[ $tkey ] ) ? $tpls[ $tkey ] : ( isset( $tpls['numbers'] ) ? $tpls['numbers'] : array( '', '', '', '' ) );
					$aud    = sanitize_key( (string) $r->get_param( 'audience' ) );
					$access = array(
						'features'         => array(),
						'member_types'     => function_exists( 'gend_society_sb_team_roles' ) ? (array) gend_society_sb_team_roles() : array( 'administrator' ),
						'group_consultant' => 0,
					);
					if ( 'members' === $aud ) {
						$access['member_types'] = array(); // No rule: every signed-in member.
					} elseif ( 'consultant' === $aud ) {
						$access['member_types']     = array();
						$access['group_consultant'] = 1;
					}
					$all[ $id ] = psoo_dash_normalize(
						array(
							'id'                => $id,
							'title'             => $title,
							'description'       => '',
							'icon'              => 'dashicons-layout',
							'show_on_dashboard' => 0,
							'order'             => 40,
							'access'            => $access,
							'sections'          => array(
								array(
									'id'      => 's1',
									'title'   => '',
									'mode'    => 'code',
									'width'   => 'full',
									'content' => '<h2>' . esc_html( $title ) . '</h2>' . $tpl[2],
								),
							),
							'updated'           => time(),
						),
						$id
					);
					update_option( PSOO_DASH_OPTION, $all, false );
					$page = gend_society_db_convert( $id );
					if ( is_wp_error( $page ) ) {
						return $page;
					}
					$backup = get_option( GEND_SOCIETY_DB_BACKUP, array() );
					if ( is_array( $backup ) ) {
						unset( $backup[ $id ] ); // A new dashboard has nothing to go back to.
						update_option( GEND_SOCIETY_DB_BACKUP, $backup, false );
					}
					return rest_ensure_response(
						array(
							'id'         => $id,
							'editUrl'    => gend_society_db_edit_url( $page ),
							'dashboards' => gend_society_db_list(),
						)
					);
				},
			)
		);
		register_rest_route(
			'gend-society/v1',
			'/dashboard-pages/popups',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => static function ( WP_REST_Request $r ) {
					$key  = sanitize_key( (string) $r->get_param( 'key' ) );
					$defs = gend_society_db_popup_defs();
					if ( ! isset( $defs[ $key ] ) ) {
						return new WP_Error( 'gs_db_popup', __( 'Unknown popup.', 'gend-society' ), array( 'status' => 400 ) );
					}
					$vals = array();
					foreach ( (array) $r->get_param( 'values' ) as $k => $v ) {
						$k = sanitize_key( (string) $k );
						if ( isset( $defs[ $key ]['values'][ $k ] ) && is_scalar( $v ) ) {
							$c = gend_society_db_popup_clean( $k, $v );
							if ( '' !== $c ) {
								$vals[ $k ] = $c;
							}
						}
					}
					$all = get_option( GEND_SOCIETY_DB_POPUPS, array() );
					$all = is_array( $all ) ? $all : array();
					if ( $vals ) {
						$all[ $key ] = $vals;
					} else {
						unset( $all[ $key ] );
					}
					update_option( GEND_SOCIETY_DB_POPUPS, $all, true );
					return rest_ensure_response( array( 'values' => (object) $vals ) );
				},
			)
		);
	}
);
