<?php
/**
 * Dashboard and careers blocks (owner 2026-11-30).
 *
 * 1. Careers & Jobs (Talk Flows): Careers Hero, Open Roles / Partner Programmes (the posting cards Talk Flows
 *    draws), and the Talk Flows Chat Form / Form - each a live block, so the careers page is built from parts.
 * 2. Project dashboard blocks: Team Dashboard (choose which custom dashboard), Group App Section (choose the
 *    endpoint), Vendor Dashboard Section and Project Manager Section (one tab of each, on its own).
 *
 * Every block here also takes a look: card style, corner radius, hover effect and an entrance animation
 * (with delay and a stagger that brings its parts in one after another). Animations only start once the
 * page script has run, so editors (which run no page scripts) always show the parts.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Look options every block here takes (shortcode attributes). */
function gend_society_ld_look_defaults() {
	return array(
		'card'      => 'none',
		'radius'    => '',
		'hover'     => 'none',
		'animation' => 'none',
		'delay'     => '0',
		'stagger'   => 'no',
	);
}

/**
 * Wraps a block's HTML in its look.
 *
 * @param string $html Inner HTML.
 * @param array  $a    Attributes (look keys).
 * @param string $base Extra class.
 * @return string
 */
function gend_society_ld_look( $html, $a, $base ) {
	if ( '' === trim( $html ) ) {
		return '';
	}
	$card  = in_array( $a['card'], array( 'glass', 'solid', 'outline' ), true ) ? $a['card'] : 'none';
	$hover = in_array( $a['hover'], array( 'lift', 'glow' ), true ) ? $a['hover'] : 'none';
	$anim  = in_array( $a['animation'], array( 'fade', 'fade-up', 'zoom-in', 'slide-left', 'slide-right' ), true ) ? $a['animation'] : '';
	$style = '' !== trim( (string) $a['radius'] ) ? '--gs-dash-radius:' . max( 0, min( 60, (int) $a['radius'] ) ) . 'px;' : '';
	$attrs = ' class="' . esc_attr( 'gs-dash ' . $base . ' gs-dash--card-' . $card . ' gs-dash--hover-' . $hover ) . '"';
	if ( $anim ) {
		$attrs .= ' data-gs-anim="' . esc_attr( $anim ) . '"';
	}
	if ( $anim || 'yes' === $a['stagger'] ) {
		$attrs .= ' data-gs-delay="' . esc_attr( max( 0, min( 3000, (int) $a['delay'] ) ) ) . '"' . ( 'yes' === $a['stagger'] ? ' data-gs-stagger="1"' : '' );
	}
	return '<div' . $attrs . ( $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>' . $html . '</div>';
}

/** Whether this request is an editor preview. */
function gend_society_ld_editing() {
	return function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing();
}

/**
 * Each block's options and defaults (one list, used by the shortcodes and given to the editors).
 *
 * @param string $tag Shortcode.
 * @return array
 */
function gend_society_ld_atts( $tag ) {
	$own = array(
		'gend_careers_hero'   => array(
			'kicker' => __( 'Careers at gend.me', 'gend-society' ),
			'title'  => __( 'Work with businesses building on gend.me', 'gend-society' ),
			'intro'  => __( 'Remote, flexible work on real web app projects. AI drafts the work; people make it right. Applying takes two minutes and creates your free gend.me account.', 'gend-society' ),
			'align'  => 'center',
		),
		'gend_careers_roles'  => array(
			'type'        => 'jobs',
			'heading'     => '',
			'columns'     => 'auto',
			'show_chips'  => 'yes',
			'show_org'    => 'yes',
			'button_text' => '',
		),
		'gend_team_dashboard' => array( 'id' => '' ),
		'gend_group_app'      => array( 'endpoint' => 'proposals' ),
		'gend_vendor_section' => array( 'tab' => 'projects' ),
		'gend_pm_section'     => array( 'tab' => 'apps' ),
		'chat_form'           => array_merge( array( 'id' => '' ), gend_society_ld_form_defaults(), array( 'chat_height' => '' ) ),
		'basic_form'          => array_merge( array( 'id' => '' ), gend_society_ld_form_defaults() ),
	);
	return isset( $own[ $tag ] ) ? array_merge( $own[ $tag ], gend_society_ld_look_defaults() ) : array();
}

// The editors read these options from here (the code builds them with array_merge, which the code reader skips).
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		$own = gend_society_ld_atts( $tag );
		if ( ! $own ) {
			return $atts;
		}
		$out = array();
		foreach ( $own as $name => $default ) {
			$out[] = array(
				'name'    => $name,
				'default' => (string) $default,
			);
		}
		return $out;
	},
	10,
	2
);

/** Styling options of the Talk Flows form blocks. */
function gend_society_ld_form_defaults() {
	return array(
		'max_width'      => '',
		'align'          => 'center',
		'padding'        => '',
		'font_size'      => '',
		'field_radius'   => '',
		'button_radius'  => '',
		'button_width'   => 'auto',
		'shadow'         => 'default',
	);
}

/**
 * Wraps a Talk Flows form in its block's styling (width, alignment, padding, text size, corners, button, shadow)
 * and look (card, hover, entrance animation).
 *
 * @param string $out  Form HTML.
 * @param string $tag  chat_form|basic_form.
 * @param array  $attr Attributes.
 * @return string
 */
