<?php
/**
 * Shortcode customiser: lets a site restyle and reword plugin components that
 * are shortcodes (the Sales Team dashboard, links, earnings, commissions...)
 * without touching their plugin.
 *
 * Per shortcode the Design Studio saves colours (the component's CSS
 * variables), sections to hide, replacement text for headings, tabs and
 * buttons, and extra CSS. They are applied to the shortcode's output on every
 * page (do_shortcode_tag). Other plugins describe their components with the
 * gend_society_shortcode_customizer filter.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_SCX_OPTION = 'gend_society_shortcode_custom';

/**
 * What can be customised, per shortcode tag.
 *
 * Keys: colors (var => [ label, CSS variables ]), sections ([ key, label,
 * selectors ]).
 *
 * @return array[]
 */
function gend_society_scx_schema() {
	$aas_colors = array(
		'accent'    => array( __( 'Accent', 'gend-society' ), array( '--aas-accent', '--aas-brand-magenta' ) ),
		'highlight' => array( __( 'Highlight', 'gend-society' ), array( '--aas-vault-blue', '--aas-brand-cyan', '--aas-electric-blue' ) ),
		'text'      => array( __( 'Text', 'gend-society' ), array( '--aas-ink' ) ),
		'muted'     => array( __( 'Muted text', 'gend-society' ), array( '--aas-ink-muted' ) ),
		'surface'   => array( __( 'Card background', 'gend-society' ), array( '--aas-surface', '--aas-surface-strong' ) ),
		'border'    => array( __( 'Borders', 'gend-society' ), array( '--aas-border', '--aas-border-soft' ) ),
	);
	$tab   = function ( $key, $label ) {
		return array(
			'key'       => 'tab-' . $key,
			'label'     => $label,
			'selectors' => array( '[data-aas-tab="' . $key . '"]', '[data-aas-panel="' . $key . '"]' ),
		);
	};
	$sub   = function ( $key, $label ) {
		return array(
			'key'       => 'sub-' . $key,
			'label'     => $label,
			'selectors' => array( '[data-aas-subtab="' . $key . '"]', '[data-aas-subpanel="' . $key . '"]' ),
		);
	};
	$cls   = function ( $key, $label, $class ) {
		return array(
			'key'       => $key,
			'label'     => $label,
			'selectors' => array( '.' . $class ),
		);
	};
	$schema = array(
		'affiliate_sales_dashboard'  => array(
			'colors'   => $aas_colors,
			'sections' => array(
				$tab( 'referral-sales', __( 'Referrals tab', 'gend-society' ) ),
				$sub( 'referral-tracking', __( 'Referrals › Tracking URLs', 'gend-society' ) ),
				$sub( 'referral-commissions', __( 'Referrals › Commission Rates', 'gend-society' ) ),
				$sub( 'referral-apps', __( 'Referrals › Linked Apps', 'gend-society' ) ),
				$tab( 'sales-team', __( 'Sales Team tab', 'gend-society' ) ),
				$cls( 'team-members', __( 'Sales Team › Members', 'gend-society' ), 'aas-team-section--members' ),
				$cls( 'team-rates', __( 'Sales Team › Commission rates', 'gend-society' ), 'aas-team-section--rates' ),
				$tab( 'payments', __( 'Payment tab', 'gend-society' ) ),
				$cls( 'pay-wallet', __( 'Payment › Wallet & history', 'gend-society' ), 'aas-pay-section--wallet' ),
				$cls( 'pay-products', __( 'Payment › Products', 'gend-society' ), 'aas-pay-section--products' ),
				$cls( 'headers', __( 'Decorative section headers', 'gend-society' ), 'aas-panel-header-section' ),
			),
		),
		'withdraw_overview'          => array(
			'colors'   => $aas_colors,
			'sections' => array(
				$cls( 'wallet-title', __( 'Balances heading', 'gend-society' ), 'aas-wallet-title' ),
			),
		),
		'referred_sales_commissions' => array( 'colors' => $aas_colors ),
		'team_sales_commissions'     => array( 'colors' => $aas_colors ),
		'affiliate_link'             => array( 'colors' => $aas_colors ),
		'affiliate_earnings'         => array( 'colors' => $aas_colors ),
		'referral_team'              => array( 'colors' => $aas_colors ),
		'member_order_commissions'   => array( 'colors' => $aas_colors ),
		'member_product_commissions' => array( 'colors' => $aas_colors ),
	);

	$wc_colors = array(
		'accent'    => array( __( 'Accent', 'gend-society' ), array( '--wc-accent', '--gs-accent', '--wp--preset--color--primary' ) ),
		'text'      => array( __( 'Text', 'gend-society' ), array( '--wc-ink', '--gs-ink' ) ),
		'muted'     => array( __( 'Muted text', 'gend-society' ), array( '--wc-ink-muted', '--gs-ink-muted' ) ),
		'surface'   => array( __( 'Card background', 'gend-society' ), array( '--wc-surface', '--gs-surface' ) ),
		'border'    => array( __( 'Borders', 'gend-society' ), array( '--wc-border', '--gs-border' ) ),
	);
	$wc_sections = array(
		$cls( 'wc-nav', __( 'Account Navigation', 'gend-society' ), 'woocommerce-MyAccount-navigation' ),
	);
	foreach ( gend_society_scx_wc_menu_items() as $ep => $ep_label ) {
		$wc_sections[] = $cls( 'wc-' . $ep, wp_strip_all_tags( (string) $ep_label ), 'woocommerce-MyAccount-navigation-link--' . $ep );
	}
	$schema['woocommerce_my_account'] = array(
		'colors'   => $wc_colors,
		'sections' => $wc_sections,
	);
	foreach ( array( 'store_purchase_options', 'gend_shop_plans', 'gend_shop_spend', 'gend_variation_cards' ) as $tag ) {
		$schema[ $tag ] = array( 'colors' => $wc_colors );
	}
	foreach ( array( 'gend_cc_affiliate_portal', 'gend_cc_affiliate_portal_full', 'member_smart_contracts', 'referral_earnings_calculator', 'gs_affiliate_register', 'gdc_affnet_offer', 'gdc_affnet_offers', 'gdc_affnet_welcome' ) as $tag ) {
		$schema[ $tag ] = array( 'colors' => $aas_colors );
	}

	$psoo_colors = array(
		'accent'    => array( __( 'Accent', 'gend-society' ), array( '--psoo-accent', '--gs-accent' ) ),
		'highlight' => array( __( 'Highlight', 'gend-society' ), array( '--psoo-highlight', '--psoo-accent-2' ) ),
		'text'      => array( __( 'Text', 'gend-society' ), array( '--psoo-ink', '--psoo-text' ) ),
		'muted'     => array( __( 'Muted text', 'gend-society' ), array( '--psoo-muted', '--psoo-ink-muted' ) ),
		'surface'   => array( __( 'Card background', 'gend-society' ), array( '--psoo-surface', '--psoo-card' ) ),
		'border'    => array( __( 'Borders', 'gend-society' ), array( '--psoo-border' ) ),
	);
	$schema['psoo_dashboard'] = array(
		'colors'   => $psoo_colors,
		'sections' => array(
			$cls( 'psoo-graphs', __( 'Analytics & Graphs Section', 'gend-society' ), 'psoo-analytics-section' ),
			$cls( 'psoo-tasks', __( 'Tasks & Milestones', 'gend-society' ), 'psoo-tasks-section' ),
			$cls( 'psoo-orders', __( 'Active Orders', 'gend-society' ), 'psoo-orders-section' ),
		),
	);
	$schema['psoo_vendor_dashboard'] = array(
		'colors'   => $psoo_colors,
		'sections' => array(
			$cls( 'vendor-graphs', __( 'Revenue & Performance Graphs', 'gend-society' ), 'psoo-vendor-analytics' ),
			$cls( 'vendor-orders', __( 'Vendor Orders', 'gend-society' ), 'psoo-vendor-orders' ),
			$cls( 'vendor-payouts', __( 'Payouts & Wallet', 'gend-society' ), 'psoo-vendor-payouts' ),
		),
	);
	foreach ( array( 'psoo_pm_group_projects', 'psoo_project_manager_groups', 'psoo_proposal_showcase', 'psoo_member_task_checkout', 'psoo_group_directory', 'task_balance_checkout', 'project_consultant_calculator', 'em_careers', 'em_application_status', 'gend_bookings', 'gend_my_tickets', 'gend_retainer_page', 'gend_retainer_plans', 'gend_task_credit_rate' ) as $tag ) {
		$schema[ $tag ] = array( 'colors' => $psoo_colors );
	}

	$wallet_colors = array(
		'accent'    => array( __( 'Accent', 'gend-society' ), array( '--mycred-accent', '--gs-wallet-accent', '--gs-accent' ) ),
		'highlight' => array( __( 'Highlight', 'gend-society' ), array( '--mycred-highlight', '--gs-wallet-highlight' ) ),
		'text'      => array( __( 'Text', 'gend-society' ), array( '--mycred-ink', '--gs-wallet-ink' ) ),
		'muted'     => array( __( 'Muted text', 'gend-society' ), array( '--mycred-muted', '--gs-wallet-muted' ) ),
		'surface'   => array( __( 'Card background', 'gend-society' ), array( '--mycred-surface', '--gs-wallet-surface' ) ),
		'border'    => array( __( 'Borders', 'gend-society' ), array( '--mycred-border', '--gs-wallet-border' ) ),
	);
	$schema['gend_wallet'] = array(
		'colors'   => $wallet_colors,
		'sections' => array(
			$cls( 'wallet-cards', __( 'Point Balance Cards', 'gend-society' ), 'gs-wallet-cards' ),
			$cls( 'wallet-actions', __( 'Transfer & Exchange Actions', 'gend-society' ), 'gs-wallet-actions' ),
			$cls( 'wallet-history', __( 'Transaction History', 'gend-society' ), 'gs-wallet-history' ),
		),
	);
	$schema['psoo_wallet_dashboard'] = array(
		'colors'   => $wallet_colors,
		'sections' => array(
			$cls( 'psoo-wallet-cards', __( 'Point Cards', 'gend-society' ), 'psoo-wallet-cards' ),
			$cls( 'psoo-wallet-charts', __( 'Wallet Charts', 'gend-society' ), 'psoo-wallet-charts' ),
		),
	);
	foreach ( array( 'mycred_my_balance', 'mycred_my_balance_converted', 'mycred_total_balance', 'mycred_history', 'mycred_transfer', 'mycred_send', 'point_exchange_list', 'transferable_points_list', 'withdrawable_point_types', 'mycred_give', 'mycred_load_coupon', 'mycred_leaderboard', 'mycred_leaderboard_position', 'mycred_my_rank', 'mycred_my_ranks', 'mycred_list_ranks', 'mycred_rank_plus', 'mycred_my_badges', 'mycred_badges', 'mycred_badges_list', 'mycred_chart_circulation', 'mycred_chart_gain_loss', 'mycred_chart_top_balances', 'mycred_chart_balance_history', 'mycred_referral_stats', 'view_member_point_types' ) as $tag ) {
		$schema[ $tag ] = array( 'colors' => $wallet_colors );
	}

	/**
	 * Filters the customisable shortcodes.
	 *
	 * @param array[] $schema tag => [ colors, sections ].
	 */
	return apply_filters( 'gend_society_shortcode_customizer', $schema );
}

