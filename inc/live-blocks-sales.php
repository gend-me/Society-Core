<?php
/**
 * Sales live blocks: colour roles that take effect on Sales Team markup.
 *
 * The Sales Team stylesheet reads its text colours from --aas-ink / --aas-ink-muted, but its
 * buttons, cards, numbers and borders are mostly fixed colours. Every feature drawn with
 * that stylesheet (dashboard, links, earnings, commissions, portals, calculators, point
 * lists) keeps its variables and gains rules that set those parts directly.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'gend_society_shortcode_customizer', 'gend_society_lbs_schema', 30 );
/**
 * Adds part rules to the colour roles of every feature styled by the Sales Team stylesheet.
 *
 * @param array $schema Customiser schema.
 * @return array
 */
function gend_society_lbs_schema( $schema ) {
	$cards = '.aas-card,.aas-stat-card,.aas-result-card,[class*="__card"],[class*="-card"]:not([class*="__"]),.aas-dashboard-panel,.aas-team-section,.aas-pay-section';
	$nums  = '.aas-stat-value,[class*="__value"],[class*="-value"],[class*="__amount"],[class*="-amount"],.aas-earn-stats strong,[class*="__total"],[class*="kpi__num"]';
	$rules = array(
		'accent'    => array( '& :is(button,.button,.aas-button,.aas-btn,[class*="__btn"],[class*="-btn"]:not([class*="-btns"]),input[type=submit]){background:%c!important;border-color:%c!important}', '& :is([role=tab][aria-selected=true],.is-active[role=tab]){border-color:%c!important;color:%c!important}', '& input[type=range]{accent-color:%c}' ),
		'highlight' => array( '& :is(' . $nums . '){color:%c!important}' ),
		'muted'     => array( '& :is(small,[class*="__hint"],[class*="__meta"],[class*="-meta"],th){color:%c!important}' ),
		'surface'   => array( '& :is(' . $cards . '){background:%c!important}' ),
		'border'    => array( '& :is(' . $cards . ',table,td,th,input,select,textarea){border-color:%c!important}' ),
	);
	foreach ( $schema as $tag => $def ) {
		$text = isset( $def['colors']['text'][1] ) ? (array) $def['colors']['text'][1] : array();
		if ( ! in_array( '--aas-ink', $text, true ) ) {
			continue;
		}
		// R38z (2026-12-15): the dashboard frame (dashboard-gend.css) and the commission contacts card read their text colours
		// from their own variables, so on a light web app their headings and names stayed near-white on light cards.
		$more = array(
			'text'  => array( '--gd-text', '--gd-head', '--cc-text', '--cc-head' ),
			'muted' => array( '--gd-dim', '--gd-mute', '--cc-dim' ),
		);
		foreach ( $more as $role => $vars ) {
			if ( isset( $schema[ $tag ]['colors'][ $role ][1] ) ) {
				$schema[ $tag ]['colors'][ $role ][1] = array_values( array_unique( array_merge( (array) $schema[ $tag ]['colors'][ $role ][1], $vars ) ) );
			}
		}
		// R38z4: text on accent-coloured buttons and invite cards reads in the page's ground colour, and stat labels take the muted colour.
		$on_accent = array(
			'accent' => array( '& :is(.aas-cc-chat,.aas-cc-chat *,.aas-grow__copy){color:var(--wp--preset--color--base,#fff)!important}', '& .aas-grow-cta :is([class*="__meta"],[class*="-meta"]){color:inherit!important;opacity:.85}' ),
			'muted'  => array( '& :is(.aas-kpi__label,[class*="kpi__label"]){color:%c!important}' ),
		);
		foreach ( $on_accent as $role => $list ) {
			if ( isset( $schema[ $tag ]['colors'][ $role ] ) ) {
				$schema[ $tag ]['colors'][ $role ][2] = array_merge( isset( $schema[ $tag ]['colors'][ $role ][2] ) ? (array) $schema[ $tag ]['colors'][ $role ][2] : array(), $list );
			}
		}
		foreach ( $rules as $role => $list ) {
			if ( isset( $schema[ $tag ]['colors'][ $role ] ) ) {
				$schema[ $tag ]['colors'][ $role ][2] = array_merge( isset( $schema[ $tag ]['colors'][ $role ][2] ) ? (array) $schema[ $tag ]['colors'][ $role ][2] : array(), $list );
			}
		}
	}
	// Parts of the smaller Sales features.
	$sec = static function ( $key, $label, $selectors ) {
		return array(
			'key'       => $key,
			'label'     => $label,
			'selectors' => (array) $selectors,
		);
	};
	$parts = array(
		'affiliate_link'               => array( $sec( 'hero', __( 'Invite banner', 'gend-society' ), '.aas-grow__hero' ) ),
		'gs_affiliate_register'        => array( $sec( 'hero', __( 'Invite banner', 'gend-society' ), '.aas-grow__hero' ) ),
		'withdraw_overview'            => array( $sec( 'wallet-title', __( 'Balances heading', 'gend-society' ), array( '.aas-wallet-title', '.aas-wallet-header' ) ) ),
		'referral_earnings_calculator' => array(
			$sec( 'intro', __( 'Introduction', 'gend-society' ), '.aas-referral-calculator__intro' ),
			$sec( 'results', __( 'Results', 'gend-society' ), '.aas-referral-calculator__results' ),
		),
	);
	foreach ( $parts as $tag => $sections ) {
		if ( isset( $schema[ $tag ] ) ) {
			$have = wp_list_pluck( isset( $schema[ $tag ]['sections'] ) ? $schema[ $tag ]['sections'] : array(), 'key' );
			foreach ( $sections as $s ) {
				if ( ! in_array( $s['key'], $have, true ) ) {
					$schema[ $tag ]['sections'][] = $s;
				}
			}
		}
	}
	return $schema;
}
