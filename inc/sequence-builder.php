<?php
/**
 * The sequence builder (Members Hub Sequences, leo sequences-ui.php: the sequence cards, New sequence, Manage
 * workspace and task popups) styled and reworded from the Design Studio (owner 2026-12-01: "It should be able to edit
 * and customize the sequence builder").
 *
 * - One site-wide style, Design Studio › Store › Project Pages › Sequence builder: colour roles, parts to hide,
 *   renamed wording and extra CSS. It applies wherever sequences show (projects dashboard Sequences tab, group
 *   Members Hub, profile board) and to every sequence popup: they sit inside .aipa-seq, even once the sequence
 *   script moves them to the end of the page.
 * - Wording is applied to the server-rendered markup (filter aipa_seq_render_html in leo).
 * - The popups' quick style (width, corners, backdrop, animation) sits with the other Projects popups.
 * - Sequences block ([gend_sequences]): a group's sequence board on any page, with its own colours and Buttons &
 *   motion on top of the site style.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_SB_TAG = 'gend_sequences';

add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$c   = static function ( $label, $vars, $rule = '' ) {
			return array( $label, (array) $vars, '' !== $rule ? array( $rule ) : array() );
		};
		$sec = static function ( $key, $label, $sel ) {
			return array( 'key' => $key, 'label' => $label, 'selectors' => (array) $sel );
		};
		$schema[ GEND_SOCIETY_SB_TAG ] = array(
			'textNodes' => true,
			'colors'    => array(
				'accent'  => $c( __( 'Accent', 'gend-society' ), array( '--seq-accent', '--glow' ) ),
				'text'    => $c( __( 'Text', 'gend-society' ), array( '--ink' ), '&,& :is(p,li,label,td){color:%c!important}' ),
				'muted'   => $c( __( 'Muted text', 'gend-society' ), array( '--muted' ), '& :is(.aipa-seq-field__hint,.aipa-seq-card__subtitle,.aipa-seq-detail__desc){color:%c!important}' ),
				'heading' => $c( __( 'Headings and names', 'gend-society' ), array(), '& :is(h1,h2,h3,h4,.aipa-seq-card__name,.aipa-seq-inline-card__title,.aipa-seq-task-row__title){color:%c!important}' ),
				'card'    => $c( __( 'Sequence cards', 'gend-society' ), array( '--glass-bg-strong' ), '& :is(.aipa-seq-card,.aipa-seq-inline-card,.aipa-seq-empty,.aipa-seq-notice,.aipa-seq-add-card){background:%c!important}' ),
				'popup'   => $c( __( 'Popup background', 'gend-society' ), array(), '& .aipa-modal__panel{background:%c!important}' ),
				'ptitle'  => $c( __( 'Popup titles', 'gend-society' ), array(), '& .aipa-modal__head :is(h2,h3){color:%c!important}' ),
				'task'    => $c( __( 'Task rows', 'gend-society' ), array(), '& :is(.aipa-seq-task-row,.aipa-seq-prompt-row){background:%c!important}' ),
				'label'   => $c( __( 'Field labels', 'gend-society' ), array(), '& :is(.aipa-seq-field__label,.aipa-seq-add-task__kinds-label,.aipa-cf-subhead){color:%c!important}' ),
				'field'   => $c( __( 'Field background', 'gend-society' ), array( '--field-bg' ), '& :is(input[type=text],input[type=number],input[type=search],input:not([type]),textarea,select){background:%c!important}' ),
				'fieldtx' => $c( __( 'Field text', 'gend-society' ), array(), '& :is(input[type=text],input[type=number],input[type=search],input:not([type]),textarea,select){color:%c!important}' ),
				'primary' => $c( __( 'Main buttons', 'gend-society' ), array(), '& :is(.button-primary,.aipa-seq-segmented__opt.is-active){background:%c!important;border-color:%c!important}' ),
				'primtx'  => $c( __( 'Main button text', 'gend-society' ), array(), '& .button-primary{color:%c!important}' ),
				'button'  => $c( __( 'Other buttons', 'gend-society' ), array(), '& .button:not(.button-primary):not(.aipa-gs-btn--danger){background:%c!important;border-color:%c!important}' ),
				'price'   => $c( __( 'Prices and figures', 'gend-society' ), array(), '& :is(.aipa-seq-task-row__price,.aipa-seq-model-cost,.aipa-seq-stat__num){color:%c!important}' ),
				'border'  => $c( __( 'Borders', 'gend-society' ), array( '--glass-border', '--field-border' ), '& :is(.aipa-seq-card,.aipa-seq-inline-card,.aipa-modal__panel,.aipa-seq-task-row,.aipa-modal__head){border-color:%c!important}' ),
			),
			'sections'  => array(
				$sec( 'stats', __( 'Figures on the cards', 'gend-society' ), '.aipa-seq-stat' ),
				$sec( 'search', __( 'Search box', 'gend-society' ), '.aipa-seq-search' ),
				$sec( 'topup', __( 'Top up menu', 'gend-society' ), array( '.aipa-seq-topup', '.aipa-seq-topup__menu' ) ),
				$sec( 'device', __( 'Device status', 'gend-society' ), '.aipa-seq-device-status' ),
				$sec( 'cost', __( 'Model cost notes', 'gend-society' ), '.aipa-seq-model-cost' ),
				$sec( 'runs', __( 'Run links', 'gend-society' ), '.aipa-seq-runs__links' ),
				$sec( 'hints', __( 'Field hints', 'gend-society' ), array( '.aipa-seq-field__hint', '.aipa-cf-hint' ) ),
			),
		);
		return $schema;
	},
	50
);

/* ── Site-wide: the style on every sequence board and popup ───────────── */

