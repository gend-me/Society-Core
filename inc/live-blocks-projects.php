<?php
/**
 * Projects live blocks: what each project, job and retainer feature's settings act on.
 *
 * Features with their own colour variables (vendor dashboard, project manager groups,
 * retainer page, careers) are recoloured through those variables; the others get colour
 * roles that set their buttons, cards, text and borders directly. Sections are each
 * feature's real tabs, panels and page sections.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Colour roles for designed features without colour variables: & is the block's scope, %c the colour.
 *
 * @return array
 */
function gend_society_lbp_roles() {
	$cards = '[class*="card"]:not([class*="__"]),[class*="panel"]:not([class*="__"]):not([class*="tab"])';
	return array(
		'accent'  => array( __( 'Buttons & links', 'gend-society' ), array(), array( '& :is(button,.button,.btn,[class*="btn"],[class*="__cta"],input[type=submit]){background:%c!important;border-color:%c!important}', '& a:not([class*="btn"]):not([class*="__cta"]):not(.button){color:%c}' ) ),
		'text'    => array( __( 'Text', 'gend-society' ), array(), array( '&{color:%c}', '& :is(h1,h2,h3,h4,h5,label){color:%c!important}' ) ),
		'muted'   => array( __( 'Muted text', 'gend-society' ), array(), array( '& :is(p,small,[class*="desc"],[class*="meta"],[class*="hint"]){color:%c!important}' ) ),
		'surface' => array( __( 'Cards', 'gend-society' ), array(), array( '& :is(' . $cards . '){background:%c!important}' ) ),
		'border'  => array( __( 'Borders', 'gend-society' ), array(), array( '& :is(' . $cards . ',input,select,textarea){border-color:%c!important}' ) ),
	);
}

add_filter( 'gend_society_shortcode_customizer', 'gend_society_lbp_schema', 20 );
/**
 * The projects features' real colours and sections.
 *
 * @param array $schema Customiser schema.
 * @return array
 */