function gend_society_ld_form_wrap( $out, $tag, $attr ) {
	if ( ! in_array( $tag, array( 'chat_form', 'basic_form' ), true ) || ! is_string( $out ) || '' === trim( $out ) ) {
		return $out;
	}
	$a    = shortcode_atts( gend_society_ld_atts( $tag ), (array) $attr );
	$vars = array();
	$px   = static function ( $v, $max ) {
		return '' !== trim( (string) $v ) ? max( 0, min( $max, (int) $v ) ) . 'px' : '';
	};
	foreach ( array(
		'--tf-w'   => $px( $a['max_width'], 2400 ),
		'--tf-pad' => $px( $a['padding'], 120 ),
		'--tf-fs'  => $px( $a['font_size'], 40 ),
		'--tf-ir'  => $px( $a['field_radius'], 60 ),
		'--tf-br'  => $px( $a['button_radius'], 60 ),
		'--tf-mh'  => isset( $a['chat_height'] ) ? $px( $a['chat_height'], 2000 ) : '',
	) as $k => $v ) {
		if ( '' !== $v ) {
			$vars[] = $k . ':' . $v;
		}
	}
	$cls = 'gs-tf-form gs-tf-form--' . ( 'left' === $a['align'] ? 'left' : ( 'right' === $a['align'] ? 'right' : 'center' ) );
	foreach ( array( 'max_width' => 'w', 'padding' => 'pad', 'font_size' => 'fs', 'field_radius' => 'ir', 'button_radius' => 'br', 'chat_height' => 'mh' ) as $k => $c ) {
		if ( isset( $a[ $k ] ) && '' !== trim( (string) $a[ $k ] ) ) {
			$cls .= ' has-tf-' . $c;
		}
	}
	$cls .= 'full' === $a['button_width'] ? ' has-tf-fullbtn' : '';
	$cls .= in_array( $a['shadow'], array( 'none', 'soft', 'strong' ), true ) ? ' has-tf-shadow-' . $a['shadow'] : '';
	$html = '<div class="' . esc_attr( $cls ) . '"' . ( $vars ? ' style="' . esc_attr( implode( ';', $vars ) ) . '"' : '' ) . '>' . $out . '</div>';
	return gend_society_ld_look( $html, $a, 'gs-dash-form' );
}
add_filter( 'do_shortcode_tag', 'gend_society_ld_form_wrap', 20, 3 );

// The form blocks' item opens in a popup editor in the GenD Builder (edit the chosen form, or make a new one).
add_filter(
	'gend_society_lb_editors',
	static function ( $eds ) {
		foreach ( array(
			'chat_form'  => __( 'chat flow', 'gend-society' ),
			'basic_form' => __( 'form', 'gend-society' ),
		) as $type => $noun ) {
			$name = function_exists( 'gend_society_lb_block_for_tag' ) ? gend_society_lb_block_for_tag( $type ) : '';
			$pto  = get_post_type_object( $type );
			if ( ! $name || ! $pto || ! current_user_can( $pto->cap->edit_posts ) ) {
				continue;
			}
			$eds[ $name ] = array(
				'att'    => 'id',
				'url'    => admin_url( 'post.php?post=__ID__&action=edit&gs_studio_embed=1' ),
				'newUrl' => admin_url( 'post-new.php?post_type=' . $type . '&gs_studio_embed=1' ),
				'noun'   => $noun,
			);
		}
		return $eds;
	}
);

// Colours for every part of the forms (Design Studio and the builder's colours section).
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$fields = 'input:not([type=submit]):not([type=checkbox]):not([type=radio]):not([type=hidden]),textarea,select,.chat-input';
		$btns   = '.chat-submit-btn,.chat-option-btn,button[type=submit],input[type=submit],.chat-form-submit-group button';
		$colors = array(
			'surface'  => array( __( 'Form background', 'gend-society' ), array(), array( '& :is(.chat-form-container,form){background:%c!important}' ) ),
			'header'   => array( __( 'Header', 'gend-society' ), array(), array( '& :is(.chat-header,.chat-modal-header,.chat-forms-modal-header){background:%c!important}' ) ),
			'text'     => array( __( 'Text', 'gend-society' ), array(), array( '&{color:%c}', '& :is(p,label,span,h1,h2,h3,h4,.chat-form-question,.chat-question-counter){color:%c!important}' ) ),
			'bot'      => array( __( 'Question bubbles', 'gend-society' ), array(), array( '& :is(.chat-bubble--bot,.chat-bubble--ai,.chat-message--bot .chat-bubble){background:%c!important}' ) ),
			'user'     => array( __( 'Answer bubbles', 'gend-society' ), array(), array( '& :is(.chat-bubble--user,.chat-message--user .chat-bubble){background:%c!important}' ) ),
			'field'    => array( __( 'Input fields', 'gend-society' ), array(), array( '& :is(' . $fields . '){background:%c!important}' ) ),
			'fieldtxt' => array( __( 'Input text', 'gend-society' ), array(), array( '& :is(' . $fields . '){color:%c!important}' ) ),
			'border'   => array( __( 'Borders', 'gend-society' ), array(), array( '& :is(.chat-form-container,' . $fields . ',.chat-option-btn){border-color:%c!important}' ) ),
			'accent'   => array( __( 'Buttons', 'gend-society' ), array(), array( '& :is(' . $btns . '){background:%c!important;border-color:%c!important}' ) ),
			'btntxt'   => array( __( 'Button text', 'gend-society' ), array(), array( '& :is(' . $btns . '){color:%c!important}' ) ),
			'progress' => array( __( 'Progress bar', 'gend-society' ), array(), array( '& .chat-progress-fill{background:%c!important}' ) ),
		);
		$sec    = static function ( $key, $label, $sel ) {
			return array(
				'key'       => $key,
				'label'     => $label,
				'selectors' => (array) $sel,
			);
		};
		$schema['chat_form']  = array(
			'colors'   => $colors,
			'sections' => array(
				$sec( 'header', __( 'Header', 'gend-society' ), '.chat-header' ),
				$sec( 'avatar', __( 'Avatar', 'gend-society' ), '.chat-avatar' ),
				$sec( 'progress', __( 'Progress bar', 'gend-society' ), '.chat-progress-wrapper' ),
				$sec( 'counter', __( 'Question counter', 'gend-society' ), '.chat-question-counter' ),
				$sec( 'back', __( 'Back button', 'gend-society' ), '.chat-back-btn' ),
			),
		);
		$schema['basic_form'] = array(
			'colors'   => array_intersect_key( $colors, array_flip( array( 'surface', 'text', 'field', 'fieldtxt', 'border', 'accent', 'btntxt' ) ) ),
			'sections' => array(),
		);
		return $schema;
	},
	30
);

