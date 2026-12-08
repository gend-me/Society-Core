<?php
/**
 * Wallets & Rewards live blocks: what each wallet feature's settings act on, and the
 * points engine kept under GenD names.
 *
 * - Colours: the two wallet dashboards are restyled through the variables they really
 *   read (brand presets; the points wallet's vault palette). The plain points features
 *   (balances, ranks, history, leaderboard, badges...) get colour roles that set their
 *   buttons, numbers, text, cards and borders directly (shortcode customiser 'rules').
 * - Sections: each feature's real parts (dashboard tabs and panels, asset groups, table
 *   columns, pagination, avatars, search bars...) so "Sections shown" hides them.
 * - Names: ranks and badges live at /ranks/ and /badges/ (old addresses redirect), and
 *   the points engine's wp-admin menu is called Points Engine.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Colour roles for features that print plain markup: each role sets its parts directly.
 * In a rule, & is the block's scope and %c the colour.
 *
 * @return array
 */
function gend_society_lbw_plain_roles() {
	$num = '.mycred-my-balance-wrapper,.mycred-my-balance-converted-wrapper,.youzify-leaderboard-points,.mycred-my-rank,.badge-title';
	$box = 'table,.aas-card,input,select,textarea,.form-control,.youzify-leaderboard-item,.the-badge,.mycred-badges-list-item,.mycred-rank-list>*';
	return array(
		'accent'    => array( __( 'Buttons & links', 'gend-society' ), array( '--gl-accent' ), array( '& :is(button,.button,.btn,input[type=submit],.aas-transfer-btn){background:%c!important;border-color:%c!important}', '& a:not(.button):not(.btn){color:%c}' ) ),
		'highlight' => array( __( 'Numbers & highlights', 'gend-society' ), array( '--gl-highlight' ), array( '& :is(' . $num . '){color:%c!important}' ) ),
		'text'      => array( __( 'Text', 'gend-society' ), array( '--gl-ink' ), array( '&{color:%c}', '& :is(h1,h2,h3,h4,p,li,td,label){color:%c}' ) ),
		'muted'     => array( __( 'Muted text', 'gend-society' ), array( '--gl-muted' ), array( '& :is(th,small,time,.aas-muted,.badge-requirements,.mycred-badge-requirement-list,.users-with-badge,.youzify-leaderboard-position){color:%c!important}' ) ),
		'surface'   => array( __( 'Cards & fields', 'gend-society' ), array( '--gl-surface' ), array( '& :is(' . $box . '){background:%c!important}' ) ),
		'border'    => array( __( 'Borders', 'gend-society' ), array( '--gl-border' ), array( '& :is(' . $box . ',td,th){border-color:%c!important}' ) ),
	);
}

add_filter( 'gend_society_shortcode_customizer', 'gend_society_lbw_schema', 20 );
/**
 * The wallet features' real colours and sections.
 *
 * @param array $schema Customiser schema.
 * @return array
 */