/**
 * One shortcode's saved settings.
 *
 * @param string $tag Shortcode tag.
 * @return array [ colors, hide, texts, css ].
 */
function gend_society_scx_get( $tag ) {
	$all = get_option( GEND_SOCIETY_SCX_OPTION, array() );
	$s   = isset( $all[ $tag ] ) && is_array( $all[ $tag ] ) ? $all[ $tag ] : array();
	return wp_parse_args(
		$s,
		array(
			'colors' => array(),
			'hide'   => array(),
			'texts'  => array(),
			'css'    => '',
		)
	);
}

/**
 * Cleans settings sent from the studio.
 *
 * @param string $tag Shortcode tag.
 * @param array  $in  Raw settings.
 * @return array
 */
function gend_society_scx_sanitize( $tag, $in ) {
	$schema = gend_society_scx_schema();
	$def    = isset( $schema[ $tag ] ) ? $schema[ $tag ] : array();
	$out    = array(
		'colors' => array(),
		'hide'   => array(),
		'texts'  => array(),
		'css'    => '',
	);
	foreach ( (array) ( $in['colors'] ?? array() ) as $k => $v ) {
		$v = sanitize_hex_color( (string) $v );
		if ( $v && isset( $def['colors'][ $k ] ) ) {
			$out['colors'][ $k ] = $v;
		}
	}
	$keys = wp_list_pluck( isset( $def['sections'] ) ? $def['sections'] : array(), 'key' );
	if ( ! empty( $in['ownHide'] ) ) {
		$out['ownHide'] = true;
	}
	foreach ( (array) ( $in['hide'] ?? array() ) as $k ) {
		if ( in_array( $k, $keys, true ) ) {
			$out['hide'][] = $k;
		}
	}
	foreach ( (array) ( $in['texts'] ?? array() ) as $from => $to ) {
		$from = trim( wp_strip_all_tags( (string) $from ) );
		$to   = trim( wp_strip_all_tags( (string) $to ) );
		if ( '' !== $from && '' !== $to && $from !== $to && count( $out['texts'] ) < 200 ) {
			$out['texts'][ mb_substr( $from, 0, 200 ) ] = mb_substr( $to, 0, 200 );
		}
	}
	// Plain CSS only: no closing style tag, no markup.
	$out['css'] = mb_substr( str_ireplace( array( '</style', '<' ), '', wp_strip_all_tags( (string) ( $in['css'] ?? '' ) ) ), 0, 20000 );
	$out['fx']  = gend_society_scx_clean_fx( $in['fx'] ?? array() );
	return $out;
}