/** The site style as CSS scoped to .aipa-seq (colours, hidden parts, motion, extra CSS). */
function gend_society_sb_css() {
	if ( ! function_exists( 'gend_society_scx_get' ) || ! function_exists( 'gend_society_scx_render' ) ) {
		return '';
	}
	$all = get_option( GEND_SOCIETY_SCX_OPTION, array() );
	if ( empty( $all[ GEND_SOCIETY_SB_TAG ] ) ) {
		return '';
	}
	$s          = gend_society_scx_get( GEND_SOCIETY_SB_TAG );
	$s['texts'] = array(); // Wording is applied to the markup (below).
	$html       = gend_society_scx_render( '<i></i>', GEND_SOCIETY_SB_TAG, $s, 'aipa-seq' );
	return preg_match( '#<style>(.*?)</style>#s', $html, $m ) ? $m[1] : '';
}

foreach ( array( 'wp_head', 'admin_head' ) as $gend_society_sb_hook ) {
	add_action(
		$gend_society_sb_hook,
		static function () {
			// The board can be lazy-loaded into any dashboard, so the style is on every page while one is saved.
			$css = gend_society_sb_css();
			if ( '' !== $css ) {
				echo '<style id="gend-society-sequence-builder">' . $css . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput -- sanitised in gend_society_scx_sanitize().
			}
		},
		40
	);
}

/**
 * Renamed wording in sequence markup: text between tags and field placeholders, never inside scripts, styles or
 * text areas (members' own prompts).
 *
 * @param string $html  Markup.
 * @param array  $texts Original => new.
 * @return string
 */
function gend_society_sb_words( $html, array $texts ) {
	if ( ! $texts || ! is_string( $html ) || '' === $html ) {
		return $html;
	}
	$keep = array();
	$html = preg_replace_callback(
		'#<(script|style|textarea)\b.*?</\1>#is',
		static function ( $m ) use ( &$keep ) {
			$keep[] = $m[0];
			return "\x03" . ( count( $keep ) - 1 ) . "\x03";
		},
		$html
	);
	$html = preg_replace_callback(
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
		$html
	);
	return preg_replace_callback(
		"#\x03(\d+)\x03#",
		static function ( $m ) use ( $keep ) {
			return $keep[ (int) $m[1] ];
		},
		$html
	);
}

add_filter(
	'aipa_seq_render_html',
	static function ( $html ) {
		if ( ! empty( $GLOBALS['gend_society_scx_off'] ) || ! function_exists( 'gend_society_scx_get' ) ) {
			return $html; // The Studio lists the wording as written.
		}
		$all = get_option( GEND_SOCIETY_SCX_OPTION, array() );
		if ( empty( $all[ GEND_SOCIETY_SB_TAG ]['texts'] ) ) {
			return $html;
		}
		return gend_society_sb_words( $html, (array) $all[ GEND_SOCIETY_SB_TAG ]['texts'] );
	}
);

