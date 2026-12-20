<?php
/**
 * Tabbed project dashboards (vendor, project manager) as separate blocks.
 *
 * [psoo_vendor_dashboard] and [psoo_project_manager_groups] each draw a heading, a tab bar, tab panels and
 * hidden popups as one piece. Here they are cut from one render into blocks with their own settings:
 *   [gend_dash_hero for="vendor"]          the heading (title and intro are settings)
 *   [gend_dash_tabs for="vendor"]          the tab bar (Design Studio tab order, names and hidden tabs apply);
 *                                          it also carries the dashboard's popups once per page
 *   [gend_vendor_section tab="…"] / [gend_pm_section tab="…"]   one panel each (inc/live-dashboards.php)
 *   [gend_dash_kpis for="pm"]              the project manager's KPI cards
 * On the front end the tab bar shows one section at a time; in the editors every section shows, so each
 * can be edited. Styles and scripts are printed once per page, whichever block comes first.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tabbed dashboards: key => [ shortcode, wrapper class, label ].
 *
 * @return array
 */
function gend_society_ldp_dashboards() {
	return array(
		'vendor' => array( 'psoo_vendor_dashboard', 'psoo-pm-dashboard', __( 'Vendor dashboard', 'gend-society' ) ),
		'pm'     => array( 'psoo_project_manager_groups', 'psoo-pm-dashboard', __( 'Project manager dashboard', 'gend-society' ) ),
	);
}

/**
 * Bounds [start, end) of the first element whose opening tag matches $class_re, searching from $from.
 *
 * @param string $html     HTML.
 * @param string $open_re  Regex (no delimiters) for the opening tag.
 * @param int    $from     Offset.
 * @return array|null
 */
function gend_society_ldp_find( $html, $open_re, $from = 0 ) {
	if ( ! function_exists( 'gend_society_sb_element' ) || ! preg_match( '#' . $open_re . '#', $html, $m, PREG_OFFSET_CAPTURE, $from ) ) {
		return null;
	}
	$el = gend_society_sb_element( substr( $html, $m[0][1] ), substr( $m[0][0], 1 ) );
	return $el ? array( $m[0][1] + $el[0], $m[0][1] + $el[1] ) : null;
}

/**
 * A dashboard cut into its parts (one render per request).
 *
 * @param string $key vendor|pm.
 * @return array|null assets, open, hero, tabs (key => button HTML), panels (key => HTML), kpis, extras.
 */