/* ── 1. Careers & Jobs ─────────────────────────────────────────────────── */

/** [gend_careers_hero] */
function gend_society_ld_careers_hero( $atts ) {
	$a = shortcode_atts(
		array_merge(
			array(
				'kicker' => __( 'Careers at gend.me', 'gend-society' ),
				'title'  => __( 'Work with businesses building on gend.me', 'gend-society' ),
				'intro'  => __( 'Remote, flexible work on real web app projects. AI drafts the work; people make it right. Applying takes two minutes and creates your free gend.me account.', 'gend-society' ),
				'align'  => 'center',
			),
			gend_society_ld_look_defaults()
		),
		$atts,
		'gend_careers_hero'
	);
	$align = 'left' === $a['align'] ? 'text-align:left;margin-left:0' : '';
	$html  = '<header class="emc-hero"' . ( $align ? ' style="' . esc_attr( $align ) . '"' : '' ) . '>'
		. ( '' !== trim( $a['kicker'] ) ? '<span class="emc-kick">' . esc_html( $a['kicker'] ) . '</span>' : '' )
		. ( '' !== trim( $a['title'] ) ? '<h1>' . esc_html( $a['title'] ) . '</h1>' : '' )
		. ( '' !== trim( $a['intro'] ) ? '<p>' . esc_html( $a['intro'] ) . '</p>' : '' )
		. '</header>';
	return gend_society_ld_look( '<div class="emc gs-emc-part">' . $html . '</div>', $a, 'gs-dash-careers-hero' );
}

/** [gend_careers_roles] - Talk Flows postings as cards: job roles, partner programmes or both. */
function gend_society_ld_careers_roles( $atts ) {
	$a = shortcode_atts(
		array_merge(
			array(
				'type'        => 'jobs',
				'heading'     => '',
				'columns'     => 'auto',
				'show_chips'  => 'yes',
				'show_org'    => 'yes',
				'button_text' => '',
			),
			gend_society_ld_look_defaults()
		),
		$atts,
		'gend_careers_roles'
	);
	if ( ! function_exists( 'em_job_open_postings' ) || ! function_exists( 'em_job_fields' ) || ! class_exists( 'EM_Postings' ) ) {
		return '';
	}
	$cards = '';
	foreach ( em_job_open_postings() as $p ) {
		$f   = em_job_fields( $p );
		$job = ! empty( $f['job'] );
		if ( ( 'jobs' === $a['type'] && ! $job ) || ( 'partners' === $a['type'] && $job ) ) {
			continue;
		}
		$l     = EM_Postings::get_landing( $p->ID );
		$c1    = ! empty( $l['accent'] ) ? $l['accent'] : '#6366f1';
		$c2    = ! empty( $l['accent2'] ) ? $l['accent2'] : '#8b5cf6';
		$org   = 'no' !== $a['show_org'] && function_exists( 'em_posting_org' ) ? em_posting_org( $p->ID ) : null;
		$go    = '' !== trim( $a['button_text'] ) ? $a['button_text'] : ( $job ? __( 'View role and apply', 'gend-society' ) : __( 'View programme and join', 'gend-society' ) );
		$chips = 'no' !== $a['show_chips']
			? '<span class="emc-card__chips"><span>' . esc_html__( 'Free to apply', 'gend-society' ) . '</span><span>' . esc_html__( 'Takes 2 minutes', 'gend-society' ) . '</span>' . ( ! empty( $f['noDegree'] ) ? '<span>' . esc_html__( 'No degree needed', 'gend-society' ) . '</span>' : '' ) . '</span>'
			: '';
		$cards .= '<a class="emc-card" href="' . esc_url( trailingslashit( EM_Postings::landing_url( $p ) ) ) . '" style="--a:' . esc_attr( $c1 ) . ';--b:' . esc_attr( $c2 ) . ';">'
			. '<span class="emc-card__k">' . esc_html( ( $job ? __( 'Remote · Contract', 'gend-society' ) : __( 'Remote · Commission only', 'gend-society' ) ) . ( $org ? ' · ' . $org['name'] : '' ) ) . '</span>'
			. '<h3 class="emc-card__t">' . esc_html( $f['title'] ) . '</h3>'
			. '<p class="emc-card__d">' . esc_html( $f['summary'] ) . '</p>'
			. $chips
			. '<span class="emc-card__go">' . esc_html( $go ) . ' &rarr;</span></a>';
	}
	if ( '' === $cards ) {
		return '';
	}
	$heading = '' !== trim( $a['heading'] ) ? $a['heading'] : ( 'partners' === $a['type'] ? __( 'Partner programmes', 'gend-society' ) : ( 'all' === $a['type'] ? __( 'Open roles and programmes', 'gend-society' ) : __( 'Open roles', 'gend-society' ) ) );
	$cols    = in_array( $a['columns'], array( '1', '2', '3', '4' ), true ) ? 'grid-template-columns:repeat(' . (int) $a['columns'] . ',minmax(0,1fr))' : '';
	$html    = '<section class="emc-sec">' . ( 'none' !== $a['heading'] ? '<h2 class="emc-sec__h">' . esc_html( $heading ) . '</h2>' : '' )
		. '<div class="emc-grid"' . ( $cols ? ' style="' . esc_attr( $cols ) . '"' : '' ) . '>' . $cards . '</div></section>';
	return gend_society_ld_look( '<div class="emc gs-emc-part">' . $html . '</div>', $a, 'gs-dash-careers-roles' );
}