/**
 * Buttons & motion (2026-12-01, owner: "the names on the buttons, the individual text formatting, button
 * animations and styling"): for any customisable component.
 *
 * @param mixed $in Raw.
 * @return array
 */
function gend_society_scx_clean_fx( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$out = array();
	$num = static function ( $k, $min, $max ) use ( $in, &$out ) {
		if ( isset( $in[ $k ] ) && '' !== (string) $in[ $k ] && is_numeric( $in[ $k ] ) ) {
			$out[ $k ] = max( $min, min( $max, (int) $in[ $k ] ) );
		}
	};
	$one = static function ( $k, $allowed ) use ( $in, &$out ) {
		if ( isset( $in[ $k ] ) && in_array( (string) $in[ $k ], $allowed, true ) ) {
			$out[ $k ] = (string) $in[ $k ];
		}
	};
	$num( 'btnRadius', 0, 60 );
	$num( 'btnSize', 10, 24 );
	$num( 'btnWeight', 300, 900 );
	$num( 'btnPadY', 0, 30 );
	$num( 'btnPadX', 0, 60 );
	$num( 'cardRadius', 0, 48 );
	$num( 'textSize', 10, 24 );
	$num( 'headSize', 12, 64 );
	$num( 'enterDelay', 0, 2000 );
	$one( 'btnCase', array( 'upper', 'none', 'cap' ) );
	$one( 'btnHover', array( 'none', 'lift', 'glow', 'grow', 'shine', 'pulse', 'slide' ) );
	$one( 'enter', array( 'none', 'fade', 'rise', 'zoom', 'left', 'stagger' ) );
	return $out;
}