function gend_society_ldp_parts( $key ) {
	static $cache = array();
	if ( array_key_exists( $key, $cache ) ) {
		return $cache[ $key ];
	}
	$defs = gend_society_ldp_dashboards();
	if ( ! isset( $defs[ $key ] ) || ! shortcode_exists( $defs[ $key ][0] ) ) {
		$cache[ $key ] = null;
		return null;
	}
	$GLOBALS['gend_society_scx_off'] = true; // Studio tab settings are applied by the tab bar block itself.
	$html                            = (string) do_shortcode( '[' . $defs[ $key ][0] . ']' );
	$GLOBALS['gend_society_scx_off'] = false;

	$wrap = gend_society_ldp_find( $html, '<div\b[^>]*class="[^"]*\b' . preg_quote( $defs[ $key ][1], '#' ) . '\b[^"]*"[^>]*>' );
	if ( ! $wrap ) {
		$cache[ $key ] = null;
		return null;
	}
	preg_match( '#^<div\b[^>]*>#', substr( $html, $wrap[0] ), $om );
	$cut  = array(); // Ranges taken out of the rest.
	$take = static function ( $range ) use ( &$cut, $html ) {
		if ( ! $range ) {
			return '';
		}
		$cut[] = $range;
		return substr( $html, $range[0], $range[1] - $range[0] );
	};
	$parts = array(
		'open'   => $om[0],
		'hero'   => $take( gend_society_ldp_find( $html, '<div\b[^>]*class="[^"]*\bpsoo-pm-apps-hero\b[^"]*"[^>]*>', $wrap[0] ) ),
		'tabs'   => array(),
		'panels' => array(),
		'kpis'   => '',
	);
	$bar = gend_society_ldp_find( $html, '<div\b[^>]*class="[^"]*\bpsoo-pm-tabs\b[^"]*"[^>]*>', $wrap[0] );
	if ( $bar ) {
		$bar_html = $take( $bar );
		preg_match( '#^<div\b[^>]*>#', $bar_html, $bo );
		$parts['tabs_open'] = $bo[0];
		if ( preg_match_all( '#<button\b[^>]*\bdata-view="([\w-]+)"[^>]*>.*?</button>#s', $bar_html, $bm, PREG_SET_ORDER ) ) {
			foreach ( $bm as $b ) {
				$parts['tabs'][ $b[1] ] = $b[0];
			}
		}
	}
	$from = $wrap[0];
	while ( $p = gend_society_ldp_find( $html, '<section\b[^>]*\bpsoo-pm-panel\b[^>]*data-view="[\w-]+"[^>]*>', $from ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		$panel = $take( $p );
		preg_match( '#data-view="([\w-]+)"#', $panel, $vm );
		$parts['panels'][ $vm[1] ] = $panel;
		$from                      = $p[1];
	}
	$kpis = gend_society_ldp_find( $html, '<div\b[^>]*\bid="pk-kpis"[^>]*>' );
	if ( $kpis ) {
		$parts['kpis'] = $take( $kpis );
	}
	// The rest: the wrapper with its taken parts removed (popups inside it) and anything printed around it.
	usort(
		$cut,
		static function ( $x, $y ) {
			return $y[0] - $x[0];
		}
	);
	$rest = $html;
	foreach ( $cut as $r ) {
		$rest = substr( $rest, 0, $r[0] ) . substr( $rest, $r[1] );
	}
	preg_match_all( '#<(style|script)\b[^>]*>.*?</\1>|<link\b[^>]*rel=["\']stylesheet["\'][^>]*>#is', $rest, $am );
	$parts['assets'] = implode( "\n", $am[0] );
	$rest            = str_replace( $am[0], '', $rest );
	// Keep only elements of the rest that carry something (popups, drawers): drop the emptied wrappers.
	$rest            = preg_replace( '#<!--.*?-->#s', '', $rest );
	$parts['extras'] = gend_society_ldp_strip_shells( $rest );
	$cache[ $key ]   = $parts;
	return $parts;
}

/**
 * Removes wrapper elements left empty (only whitespace or other empty wrappers inside), unwrapping the
 * dashboard shell around popups so it does not draw an empty card.
 *
 * @param string $html HTML.
 * @return string
 */
function gend_society_ldp_strip_shells( $html ) {
	for ( $i = 0; $i < 6; $i++ ) {
		$next = preg_replace( '#<div\b[^>]*>\s*</div>#', '', $html );
		if ( $next === $html ) {
			break;
		}
		$html = $next;
	}
	// The dashboard's outer wrappers (psoo-pm-dashboard, psoo-pm-panels) around what is left: unwrap.
	// They keep their classes (the dashboard's CSS and scripts find the order flow and popups through them) but
	// draw no box of their own.
	$html = preg_replace( '#<div\b(?![^>]*\bstyle=)([^>]*\bclass="[^"]*\b(?:psoo-pm-dashboard|psoo-pm-panels|psoo-glass-content)\b[^"]*"[^>]*)>#', '<div style="display:contents"$1>', $html );
	$html = trim( (string) $html );
	return '' === $html ? '' : '<div class="gs-dash-extras">' . $html . '</div>';
}

/**
 * Prints a dashboard's styles and scripts once per page; its popups once too (not in editors).
 *
 * @param string $key   vendor|pm.
 * @param array  $parts Parts.
 * @return string
 */
function gend_society_ldp_once( $key, array $parts ) {
	static $done = array();
	if ( ! empty( $done[ $key ] ) ) {
		return '';
	}
	$done[ $key ] = true;
	$editing      = function_exists( 'gend_society_ld_editing' ) && gend_society_ld_editing();
	return $parts['assets'] . ( $editing ? '' : $parts['extras'] );
}

/**
 * Wraps one panel for the tab bar: the dashboard's wrapper (its look), set to this panel's view.
 *
 * @param string $key  vendor|pm.
 * @param string $view Panel.
 * @return string
 */
function gend_society_ldp_panel( $key, $view ) {
	$parts = gend_society_ldp_parts( $key );
	if ( ! $parts || ! isset( $parts['panels'][ $view ] ) ) {
		return '';
	}
	$panel = $parts['panels'][ $view ];
	$panel = preg_replace( '#class="([^"]*\bpsoo-pm-panel\b)(?![^"]*\bis-active\b)#', 'class="$1 is-active', $panel, 1 );
	$panel = preg_replace( '#^(<section\b[^>]*?)\shidden(?=[\s>])#', '$1', $panel, 1 );
	$panel = preg_replace( '#^(<section\b[^>]*?)aria-hidden="true"#', '$1aria-hidden="false"', $panel, 1 );
	$open  = preg_replace( '#\sdata-active-view="[^"]*"#', '', $parts['open'] );
	$open  = preg_replace( '#^<div\b#', '<div data-active-view="' . esc_attr( $view ) . '"', $open );
	return gend_society_ldp_once( $key, $parts ) . '<div class="gs-dash-tabpanel" data-gs-tab-panel="' . esc_attr( $key . ':' . $view ) . '">' . $open . '<div class="psoo-pm-panels">' . $panel . '</div></div></div>';
}

/**
 * Settings of the tab bars and heading blocks.
 *
 * @param string $tag Shortcode.
 * @return array
 */
function gend_society_ldp_atts( $tag ) {
	$look = function_exists( 'gend_society_ld_look_defaults' ) ? gend_society_ld_look_defaults() : array();
	$own  = array(
		'gend_dash_hero' => array(
			'for'   => 'vendor',
			'title' => '',
			'intro' => '',
			'align' => 'left',
		),
		'gend_dash_tabs' => array(
			'for'   => 'vendor',
			'align' => 'left',
			'style' => 'pills',
		),
		'gend_dash_kpis' => array( 'for' => 'pm' ),
	);
	return isset( $own[ $tag ] ) ? array_merge( $own[ $tag ], $look ) : array();
}

/** [gend_dash_hero] */
function gend_society_ldp_hero( $atts ) {
	$a     = shortcode_atts( gend_society_ldp_atts( 'gend_dash_hero' ), $atts, 'gend_dash_hero' );
	$key   = sanitize_key( $a['for'] );
	$parts = gend_society_ldp_parts( $key );
	if ( ! $parts ) {
		return '';
	}
	$title = '';
	$intro = '';
	if ( preg_match( '#<h1\b[^>]*>(.*?)</h1>#s', $parts['hero'], $m ) ) {
		$title = trim( wp_strip_all_tags( $m[1] ) );
	}
	if ( preg_match( '#<p\b[^>]*>(.*?)</p>#s', $parts['hero'], $m ) ) {
		$intro = trim( wp_strip_all_tags( $m[1] ) );
	}
	$defs  = gend_society_ldp_dashboards();
	$title = '' !== trim( $a['title'] ) ? $a['title'] : ( '' !== $title ? $title : $defs[ $key ][2] );
	$intro = '' !== trim( $a['intro'] ) ? $a['intro'] : $intro;
	$open  = preg_replace( '#\sdata-active-view="[^"]*"#', '', $parts['open'] );
	$html  = gend_society_ldp_once( $key, $parts ) . $open
		. '<div class="psoo-pm-apps-hero psoo-wd-hero gs-dash-hero" style="' . ( 'center' === $a['align'] ? 'text-align:center' : '' ) . '"><h1>' . esc_html( $title ) . '</h1>'
		. ( '' !== trim( $intro ) ? '<p>' . esc_html( $intro ) . '</p>' : '' ) . '</div></div>';
	return function_exists( 'gend_society_ld_look' ) ? gend_society_ld_look( $html, $a, 'gs-dash-hero-block' ) : $html;
}

/** [gend_dash_tabs] */
function gend_society_ldp_tabs( $atts ) {
	$a     = shortcode_atts( gend_society_ldp_atts( 'gend_dash_tabs' ), $atts, 'gend_dash_tabs' );
	$key   = sanitize_key( $a['for'] );
	$parts = gend_society_ldp_parts( $key );
	if ( ! $parts || ! $parts['tabs'] ) {
		return '';
	}
	$defs = gend_society_ldp_dashboards();
	$s    = function_exists( 'gend_society_dp_get' ) ? gend_society_dp_get( $defs[ $key ][0] ) : array( 'order' => array(), 'tabs' => array() );
	$keys = array_keys( $parts['tabs'] );
	usort(
		$keys,
		static function ( $x, $y ) use ( $s, $keys ) {
			$ix = array_search( $x, (array) $s['order'], true );
			$iy = array_search( $y, (array) $s['order'], true );
			return ( false === $ix ? 99 + array_search( $x, $keys, true ) : $ix ) - ( false === $iy ? 99 + array_search( $y, $keys, true ) : $iy );
		}
	);
	$buttons = '';
	$first   = true;
	foreach ( $keys as $k ) {
		$t = isset( $s['tabs'][ $k ] ) ? (array) $s['tabs'][ $k ] : array();
		if ( ! empty( $t['hidden'] ) ) {
			continue;
		}
		$b = $parts['tabs'][ $k ];
		if ( ! empty( $t['label'] ) ) {
			$label = esc_html( $t['label'] );
			$b     = preg_match( '#<span class="psoo-pm-tab-label">#', $b )
				? preg_replace( '#(<span class="psoo-pm-tab-label">).*?(</span>)#s', '${1}' . $label . '${2}', $b, 1 )
				: preg_replace( '#^(<button\b[^>]*>)\s*[^<]*#', '${1}' . $label . ' ', $b, 1 );
		}
		$b        = preg_replace( '#\bis-active\b#', '', $b );
		$b        = preg_replace( '#aria-selected="true"#', 'aria-selected="false"', $b );
		$b        = $first ? preg_replace( '#class="#', 'class="is-active ', $b, 1 ) : $b;
		$b        = $first ? preg_replace( '#aria-selected="false"#', 'aria-selected="true"', $b, 1 ) : $b;
		$first    = false;
		$buttons .= $b;
	}
	$open = preg_replace( '#\sdata-active-view="[^"]*"#', '', $parts['open'] );
	$bar  = preg_replace( '#^<div\b#', '<div data-gs-tabs="' . esc_attr( $key ) . '"', isset( $parts['tabs_open'] ) ? $parts['tabs_open'] : '<div class="psoo-pm-tabs" role="tablist">' );
	$css  = 'center' === $a['align'] ? 'justify-content:center' : ( 'right' === $a['align'] ? 'justify-content:flex-end' : '' );
	if ( $css ) {
		$bar = preg_replace( '#^<div\b#', '<div style="' . esc_attr( $css ) . '"', $bar );
	}
	$html = gend_society_ldp_once( $key, $parts ) . $open . $bar . $buttons . '</div></div>';
	return function_exists( 'gend_society_ld_look' ) ? gend_society_ld_look( $html, $a, 'gs-dash-tabs-block gs-dash-tabs--' . sanitize_html_class( $a['style'] ) ) : $html;
}

/** [gend_dash_kpis] */
function gend_society_ldp_kpis( $atts ) {
	$a     = shortcode_atts( gend_society_ldp_atts( 'gend_dash_kpis' ), $atts, 'gend_dash_kpis' );
	$key   = sanitize_key( $a['for'] );
	$parts = gend_society_ldp_parts( $key );
	if ( ! $parts || '' === $parts['kpis'] ) {
		return '';
	}
	$html = gend_society_ldp_once( $key, $parts ) . $parts['kpis'];
	return function_exists( 'gend_society_ld_look' ) ? gend_society_ld_look( $html, $a, 'gs-dash-kpis' ) : $html;
}

/**
 * The block layout a one-piece dashboard becomes (live block placeholders).
 *
 * @param string $key vendor|pm.
 * @return string
 */
function gend_society_ldp_layout( $key ) {
	$ph    = static function ( $slug, $atts ) {
		return '<div data-gs-live-block="gend-society/live-' . $slug . '" data-gs-attrs=\'' . wp_json_encode( array( 'atts' => (object) $atts ) ) . '\'></div>';
	};
	$parts = gend_society_ldp_parts( $key );
	$views = $parts && $parts['panels'] ? array_keys( $parts['panels'] ) : ( 'vendor' === $key ? array( 'projects', 'open-contracts', 'applied-contracts', 'completed-contracts' ) : array( 'apps', 'rfp', 'tasks', 'unassigned' ) );
	$out   = '';
	if ( 'vendor' === $key ) {
		$out .= $ph( 'dash-hero', array( 'for' => $key ) );
	}
	$out .= $ph( 'dash-tabs', array( 'for' => $key ) );
	foreach ( $views as $v ) {
		$out .= $ph( 'vendor' === $key ? 'vendor-section' : 'pm-section', array( 'tab' => $v ) );
	}
	if ( 'pm' === $key ) {
		$out .= $ph( 'dash-kpis', array( 'for' => $key ) );
	}
	return $out;
}

/**
 * The split as shortcodes (team dashboard previews).
 *
 * @param string $key vendor|pm.
 * @return string
 */
function gend_society_ldp_shortcodes( $key ) {
	$html = gend_society_ldp_layout( $key );
	return (string) preg_replace_callback(
		'#<div data-gs-live-block="gend-society/live-([\w-]+)" data-gs-attrs=\'([^\']*)\'></div>#',
		static function ( $m ) {
			$map  = array(
				'dash-hero'      => 'gend_dash_hero',
				'dash-tabs'      => 'gend_dash_tabs',
				'dash-kpis'      => 'gend_dash_kpis',
				'vendor-section' => 'gend_vendor_section',
				'pm-section'     => 'gend_pm_section',
			);
			$tag  = isset( $map[ $m[1] ] ) ? $map[ $m[1] ] : '';
			$data = json_decode( $m[2], true );
			$out  = '';
			foreach ( isset( $data['atts'] ) ? (array) $data['atts'] : array() as $k => $v ) {
				$out .= ' ' . sanitize_key( $k ) . '="' . esc_attr( (string) $v ) . '"';
			}
			return $tag ? '[' . $tag . $out . ']' : '';
		},
		$html
	);
}

/**
 * Text with the one-piece dashboards' shortcodes replaced by their parts.
 *
 * @param string $text   Section content.
 * @param string $format shortcodes|blocks (live block placeholders wrapped as builder widgets).
 * @return string
 */
function gend_society_ldp_expand( $text, $format = 'shortcodes' ) {
	foreach ( array( 'vendor' => 'psoo_vendor_dashboard', 'pm' => 'psoo_project_manager_groups' ) as $key => $tag ) {
		if ( false === strpos( (string) $text, '[' . $tag ) ) {
			continue;
		}
		$with = 'blocks' === $format ? gend_society_ldp_widgets( $key ) : gend_society_ldp_shortcodes( $key );
		$text = preg_replace( '#\[' . $tag . '(\s[^\]]*)?\]#', str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $with ), (string) $text );
	}
	return (string) $text;
}