/** The careers page built from its parts (the Careers & Jobs page layout and "Make it editable"). */
function gend_society_ld_careers_blocks_markup() {
	return '<!-- wp:gend-society/live-careers-hero /-->'
		. '<!-- wp:gend-society/live-careers-roles {"atts":{"type":"jobs"}} /-->'
		. '<!-- wp:gend-society/live-careers-roles {"atts":{"type":"partners"}} /-->';
}

/* ── 2. Project dashboard blocks ───────────────────────────────────────── */

/** The custom team dashboards: id => title. */
function gend_society_ld_team_dashboards() {
	$out = array();
	foreach ( (array) get_option( 'psoo_dashboards', array() ) as $id => $d ) {
		$out[ (string) $id ] = is_array( $d ) && ! empty( $d['title'] ) ? (string) $d['title'] : (string) $id;
	}
	return $out;
}

/** [gend_team_dashboard] - one custom team dashboard (Projects › Dashboards). */
function gend_society_ld_team_dashboard( $atts ) {
	$a = shortcode_atts( array_merge( array( 'id' => '' ), gend_society_ld_look_defaults() ), $atts, 'gend_team_dashboard' );
	if ( ! shortcode_exists( 'psoo_dashboard' ) ) {
		return '';
	}
	$id = sanitize_key( $a['id'] );
	if ( '' === $id && gend_society_ld_editing() ) {
		$all = array_keys( gend_society_ld_team_dashboards() );
		$id  = $all ? $all[0] : ''; // An example, so the editor never shows an empty box.
	}
	if ( '' === $id ) {
		return '';
	}
	$dash = function_exists( 'psoo_dash_get' ) ? psoo_dash_get( $id ) : null;
	if ( $dash && gend_society_ld_editing() && function_exists( 'gend_society_ldp_expand' ) && function_exists( 'psoo_dash_render' ) ) {
		foreach ( $dash['sections'] as $i => $s ) {
			$dash['sections'][ $i ]['content'] = gend_society_ldp_expand( $s['content'] );
		}
		return gend_society_ld_look( psoo_dash_render( $dash ), $a, 'gs-dash-team' );
	}
	return gend_society_ld_look( do_shortcode( '[psoo_dashboard id="' . esc_attr( $id ) . '"]' ), $a, 'gs-dash-team' );
}