function gend_society_lbw_schema( $schema ) {
	$sec   = static function ( $key, $label, $selectors ) {
		return array(
			'key'       => $key,
			'label'     => $label,
			'selectors' => (array) $selectors,
		);
	};
	$roles = gend_society_lbw_plain_roles();

	// The full wallet: brand presets drive it.
	$wallet_sections = array(
		$sec( 'acct-tabs', __( 'Assets / Downloads / Invoices menu', 'gend-society' ), '.gw-acct__tabs' ),
		$sec( 'acct-downloads', __( 'Downloads', 'gend-society' ), array( '[data-acct="downloads"]', '.gw-acct__panel[data-panel="downloads"]' ) ),
		$sec( 'acct-invoices', __( 'Invoices', 'gend-society' ), array( '[data-acct="invoices"]', '.gw-acct__panel[data-panel="invoices"]' ) ),
		$sec( 'hero', __( 'Wallet heading card', 'gend-society' ), '.gw-hero.wallet-dashboard-section' ),
	);
	foreach ( array(
		'overview' => __( 'Overview tab', 'gend-society' ),
		'transfer' => __( 'Transfer tab', 'gend-society' ),
		'spend'    => __( 'Spend tab', 'gend-society' ),
		'withdraw' => __( 'Withdraw tab', 'gend-society' ),
		'history'  => __( 'History tab', 'gend-society' ),
	) as $k => $label ) {
		$wallet_sections[] = $sec( 'tab-' . $k, $label, array( '#gwt-' . $k, '#gwp-' . $k ) );
	}
	foreach ( array(
		'chain' => __( 'Overview › gend.me Blockchain assets', 'gend-society' ),
		'pst'   => __( 'Overview › Ownership tokens', 'gend-society' ),
		'pools' => __( 'Overview › Pooled funds', 'gend-society' ),
	) as $k => $label ) {
		$wallet_sections[] = $sec( 'group-' . $k, $label, array( '[data-gw-tab="' . $k . '"]', '[data-gw-group="' . $k . '"]' ) );
	}
	$schema['gend_wallet'] = array(
		'colors'   => array(
			'accent'    => array( __( 'Accent', 'gend-society' ), array( '--wp--preset--color--brand-primary' ) ),
			'highlight' => array( __( 'Highlight', 'gend-society' ), array( '--wp--preset--color--brand-secondary', '--wp--preset--color--brand-highlight' ) ),
			'success'   => array( __( 'Gains', 'gend-society' ), array( '--wp--preset--color--brand-success' ) ),
			'gold'      => array( __( 'Gold accents', 'gend-society' ), array( '--wp--preset--color--brand-gold' ) ),
			'text'      => array( __( 'Text', 'gend-society' ), array( '--wp--preset--color--contrast', '--ga-ink' ) ),
			'surface'   => array( __( 'Background', 'gend-society' ), array( '--wp--preset--color--base' ) ),
		),
		'sections' => $wallet_sections,
	);

	// The points wallet: its vault palette.
	$pw_sections = array(
		$sec( 'hero', __( 'Wallet heading card', 'gend-society' ), '.wallet-dashboard-section' ),
	);
	foreach ( array(
		'balances' => __( 'Balances tab', 'gend-society' ),
		'transfer' => __( 'Transfer tab', 'gend-society' ),
		'exchange' => __( 'Exchange tab', 'gend-society' ),
		'withdraw' => __( 'Withdraw tab', 'gend-society' ),
		'spend'    => __( 'Spend tab', 'gend-society' ),
	) as $k => $label ) {
		$pw_sections[] = $sec( 'tab-' . $k, $label, array( '.psoo-pm-tab[data-view="' . $k . '"]', '.psoo-pm-panel[data-view="' . $k . '"]' ) );
	}
	$pw_sections[]                   = $sec( 'filters', __( 'History filters', 'gend-society' ), '.aas-filter-row' );
	$schema['psoo_wallet_dashboard'] = array(
		'colors'   => array(
			'accent'  => array( __( 'Accent', 'gend-society' ), array( '--vault-blue' ) ),
			'text'    => array( __( 'Text', 'gend-society' ), array( '--asset-silver' ) ),
			'surface' => array( __( 'Background', 'gend-society' ), array( '--obsidian' ) ),
			'glass'   => array( __( 'Glass cards', 'gend-society' ), array( '--glass-bg' ) ),
			'border'  => array( __( 'Borders', 'gend-society' ), array( '--glass-border' ) ),
		),
		'sections' => $pw_sections,
	);

	// Plain features: the colour roles above, and their real parts.
	$parts = array(
		'mycred_my_balance'            => array(),
		'mycred_my_balance_converted'  => array(),
		'mycred_total_balance'         => array(),
		'mycred_leaderboard_position'  => array(),
		'mycred_history'               => array(
			$sec( 'export', __( 'Export button', 'gend-society' ), '.mycred-history-wrapper > form' ),
			$sec( 'pages-top', __( 'Page numbers (top)', 'gend-society' ), '.pagination-top' ),
			$sec( 'pages-bottom', __( 'Page numbers (bottom)', 'gend-society' ), '.pagination-bottom' ),
			$sec( 'col-user', __( 'Member column', 'gend-society' ), '.column-username' ),
			$sec( 'col-date', __( 'Date column', 'gend-society' ), '.column-time' ),
			$sec( 'col-amount', __( 'Amount column', 'gend-society' ), '.column-creds' ),
			$sec( 'col-entry', __( 'Entry column', 'gend-society' ), '.column-entry' ),
		),
		'mycred_transfer'              => array(
			$sec( 'type', __( 'Point type choice', 'gend-society' ), '.select-point-type-wrapper' ),
			$sec( 'message', __( 'Message field', 'gend-society' ), '.message-wrapper' ),
		),
		'mycred_send'                  => array(),
		'mycred_give'                  => array(),
		'mycred_load_coupon'           => array(),
		'point_exchange_list'          => array(),
		'mycred_leaderboard'           => array(
			$sec( 'position', __( 'Position numbers', 'gend-society' ), '.youzify-leaderboard-position' ),
			$sec( 'avatar', __( 'Photos', 'gend-society' ), '.youzify-leaderboard-avatar' ),
			$sec( 'points', __( 'Point totals', 'gend-society' ), '.youzify-leaderboard-points' ),
		),
		'mycred_my_rank'               => array(),
		'mycred_my_ranks'              => array(),
		'mycred_list_ranks'            => array(
			$sec( 'range', __( 'Point ranges', 'gend-society' ), array( '.mycred-rank-list .min', '.mycred-rank-list .max' ) ),
		),
		'mycred_rank_plus'             => array(),
		'mycred_my_badges'             => array(),
		'mycred_badges'                => array(
			$sec( 'images', __( 'Badge images', 'gend-society' ), array( '.badge-images', '.mycred-badge-image' ) ),
			$sec( 'requirements', __( 'Requirements', 'gend-society' ), array( '.badge-requirements', '.mycred-badge-requirement-list' ) ),
			$sec( 'earners', __( 'Members who earned it', 'gend-society' ), '.users-with-badge' ),
		),
		'mycred_badges_list'           => array(
			$sec( 'search', __( 'Achieved / not achieved filter', 'gend-society' ), '.mycred-search-bar' ),
			$sec( 'tabs', __( 'Group tabs', 'gend-society' ), '.mycred-badges-list-nav' ),
			$sec( 'counts', __( 'Badge counts', 'gend-society' ), '.mycred-badge-count' ),
		),
		'mycred_chart_circulation'     => array(),
		'mycred_chart_gain_loss'       => array(),
		'mycred_chart_top_balances'    => array(),
		'mycred_chart_balance_history' => array(),
		'mycred_referral_stats'        => array(),
	);
	// A bare number (balances, leaderboard position): its colour. The card behind it is the block's Style background and border.
	$number = array(
		'highlight' => array( __( 'Number colour', 'gend-society' ), array( '--gl-highlight' ), array( '&{color:%c!important}' ) ),
	);
	foreach ( $parts as $tag => $sections ) {
		$schema[ $tag ] = array(
			'colors'   => in_array( $tag, array( 'mycred_my_balance', 'mycred_my_balance_converted', 'mycred_total_balance', 'mycred_leaderboard_position' ), true ) ? $number : $roles,
			'sections' => $sections,
		);
	}

	// GenD tables (Sales Team markup): their own colour variables, plus their parts.
	$aas = isset( $schema['affiliate_link']['colors'] ) ? $schema['affiliate_link']['colors'] : array();
	foreach ( array(
		'transferable_points_list' => array( $sec( 'heading', __( 'Heading', 'gend-society' ), '.aas-transfer-list > h3' ) ),
		'withdrawable_point_types' => array(
			$sec( 'heading', __( 'Heading', 'gend-society' ), '.aas-withdrawable-types > h3' ),
			$sec( 'note', __( 'How withdrawals work', 'gend-society' ), '.aas-withdrawable-types > .aas-muted' ),
		),
		'view_member_point_types'  => array(
			$sec( 'heading', __( 'Heading', 'gend-society' ), '.aas-card > h3' ),
			$sec( 'filters', __( 'Filters', 'gend-society' ), array( '.aas-filter-row', '.aas-filter-group' ) ),
		),
	) as $tag => $sections ) {
		$schema[ $tag ] = array(
			'colors'   => $aas ? $aas : $roles,
			'sections' => $sections,
		);
	}
	return $schema;
}