/**
 * CSS for buttons & motion inside a scope.
 *
 * @param string $scope Scope selector.
 * @param array  $fx    Clean settings.
 * @return string
 */
function gend_society_scx_fx_css( $scope, array $fx ) {
	if ( ! $fx ) {
		return '';
	}
	$b   = $scope . ' :is(button,.button,input[type=submit],a[class*="btn"],a[class*="button"],[role=tab])';
	$css = '';
	$r   = '';
	if ( isset( $fx['btnRadius'] ) ) {
		$r .= 'border-radius:' . $fx['btnRadius'] . 'px!important;';
	}
	if ( isset( $fx['btnSize'] ) ) {
		$r .= 'font-size:' . $fx['btnSize'] . 'px!important;';
	}
	if ( isset( $fx['btnWeight'] ) ) {
		$r .= 'font-weight:' . $fx['btnWeight'] . '!important;';
	}
	if ( isset( $fx['btnPadY'] ) || isset( $fx['btnPadX'] ) ) {
		$r .= 'padding:' . ( $fx['btnPadY'] ?? 8 ) . 'px ' . ( $fx['btnPadX'] ?? 16 ) . 'px!important;';
	}
	if ( isset( $fx['btnCase'] ) ) {
		$r .= 'text-transform:' . ( 'upper' === $fx['btnCase'] ? 'uppercase' : ( 'cap' === $fx['btnCase'] ? 'capitalize' : 'none' ) ) . '!important;' . ( 'upper' === $fx['btnCase'] ? 'letter-spacing:.06em;' : 'letter-spacing:normal!important;' );
	}
	$hover = $fx['btnHover'] ?? '';
	if ( $hover && 'none' !== $hover ) {
		$r .= 'transition:transform .25s ease,box-shadow .25s ease,filter .25s ease,background-position .5s ease!important;';
	}
	if ( '' !== $r ) {
		$css .= $b . '{' . $r . '}';
	}
	$map = array(
		'lift'  => 'transform:translateY(-3px);box-shadow:0 10px 24px rgba(0,0,0,.35)',
		'glow'  => 'box-shadow:0 0 0 2px color-mix(in srgb,currentColor 35%,transparent),0 0 22px color-mix(in srgb,currentColor 45%,transparent)',
		'grow'  => 'transform:scale(1.05)',
		'slide' => 'transform:translateX(4px)',
	);
	if ( isset( $map[ $hover ] ) ) {
		$css .= $b . ':hover{' . $map[ $hover ] . '!important}';
	} elseif ( 'shine' === $hover ) {
		$css .= $b . '{background-image:linear-gradient(110deg,transparent 30%,rgba(255,255,255,.28) 50%,transparent 70%)!important;background-size:250% 100%!important;background-position:120% 0!important;background-repeat:no-repeat!important}' . $b . ':hover{background-position:-20% 0!important}';
	} elseif ( 'pulse' === $hover ) {
		$css .= '@keyframes gsScxPulse{0%{box-shadow:0 0 0 0 color-mix(in srgb,currentColor 45%,transparent)}100%{box-shadow:0 0 0 12px transparent}}' . $b . ':hover{animation:gsScxPulse 1s ease-out infinite}';
	}
	if ( isset( $fx['cardRadius'] ) ) {
		$css .= $scope . ' :is([class*="card"],[class*="panel"],[class*="box"],[class*="item"]):not(button):not(a){border-radius:' . $fx['cardRadius'] . 'px!important}';
	}
	if ( isset( $fx['textSize'] ) ) {
		$css .= $scope . ' :is(p,li,label,td,span:not([class*="icon"])){font-size:' . $fx['textSize'] . 'px}';
	}
	if ( isset( $fx['headSize'] ) ) {
		$css .= $scope . ' :is(h1,h2,h3){font-size:' . $fx['headSize'] . 'px!important}';
	}
	$enter = $fx['enter'] ?? '';
	if ( $enter && 'none' !== $enter ) {
		$from = array(
			'fade'    => 'opacity:0',
			'rise'    => 'opacity:0;transform:translateY(18px)',
			'zoom'    => 'opacity:0;transform:scale(.94)',
			'left'    => 'opacity:0;transform:translateX(-24px)',
			'stagger' => 'opacity:0;transform:translateY(14px)',
		);
		$name  = 'gsScxIn' . ucfirst( $enter );
		$delay = (int) ( $fx['enterDelay'] ?? 0 );
		$css  .= '@keyframes ' . $name . '{from{' . $from[ $enter ] . '}to{opacity:1;transform:none}}';
		$css  .= '@media (prefers-reduced-motion:no-preference){' . $scope . '>*' . ( 'stagger' === $enter ? '>*' : '' ) . '{animation:' . $name . ' .6s cubic-bezier(.2,.7,.2,1) both;animation-delay:' . $delay . 'ms}';
		if ( 'stagger' === $enter ) {
			for ( $i = 2; $i <= 12; $i++ ) {
				$css .= $scope . '>*>*:nth-child(' . $i . '){animation-delay:' . ( $delay + ( $i - 1 ) * 70 ) . 'ms}';
			}
		}
		$css .= '}';
	}
	return $css;
}