/** [gend_group_app] - one group app section (endpoint) for the group being viewed. */
function gend_society_ld_group_app( $atts ) {
	$a = shortcode_atts( array_merge( array( 'endpoint' => 'proposals' ), gend_society_ld_look_defaults() ), $atts, 'gend_group_app' );
	$slug = sanitize_key( $a['endpoint'] );
	if ( '' === $slug || ! WP_Block_Type_Registry::get_instance()->is_registered( 'gdc-blocks/endpoint-panel' ) ) {
		return '';
	}
	$prev = gend_society_ld_demo_group_start();
	ob_start(); // Some app sections print their HTML instead of returning it.
	try {
		$html = render_block(
			array(
				'blockName'    => 'gdc-blocks/endpoint-panel',
				'attrs'        => array( 'slug' => $slug ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	} finally {
		$printed = (string) ob_get_clean();
		gend_society_ld_demo_group_end( $prev );
	}
	$html = $printed . $html;
	if ( '' === trim( wp_strip_all_tags( preg_replace( '#<(script|style)\b.*?</\1>#is', '', (string) $html ) ) ) && gend_society_ld_editing() ) {
		$html = '<div class="gs-field-note">' . esc_html__( 'This app section shows here on a group page.', 'gend-society' ) . '</div>';
	}
	return gend_society_ld_look( (string) $html, $a, 'gs-dash-group-app' );
}

/** Editors with no group being viewed: an example group of yours is the current group for this render. */
function gend_society_ld_demo_group_start() {
	if ( ! gend_society_ld_editing() || ! function_exists( 'buddypress' ) || ! function_exists( 'bp_get_current_group_id' ) || bp_get_current_group_id() || ! function_exists( 'gend_society_pv_group_id' ) ) {
		return null;
	}
	$gid = (int) gend_society_pv_group_id( 0 );
	$bp  = buddypress();
	if ( ! $gid || empty( $bp->groups ) || ! function_exists( 'groups_get_group' ) ) {
		return null;
	}
	$prev                       = isset( $bp->groups->current_group ) ? $bp->groups->current_group : false;
	$bp->groups->current_group  = groups_get_group( $gid );
	return $prev;
}
function gend_society_ld_demo_group_end( $prev ) {
	if ( null === $prev || ! function_exists( 'buddypress' ) ) {
		return;
	}
	$bp = buddypress();
	if ( false === $prev ) {
		unset( $bp->groups->current_group );
	} else {
		$bp->groups->current_group = $prev;
	}
}

/**
 * One tab panel of a tabbed dashboard, on its own: its styles and scripts, its outer wrapper, and the panel
 * (shown open).
 *
 * @param string $tag     Dashboard shortcode.
 * @param string $view    Panel data-view.
 * @param string $wrapper Class the outer wrapper carries.
 * @return string
 */
function gend_society_ld_panel( $tag, $view, $wrapper ) {
	if ( ! shortcode_exists( $tag ) || ! function_exists( 'gend_society_sb_element' ) ) {
		return '';
	}
	static $cache = array();
	if ( ! isset( $cache[ $tag ] ) ) {
		$GLOBALS['gend_society_scx_off'] = true;
		$cache[ $tag ]                   = (string) do_shortcode( '[' . $tag . ']' );
		$GLOBALS['gend_society_scx_off'] = false;
	}
	$html = $cache[ $tag ];
	if ( ! preg_match( '#<section\b[^>]*\bpsoo-pm-panel\b[^>]*data-view="' . preg_quote( $view, '#' ) . '"[^>]*>#', $html, $m ) ) {
		return '';
	}
	$el = gend_society_sb_element( $html, substr( $m[0], 1 ) ); // The helper finds the element from text inside its opening tag.
	if ( ! $el ) {
		return '';
	}
	$panel = substr( $html, $el[0], $el[1] - $el[0] );
	$panel = preg_replace( '#class="([^"]*\bpsoo-pm-panel\b)(?![^"]*\bis-active\b)#', 'class="$1 is-active', $panel, 1 );
	$panel = preg_replace( '#^(<section\b[^>]*?)\shidden(?=[\s>])#', '$1', $panel, 1 );
	$panel = preg_replace( '#^(<section\b[^>]*?)aria-hidden="true"#', '$1aria-hidden="false"', $panel, 1 );
	$open  = preg_match( '#<div\b[^>]*class="[^"]*\b' . preg_quote( $wrapper, '#' ) . '\b[^"]*"[^>]*>#', $html, $w ) ? $w[0] : '<div class="' . esc_attr( $wrapper ) . '">';
	preg_match_all( '#<(style|script)\b[^>]*>.*?</\1>#is', $html, $assets );
	return implode( '', $assets[0] ) . $open . $panel . '</div>';
}

/** [gend_vendor_section] */
function gend_society_ld_vendor_section( $atts ) {
	$a = shortcode_atts( array_merge( array( 'tab' => 'projects' ), gend_society_ld_look_defaults() ), $atts, 'gend_vendor_section' );
	$html = function_exists( 'gend_society_ldp_panel' ) ? gend_society_ldp_panel( 'vendor', sanitize_key( $a['tab'] ) ) : gend_society_ld_panel( 'psoo_vendor_dashboard', sanitize_key( $a['tab'] ), 'psoo-pm-dashboard' );
	return gend_society_ld_look( $html, $a, 'gs-dash-vendor' );
}

/** [gend_pm_section] */
function gend_society_ld_pm_section( $atts ) {
	$a = shortcode_atts( array_merge( array( 'tab' => 'apps' ), gend_society_ld_look_defaults() ), $atts, 'gend_pm_section' );
	$html = function_exists( 'gend_society_ldp_panel' ) ? gend_society_ldp_panel( 'pm', sanitize_key( $a['tab'] ) ) : gend_society_ld_panel( 'psoo_project_manager_groups', sanitize_key( $a['tab'] ), 'psoo-pm-dashboard' );
	return gend_society_ld_look( $html, $a, 'gs-dash-pm' );
}

/* ── Registration ──────────────────────────────────────────────────────── */

/** tag => [ block slug, label, description, category ]. */
function gend_society_ld_defs() {
	return array(
		'gend_careers_hero'   => array( 'careers-hero', __( 'Careers Hero', 'gend-society' ), __( 'The careers page heading: kicker, title and introduction.', 'gend-society' ), 'gend-careers' ),
		'gend_careers_roles'  => array( 'careers-roles', __( 'Open Roles', 'gend-society' ), __( 'Talk Flows postings as cards: job roles, partner programmes or both.', 'gend-society' ), 'gend-careers' ),
		'chat_form'           => array( 'talk-flows-chat-form', __( 'Talk Flows Chat Form', 'gend-society' ), __( 'A Talk Flows chat form (choose which).', 'gend-society' ), 'gend-careers' ),
		'basic_form'          => array( 'talk-flows-form', __( 'Talk Flows Form', 'gend-society' ), __( 'A Talk Flows form (choose which).', 'gend-society' ), 'gend-careers' ),
		'gend_team_dashboard' => array( 'team-dashboard', __( 'Team Dashboard', 'gend-society' ), __( 'One custom team dashboard from Projects › Dashboards (choose which).', 'gend-society' ), 'gend-dashboards' ),
		'gend_group_app'      => array( 'group-app-section', __( 'Group App Section', 'gend-society' ), __( 'One group app section - Home, Projects, Hosting, Business Plan, Members... (choose which).', 'gend-society' ), 'gend-dashboards' ),
		'gend_vendor_section' => array( 'vendor-section', __( 'Vendor Dashboard Section', 'gend-society' ), __( 'One tab of the vendor dashboard on its own (Active Projects, Open, Applied or Completed Contracts).', 'gend-society' ), 'gend-dashboards' ),
		'gend_pm_section'     => array( 'pm-section', __( 'Project Manager Section', 'gend-society' ), __( 'One tab of the project manager dashboard on its own (Accounts, Proposals, Active Contracts or Unassigned).', 'gend-society' ), 'gend-dashboards' ),
	);
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_careers_hero', 'gend_society_ld_careers_hero' );
		add_shortcode( 'gend_careers_roles', 'gend_society_ld_careers_roles' );
		add_shortcode( 'gend_team_dashboard', 'gend_society_ld_team_dashboard' );
		add_shortcode( 'gend_group_app', 'gend_society_ld_group_app' );
		add_shortcode( 'gend_vendor_section', 'gend_society_ld_vendor_section' );
		add_shortcode( 'gend_pm_section', 'gend_society_ld_pm_section' );
	},
	5
);

add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		foreach ( gend_society_ld_defs() as $tag => $d ) {
			if ( shortcode_exists( $tag ) ) {
				$blocks[ $d[0] ] = array(
					'tag'      => $tag,
					'category' => $d[3],
				);
			}
		}
		return $blocks;
	}
);
add_filter(
	'block_categories_all',
	static function ( $cats ) {
		$have = wp_list_pluck( $cats, 'slug' );
		foreach ( array(
			'gend-careers'    => __( 'Careers & Jobs', 'gend-society' ),
			'gend-dashboards' => __( 'Dashboard blocks', 'gend-society' ),
		) as $slug => $title ) {
			if ( ! in_array( $slug, $have, true ) ) {
				$cats[] = array(
					'slug'  => $slug,
					'title' => $title,
					'icon'  => null,
				);
			}
		}
		return $cats;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		foreach ( gend_society_ld_defs() as $tag => $d ) {
			$info[ $tag ] = array_merge(
				isset( $info[ $tag ] ) ? (array) $info[ $tag ] : array(),
				array(
					'label'       => $d[1],
					'description' => $d[2],
				)
			);
			$info[ $tag ] += array(
				'shows'    => array(),
				'audience' => '',
			);
		}
		return $info;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$roles = function_exists( 'gend_society_lbsite_roles_generic' ) ? gend_society_lbsite_roles_generic() : array();
		foreach ( array_keys( gend_society_ld_defs() ) as $tag ) {
			if ( ! isset( $schema[ $tag ] ) ) {
				$schema[ $tag ] = array( 'colors' => $roles );
			}
		}
		return $schema;
	},
	20
);