/**
 * The split as builder widgets (each placeholder wrapped as a live widget).
 *
 * @param string $key vendor|pm.
 * @return string
 */
function gend_society_ldp_widgets( $key ) {
	return (string) preg_replace_callback(
		'#<div data-gs-live-block="([\w\/-]+)"[^>]*></div>#',
		static function ( $m ) {
			$names = array(
				'gend-society/live-dash-hero'      => __( 'Dashboard Heading', 'gend-society' ),
				'gend-society/live-dash-tabs'      => __( 'Dashboard Tabs', 'gend-society' ),
				'gend-society/live-dash-kpis'      => __( 'Project KPI Cards', 'gend-society' ),
				'gend-society/live-vendor-section' => __( 'Vendor Dashboard Section', 'gend-society' ),
				'gend-society/live-pm-section'     => __( 'Project Manager Section', 'gend-society' ),
			);
			$label = isset( $names[ $m[1] ] ) ? $names[ $m[1] ] : __( 'Live part', 'gend-society' );
			return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $label ) . '">' . $m[0] . '</div>';
		},
		gend_society_ldp_layout( $key )
	);
}

/* ── Registration ──────────────────────────────────────────────────────── */

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_dash_hero', 'gend_society_ldp_hero' );
		add_shortcode( 'gend_dash_tabs', 'gend_society_ldp_tabs' );
		add_shortcode( 'gend_dash_kpis', 'gend_society_ldp_kpis' );
	},
	5
);