/* ── The Sequences block ───────────────────────────────────────────────── */

/**
 * [gend_sequences group=""] - a group's sequence board (the group being shown, or the one given).
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_society_sb_board( $atts = array() ) {
	$a       = shortcode_atts( array( 'group' => '' ), $atts, GEND_SOCIETY_SB_TAG );
	$editing = function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing();
	$hold    = static function ( $msg ) use ( $editing ) {
		return $editing ? '<div class="gdc-ps-placeholder"><strong>' . esc_html__( 'Sequences', 'gend-society' ) . '</strong><span>' . esc_html( $msg ) . '</span></div>' : '';
	};
	if ( ! function_exists( 'aipa_seq_render_group_workspaces' ) || ! function_exists( 'groups_get_group' ) ) {
		return $hold( __( 'Sequences need the Leo and social network plugins.', 'gend-society' ) );
	}
	$uid = get_current_user_id();
	$gid = (int) $a['group'];
	if ( ! $gid && function_exists( 'bp_get_current_group_id' ) ) {
		$gid = (int) bp_get_current_group_id();
	}
	if ( ! $gid && $editing && function_exists( 'gend_society_pv_group_id' ) ) {
		$gid = (int) gend_society_pv_group_id( 0 );
	}
	$group = $gid ? groups_get_group( $gid ) : null;
	if ( ! $uid || ! $group || empty( $group->id ) ) {
		return $hold( __( 'A group’s sequences show here on its pages (or pick a group in the block settings).', 'gend-society' ) );
	}
	// Members of the group, and site moderators, only: sequences hold the group's prompts.
	$can_write = function_exists( 'psoo_user_can_edit_group_sequences' ) && psoo_user_can_edit_group_sequences( $uid, $gid );
	if ( ! $can_write && ! groups_is_user_member( $uid, $gid ) && ! current_user_can( 'bp_moderate' ) ) {
		return '';
	}
	$here = home_url( add_query_arg( array() ) );
	return aipa_seq_render_group_workspaces(
		$gid,
		array(
			'can_write'               => $can_write,
			'has_membership'          => function_exists( 'psoo_group_has_active_membership' ) && psoo_group_has_active_membership( $gid ),
			'price_unit'              => 'tokens',
			'return_url'              => esc_url_raw( $here ),
			'allow_chatflow_triggers' => true,
		)
	);
}

add_action(
	'init',
	static function () {
		add_shortcode( GEND_SOCIETY_SB_TAG, 'gend_society_sb_board' );
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		$blocks['sequences'] = array( 'tag' => GEND_SOCIETY_SB_TAG, 'category' => 'gend-sales' );
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		$info[ GEND_SOCIETY_SB_TAG ] = array(
			'label'       => __( 'Sequences', 'gend-society' ),
			'description' => __( 'A group’s sequence builder: its sequence cards, New sequence and the Manage and task popups.', 'gend-society' ),
			'shows'       => array(),
			'audience'    => '',
		);
		return $info;
	}
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		return GEND_SOCIETY_SB_TAG === $tag ? array( array( 'name' => 'group', 'default' => '' ) ) : $atts;
	},
	10,
	2
);

/* ── Design Studio › Project Pages ─────────────────────────────────────── */

// The sequence popups with the other Projects popups (quick style).
add_filter(
	'gend_society_db_popup_defs',
	static function ( $defs ) {
		$base                = isset( $defs['task']['values'] ) ? $defs['task']['values'] : array();
		$defs['sequences'] = array(
			'title'    => __( 'Sequence popups', 'gend-society' ),
			'about'    => __( 'New sequence, Manage sequence and the sequence task popups.', 'gend-society' ),
			'root'     => '.aipa-seq .aipa-modal',
			'backdrop' => '.aipa-seq .aipa-modal__backdrop',
			'box'      => '.aipa-seq .aipa-modal__panel',
			'values'   => $base,
		);
		return $defs;
	}
);

add_filter(
	'gend_society_dp_area_data',
	static function ( $out, $key ) {
		if ( 'projects' === $key && shortcode_exists( GEND_SOCIETY_SB_TAG ) && function_exists( 'aipa_seq_render_group_workspaces' ) ) {
			$out['sequences'] = GEND_SOCIETY_SB_TAG;
		}
		return $out;
	},
	20,
	2
);