/**
 * Every short piece of wording in a component (text between tags, field placeholders), for components whose
 * labels sit next to counters or icons (schema flag textNodes; 2026-12-01, the activity feed).
 *
 * @param string $html Output.
 * @return string[]
 */
function gend_society_scx_text_nodes( $html ) {
	$html = preg_replace( '#<(script|style|textarea|select)\b.*?</\1>#is', '', (string) $html );
	$out  = array();
	if ( preg_match_all( '#>([^<>]+)<#', $html, $m ) ) {
		foreach ( $m[1] as $t ) {
			$t = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $t, ENT_QUOTES ) ) );
			if ( '' !== $t && mb_strlen( $t ) <= 60 && preg_match( '/\p{L}{2,}/u', $t ) && ! preg_match( '/[{}]|^\d|@\w|https?:/u', $t ) ) {
				$out[ $t ] = true;
			}
		}
	}
	if ( preg_match_all( '#\splaceholder="([^"]{2,80})"#', $html, $m ) ) {
		foreach ( $m[1] as $t ) {
			$t = trim( html_entity_decode( $t, ENT_QUOTES ) );
			if ( preg_match( '/\p{L}{2,}/u', $t ) && false === strpos( $t, '{' ) ) {
				$out[ $t ] = true;
			}
		}
	}
	return array_slice( array_keys( $out ), 0, 80 );
}

// Headings, buttons and dashboard tab labels whose text is plain.
const GEND_SOCIETY_SCX_TEXT_RE = '#<(h[1-6]|button|span)\b([^>]*)>([^<]*)</\1>#';

/**
 * Applies a shortcode's customisation to its output.
 *
 * @param string $output Shortcode output.
 * @param string $tag    Shortcode tag.
 * @return string
 */
function gend_society_scx_apply( $output, $tag ) {
	if ( ! is_string( $output ) || '' === $output || ! empty( $GLOBALS['gend_society_scx_off'] ) ) {
		return $output;
	}
	// Runs for every shortcode: only customised ones go further.
	$all = get_option( GEND_SOCIETY_SCX_OPTION, array() );
	if ( empty( $all[ $tag ] ) ) {
		return $output;
	}
	$schema = gend_society_scx_schema();
	if ( ! isset( $schema[ $tag ] ) ) {
		return $output;
	}
	return gend_society_scx_render( $output, $tag, gend_society_scx_get( $tag ) );
}

/**
 * A block's own settings on top of the site's: its colours and wording win,
 * its section list (when it has one) replaces the site's, its CSS is added.
 *
 * @param string $tag   Shortcode tag.
 * @param array  $block The block's settings (already sanitised).
 * @return array
 */
