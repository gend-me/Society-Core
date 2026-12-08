<?php
/**
 * The careers apply page (/apply/<posting>/, email-manager postings) designed in the GenD Builder (owner 2026-12-01:
 * "the careers and job pages should also be able to style the apply page endpoint template like the template used
 * at /apply/web-developer/").
 *
 * email-manager draws each posting's page in its own animated shell and passes the finished HTML through
 * em_posting_landing_html. While the Apply page layout (gs_dash_page, meta _gs_apply_layout) is published, the
 * shell's main area is replaced by that layout; the background, accent colours, styles and scripts stay. Blocks:
 * Apply Posting (the posting's own landing content / form, or "applications closed") and Apply Agreement (its
 * contract terms). It starts as today's look: the glass form card, the agreement and the footer line.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The layout page. */
function gend_society_apl_page( $any = false ) {
	$ids = get_posts(
		array(
			'post_type'      => 'gs_dash_page',
			'post_status'    => $any ? array( 'publish', 'draft' ) : 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_gs_apply_layout', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one post.
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	return $ids ? get_post( (int) $ids[0] ) : null;
}

/** Today's look as blocks. */
function gend_society_apl_default() {
	$ph = static function ( $slug, $label ) {
		return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $label ) . '"><div data-gs-live-block="gend-society/live-' . $slug . '"></div></div>';
	};
	return "<!-- wp:html -->\n" . '<section data-gsb="section" class="gsb-section alignfull gs-apl">'
		. '<div data-gsb="container" class="gsb-c em-lp-formcard gs-apl-card" id="apply">' . $ph( 'apply-posting', __( 'Apply Posting', 'gend-society' ) ) . '</div>'
		. $ph( 'apply-agreement', __( 'Apply Agreement', 'gend-society' ) )
		. '<p data-gsb="widget" class="em-lp-foot">© ' . esc_html( gmdate( 'Y' ) . ' ' . get_bloginfo( 'name' ) ) . '</p>'
		. "</section>\n<!-- /wp:html -->";
}

/**
 * The parts of a rendered apply page: posting content, agreement, the head's styles.
 *
 * @param string $html Full page.
 * @return array
 */
function gend_society_apl_parts( $html ) {
	$out = array( 'posting' => '', 'agreement' => '', 'styles' => '', 'accent' => '' );
	if ( ! function_exists( 'gend_society_ldp_find' ) ) {
		return $out;
	}
	$card = gend_society_ldp_find( $html, '<section\b[^>]*class="[^"]*\bem-lp-formcard\b[^"]*"[^>]*>' );
	if ( $card && preg_match( '#^<section\b[^>]*>#', substr( $html, $card[0] ), $o ) ) {
		$out['posting'] = substr( $html, $card[0] + strlen( $o[0] ), $card[1] - $card[0] - strlen( $o[0] ) - 10 );
	}
	$con = gend_society_ldp_find( $html, '<section\b[^>]*class="[^"]*\bem-lp-contract\b[^"]*"[^>]*>' );
	if ( $con ) {
		$out['agreement'] = substr( $html, $con[0], $con[1] - $con[0] );
	}
	if ( preg_match_all( '#<style\b[^>]*>.*?</style>#is', substr( $html, 0, (int) stripos( $html, '</head>' ) ), $st ) ) {
		$out['styles'] = implode( "\n", $st[0] );
	}
	if ( preg_match( '#<body\b[^>]*style="([^"]*)"#', $html, $bm ) ) {
		$out['accent'] = $bm[1];
	}
	return $out;
}

/** In editors: one real posting's page (its newest open one), fetched once in a while. */
function gend_society_apl_sample() {
	$cached = get_transient( 'gend_society_apl_sample' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$p = get_posts( array( 'post_type' => 'em_posting', 'post_status' => 'publish', 'posts_per_page' => 1, 'orderby' => 'modified', 'order' => 'DESC' ) );
	$parts = array( 'posting' => '', 'agreement' => '', 'styles' => '', 'accent' => '', 'title' => '' );
	if ( $p ) {
		// A "bot" user agent: the posting's view counter does not count it.
		$r = wp_remote_get( home_url( '/apply/' . $p[0]->post_name . '/' ), array( 'timeout' => 15, 'user-agent' => 'gend-builder-bot (preview)' ) );
		if ( ! is_wp_error( $r ) && 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
			$parts          = gend_society_apl_parts( (string) wp_remote_retrieve_body( $r ) );
			$parts['title'] = get_the_title( $p[0] );
		}
	}
	set_transient( 'gend_society_apl_sample', $parts, 10 * MINUTE_IN_SECONDS );
	return $parts;
}

/** The parts the blocks show (the page being served, or the editor's sample). */
function gend_society_apl_current() {
	if ( isset( $GLOBALS['gend_society_apl_parts'] ) ) {
		return $GLOBALS['gend_society_apl_parts'];
	}
	return function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing() ? gend_society_apl_sample() : array( 'posting' => '', 'agreement' => '' );
}

add_action(
	'init',
	static function () {
		add_shortcode(
			'gend_apply_posting',
			static function () {
				$p = gend_society_apl_current();
				return '<div class="gs-apl-posting">' . (string) ( $p['posting'] ?? '' ) . '</div>';
			}
		);
		add_shortcode(
			'gend_apply_agreement',
			static function () {
				$p = gend_society_apl_current();
				return (string) ( $p['agreement'] ?? '' );
			}
		);
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['apply-posting']   = array( 'tag' => 'gend_apply_posting', 'category' => 'gend-careers' );
		$blocks['apply-agreement'] = array( 'tag' => 'gend_apply_agreement', 'category' => 'gend-careers' );
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info['gend_apply_posting']   = array( 'label' => __( 'Apply Posting', 'gend-society' ), 'description' => __( 'The posting’s own page and application form (or the applications-closed notice).', 'gend-society' ), 'shows' => array(), 'audience' => '' );
		$info['gend_apply_agreement'] = array( 'label' => __( 'Apply Agreement', 'gend-society' ), 'description' => __( 'The posting’s agreement, when it has one.', 'gend-society' ), 'shows' => array(), 'audience' => '' );
		return $info;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$base = isset( $schema['gend_dash_part'] ) ? $schema['gend_dash_part'] : array( 'textNodes' => true, 'colors' => array(), 'sections' => array() );
		foreach ( array( 'gend_apply_posting', 'gend_apply_agreement' ) as $t ) {
			$schema[ $t ] = $base;
		}
		return $schema;
	},
	50
);
add_filter(
	'gend_society_block_contexts',
	static function ( $map ) {
		$map['gend-society/live-apply-posting']   = array( 'gs_dash_page' );
		$map['gend-society/live-apply-agreement'] = array( 'gs_dash_page' );
		return $map;
	}
);

// On the site: the layout replaces the shell's main area.
add_filter(
	'em_posting_landing_html',
	static function ( $html, $posting ) {
		$p = gend_society_apl_page();
		if ( ! $p || ! function_exists( 'gend_society_ldp_find' ) ) {
			return $html;
		}
		$main = gend_society_ldp_find( $html, '<main\b[^>]*class="[^"]*\bem-lp-shell\b[^"]*"[^>]*>' );
		if ( ! $main || ! preg_match( '#^<main\b[^>]*>#', substr( $html, $main[0] ), $mo ) ) {
			return $html;
		}
		$GLOBALS['gend_society_apl_parts'] = gend_society_apl_parts( $html );
		$inner                             = do_shortcode( do_blocks( $p->post_content ) );
		unset( $GLOBALS['gend_society_apl_parts'] );
		return substr( $html, 0, $main[0] ) . $mo[0] . $inner . '</main>' . substr( $html, $main[1] );
	},
	10,
	2
);

// The builder canvas: inside the apply page's own background and styles.
add_filter(
	'gend_builder_canvas_frame',
	static function ( $frame, $post ) {
		if ( ! $post || '1' !== (string) get_post_meta( $post->ID, '_gs_apply_layout', true ) ) {
			return $frame;
		}
		$s      = gend_society_apl_sample();
		$styles = str_replace( 'body.em-lp', '.em-lp', (string) ( $s['styles'] ?? '' ) );
		$bg     = '<div class="em-lp-bg" aria-hidden="true"><span class="em-lp-orb em-lp-orb--1"></span><span class="em-lp-orb em-lp-orb--2"></span><span class="em-lp-orb em-lp-orb--3"></span><span class="em-lp-grid"></span></div>';
		return array( $styles . '<style>.em-lp.gs-apl-frame{position:relative;min-height:100vh}.em-lp.gs-apl-frame .em-lp-bg{position:absolute}</style><div class="em-lp gs-apl-frame" style="' . esc_attr( (string) ( $s['accent'] ?? '' ) ) . '">' . $bg . '<main class="em-lp-shell">', '</main></div>' );
	},
	10,
	2
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-society/v1',
			'/apply-layout',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'edit_theme_options' );
				},
				'callback'            => static function ( WP_REST_Request $r ) {
					$p = gend_society_apl_page( true );
					if ( $p && $r->get_param( 'remove' ) ) {
						wp_trash_post( $p->ID );
						return rest_ensure_response( array( 'removed' => true ) );
					}
					if ( ! $p ) {
						$id = wp_insert_post( wp_slash( array( 'post_type' => 'gs_dash_page', 'post_status' => 'publish', 'post_title' => __( 'Apply page layout', 'gend-society' ), 'post_content' => gend_society_apl_default() ) ), true );
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						update_post_meta( $id, '_gs_apply_layout', '1' );
						$p = get_post( $id );
					}
					delete_transient( 'gend_society_apl_sample' );
					return rest_ensure_response( array( 'pageId' => (int) $p->ID, 'editUrl' => admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ) ) );
				},
			)
		);
	}
);

// Careers & Jobs panel: the Apply page card.
add_filter(
	'gend_society_dp_area_data',
	static function ( $out, $key = '' ) {
		if ( 'careers' !== $key || ! post_type_exists( 'em_posting' ) ) {
			return $out;
		}
		$p                  = gend_society_apl_page( true );
		$out['applyLayout'] = array(
			'pageId'  => $p ? (int) $p->ID : 0,
			'editUrl' => $p ? admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ) : '',
		);
		return $out;
	},
	40,
	2
);