// Choices for the Layout settings (dropdowns instead of text boxes).
add_filter(
	'gend_society_lb_att_options',
	static function ( $opts ) {
		$look = array(
			'card'      => array( array( 'none', __( 'None', 'gend-society' ) ), array( 'glass', __( 'Glass card', 'gend-society' ) ), array( 'solid', __( 'Solid card', 'gend-society' ) ), array( 'outline', __( 'Outline', 'gend-society' ) ) ),
			'hover'     => array( array( 'none', __( 'None', 'gend-society' ) ), array( 'lift', __( 'Lift', 'gend-society' ) ), array( 'glow', __( 'Glow', 'gend-society' ) ) ),
			'animation' => array( array( 'none', __( 'None', 'gend-society' ) ), array( 'fade', __( 'Fade in', 'gend-society' ) ), array( 'fade-up', __( 'Fade up', 'gend-society' ) ), array( 'zoom-in', __( 'Zoom in', 'gend-society' ) ), array( 'slide-left', __( 'Slide from the right', 'gend-society' ) ), array( 'slide-right', __( 'Slide from the left', 'gend-society' ) ) ),
		);
		foreach ( array_keys( gend_society_ld_defs() ) as $tag ) {
			$opts[ $tag ] = isset( $opts[ $tag ] ) ? array_merge( $look, $opts[ $tag ] ) : $look;
		}
		foreach ( array( 'chat_form', 'basic_form' ) as $ft ) {
			$opts[ $ft ]['align']        = array( array( 'center', __( 'Centred', 'gend-society' ) ), array( 'left', __( 'Left', 'gend-society' ) ), array( 'right', __( 'Right', 'gend-society' ) ) );
			$opts[ $ft ]['button_width'] = array( array( 'auto', __( 'Fits its text', 'gend-society' ) ), array( 'full', __( 'Full width', 'gend-society' ) ) );
			$opts[ $ft ]['shadow']       = array( array( 'default', __( 'As designed', 'gend-society' ) ), array( 'none', __( 'None', 'gend-society' ) ), array( 'soft', __( 'Soft', 'gend-society' ) ), array( 'strong', __( 'Strong', 'gend-society' ) ) );
		}
		$opts['gend_careers_hero']['align']   = array( array( 'center', __( 'Centred', 'gend-society' ) ), array( 'left', __( 'Left', 'gend-society' ) ) );
		$opts['gend_careers_roles']['type']    = array( array( 'jobs', __( 'Job roles', 'gend-society' ) ), array( 'partners', __( 'Partner programmes', 'gend-society' ) ), array( 'all', __( 'Both', 'gend-society' ) ) );
		$opts['gend_careers_roles']['columns'] = array( array( 'auto', __( 'Automatic', 'gend-society' ) ), array( '1', '1' ), array( '2', '2' ), array( '3', '3' ), array( '4', '4' ) );
		$dash                                  = array();
		foreach ( gend_society_ld_team_dashboards() as $id => $title ) {
			$dash[] = array( (string) $id, $title );
		}
		$opts['gend_team_dashboard']['id'] = $dash;
		$eps                               = array();
		foreach ( function_exists( 'gdc_gs_endpoints' ) ? gdc_gs_endpoints() : array() as $slug => $label ) {
			$eps[] = array( (string) $slug, wp_strip_all_tags( (string) $label ) );
		}
		$opts['gend_group_app']['endpoint'] = $eps;
		$opts['gend_vendor_section']['tab'] = array( array( 'projects', __( 'Active Projects', 'gend-society' ) ), array( 'open-contracts', __( 'Open Contracts', 'gend-society' ) ), array( 'applied-contracts', __( 'Applied Contracts', 'gend-society' ) ), array( 'completed-contracts', __( 'Completed Contracts', 'gend-society' ) ) );
		$opts['gend_pm_section']['tab']     = array( array( 'apps', __( 'Accounts', 'gend-society' ) ), array( 'rfp', __( 'Requests for Proposal', 'gend-society' ) ), array( 'tasks', __( 'Active Contracts', 'gend-society' ) ), array( 'unassigned', __( 'Unassigned', 'gend-society' ) ) );
		foreach ( array( 'chat_form', 'basic_form' ) as $type ) {
			$forms = array();
			foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 50, 'orderby' => 'title', 'order' => 'ASC' ) ) as $f ) {
				$forms[] = array( (string) $f->ID, $f->post_title ? $f->post_title : '#' . $f->ID );
			}
			$opts[ $type ]['id'] = $forms;
		}
		return $opts;
	}
);