/** tag => [ slug, label, description ]. */
function gend_society_ldp_defs() {
	return array(
		'gend_dash_hero' => array( 'dash-hero', __( 'Dashboard Heading', 'gend-society' ), __( 'The heading of the vendor or project manager dashboard: title and introduction.', 'gend-society' ) ),
		'gend_dash_tabs' => array( 'dash-tabs', __( 'Dashboard Tabs', 'gend-society' ), __( 'The tab bar of the vendor or project manager dashboard. It switches the section blocks on the page and carries the dashboard’s popups.', 'gend-society' ) ),
		'gend_dash_kpis' => array( 'dash-kpis', __( 'Project KPI Cards', 'gend-society' ), __( 'The project manager’s numbers: Service Credits, earnings and more.', 'gend-society' ) ),
	);
}

add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		foreach ( gend_society_ldp_defs() as $tag => $d ) {
			if ( shortcode_exists( $tag ) ) {
				$blocks[ $d[0] ] = array(
					'tag'      => $tag,
					'category' => 'gend-dashboards',
				);
			}
		}
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		foreach ( gend_society_ldp_defs() as $tag => $d ) {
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
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		$own = gend_society_ldp_atts( $tag );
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
add_filter(
	'gend_society_lb_att_options',
	static function ( $opts ) {
		$for  = array( array( 'vendor', __( 'Vendor dashboard', 'gend-society' ) ), array( 'pm', __( 'Project manager dashboard', 'gend-society' ) ) );
		$look = isset( $opts['gend_vendor_section'] ) ? array_intersect_key( (array) $opts['gend_vendor_section'], array_flip( array( 'card', 'hover', 'animation' ) ) ) : array();
		foreach ( array_keys( gend_society_ldp_defs() ) as $tag ) {
			$opts[ $tag ] = array_merge( $look, isset( $opts[ $tag ] ) ? (array) $opts[ $tag ] : array(), array( 'for' => $for ) );
		}
		$opts['gend_dash_hero']['align'] = array( array( 'left', __( 'Left', 'gend-society' ) ), array( 'center', __( 'Centred', 'gend-society' ) ) );
		$opts['gend_dash_tabs']['align'] = array( array( 'left', __( 'Left', 'gend-society' ) ), array( 'center', __( 'Centred', 'gend-society' ) ), array( 'right', __( 'Right', 'gend-society' ) ) );
		$opts['gend_dash_tabs']['style'] = array( array( 'pills', __( 'As designed', 'gend-society' ) ), array( 'underline', __( 'Underline', 'gend-society' ) ), array( 'boxed', __( 'Boxed', 'gend-society' ) ) );
		return $opts;
	},
	20
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$roles = function_exists( 'gend_society_lbsite_roles_generic' ) ? gend_society_lbsite_roles_generic() : array();
		foreach ( array_keys( gend_society_ldp_defs() ) as $tag ) {
			if ( ! isset( $schema[ $tag ] ) ) {
				$schema[ $tag ] = array( 'colors' => $roles );
			}
		}
		return $schema;
	},
	20
);