function gend_society_scx_merge( $tag, $block ) {
	$site = gend_society_scx_get( $tag );
	return array(
		'colors' => array_merge( (array) $site['colors'], (array) $block['colors'] ),
		'hide'   => ! empty( $block['ownHide'] ) ? (array) $block['hide'] : (array) $site['hide'],
		'texts'  => array_merge( (array) $site['texts'], (array) $block['texts'] ),
		'fx'     => array_merge( (array) ( $site['fx'] ?? array() ), (array) ( $block['fx'] ?? array() ) ),
		'css'    => $site['css'],
		// Nested under the block's own scope in gend_society_scx_render().
		'blockCss' => $block['css'],
	);
}

/**
 * Applies settings to a component's output, scoped to its own wrapper.
 *
 * @param string $output Component output.
 * @param string $tag    Shortcode tag.
 * @param array  $s      Settings [ colors, hide, texts, css ].
 * @param string $scope  Wrapper class; one per block so blocks do not share styles.
 * @return string
 */
function gend_society_scx_render( $output, $tag, $s, $scope = '' ) {
	$schema = gend_society_scx_schema();
	if ( ( ! isset( $schema[ $tag ] ) && empty( $s['fx'] ) ) || ( ! $s['colors'] && ! $s['hide'] && ! $s['texts'] && '' === $s['css'] && empty( $s['blockCss'] ) && empty( $s['fx'] ) ) ) {
		return $output;
	}
	if ( $s['texts'] && ! empty( $schema[ $tag ]['textNodes'] ) ) {
		// Any wording between tags, and field placeholders (labels next to counters/icons).
		$texts  = $s['texts'];
		$output = preg_replace_callback(
			'#>([^<>]+)<|(\splaceholder=")([^"]*)(")#',
			static function ( $m ) use ( $texts ) {
				if ( isset( $m[2] ) && '' !== $m[2] ) {
					$t = trim( html_entity_decode( $m[3], ENT_QUOTES ) );
					return isset( $texts[ $t ] ) ? $m[2] . esc_attr( $texts[ $t ] ) . $m[4] : $m[0];
				}
				$raw = $m[1];
				$t   = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $raw, ENT_QUOTES ) ) );
				if ( '' === $t || ! isset( $texts[ $t ] ) ) {
					return $m[0];
				}
				preg_match( '/^\s*/', $raw, $lead );
				preg_match( '/\s*$/', $raw, $trail );
				return '>' . $lead[0] . esc_html( $texts[ $t ] ) . $trail[0] . '<';
			},
			preg_replace_callback(
				'#<(script|style)\b.*?</\1>#is',
				static function ( $m ) {
					return str_replace( array( '>', '<' ), array( "\x01", "\x02" ), $m[0] );
				},
				$output
			)
		);
		$output = str_replace( array( "\x01", "\x02" ), array( '>', '<' ), $output );
	} elseif ( $s['texts'] ) {
		$texts  = $s['texts'];
		$output = preg_replace_callback(
			GEND_SOCIETY_SCX_TEXT_RE,
			function ( $m ) use ( $texts ) {
				if ( 'span' === $m[1] && false === strpos( $m[2], 'aas-tab-label' ) ) {
					return $m[0];
				}
				$text = trim( html_entity_decode( $m[3], ENT_QUOTES ) );
				if ( ! isset( $texts[ $text ] ) ) {
					return $m[0];
				}
				return '<' . $m[1] . $m[2] . ' data-gs-scx-orig="' . esc_attr( $text ) . '">' . esc_html( $texts[ $text ] ) . '</' . $m[1] . '>';
			},
			$output
		);
	}
	$scope = '.' . sanitize_html_class( $scope ? $scope : 'gs-scx-' . $tag );
	$css   = '';
	if ( $s['colors'] ) {
		// On every element inside too, and !important: many components define their colour variables on their own
		// root element (.grt-wrap, .gsh...), which would otherwise win over a value set on the wrapper (2026-11-30).
		$css .= $scope . ',' . $scope . ' *{';
		foreach ( $s['colors'] as $k => $v ) {
			foreach ( $schema[ $tag ]['colors'][ $k ][1] as $var ) {
				$css .= $var . ':' . $v . '!important;';
			}
		}
		$css .= '}';
		// A role may also set parts directly (2026-11-30, inc/live-blocks-wallet.php): & = this scope, %c = the colour (a sanitised hex).
		foreach ( $s['colors'] as $k => $v ) {
			foreach ( isset( $schema[ $tag ]['colors'][ $k ][2] ) ? (array) $schema[ $tag ]['colors'][ $k ][2] : array() as $rule ) {
				$css .= str_replace( array( '&', '%c' ), array( $scope, $v ), $rule );
			}
		}
	}
	$sels = array();
	foreach ( isset( $schema[ $tag ]['sections'] ) ? $schema[ $tag ]['sections'] : array() as $sec ) {
		if ( in_array( $sec['key'], $s['hide'], true ) ) {
			foreach ( $sec['selectors'] as $sel ) {
				$sels[] = $scope . ' ' . $sel;
			}
		}
	}
	if ( $sels ) {
		$css .= implode( ',', $sels ) . '{display:none!important}';
	}
	$css .= $s['css'];
	if ( ! empty( $s['fx'] ) ) {
		$css .= gend_society_scx_fx_css( $scope, (array) $s['fx'] );
	}
	if ( ! empty( $s['blockCss'] ) ) {
		$css .= $scope . '{' . $s['blockCss'] . '}';
	}
	$html = '<div class="gs-scx gs-scx-' . esc_attr( sanitize_html_class( $tag ) ) . ' ' . esc_attr( substr( $scope, 1 ) ) . '" style="display:contents">' . $output . '</div>';
	if ( '' !== $css ) {
		$html .= '<style>' . $css . '</style>'; // phpcs:ignore -- sanitised in gend_society_scx_sanitize().
	}
	if ( $sels ) {
		// A hidden tab may have been the open one: open the first one left.
		$html .= '<script>(function(){var w=document.currentScript.previousElementSibling;while(w&&!w.classList.contains("gs-scx")){w=w.previousElementSibling;}if(!w){return;}w.querySelectorAll("[role=tablist]").forEach(function(l){var b=[].slice.call(l.querySelectorAll("button"));var a=l.querySelector("button.is-active");if(a&&a.offsetParent===null){var n=b.filter(function(x){return x.offsetParent!==null;})[0];if(n){n.click();}}});})();</script>';
	}
	return $html;
}
add_filter(
	'do_shortcode_tag',
	function ( $output, $tag ) {
		return gend_society_scx_apply( $output, $tag );
	},
	20,
	2
);