// "Make it editable" in the builder: the one-piece careers widget becomes its parts.
add_filter(
	'gend_society_lf_layouts_extra',
	static function ( $layouts ) {
		// Project dashboards in one piece become their parts: each tab its own section block, the team dashboard its picker block.
		$tabs = static function ( $slug, $keys ) {
			$out = '';
			foreach ( $keys as $k ) {
				$out .= '<div data-gs-live-block="gend-society/live-' . $slug . '" data-gs-attrs=\'{"atts":{"tab":"' . $k . '"}}\'></div>';
			}
			return $out;
		};
		$layouts['gend-society/live-vendor-dashboard']  = $tabs( 'vendor-section', array( 'projects', 'open-contracts', 'applied-contracts', 'completed-contracts' ) );
		$layouts['gend-society/live-pm-groups']         = $tabs( 'pm-section', array( 'apps', 'rfp', 'tasks', 'unassigned' ) );
		$layouts['gend-society/live-project-dashboard'] = '<div data-gs-live-block="gend-society/live-team-dashboard"></div>';
		$layouts['gend-society/live-job-listings'] = '<div data-gs-live-block="gend-society/live-careers-hero"></div>'
			. '<div data-gs-live-block="gend-society/live-careers-roles" data-gs-attrs=\'{"atts":{"type":"jobs"}}\'></div>'
			. '<div data-gs-live-block="gend-society/live-careers-roles" data-gs-attrs=\'{"atts":{"type":"partners"}}\'></div>';
		return $layouts;
	}
);

