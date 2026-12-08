<?php
/**
 * The execution contracts workflow as blocks (owner 2026-12-01: "It should be able to build and customize the
 * contracts dashboards approvals and payments whole workflow").
 *
 * Contracts block ([gend_contracts view=""]), one block per stage of the projects plugin's execution contracts
 * (psoo-execution-contracts-ui.php), drawn for the member viewing it:
 *  - open       Open contracts: funded work nobody holds yet; apply.
 *  - applied    The member's applications (withdraw).
 *  - active     Active projects: consultants run their orders (applications, assignments, reviews); specialists
 *               see their work and submit it.
 *  - approvals  What waits on this member: work to submit (specialist), deliveries to check (Project Consultant),
 *               and "Approve & release payment" (customer). Approving releases the payout.
 *  - completed  Completed and paid work.
 * Colour roles (the contracts' own tokens), hideable parts, renamable wording and Buttons & motion. The buttons keep
 * working: the projects plugin's footer script handles them everywhere.
 *
 * The vendor dashboard's contract tabs and the project manager's Active Contracts tab start from these blocks when
 * their tab page is designed: their content changes with each member's contracts, so they are not cut into fixed
 * parts.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The stages: view => [ label, description ]. */
function gend_society_xcb_views() {
	return array(
		'open'      => array( __( 'Open contracts', 'gend-society' ), __( 'Funded work nobody holds yet, to apply for.', 'gend-society' ) ),
		'applied'   => array( __( 'My applications', 'gend-society' ), __( 'The member’s applications waiting for a Project Consultant.', 'gend-society' ) ),
		'active'    => array( __( 'Active projects', 'gend-society' ), __( 'Work in progress: consultants manage applications and reviews, specialists submit their work.', 'gend-society' ) ),
		'approvals' => array( __( 'Approvals', 'gend-society' ), __( 'What waits on the member: submit work, check deliveries, approve and release payment.', 'gend-society' ) ),
		'completed' => array( __( 'Completed & paid', 'gend-society' ), __( 'Finished contracts and their payouts.', 'gend-society' ) ),
	);
}

/**
 * Tasks waiting on this member, with the action they take.
 *
 * @param int $uid Member.
 * @return array task id => project id.
 */
function gend_society_xcb_approval_tasks( $uid ) {
	if ( ! function_exists( 'psoo_xc_tasks_by_status' ) || ! function_exists( 'psoo_xf_task' ) ) {
		return array();
	}
	$out = array();
	// Specialist: work to submit.
	foreach ( psoo_xc_tasks_by_status( array( 'awarded', 'revision' ), (int) $uid, array(), 100 ) as $tid => $pid ) {
		$out[ $tid ] = $pid;
	}
	// Project Consultant: deliveries to check. Customer: deliveries to approve.
	$mgr = array();
	foreach ( psoo_xc_tasks_by_status( array( 'submitted', 'awaiting_customer' ), 0, array(), 300 ) as $tid => $pid ) {
		if ( ! isset( $mgr[ $pid ] ) ) {
			$mgr[ $pid ] = function_exists( 'psoo_xf_is_manager' ) && psoo_xf_is_manager( (int) $pid, (int) $uid );
		}
		$c      = function_exists( 'psoo_xf_contract' ) ? psoo_xf_contract( $tid ) : array();
		$status = (string) ( $c['_contract_status'] ?? '' );
		if ( 'submitted' === $status && $mgr[ $pid ] ) {
			$out[ $tid ] = $pid;
		} elseif ( 'awaiting_customer' === $status && ! $mgr[ $pid ] && function_exists( 'psoo_xf_is_customer' ) ) {
			$task = psoo_xf_task( $tid );
			if ( $task && psoo_xf_is_customer( $task, (int) $uid ) ) {
				$out[ $tid ] = $pid;
			}
		}
	}
	krsort( $out );
	return $out;
}

/** The Approvals stage. */
function gend_society_xcb_approvals( $uid ) {
	$rows = '';
	foreach ( array_slice( gend_society_xcb_approval_tasks( $uid ), 0, 60, true ) as $tid => $pid ) {
		$task = psoo_xf_task( $tid );
		if ( ! $task || ! function_exists( 'psoo_xc_my_task_panel' ) ) {
			continue;
		}
		$panel = psoo_xc_my_task_panel( $tid, $uid );
		if ( '' === $panel ) {
			continue;
		}
		$rows .= '<article class="psoo-xo gs-xc-appr"><h3 class="gs-xc-appr__title">' . esc_html( $task->title ) . '</h3>' . $panel . '</article>';
	}
	$head = function_exists( 'psoo_xc_panel_head' ) ? psoo_xc_panel_head( __( 'Waiting on you', 'gend-society' ), __( 'Work to submit, deliveries to check and approvals that release payment.', 'gend-society' ) ) : '';
	return $head . ( '' !== $rows ? $rows : '<p class="psoo-xo-empty">' . esc_html__( 'Nothing is waiting on you right now.', 'gend-society' ) . '</p>' );
}