// Ranks and badges at GenD addresses; the old ones redirect.
const GEND_SOCIETY_LBW_SLUGS = array(
	'mycred_rank_plus' => 'rank-levels',
	'mycred_rank'      => 'ranks',
	'mycred_badge'     => 'badges',
);

add_filter(
	'register_post_type_args',
	static function ( $args, $type ) {
		if ( isset( GEND_SOCIETY_LBW_SLUGS[ $type ] ) && ( ! isset( $args['rewrite'] ) || false !== $args['rewrite'] ) ) {
			$args['rewrite']         = is_array( $args['rewrite'] ?? null ) ? $args['rewrite'] : array();
			$args['rewrite']['slug'] = GEND_SOCIETY_LBW_SLUGS[ $type ];
		}
		return $args;
	},
	20,
	2
);

add_action(
	'template_redirect',
	static function () {
		if ( ! is_404() || empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		$uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only matched and rebuilt below.
		foreach ( GEND_SOCIETY_LBW_SLUGS as $old => $new ) {
			if ( preg_match( '#/' . preg_quote( $old, '#' ) . '/#', $uri ) ) {
				wp_safe_redirect( home_url( preg_replace( '#/' . preg_quote( $old, '#' ) . '/#', '/' . $new . '/', wp_parse_url( $uri, PHP_URL_PATH ), 1 ) ), 301 );
				exit;
			}
		}
	},
	1
);

// Rewrite rules follow the new addresses once per site.
add_action(
	'init',
	static function () {
		if ( '2026-11-30' !== get_option( 'gend_society_lbw_rewrites' ) ) {
			update_option( 'gend_society_lbw_rewrites', '2026-11-30', true );
			flush_rewrite_rules( false );
		}
	},
	99
);

// The points engine's wp-admin menu under a GenD name.
add_action(
	'admin_menu',
	static function () {
		global $menu;
		foreach ( (array) $menu as $i => $item ) {
			if ( isset( $item[2] ) && 'mycred-main' === $item[2] ) {
				$menu[ $i ][0] = __( 'Points Engine', 'gend-society' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- relabelling one menu entry.
				$menu[ $i ][3] = __( 'Points Engine', 'gend-society' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}
		}
	},
	9999
);