// Careers styles (the Talk Flows sheet only loads on pages with the old shortcode) and the look/animations.
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_register_style( 'gend-society-live-dashboards', false, array(), GEND_SOCIETY_VERSION );
		wp_add_inline_style(
			'gend-society-live-dashboards',
			'.gs-tf-form{width:100%}.gs-tf-form.has-tf-w{max-width:var(--tf-w)}.gs-tf-form--center{margin-inline:auto}.gs-tf-form--right{margin-left:auto}'
			. '.gs-tf-form.has-tf-w :is(.chat-form-container,form){max-width:none!important;width:100%!important}'
			. '.gs-tf-form.has-tf-pad :is(.chat-form-container,form){padding:var(--tf-pad)!important}.gs-tf-form.has-tf-fs :is(.chat-form-container,form){font-size:var(--tf-fs)!important}'
			. '.gs-tf-form.has-tf-ir :is(input:not([type=submit]):not([type=checkbox]):not([type=radio]),textarea,select,.chat-input){border-radius:var(--tf-ir)!important}'
			. '.gs-tf-form.has-tf-br :is(.chat-submit-btn,.chat-option-btn,button[type=submit],input[type=submit]){border-radius:var(--tf-br)!important}'
			. '.gs-tf-form.has-tf-mh .chat-messages{height:var(--tf-mh)!important;max-height:var(--tf-mh)!important}'
			. '.gs-tf-form.has-tf-fullbtn :is(.chat-submit-btn,button[type=submit],input[type=submit]){width:100%!important}'
			. '.gs-tf-form.has-tf-shadow-none :is(.chat-form-container,form){box-shadow:none!important}.gs-tf-form.has-tf-shadow-soft :is(.chat-form-container,form){box-shadow:0 10px 30px rgba(0,0,0,.25)!important}.gs-tf-form.has-tf-shadow-strong :is(.chat-form-container,form){box-shadow:0 24px 70px rgba(0,0,0,.5)!important}'
			. '.gs-emc-part.emc{padding:0;max-width:1180px}.gs-emc-part .emc-hero{margin-bottom:0}.gs-emc-part .emc-sec{margin-top:0}'
			. '.emc{max-width:1180px;margin:0 auto;font-family:Inter,system-ui,sans-serif;color:#e2e8f0;box-sizing:border-box}.emc *{box-sizing:border-box}'
			. '.emc-hero{text-align:center;max-width:780px;margin:0 auto}.emc-kick{display:inline-block;margin-bottom:14px;padding:6px 14px;border-radius:999px;border:1px solid rgba(95,227,208,.4);color:#5fe3d0;font-size:.74rem;font-weight:800;letter-spacing:2px;text-transform:uppercase}'
			. '.emc-hero h1{margin:0 0 14px;color:#fff;font-size:clamp(1.9rem,4vw,3rem);line-height:1.12;letter-spacing:-.02em}.emc-hero p{margin:0;color:#94a3b8;font-size:1.08rem;line-height:1.65}'
			. '.emc-sec__h{margin:0 0 16px!important;color:#cbd5e1!important;font-size:.8rem!important;font-weight:800;letter-spacing:2px;text-transform:uppercase}'
			. '.emc-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:18px}'
			. '.emc-card{position:relative;display:flex;flex-direction:column;gap:12px;padding:26px 26px 24px;border-radius:22px;text-decoration:none!important;color:#e2e8f0!important;overflow:hidden;border:1px solid rgba(255,255,255,.09);background:radial-gradient(420px 180px at 0% 0%,color-mix(in srgb,var(--a) 22%,transparent),transparent 70%),#0b0f1c;transition:transform .25s ease,border-color .25s ease,box-shadow .25s ease}'
			. '.emc-card:hover{transform:translateY(-4px);border-color:color-mix(in srgb,var(--a) 60%,transparent);box-shadow:0 22px 50px -26px var(--a)}'
			. '.emc-card__k{color:var(--a);font-size:.74rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase}.emc-card__t{margin:0!important;color:#fff!important;font-size:1.5rem!important;line-height:1.2}.emc-card__d{margin:0!important;color:#94a3b8!important;line-height:1.6;flex:1}'
			. '.emc-card__chips{display:flex;flex-wrap:wrap;gap:6px}.emc-card__chips span{padding:4px 10px;border-radius:999px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);color:#cbd5e1;font-size:.76rem;font-weight:600}.emc-card__go{margin-top:4px;color:#fff;font-weight:800}'
			// Look.
			. '.gs-dash{--gs-dash-radius:20px;position:relative}.gs-dash--card-glass,.gs-dash--card-solid,.gs-dash--card-outline{padding:clamp(16px,2.4vw,28px);border-radius:var(--gs-dash-radius)}'
			. '.gs-dash--card-glass{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px)}'
			. '.gs-dash--card-solid{background:#0e111a;border:1px solid rgba(255,255,255,.06)}.gs-dash--card-outline{border:1px solid color-mix(in srgb,var(--wp--preset--color--brand-primary,#b608c9) 45%,transparent)}'
			. '.gs-dash--hover-lift,.gs-dash--hover-glow{transition:transform .3s ease,box-shadow .3s ease}.gs-dash--hover-lift:hover{transform:translateY(-6px);box-shadow:0 24px 48px -24px rgba(0,0,0,.6)}'
			. '.gs-dash--hover-glow:hover{box-shadow:0 0 0 1px color-mix(in srgb,var(--wp--preset--color--brand-primary,#b608c9) 50%,transparent),0 18px 60px -20px var(--wp--preset--color--brand-primary,#b608c9)}'
			// Animations: only once the script has marked the page (editors run no page scripts, so they show everything).
			. 'html.gs-anim-on [data-gs-anim]:not(.is-in),html.gs-anim-on .gs-stg:not(.is-in){opacity:0}'
			. 'html.gs-anim-on [data-gs-anim]{transition:opacity .7s ease,transform .7s cubic-bezier(.2,.7,.2,1)}'
			. 'html.gs-anim-on [data-gs-anim="fade-up"]:not(.is-in){transform:translateY(28px)}html.gs-anim-on [data-gs-anim="zoom-in"]:not(.is-in){transform:scale(.94)}'
			. 'html.gs-anim-on [data-gs-anim="slide-left"]:not(.is-in){transform:translateX(40px)}html.gs-anim-on [data-gs-anim="slide-right"]:not(.is-in){transform:translateX(-40px)}'
			. 'html.gs-anim-on .gs-stg{transition:opacity .6s ease,transform .6s ease}html.gs-anim-on .gs-stg:not(.is-in){transform:translateY(16px)}'
			. '@media (prefers-reduced-motion:reduce){html.gs-anim-on [data-gs-anim],html.gs-anim-on .gs-stg{opacity:1!important;transform:none!important;transition:none!important}}'
		);
		wp_enqueue_style( 'gend-society-live-dashboards' );
		wp_register_script( 'gend-society-live-dashboards', false, array(), GEND_SOCIETY_VERSION, true );
		wp_add_inline_script(
			'gend-society-live-dashboards',
			'(function(){var els=document.querySelectorAll("[data-gs-anim],[data-gs-stagger]");if(!els.length||!("IntersectionObserver" in window)){return;}if(window.matchMedia&&matchMedia("(prefers-reduced-motion: reduce)").matches){return;}document.documentElement.classList.add("gs-anim-on");var io=new IntersectionObserver(function(es){es.forEach(function(e){if(!e.isIntersecting){return;}var el=e.target;io.unobserve(el);var d=parseInt(el.getAttribute("data-gs-delay")||"0",10);setTimeout(function(){el.classList.add("is-in");[].forEach.call(el.querySelectorAll(".gs-stg"),function(c,i){setTimeout(function(){c.classList.add("is-in");},110*i);});},d);});},{threshold:.15});[].forEach.call(els,function(el){if(el.hasAttribute("data-gs-stagger")){[].slice.call(el.querySelectorAll(".emc-card,[class*=\"-card\"]:not([class*=\"__\"]),[class*=\"-item\"]:not([class*=\"__\"])"),0,40).forEach(function(c){c.classList.add("gs-stg");});}io.observe(el);});})();'
		);
		wp_enqueue_script( 'gend-society-live-dashboards' );
	}
);