/**
 * [gend_contracts view=""].
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_xcb_block( $atts = array() ) {
	$a       = shortcode_atts( array( 'view' => 'active' ), $atts, 'gend_contracts' );
	$views   = gend_society_xcb_views();
	$view    = isset( $views[ $a['view'] ] ) ? $a['view'] : 'active';
	$editing = function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing();
	if ( ! function_exists( 'psoo_xc_open_panel' ) ) {
		return $editing ? '<div class="gdc-ps-placeholder"><strong>' . esc_html__( 'Contracts', 'gend-society' ) . '</strong><span>' . esc_html__( 'Contracts need the Projects plugin.', 'gend-society' ) . '</span></div>' : '';
	}
	$uid = get_current_user_id();
	if ( ! $uid && 'open' !== $view ) {
		return $editing ? '' : '<p class="gs-xc-login"><a href="' . esc_url( wp_login_url( home_url( add_query_arg( array() ) ) ) ) . '">' . esc_html__( 'Log in to see your contracts.', 'gend-society' ) . '</a></p>';
	}
	switch ( $view ) {
		case 'open':
			list( , $html ) = psoo_xc_open_panel( $uid );
			break;
		case 'applied':
			list( , $html ) = psoo_xc_applied_panel( $uid );
			break;
		case 'completed':
			list( , $html ) = psoo_xc_completed_panel( $uid );
			break;
		case 'approvals':
			$html = gend_society_xcb_approvals( $uid );
			break;
		default:
			list( , $html ) = psoo_xc_active_panel( $uid );
	}
	$assets = function_exists( 'psoo_xc_assets' ) ? psoo_xc_assets() : '';
	static $css = false;
	$own = '';
	if ( ! $css ) {
		$css = true;
		// Inside a contracts dashboard already: no second frame. The Approvals cards reuse the My Tasks panel.
		$own = '<style id="gs-xc-css">.psoo-xo-wrap .gs-xc{padding:0;border:0;background:none}.gs-xc-appr{gap:10px}.gs-xc-appr__title{margin:0;color:var(--paper);font-family:var(--serif);font-size:1.15rem;font-weight:400}.gs-xc .psoo-mt-xf__bar{display:flex;flex-wrap:wrap;align-items:center;gap:10px}.gs-xc .psoo-mt-xf__who{color:var(--gold);font-size:11px;font-weight:700;letter-spacing:.16em;text-transform:uppercase}.gs-xc .psoo-mt-xf__value{color:var(--gold-hi);font-weight:700}.gs-xc-login a{color:inherit}</style>';
	}
	return $assets . $own . '<div class="psoo-wd-dashboard psoo-xo-wrap gs-xc gs-xc--' . esc_attr( $view ) . '" data-gs-xc="' . esc_attr( $view ) . '">' . $html . '</div>';
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_contracts', 'gend_society_xcb_block' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['contracts'] = array( 'tag' => 'gend_contracts', 'category' => 'gend-projects' );
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_contracts'] = array(
			'label'       => __( 'Contracts', 'gend-society' ),
			'description' => __( 'One stage of the contracts workflow: open contracts, applications, active projects, approvals (approve & release payment) or completed and paid.', 'gend-society' ),
			'shows'       => array(),
			'audience'    => '',
		);
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return 'gend_contracts' === $tag ? array( array( 'name' => 'view', 'default' => 'active' ) ) : $atts;
	},
	10,
	2
);
add_filter(
	'gend_society_lb_att_options',
	static function ( $opts ) {
		foreach ( gend_society_xcb_views() as $k => $v ) {
			$opts['gend_contracts']['view'][] = array( $k, $v[0] );
		}
		return $opts;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$c   = static function ( $label, $vars, $rule = '' ) {
			return array( $label, (array) $vars, '' !== $rule ? array( $rule ) : array() );
		};
		$sec = static function ( $key, $label, $sel ) {
			return array( 'key' => $key, 'label' => $label, 'selectors' => (array) $sel );
		};
		$schema['gend_contracts'] = array(
			'textNodes' => true,
			'colors'    => array(
				'accent'  => $c( __( 'Accent (gold)', 'gend-society' ), array( '--gold', '--gold-hi', '--gold-lo' ) ),
				'bg'      => $c( __( 'Background', 'gend-society' ), array( '--ink' ), '& .gs-xc{background:%c!important}' ),
				'card'    => $c( __( 'Cards', 'gend-society' ), array( '--ink-2', '--ink-3' ), '& .psoo-xo{background:%c!important}' ),
				'text'    => $c( __( 'Text', 'gend-society' ), array( '--paper' ) ),
				'muted'   => $c( __( 'Muted text', 'gend-society' ), array( '--mute' ) ),
				'heading' => $c( __( 'Headings', 'gend-society' ), array(), '& :is(.psoo-xo-head h2,.psoo-xo__title,.gs-xc-appr__title){color:%c!important}' ),
				'button'  => $c( __( 'Main buttons', 'gend-society' ), array(), '& .psoo-xo-btn.is-gold{background:%c!important;border-color:%c!important}' ),
				'btntxt'  => $c( __( 'Main button text', 'gend-society' ), array(), '& .psoo-xo-btn.is-gold{color:%c!important}' ),
				'chip'    => $c( __( 'Other buttons', 'gend-society' ), array(), '& :is(.psoo-xo-chip,.psoo-xo-btn:not(.is-gold)){color:%c!important;border-color:%c!important}' ),
				'status'  => $c( __( 'Status pills', 'gend-society' ), array(), '& .psoo-xo__pill{background:%c!important}' ),
				'value'   => $c( __( 'Values and payouts', 'gend-society' ), array(), '& :is(.psoo-xo__value,.psoo-mt-xf__value){color:%c!important}' ),
				'border'  => $c( __( 'Borders', 'gend-society' ), array( '--line' ) ),
			),
			'sections'  => array(
				$sec( 'head', __( 'Stage heading', 'gend-society' ), '.psoo-xo-head' ),
				$sec( 'logos', __( 'Web app logos', 'gend-society' ), '.psoo-xo__logo' ),
				$sec( 'people', __( 'People', 'gend-society' ), array( '.psoo-xo__people', '.psoo-xo-person' ) ),
				$sec( 'access', __( 'Web app access', 'gend-society' ), '.psoo-xo__access' ),
				$sec( 'notes', __( 'Notes', 'gend-society' ), '.psoo-xo__note' ),
				$sec( 'view', __( '“View contract” buttons', 'gend-society' ), '[data-xo-view]' ),
			),
		);
		return $schema;
	},
	50
);

/* ── Contract tabs start from these blocks ─────────────────────────────── */