// The one-piece dashboards split into these blocks in the builder (automatically on open, and "Make it editable").
add_filter(
	'gend_society_lf_layouts_extra',
	static function ( $layouts ) {
		$layouts['gend-society/live-vendor-dashboard'] = gend_society_ldp_layout( 'vendor' );
		$layouts['gend-society/live-pm-groups']        = gend_society_ldp_layout( 'pm' );
		return $layouts;
	},
	20
);
add_filter(
	'gend_society_lb_auto_split',
	static function ( $names ) {
		return array_merge( (array) $names, array( 'gend-society/live-vendor-dashboard', 'gend-society/live-pm-groups' ) );
	}
);

// Front end: the tab bar shows one section at a time; tab styles.
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_register_script( 'gend-society-dash-tabs', false, array(), GEND_SOCIETY_VERSION, true );
		wp_enqueue_script( 'gend-society-dash-tabs' );
		wp_add_inline_script(
			'gend-society-dash-tabs',
			'(function(){function show(g,v){document.querySelectorAll(\'[data-gs-tabs="\'+g+\'"] [data-view]\').forEach(function(b){var on=b.getAttribute("data-view")===v;b.classList.toggle("is-active",on);b.setAttribute("aria-selected",on?"true":"false");});'
			. 'document.querySelectorAll(\'[data-gs-tab-panel^="\'+g+\':"]\').forEach(function(p){p.hidden=p.getAttribute("data-gs-tab-panel")!==g+":"+v;});}'
			. 'document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest("[data-gs-tabs] [data-view]");if(!b)return;e.preventDefault();e.stopPropagation();show(b.closest("[data-gs-tabs]").getAttribute("data-gs-tabs"),b.getAttribute("data-view"));},true);'
			. 'function init(){document.querySelectorAll("[data-gs-tabs]").forEach(function(bar){var b=bar.querySelector("[data-view].is-active")||bar.querySelector("[data-view]");if(b)show(bar.getAttribute("data-gs-tabs"),b.getAttribute("data-view"));});}'
			. 'if(document.readyState!=="loading")init();else document.addEventListener("DOMContentLoaded",init);window.addEventListener("load",function(){setTimeout(init,50);});})();'
		);
		wp_register_style( 'gend-society-dash-tabs', false, array(), GEND_SOCIETY_VERSION );
		wp_enqueue_style( 'gend-society-dash-tabs' );
		wp_add_inline_style(
			'gend-society-dash-tabs',
			'.gs-dash-tabpanel[hidden]{display:none!important}.gs-dash-extras{display:contents}'
			. '.gs-dash-tabs-block .psoo-pm-dashboard,.gs-dash-hero-block .psoo-pm-dashboard{min-height:0!important}'
			. '.gs-dash-tabs--underline .psoo-pm-tab{background:none!important;border:0!important;border-bottom:2px solid transparent!important;border-radius:0!important}.gs-dash-tabs--underline .psoo-pm-tab.is-active{border-bottom-color:currentColor!important}'
			. '.gs-dash-tabs--boxed .psoo-pm-tab{border-radius:10px!important}'
		);
	},
	20
);