function gend_society_lbp_schema( $schema ) {
	$sec   = static function ( $key, $label, $selectors ) {
		return array(
			'key'       => $key,
			'label'     => $label,
			'selectors' => (array) $selectors,
		);
	};
	$views = static function ( array $views, $tab, $panel ) use ( $sec ) {
		$out = array();
		foreach ( $views as $k => $label ) {
			$out[] = $sec( 'tab-' . $k, $label, array( $tab . '[data-view="' . $k . '"]', $panel . '[data-view="' . $k . '"]' ) );
		}
		return $out;
	};
	$roles = gend_society_lbp_roles();

	$schema['psoo_vendor_dashboard'] = array(
		'colors'   => array(
			'accent'  => array( __( 'Gold accent', 'gend-society' ), array( '--gold', '--gold-hi', '--gold-lo' ) ),
			'text'    => array( __( 'Text', 'gend-society' ), array( '--paper' ) ),
			'muted'   => array( __( 'Muted text', 'gend-society' ), array( '--mute' ) ),
			'surface' => array( __( 'Background', 'gend-society' ), array( '--ink', '--ink-2', '--ink-3' ) ),
			'border'  => array( __( 'Lines', 'gend-society' ), array( '--line' ) ),
		),
		'sections' => array_merge(
			array(
				$sec( 'hero', __( 'Heading banner', 'gend-society' ), '.psoo-wd-hero' ),
				$sec( 'tabs', __( 'Tab bar', 'gend-society' ), '.psoo-pm-tabs' ),
			),
			$views(
				array(
					'projects'            => __( 'Active Projects tab', 'gend-society' ),
					'open-contracts'      => __( 'Open Contracts tab', 'gend-society' ),
					'applied-contracts'   => __( 'Applied Contracts tab', 'gend-society' ),
					'completed-contracts' => __( 'Completed Contracts tab', 'gend-society' ),
				),
				'.psoo-pm-tab',
				'.psoo-pm-panel'
			)
		),
	);

	$schema['psoo_project_manager_groups'] = array(
		'colors'   => array(
			'accent'    => array( __( 'Accent', 'gend-society' ), array( '--brand-magenta', '--mg' ) ),
			'highlight' => array( __( 'Highlight', 'gend-society' ), array( '--brand-blue', '--bl' ) ),
			'success'   => array( __( 'Success', 'gend-society' ), array( '--brand-green', '--gr' ) ),
			'surface'   => array( __( 'Background', 'gend-society' ), array( '--obsidian', '--ink' ) ),
			'glass'     => array( __( 'Glass cards', 'gend-society' ), array( '--glass-bg', '--glass' ) ),
			'border'    => array( __( 'Borders', 'gend-society' ), array( '--glass-border', '--line' ) ),
		),
		'sections' => array_merge(
			array( $sec( 'tabs', __( 'Tab bar', 'gend-society' ), '.psoo-glass-tabs' ) ),
			$views(
				array(
					'apps'       => __( 'Accounts tab', 'gend-society' ),
					'rfp'        => __( 'Requests for Proposal tab', 'gend-society' ),
					'tasks'      => __( 'Active Contracts tab', 'gend-society' ),
					'unassigned' => __( 'Unassigned tab', 'gend-society' ),
				),
				'.psoo-pm-tab',
				'.psoo-pm-panel'
			),
			array(
				$sec( 'withdraw', __( 'Accounts › Withdraw box', 'gend-society' ), '.aas-dw__stats' ),
				$sec( 'intro', __( 'Accounts › Getting started steps', 'gend-society' ), '.consultant-intro-section' ),
			)
		),
	);

	$retainer = array();
	foreach ( array(
		'top'        => __( 'Hero', 'gend-society' ),
		'how'        => __( 'How it works', 'gend-society' ),
		'plans'      => __( 'Plans', 'gend-society' ),
		'fit'        => __( 'Who it is for', 'gend-society' ),
		'points'     => __( 'Credits', 'gend-society' ),
		'consultant' => __( 'Project consultant', 'gend-society' ),
		'plan'       => __( 'Build plan', 'gend-society' ),
		'dash'       => __( 'Contracts dashboard', 'gend-society' ),
		'faq'        => __( 'Questions', 'gend-society' ),
	) as $k => $label ) {
		$retainer[] = $sec( 'sec-' . $k, $label, '#grt-' . $k );
	}
	$retainer[]                     = $sec( 'nav', __( 'Section menu', 'gend-society' ), '#grt-nav' );
	$retainer[]                     = $sec( 'stats', __( 'Stats row', 'gend-society' ), '.grt-stats' );
	$schema['gend_retainer_page'] = array(
		'colors'   => array(
			'accent'    => array( __( 'Accent', 'gend-society' ), array( '--grt-m' ) ),
			'highlight' => array( __( 'Highlight', 'gend-society' ), array( '--grt-b' ) ),
			'success'   => array( __( 'Success', 'gend-society' ), array( '--grt-g' ) ),
			'gold'      => array( __( 'Gold', 'gend-society' ), array( '--grt-gold' ) ),
			'text'      => array( __( 'Text', 'gend-society' ), array( '--grt-ink' ) ),
			'muted'     => array( __( 'Muted text', 'gend-society' ), array( '--grt-mut' ) ),
			'surface'   => array( __( 'Background', 'gend-society' ), array( '--grt-bg', '--grt-deep' ) ),
			'cards'     => array( __( 'Cards', 'gend-society' ), array( '--grt-card' ) ),
			'border'    => array( __( 'Lines', 'gend-society' ), array( '--grt-line' ) ),
		),
		'sections' => $retainer,
	);

	$schema['em_careers'] = array(
		'colors'   => array(
			'accent'    => array( __( 'Accent', 'gend-society' ), array( '--a' ) ),
			'highlight' => array( __( 'Second accent', 'gend-society' ), array( '--b' ) ),
			'text'      => $roles['text'],
			'surface'   => $roles['surface'],
		),
		'sections' => array(
			$sec( 'hero', __( 'Heading banner', 'gend-society' ), '.emc-hero' ),
			$sec( 'roles', __( 'Open roles', 'gend-society' ), '.emc-sec:nth-of-type(1)' ),
			$sec( 'partners', __( 'Partner programmes', 'gend-society' ), '.emc-sec:nth-of-type(2)' ),
		),
	);

	$plain = array(
		'psoo_proposal_showcase'        => array(
			$sec( 'media', __( 'Card images', 'gend-society' ), '.pmt-card__media' ),
			$sec( 'badge', __( 'Card badges', 'gend-society' ), '.pmt-card__badge' ),
			$sec( 'earn', __( 'Earnings line', 'gend-society' ), '.pmt-card__earn' ),
			$sec( 'meta', __( 'Card details', 'gend-society' ), '.pmt-card__meta' ),
		),
		'psoo_member_task_checkout'     => array(
			$sec( 'art', __( 'Step artwork', 'gend-society' ), array( '.psoo-ppb-s1-hero-image', '.psoo-ppb-s2-hero-image' ) ),
			$sec( 'stats', __( 'Plan sidebar stats', 'gend-society' ), '.psoo-ppb-s1-sb-stats' ),
		),
		'psoo_group_directory'          => array(
			$sec( 'tab-web-builder', __( 'Web Builder Groups tab', 'gend-society' ), '[data-panel="web-builder"]' ),
			$sec( 'tab-workspaces', __( 'Workspaces tab', 'gend-society' ), '[data-panel="workspaces"]' ),
			$sec( 'tab-tasks', __( 'Tasks tab', 'gend-society' ), '[data-panel="tasks"]' ),
			$sec( 'tab-activity', __( 'Activity tab', 'gend-society' ), '[data-panel="activity"]' ),
			$sec( 'filters', __( 'Filters', 'gend-society' ), '.psoo-gd-filter-group' ),
		),
		'gend_retainer_plans'           => array(
			$sec( 'label', __( 'Plan names', 'gend-society' ), '.tier-label' ),
			$sec( 'features', __( 'Feature lists', 'gend-society' ), '.tier-features' ),
		),
		'gend_bookings'                 => array(),
		'gend_my_tickets'               => array(),
		'psoo_pm_group_projects'        => array(),
		'psoo_dashboard'                => isset( $schema['psoo_dashboard']['sections'] ) ? $schema['psoo_dashboard']['sections'] : array(),
		'task_balance_checkout'         => array(),
		'em_application_status'         => array(),
		'gend_task_credit_rate'         => array(),
	);
	foreach ( $plain as $tag => $sections ) {
		$schema[ $tag ] = array(
			'colors'   => 'gend_task_credit_rate' === $tag ? array( 'highlight' => array( __( 'Number colour', 'gend-society' ), array(), array( '&{color:%c!important}' ) ) ) : $roles,
			'sections' => $sections,
		);
	}

	// The consultant calculator is Sales Team markup: its colour variables.
	if ( isset( $schema['referral_earnings_calculator']['colors'] ) ) {
		$schema['project_consultant_calculator'] = array(
			'colors'   => $schema['referral_earnings_calculator']['colors'],
			'sections' => array(
				$sec( 'intro', __( 'Introduction', 'gend-society' ), '.aas-referral-calculator__intro' ),
				$sec( 'results', __( 'Results', 'gend-society' ), '.aas-referral-calculator__results' ),
			),
		);
	}
	return $schema;
}