/**
 * The texts a shortcode shows that can be replaced, from its output.
 *
 * @param string $output Shortcode output (uncustomised).
 * @return string[]
 */
function gend_society_scx_texts( $output ) {
	$output = preg_replace( '#<(script|style)\b.*?</\1>#is', '', (string) $output );
	$out    = array();
	if ( preg_match_all( GEND_SOCIETY_SCX_TEXT_RE, $output, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $x ) {
			if ( 'span' === $x[1] && false === strpos( $x[2], 'aas-tab-label' ) ) {
				continue;
			}
			$t = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $x[3], ENT_QUOTES ) ) );
			if ( '' !== $t && mb_strlen( $t ) <= 120 && ! preg_match( '/[{}+]|^[\W\d]+$/u', $t ) ) {
				$out[ $t ] = true;
			}
		}
	}
	return array_keys( $out );
}

add_action( 'rest_api_init', 'gend_society_scx_register_rest' );
/**
 * REST: a shortcode's customisation options and settings; saving them.
 */
function gend_society_scx_register_rest() {
	$can = function () {
		return current_user_can( 'edit_theme_options' );
	};
	register_rest_route(
		'gend-society/v1',
		'/studio/shortcode-custom',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'gend_society_scx_rest_get',
				// Read-only: post editors need the texts to reword a Sales block.
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
			),
			array(
				'methods'             => 'POST',
				'callback'            => 'gend_society_scx_rest_save',
				'permission_callback' => $can,
			),
		)
	);
}

/**
 * Options and settings for ?tag=.
 *
 * @param WP_REST_Request $r Request.
 * @return WP_REST_Response|WP_Error
 */
