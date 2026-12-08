<?php
/**
 * The proposal page (/proposal/<slug>/, sales-team st_proposal) designed in the GenD Builder (owner 2026-12-01: "It
 * should be able to edit and style the proposal viewer").
 *
 * - Template "Proposal page" (gend-society//proposal-page, listed in Store › Project Pages): header, footer and
 *   anything around the Proposal Viewer block. Proposals use it only once a designed copy is saved; until then they
 *   keep the theme's single template.
 * - Proposal Viewer block ([gend_proposal_viewer]): the proposal's walkthrough (offer slides, proposal, milestones,
 *   summary and payment, buy bar and dock) as sales-team draws it, with colour roles, hideable parts, every label
 *   renamable and Buttons & motion. The walkthrough stays one block: its steps work together.
 * - In the builder the newest proposal fills it.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * [gend_proposal_viewer] - the proposal being shown.
 *
 * @return string
 */
function gend_society_pv_viewer() {
	if ( ! is_singular( 'st_proposal' ) ) {
		$editing = function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing();
		return $editing ? '<div class="gdc-ps-placeholder"><strong>' . esc_html__( 'Proposal', 'gend-society' ) . '</strong><span>' . esc_html__( 'The proposal’s walkthrough shows here on every proposal page.', 'gend-society' ) . '</span></div>' : '';
	}
	$post = get_post();
	if ( ! $post ) {
		return '';
	}
	return apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook (sales-team renders the walkthrough on it).
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_proposal_viewer', 'gend_society_pv_viewer' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['proposal-viewer'] = array( 'tag' => 'gend_proposal_viewer', 'category' => 'gend-sales' );
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_proposal_viewer'] = array(
			'label'       => __( 'Proposal Viewer', 'gend-society' ),
			'description' => __( 'The proposal’s walkthrough: offer slides, proposal, milestones, summary and payment.', 'gend-society' ),
			'shows'       => array(),
			'audience'    => '',
		);
		return $info;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$c = static function ( $label, $rule ) {
			return array( $label, array(), array( $rule ) );
		};
		$sec = static function ( $key, $label, $sel ) {
			return array( 'key' => $key, 'label' => $label, 'selectors' => (array) $sel );
		};
		$schema['gend_proposal_viewer'] = array(
			'textNodes' => true,
			'colors'    => array(
				'text'     => $c( __( 'Text', 'gend-society' ), '&,& :is(p,li,td,label){color:%c!important}' ),
				'heading'  => $c( __( 'Headings', 'gend-society' ), '& :is(h1,h2,h3,h4){color:%c!important}' ),
				'steps'    => $c( __( 'Step bar', 'gend-society' ), '& .stp-steps-nav,& .stp-dock{background:%c!important}' ),
				'tab'      => $c( __( 'Step names', 'gend-society' ), '& .stp-steps-tab{color:%c!important}' ),
				'active'   => $c( __( 'Current step', 'gend-society' ), '& .stp-steps-tab.is-active,& .stp-steps-tab[aria-selected="true"],& .stp-steps-on{color:%c!important;border-color:%c!important}' ),
				'progress' => $c( __( 'Progress line', 'gend-society' ), '& .stp-steps-progress{background:%c!important}' ),
				'card'     => $c( __( 'Milestone cards', 'gend-society' ), '& .stp-milestone-card,& .stp-ms-stage{background:%c!important}' ),
				'summary'  => $c( __( 'Summary', 'gend-society' ), '& .stp-sum-row,& .stp-sum__foot,& .stp-sum-ms{background:%c!important}' ),
				'buybar'   => $c( __( 'Buy bar', 'gend-society' ), '& #stp-buybar,& .stp-buybar{background:%c!important}' ),
				'button'   => $c( __( 'Buttons', 'gend-society' ), '& :is(.stp-finale__btn,.stp-sum__cta,.stp-template-buy-btn,.button,button.stp-ms-select__btn){background:%c!important;border-color:%c!important}' ),
				'btntxt'   => $c( __( 'Button text', 'gend-society' ), '& :is(.stp-finale__btn,.stp-sum__cta,.stp-template-buy-btn,.button,button.stp-ms-select__btn){color:%c!important}' ),
				'price'    => $c( __( 'Prices', 'gend-society' ), '& :is(.stp-finale__price,.stp-sum-ms__tot,.stp-sum__total,.stp-milestone-total-num,.stp-template-total,.amount){color:%c!important}' ),
				'border'   => $c( __( 'Borders', 'gend-society' ), '& :is(.stp-milestone-card,.stp-sum-row,.stp-steps-nav){border-color:%c!important}' ),
			),
			'sections'  => array(
				$sec( 'arrows', __( 'Step arrows', 'gend-society' ), '.stp-steps-arrow' ),
				$sec( 'progress', __( 'Progress line', 'gend-society' ), '.stp-steps-progress' ),
				$sec( 'dock', __( 'Bottom dock', 'gend-society' ), '.stp-dock' ),
				$sec( 'upnext', __( '“Up next” hint', 'gend-society' ), array( '.stp-upnext', '.stp-pullcue' ) ),
				$sec( 'buybar', __( 'Buy bar', 'gend-society' ), array( '#stp-buybar', '.stp-buybar' ) ),
			),
		);
		return $schema;
	},
	50
);

/* ── The template ──────────────────────────────────────────────────────── */

/** Whether a designed (saved) Proposal page exists for this theme. */
function gend_society_pv_has_template() {
	static $has = null;
	if ( null === $has ) {
		$has = (bool) get_posts(
			array(
				'post_type'      => 'wp_template',
				'name'           => 'proposal-page',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one indexed lookup.
				'tax_query'      => array( array( 'taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => get_stylesheet() ) ),
			)
		);
	}
	return $has;
}

// Proposals use the designed Proposal page once it is saved.
add_filter(
	'single_template_hierarchy',
	static function ( $templates ) {
		if ( is_singular( 'st_proposal' ) && gend_society_pv_has_template() ) {
			array_unshift( $templates, 'proposal-page' );
		}
		return $templates;
	}
);

// The builder canvas of the Proposal page: the newest proposal fills it.
add_filter(
	'gend_builder_template_context_post',
	static function ( $id, $slug ) {
		if ( $id || 'proposal-page' !== $slug || ! post_type_exists( 'st_proposal' ) ) {
			return $id;
		}
		$p = get_posts( array( 'post_type' => 'st_proposal', 'post_status' => 'publish', 'posts_per_page' => 1, 'orderby' => 'modified', 'order' => 'DESC', 'fields' => 'ids' ) );
		return $p ? (int) $p[0] : 0;
	},
	10,
	2
);

// Design Studio › Project Pages: the Proposal page card lists the newest proposals and previews the newest.
add_filter(
	'gend_society_dp_page_used_by',
	static function ( $used, $tag ) {
		if ( 'gend_proposal_viewer' !== $tag || ! post_type_exists( 'st_proposal' ) ) {
			return $used;
		}
		$used = array();
		foreach ( get_posts( array( 'post_type' => 'st_proposal', 'post_status' => 'publish', 'posts_per_page' => 5, 'orderby' => 'modified', 'order' => 'DESC' ) ) as $p ) {
			$used[] = array( 'id' => (int) $p->ID, 'title' => get_the_title( $p ), 'url' => get_permalink( $p ) );
		}
		return $used;
	},
	10,
	2
);