/** Dashboard tab => stage. */
function gend_society_xcb_tab_views() {
	return array(
		'psoo_vendor_dashboard|projects'            => 'active',
		'psoo_vendor_dashboard|open-contracts'      => 'open',
		'psoo_vendor_dashboard|applied-contracts'   => 'applied',
		'psoo_vendor_dashboard|completed-contracts' => 'completed',
		'psoo_project_manager_groups|tasks'         => 'active',
	);
}

add_filter(
	'gend_society_dtp_split_pre',
	static function ( $pre, $tag, $tab ) {
		$map = gend_society_xcb_tab_views();
		if ( null !== $pre || ! isset( $map[ $tag . '|' . $tab ] ) ) {
			return $pre;
		}
		$view  = $map[ $tag . '|' . $tab ];
		$views = gend_society_xcb_views();
		$one   = static function ( $v ) use ( $views ) {
			$attrs = wp_json_encode( array( 'atts' => array( 'view' => $v ) ) );
			return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( sprintf( /* translators: %s: stage */ __( 'Contracts: %s', 'gend-society' ), $views[ $v ][0] ) ) . '"><div data-gs-live-block="gend-society/live-contracts" data-gs-attrs=\'' . str_replace( "'", '&#39;', $attrs ) . '\'></div></div>';
		};
		// Active work: what waits on the member comes first.
		$html = 'active' === $view ? $one( 'approvals' ) . $one( 'active' ) : $one( $view );
		return "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->";
	},
	10,
	3
);

// Those tabs are not recorded as fixed named parts (their parts were the editor's own empty state).
add_filter(
	'pre_update_option_gend_society_dash_sections',
	static function ( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		$map = gend_society_xcb_tab_views();
		foreach ( $value as $slug => $row ) {
			if ( is_array( $row ) && isset( $row[0], $row[1] ) && isset( $map[ $row[0] . '|' . $row[1] ] ) ) {
				unset( $value[ $slug ] );
			}
		}
		return $value;
	}
);