function gend_society_scx_rest_get( WP_REST_Request $r ) {
	$given  = (string) $r->get_param( 'tag' );
	$block  = preg_match( '#^block:([a-z0-9-]+/[a-z0-9-]+)$#', $given, $bm ) ? $bm[1] : '';
	$tag    = $block ? 'block:' . $block : sanitize_key( $given );
	$schema = gend_society_scx_schema();
	if ( ! isset( $schema[ $tag ] ) || ( ! $block && ! shortcode_exists( $tag ) ) || ( $block && ! WP_Block_Type_Registry::get_instance()->is_registered( $block ) ) ) {
		return new WP_Error( 'gs_scx_tag', __( 'This component cannot be customised.', 'gend-society' ), array( 'status' => 404 ) );
	}
	// The texts as the plugin writes them (customisation off while rendering).
	$GLOBALS['gend_society_scx_off'] = true;
	$sc_atts = '';
	$given_atts = json_decode( (string) $r->get_param( 'atts' ), true );
	if ( ! $block && is_array( $given_atts ) ) {
		foreach ( $given_atts as $k => $v ) {
			if ( is_scalar( $v ) && preg_match( '/^[a-z_][a-z0-9_-]*$/i', (string) $k ) ) {
				$sc_atts .= ' ' . $k . '="' . esc_attr( (string) $v ) . '"';
			}
		}
	}
	$raw                             = $block ? render_block( array( 'blockName' => $block, 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) ) : do_shortcode( '[' . $tag . $sc_atts . ']' );
	$GLOBALS['gend_society_scx_off'] = false;
	$colors = array();
	foreach ( isset( $schema[ $tag ]['colors'] ) ? $schema[ $tag ]['colors'] : array() as $k => $c ) {
		$colors[] = array(
			'key'   => $k,
			'label' => $c[0],
			'vars'  => $c[1],
		);
	}
	$sections = array();
	foreach ( isset( $schema[ $tag ]['sections'] ) ? $schema[ $tag ]['sections'] : array() as $sec ) {
		$sections[] = array(
			'key'       => $sec['key'],
			'label'     => $sec['label'],
			'selectors' => $sec['selectors'],
		);
	}
	return rest_ensure_response(
		array(
			'tag'      => $tag,
			'colors'   => $colors,
			'sections' => $sections,
			'texts'    => ! empty( $schema[ $tag ]['textNodes'] ) ? gend_society_scx_text_nodes( $raw ) : gend_society_scx_texts( $raw ),
			'settings' => gend_society_scx_get( $tag ),
		)
	);
}

/**
 * Saves ?tag='s settings ({} resets them).
 *
 * @param WP_REST_Request $r Request: tag, settings.
 * @return WP_REST_Response|WP_Error
 */
function gend_society_scx_rest_save( WP_REST_Request $r ) {
	$tag    = sanitize_key( (string) $r->get_param( 'tag' ) );
	$schema = gend_society_scx_schema();
	if ( ! isset( $schema[ $tag ] ) ) {
		return new WP_Error( 'gs_scx_tag', __( 'This component cannot be customised.', 'gend-society' ), array( 'status' => 404 ) );
	}
	$all         = (array) get_option( GEND_SOCIETY_SCX_OPTION, array() );
	$s           = gend_society_scx_sanitize( $tag, (array) $r->get_param( 'settings' ) );
	$all[ $tag ] = $s;
	if ( ! $s['colors'] && ! $s['hide'] && ! $s['texts'] && '' === $s['css'] ) {
		unset( $all[ $tag ] );
	}
	update_option( GEND_SOCIETY_SCX_OPTION, $all, true );
	return rest_ensure_response( array( 'settings' => gend_society_scx_get( $tag ) ) );
}

/**
 * Unfiltered WooCommerce My Account menu items for schema and Design Studio.
 *
 * @return array<string, string>
 */
function gend_society_scx_wc_menu_items() {
	if ( function_exists( 'wc_get_account_menu_items' ) ) {
		$prev = ! empty( $GLOBALS['gend_society_scx_reading_wc_menu'] );
		$GLOBALS['gend_society_scx_reading_wc_menu'] = true;
		$items = wc_get_account_menu_items();
		$GLOBALS['gend_society_scx_reading_wc_menu'] = $prev;
		if ( is_array( $items ) && $items ) {
			return $items;
		}
	}
	return array(
		'dashboard'       => __( 'Dashboard', 'gend-society' ),
		'orders'          => __( 'Orders', 'gend-society' ),
		'downloads'       => __( 'Downloads', 'gend-society' ),
		'edit-address'    => __( 'Addresses', 'gend-society' ),
		'edit-account'    => __( 'Account details', 'gend-society' ),
		'customer-logout' => __( 'Log out', 'gend-society' ),
	);
}

add_filter( 'woocommerce_account_menu_items', 'gend_society_scx_filter_wc_menu_items', 9999 );
/**
 * Hides unchecked WooCommerce My Account menu pages on the frontend.
 *
 * @param array<string, string> $items Menu items.
 * @return array<string, string>
 */
function gend_society_scx_filter_wc_menu_items( $items ) {
	if ( ! empty( $GLOBALS['gend_society_scx_reading_wc_menu'] ) || ! empty( $GLOBALS['gend_society_scx_off'] ) ) {
		return $items;
	}
	$s    = gend_society_scx_get( 'woocommerce_my_account' );
	$hide = isset( $s['hide'] ) && is_array( $s['hide'] ) ? $s['hide'] : array();
	if ( ! $hide ) {
		return $items;
	}
	$aliases = array(
		'edit-address' => 'wc-addresses',
		'edit-account' => 'wc-details',
	);
	foreach ( array_keys( $items ) as $ep ) {
		if ( in_array( 'wc-' . $ep, $hide, true ) || ( isset( $aliases[ $ep ] ) && in_array( $aliases[ $ep ], $hide, true ) ) ) {
			unset( $items[ $ep ] );
		}
	}
	return $items;
}
