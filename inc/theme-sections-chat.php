<?php
/**
 * The theme's newer sections in the chat bar and in onboarding (owner 2026-12-01: "all the new theme sections need
 * to be integrated with the bottom chat and when the user launches a new site … all these sections should be built
 * with the custom build, stylised and reviewed for the custom styling the same way it picks the art direction").
 *
 * Chat tools (gend_society_chat_tools):
 *   app_sections_map            dashboards and their tabs (pages, audience pages, named sections), the workspace and
 *                               task popups, site popups, group and profile banners, the activity feed layout;
 *   app_section_page_read/save  read / replace the builder content of one of those pages (revision kept, refuses to
 *                               overwrite a newer edit);
 *   app_dashboard_tab_page      make (or split) a dashboard tab's page, or a page for one audience;
 *   app_popup_save              create or change a site popup (look, trigger, pages, audience, content);
 *   app_banner_save             create or change a group or profile banner (who, when, content);
 *   app_theme_sections_style    apply the brand (palette, button shape) to every section's colours and buttons, then
 *                               review it: every text/background and button pair is checked for contrast and fixed.
 * Onboarding calls the style tool when the style guide is saved (gend_society_theme_sections_style(), action
 * gend_society_brand_applied) and its build lane reviews the result with the same tools.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ── Colour helpers ────────────────────────────────────────────────────── */

/** @param string $hex #rrggbb. @return int[] */
function gend_society_tsc_rgb( $hex ) {
	$hex = ltrim( (string) $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
}

/** @param int[] $c RGB. @return string */
function gend_society_tsc_hex( array $c ) {
	return sprintf( '#%02x%02x%02x', max( 0, min( 255, (int) round( $c[0] ) ) ), max( 0, min( 255, (int) round( $c[1] ) ) ), max( 0, min( 255, (int) round( $c[2] ) ) ) );
}

/** Mix: $w of $a with (1-$w) of $b. */
function gend_society_tsc_mix( $a, $b, $w ) {
	$x = gend_society_tsc_rgb( $a );
	$y = gend_society_tsc_rgb( $b );
	return gend_society_tsc_hex( array( $x[0] * $w + $y[0] * ( 1 - $w ), $x[1] * $w + $y[1] * ( 1 - $w ), $x[2] * $w + $y[2] * ( 1 - $w ) ) );
}

/** WCAG relative luminance. */
function gend_society_tsc_lum( $hex ) {
	$c = array_map(
		static function ( $v ) {
			$v /= 255;
			return $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		},
		gend_society_tsc_rgb( $hex )
	);
	return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}

/** WCAG contrast ratio. */
function gend_society_tsc_contrast( $a, $b ) {
	$l1 = gend_society_tsc_lum( $a );
	$l2 = gend_society_tsc_lum( $b );
	return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
}

/** The more readable of white / near-black on a colour. */
function gend_society_tsc_on( $bg ) {
	return gend_society_tsc_contrast( '#ffffff', $bg ) >= gend_society_tsc_contrast( '#0b0b12', $bg ) ? '#ffffff' : '#0b0b12';
}

/**
 * The brand: base, contrast, primary, secondary (+ accent) from the site's palette.
 *
 * @return array
 */
function gend_society_tsc_brand() {
	$pal = array();
	if ( function_exists( 'wp_get_global_settings' ) ) {
		foreach ( array( 'custom', 'theme' ) as $origin ) {
			foreach ( (array) wp_get_global_settings( array( 'color', 'palette', $origin ) ) as $c ) {
				if ( ! empty( $c['slug'] ) && ! empty( $c['color'] ) && preg_match( '/^#[0-9a-f]{3,6}$/i', $c['color'] ) && ! isset( $pal[ $c['slug'] ] ) ) {
					$pal[ $c['slug'] ] = strtolower( $c['color'] );
				}
			}
		}
	}
	$pick = static function ( array $slugs, $fallback ) use ( $pal ) {
		foreach ( $slugs as $s ) {
			if ( isset( $pal[ $s ] ) ) {
				return $pal[ $s ];
			}
		}
		return $fallback;
	};
	$base     = $pick( array( 'base', 'background' ), '#0b0b12' );
	$contrast = $pick( array( 'contrast', 'foreground', 'text' ), gend_society_tsc_on( $base ) );
	$primary  = $pick( array( 'brand-primary', 'primary', 'accent' ), '#b608c9' );
	return array(
		'base'      => $base,
		'contrast'  => $contrast,
		'primary'   => $primary,
		'secondary' => $pick( array( 'brand-secondary', 'secondary', 'accent-2' ), $primary ),
		'accent'    => $pick( array( 'brand-accent', 'accent', 'tertiary' ), $primary ),
		'palette'   => $pal,
	);
}

/**
 * The colour a role gets from the brand (by what the role is called), '' when it should be left alone.
 *
 * @param string $key   Role key.
 * @param string $label Role label.
 * @param array  $b     Brand.
 * @return string
 */
function gend_society_tsc_role_color( $key, $label, array $b ) {
	$n = strtolower( $key . ' ' . $label );
	$is = static function ( $re ) use ( $n ) {
		return (bool) preg_match( $re, $n );
	};
	if ( $is( '/(btn|button|post|tab|type|chosen|active).*(text|txt)|(text|txt).*(button|btn)|acttxt|btntxt|posttxt|typetxt/' ) ) {
		return 'on-primary';
	}
	if ( $is( '/\b(button|btn|accent|active|chosen|typeon|post button|cta|primary|highlight|progress)\b|^post\b|^accent|^active/' ) ) {
		return $b['primary'];
	}
	if ( $is( '/\b(link|name|count|counter|icon|price|amount|number|secondary)/' ) ) {
		return $b['secondary'];
	}
	if ( $is( '/\b(heading|title)/' ) ) {
		return $b['contrast'];
	}
	if ( $is( '/\b(border|line|divider|outline)/' ) ) {
		return gend_society_tsc_mix( $b['contrast'], $b['base'], 0.16 );
	}
	if ( $is( '/\b(meta|time|label|muted|detail|hint)/' ) ) {
		return gend_society_tsc_mix( $b['contrast'], $b['base'], 0.66 );
	}
	if ( $is( '/\b(field|input|writing|textarea)/' ) ) {
		return gend_society_tsc_mix( $b['contrast'], $b['base'], 0.08 );
	}
	if ( $is( '/\b(card|box|surface|panel|bar|tab|comment|background|form|area|cards|sheet|modal)/' ) ) {
		return gend_society_tsc_mix( $b['contrast'], $b['base'], 0.05 );
	}
	if ( $is( '/\b(text|copy|body)/' ) ) {
		return $b['contrast'];
	}
	return '';
}

/**
 * Applies the brand to every section's colour roles and buttons, then reviews contrast.
 *
 * @param array $o { overwrite: bool (also replace colours set before), dry_run: bool, button_radius: int|null,
 *                   hover: lift|glow|grow|shine|none }.
 * @return array Report.
 */
function gend_society_theme_sections_style( array $o = array() ) {
	if ( ! function_exists( 'gend_society_scx_schema' ) ) {
		return array( 'error' => 'The section customiser is not available.' );
	}
	// gend.me itself is styled by hand: only on an explicit request (2026-12-01, after an accidental test run there).
	if ( is_multisite() && is_main_site() && empty( $o['confirm_main_site'] ) && empty( $o['dry_run'] ) ) {
		return array( 'error' => 'This is the network main site. Pass confirm_main_site: true only if its owner asked to restyle every section from the brand.' );
	}
	$b       = gend_society_tsc_brand();
	$on      = gend_society_tsc_on( $b['primary'] );
	$all     = get_option( GEND_SOCIETY_SCX_OPTION, array() );
	$all     = is_array( $all ) ? $all : array();
	$auto    = get_option( 'gend_society_tsc_auto', array() ); // Colours this function set: they follow the brand.
	$auto    = is_array( $auto ) ? $auto : array();
	$styled  = array();
	$fixes   = array();
	$radius  = isset( $o['button_radius'] ) && is_numeric( $o['button_radius'] ) ? max( 0, min( 60, (int) $o['button_radius'] ) ) : null;
	$hover   = isset( $o['hover'] ) && in_array( $o['hover'], array( 'lift', 'glow', 'grow', 'shine', 'none' ), true ) ? $o['hover'] : 'lift';
	$cradius = isset( $o['card_radius'] ) && is_numeric( $o['card_radius'] ) ? max( 0, min( 48, (int) $o['card_radius'] ) ) : null;
	$enter   = isset( $o['enter'] ) && in_array( $o['enter'], array( 'none', 'fade', 'rise', 'zoom', 'left', 'stagger' ), true ) ? $o['enter'] : '';
	foreach ( gend_society_scx_schema() as $tag => $def ) {
		$roles = isset( $def['colors'] ) && is_array( $def['colors'] ) ? $def['colors'] : array();
		if ( ! $roles ) {
			continue;
		}
		$cur    = isset( $all[ $tag ] ) && is_array( $all[ $tag ] ) ? $all[ $tag ] : array();
		$colors = isset( $cur['colors'] ) && is_array( $cur['colors'] ) ? $cur['colors'] : array();
		$set    = array();
		foreach ( $roles as $k => $r ) {
			$mine = isset( $auto[ $tag ][ $k ] ) && isset( $colors[ $k ] ) && strtolower( (string) $auto[ $tag ][ $k ] ) === strtolower( (string) $colors[ $k ] );
			if ( isset( $colors[ $k ] ) && ! $mine && empty( $o['overwrite'] ) ) {
				continue; // Chosen by someone: kept.
			}
			$c = gend_society_tsc_role_color( $k, isset( $r[0] ) ? (string) $r[0] : '', $b );
			if ( 'on-primary' === $c ) {
				$c = $on;
			}
			if ( '' !== $c ) {
				$set[ $k ] = $c;
			}
		}
		if ( ! $set ) {
			continue;
		}
		$merged = array_merge( $colors, $set );
		// Review: text on its surfaces, button text on buttons.
		$surface = '';
		foreach ( $merged as $k => $v ) {
			if ( preg_match( '/card|box|surface|panel|bar|form|area|background/', strtolower( $k . ' ' . ( $roles[ $k ][0] ?? '' ) ) ) ) {
				$surface = $v;
				break;
			}
		}
		$surface = $surface ? $surface : $b['base'];
		foreach ( $merged as $k => $v ) {
			$name = strtolower( $k . ' ' . ( $roles[ $k ][0] ?? '' ) );
			if ( preg_match( '/(text|txt|heading|title|name|link|meta|label|count)/', $name ) && ! preg_match( '/(btn|button|post|type|act)/', $name ) ) {
				$min = preg_match( '/(meta|label|count)/', $name ) ? 3.0 : 4.5;
				if ( gend_society_tsc_contrast( $v, $surface ) < $min ) {
					$new = gend_society_tsc_contrast( $b['contrast'], $surface ) >= $min ? $b['contrast'] : gend_society_tsc_on( $surface );
					$fixes[] = array( 'section' => $tag, 'role' => $k, 'from' => $v, 'to' => $new, 'why' => sprintf( 'contrast %.1f on %s', gend_society_tsc_contrast( $v, $surface ), $surface ) );
					$merged[ $k ] = $new;
				}
			}
		}
		foreach ( $merged as $k => $v ) {
			$name = strtolower( $k . ' ' . ( $roles[ $k ][0] ?? '' ) );
			if ( preg_match( '/(btn|button|post|type|act).*(text|txt)|(btntxt|posttxt|acttxt|typetxt)/', $name ) ) {
				$bg = '';
				foreach ( $merged as $k2 => $v2 ) {
					if ( $k2 !== $k && preg_match( '/^(button|btn|post|type|active|accent)$/', $k2 ) ) {
						$bg = $v2;
					}
				}
				$bg = $bg ? $bg : $b['primary'];
				if ( gend_society_tsc_contrast( $v, $bg ) < 4.5 ) {
					$new          = gend_society_tsc_on( $bg );
					$fixes[]      = array( 'section' => $tag, 'role' => $k, 'from' => $v, 'to' => $new, 'why' => sprintf( 'button text contrast %.1f on %s', gend_society_tsc_contrast( $v, $bg ), $bg ) );
					$merged[ $k ] = $new;
				}
			}
		}
		$cur['colors'] = $merged;
		foreach ( array_keys( $set ) as $k ) {
			$auto[ $tag ][ $k ] = $merged[ $k ];
		}
		$fx            = isset( $cur['fx'] ) && is_array( $cur['fx'] ) ? $cur['fx'] : array();
		if ( empty( $fx['btnHover'] ) || ! empty( $o['overwrite'] ) ) {
			$fx['btnHover'] = $hover;
		}
		if ( null !== $radius && ( ! isset( $fx['btnRadius'] ) || ! empty( $o['overwrite'] ) ) ) {
			$fx['btnRadius'] = $radius;
		}
		if ( null !== $cradius && ( ! isset( $fx['cardRadius'] ) || ! empty( $o['overwrite'] ) ) ) {
			$fx['cardRadius'] = $cradius;
		}
		if ( '' !== $enter && ( empty( $fx['enter'] ) || ! empty( $o['overwrite'] ) ) ) {
			$fx['enter'] = $enter;
		}
		$cur['fx']     = $fx;
		$all[ $tag ]   = function_exists( 'gend_society_scx_sanitize' ) ? array_merge( $cur, gend_society_scx_sanitize( $tag, $cur ) ) : $cur;
		$styled[ $tag ] = count( $set );
	}
	// The project workspace / task popups: accent and background.
	$pops = get_option( 'gend_society_dash_popups', array() );
	$pops = is_array( $pops ) ? $pops : array();
	foreach ( array( 'workspace', 'task' ) as $k ) {
		$v = isset( $pops[ $k ] ) && is_array( $pops[ $k ] ) ? $pops[ $k ] : array();
		if ( empty( $v['accent'] ) || ! empty( $o['overwrite'] ) ) {
			$v['accent'] = $b['primary'];
		}
		if ( empty( $v['background'] ) || ! empty( $o['overwrite'] ) ) {
			$v['background'] = gend_society_tsc_mix( $b['contrast'], $b['base'], 0.04 );
		}
		$pops[ $k ] = $v;
	}
	if ( empty( $o['dry_run'] ) ) {
		update_option( GEND_SOCIETY_SCX_OPTION, $all, false );
		update_option( 'gend_society_dash_popups', $pops, false );
		update_option( 'gend_society_tsc_auto', $auto, false );
		update_option( 'gend_society_tsc_follow', 1, false ); // From now on the sections follow palette changes.
		update_option( 'gend_society_tsc_last', array( 'at' => time(), 'brand' => array_diff_key( $b, array( 'palette' => 1 ) ), 'sections' => count( $styled ), 'fixes' => count( $fixes ) ), false );
		do_action( 'gend_society_theme_sections_styled', $b, $styled, $fixes );
	}
	return array(
		'brand'    => array_diff_key( $b, array( 'palette' => 1 ) ),
		'sections' => count( $styled ),
		'roles'    => array_sum( $styled ),
		'review'   => array(
			'contrast_fixes' => $fixes,
			'checked'        => 'Every text, heading, link and label colour against its section\'s surface (4.5:1, 3:1 for small meta), and button text against its button.',
		),
		'dry_run'  => ! empty( $o['dry_run'] ),
		'note'     => 'Colours already chosen by someone were kept' . ( empty( $o['overwrite'] ) ? ' (pass overwrite to replace them)' : '' ) . '. One section can still be changed with app_component_style_save.',
	);
}

/* ── The map ───────────────────────────────────────────────────────────── */

/** Everything for app_sections_map. */
function gend_society_tsc_map() {
	$out   = array();
	$dash  = array();
	$areas = function_exists( 'gend_society_dp_areas' ) ? gend_society_dp_areas() : array();
	foreach ( $areas as $area => $a ) {
		foreach ( (array) $a['dashboards'] as $d ) {
			$tabs = array();
			foreach ( $d['tabs'] as $k => $label ) {
				$p    = function_exists( 'gend_society_dtp_page' ) && empty( $d['noPages'] ) ? gend_society_dtp_page( $d['tag'], $k, true ) : null;
				$vars = function_exists( 'gend_society_dtp_variants' ) && empty( $d['noPages'] ) ? gend_society_dtp_variants( $d['tag'], $k, true ) : array();
				$tabs[] = array(
					'tab'            => $k,
					'label'          => $label,
					'page_id'        => $p ? (int) $p->ID : 0,
					'audience_pages' => array_map(
						static function ( $v ) {
							return function_exists( 'gend_society_dtp_variant_row' ) ? array_intersect_key( gend_society_dtp_variant_row( $v ), array_flip( array( 'id', 'label', 'audience' ) ) ) : array( 'id' => $v->ID );
						},
						$vars
					),
				);
			}
			$dash[] = array(
				'area'      => $a['title'],
				'dashboard' => $d['tag'],
				'title'     => $d['title'],
				'tabs'      => $tabs,
				'note'      => empty( $d['noPages'] ) ? 'Each tab can have a page (app_dashboard_tab_page) shown inside the tab; tab order/names/hidden: app_dashboard_tabs_save.' : 'Tabs drawn by a script: rename/reorder/hide only.',
			);
		}
	}
	$out['dashboards'] = $dash;
	$out['sections']   = array();
	foreach ( function_exists( 'gend_society_dsec_list' ) ? gend_society_dsec_list() : array() as $slug => $row ) {
		$out['sections'][] = array(
			'block'   => 'gend-society/live-' . $slug,
			'feature' => $slug,
			'title'   => $row[3],
		);
	}
	$out['project_popups'] = array();
	if ( function_exists( 'gend_society_pmp_kinds' ) ) {
		foreach ( gend_society_pmp_kinds() as $k => $title ) {
			$p                        = gend_society_pmp_page( $k, true );
			$out['project_popups'][] = array(
				'kind'    => $k,
				'title'   => $title,
				'page_id' => $p ? (int) $p->ID : 0,
				'blocks'  => array_values(
					array_map(
						static function ( $d ) {
							return 'gend-society/live-' . $d[0];
						},
						array_filter(
							gend_society_pmp_parts(),
							static function ( $d ) use ( $k ) {
								return $d[3] === $k;
							}
						)
					)
				),
			);
		}
	}
	$list = static function ( $type, $meta ) {
		$rows = array();
		foreach ( get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => 60, 'orderby' => 'modified', 'order' => 'DESC' ) ) as $p ) {
			$raw    = get_post_meta( $p->ID, $meta, true );
			$rows[] = array(
				'id'       => (int) $p->ID,
				'title'    => get_the_title( $p ),
				'status'   => $p->post_status,
				'slug'     => $p->post_name,
				'settings' => is_string( $raw ) ? json_decode( $raw, true ) : $raw,
			);
		}
		return $rows;
	};
	$out['popups']  = post_type_exists( 'gs_popup' ) ? $list( 'gs_popup', '_gs_popup' ) : array();
	$out['banners'] = post_type_exists( 'gs_banner' ) ? $list( 'gs_banner', '_gs_banner' ) : array();
	$act            = function_exists( 'gend_society_ds_layout_id' ) ? gend_society_ds_layout_id( 'activity' ) : 0;
	$out['activity_feed_layout'] = $act ? (int) $act : 0;
	$out['store_views']          = function_exists( 'gend_society_sv_views' ) ? gend_society_sv_views() : array();
	$out['note']                 = 'Pages here are GenD Builder content (app_section_page_read/save). Live sections are blocks with settings: custom {colors{role:#hex}, hide[], texts{shown: new}, fx{btnRadius, btnSize, btnWeight, btnCase upper|none|cap, btnPadY, btnPadX, btnHover lift|glow|grow|shine|pulse|slide|none, cardRadius, textSize, headSize, enter fade|rise|zoom|left|stagger, enterDelay}, css}. Site-wide look of one section: app_component_style_save (same settings). Whole brand at once: app_theme_sections_style. Popup links: #popup-<slug> or ?popup=<slug>.';
	return $out;
}

/** Post types the chat may read/save here. */
function gend_society_tsc_types() {
	return array( 'gs_dash_page', 'gs_popup', 'gs_banner', 'gdc_bp_layout', 'gdc_group_page', 'gdc_profile_tab', 'gdc_group_header', 'gdc_profile_header' );
}

/* ── The tools ─────────────────────────────────────────────────────────── */

add_filter(
	'gend_society_chat_tools',
	static function ( array $tools ) {
		$str = array( 'type' => 'string' );
		$num = array( 'type' => 'number' );
		$obj = array( 'type' => 'object' );
		$bol = array( 'type' => 'boolean' );
		$add = static function ( $name, $description, $parameters, $risk, $run ) use ( &$tools ) {
			$tools[ $name ] = array(
				'name'        => $name,
				'description' => $description,
				'parameters'  => $parameters,
				'area'        => 'app.theme_builder',
				'pages'       => array( 'site-editor.php', 'gs-design-studio' ),
				'risk'        => $risk,
				'cap'         => 'edit_theme_options',
				'run'         => $run,
				'risk_for'    => null,
			);
		};
		$add(
			'app_sections_map',
			'The theme\'s dashboards and app sections: every dashboard (wallet, points wallet, vendor, project manager, affiliate, project workspace) with its tabs, each tab\'s page and audience pages, the named live sections (blocks), the project workspace and task popup layouts, site popups, group and profile banners, the activity feed layout and the store views. Use with app_studio_map for templates and parts.',
			array(),
			'read',
			static function () {
				return gend_society_tsc_map();
			}
		);
		$add(
			'app_section_page_read',
			'Read one section page (a dashboard tab page, popup, banner, workspace/task popup layout, activity or social layout) by id from app_sections_map: its builder content, title and when it was changed.',
			array( 'id' => $num ),
			'read',
			static function ( $a ) {
				$p = get_post( (int) ( $a['id'] ?? 0 ) );
				if ( ! $p || ! in_array( $p->post_type, gend_society_tsc_types(), true ) ) {
					return array( 'error' => 'No such section page. app_sections_map lists them.' );
				}
				$c = (string) $p->post_content;
				return array(
					'id'       => (int) $p->ID,
					'type'     => $p->post_type,
					'title'    => get_the_title( $p ),
					'modified' => $p->post_modified_gmt,
					'content'  => strlen( $c ) > 60000 ? substr( $c, 0, 60000 ) : $c,
					'truncated' => strlen( $c ) > 60000,
					'blocks'   => preg_match_all( '#data-gs-live-block="([^"]+)"#', $c, $m ) ? array_values( array_unique( $m[1] ) ) : array(),
				);
			}
		);
		$add(
			'app_section_page_save',
			'Replace a section page\'s content (GenD Builder HTML or block markup; live sections stay <div data-gs-live-block="gend-society/live-…"> placeholders inside data-gsb="widget" wrappers). Pass the modified time you read: a newer edit is never overwritten. The previous version is kept as a revision.',
			array(
				'id'       => $num,
				'content'  => $str,
				'modified' => $str,
				'title'    => $str,
			),
			'write',
			static function ( $a ) {
				$p = get_post( (int) ( $a['id'] ?? 0 ) );
				if ( ! $p || ! in_array( $p->post_type, gend_society_tsc_types(), true ) ) {
					return array( 'error' => 'No such section page.' );
				}
				if ( ! empty( $a['modified'] ) && (string) $a['modified'] !== (string) $p->post_modified_gmt ) {
					return array( 'error' => 'It was changed since you read it (now ' . $p->post_modified_gmt . '). Read it again and merge.' );
				}
				if ( wp_check_post_lock( $p->ID ) ) {
					return array( 'error' => 'Someone has it open in the editor right now. Try again when they are done.' );
				}
				$content = (string) ( $a['content'] ?? '' );
				if ( '' === trim( $content ) || strlen( $content ) > 400000 ) {
					return array( 'error' => 'Send the whole content (not empty, under 400 KB).' );
				}
				if ( ! current_user_can( 'unfiltered_html' ) ) {
					$content = wp_kses_post( $content );
				}
				wp_save_post_revision( $p->ID );
				$upd = array( 'ID' => $p->ID, 'post_content' => $content );
				if ( ! empty( $a['title'] ) ) {
					$upd['post_title'] = sanitize_text_field( (string) $a['title'] );
				}
				$r = wp_update_post( wp_slash( $upd ), true );
				if ( is_wp_error( $r ) ) {
					return array( 'error' => $r->get_error_message() );
				}
				return array( 'saved' => true, 'id' => (int) $p->ID, 'modified' => get_post( $p->ID )->post_modified_gmt );
			}
		);
		$add(
			'app_dashboard_tab_page',
			'Make (or open) the page of a dashboard tab: dashboard + tab from app_sections_map. Without audience it is the tab\'s main page (split into its wording and live sections the first time); with audience {who: in|out, roles: [site roles], memberTypes: [member types]} it makes a page for that audience (a copy of the main page). Returns the page id to read and save.',
			array(
				'dashboard' => $str,
				'tab'       => $str,
				'audience'  => $obj,
			),
			'write',
			static function ( $a ) {
				$params = array(
					'tag' => (string) ( $a['dashboard'] ?? '' ),
					'tab' => (string) ( $a['tab'] ?? '' ),
				);
				if ( isset( $a['audience'] ) && is_array( $a['audience'] ) ) {
					$params['audience'] = $a['audience'];
				}
				return gend_society_chat_tools_rest_json( 'POST', '/gend-society/v1/dashboard-tab-page', $params );
			}
		);
		$add(
			'app_dashboard_tabs_save',
			'Order, rename and hide a dashboard\'s tabs: dashboard + tabs [{key, label, hidden}] in the order to show (label "" keeps the original name).',
			array(
				'dashboard' => $str,
				'tabs'      => array( 'type' => 'array', 'items' => $obj ),
			),
			'write',
			static function ( $a ) {
				return gend_society_chat_tools_rest_json( 'POST', '/gend-society/v1/dashboard-pages/tabs', array( 'tag' => (string) ( $a['dashboard'] ?? '' ), 'tabs' => (array) ( $a['tabs'] ?? array() ) ) );
			}
		);
		$add(
			'app_popup_save',
			'Create or change a site popup. New: title (+ template blank|newsletter|announcement|offer|contact). Change: id + any of title, slug, status publish|draft, settings {width, max_height, position center|top|bottom|left|right|bottom-right…, padding, radius, background, text, shadow, overlay_color, overlay_opacity, overlay_blur, close_button, close_on_overlay, close_on_esc yes|no, animation, duration, trigger click|load|scroll|exit, delay, scroll, frequency always|session|days|once, days, pages all|only|except, page_ids, paths, audience all|in|out, roles, devices all|desktop|mobile}. Its content is saved with app_section_page_save. Links open it with #popup-<slug>.',
			array(
				'id'       => $num,
				'title'    => $str,
				'template' => $str,
				'slug'     => $str,
				'status'   => $str,
				'settings' => $obj,
			),
			'write',
			static function ( $a ) {
				if ( empty( $a['id'] ) ) {
					return gend_society_chat_tools_rest_json( 'POST', '/gend-society/v1/popups', array( 'title' => (string) ( $a['title'] ?? '' ), 'template' => (string) ( $a['template'] ?? 'blank' ) ) );
				}
				$params = array_intersect_key( $a, array_flip( array( 'title', 'slug', 'status', 'settings' ) ) );
				return gend_society_chat_tools_rest_json( 'POST', '/gend-society/v1/popups/' . (int) $a['id'], $params );
			}
		);
		$add(
			'app_banner_save',
			'Create or change a group or profile banner. New: title + scope group|profile (+ kind migrate|payments|token for an editable copy of a built-in group banner). Change: id + any of title, status publish|draft, settings {who managers|members|nonmembers|visitors|everyone (groups) or owner|others|visitors|everyone (profiles), when always|needs_migration|payments_off|payments_on|migrated|has_app|no_app, start, end (YYYY-MM-DD), dismissible yes|no, priority 0-99}. Content with app_section_page_save.',
			array(
				'id'       => $num,
				'title'    => $str,
				'scope'    => $str,
				'kind'     => $str,
				'status'   => $str,
				'settings' => $obj,
			),
			'write',
			static function ( $a ) {
				if ( empty( $a['id'] ) ) {
					return gend_society_chat_tools_rest_json( 'POST', '/gend-society/v1/group-banners', array( 'title' => (string) ( $a['title'] ?? '' ), 'scope' => (string) ( $a['scope'] ?? 'group' ), 'kind' => (string) ( $a['kind'] ?? 'custom' ) ) );
				}
				$params = array_intersect_key( $a, array_flip( array( 'title', 'status', 'settings' ) ) );
				return gend_society_chat_tools_rest_json( 'POST', '/gend-society/v1/group-banners/' . (int) $a['id'], $params );
			}
		);
		$add(
			'app_theme_sections_style',
			'Style every dashboard and app section from the brand in one go: each section\'s colour roles (buttons, button text, cards, text, headings, links, borders, fields…) from the palette, button shape and hover, the workspace and task popups. Then reviews it: text/background and button pairs are checked for contrast and fixed. Colours someone already chose are kept unless overwrite. Use dry_run to see the plan first.',
			array(
				'overwrite'     => $bol,
				'dry_run'       => $bol,
				'button_radius' => $num,
				'card_radius'   => $num,
				'hover'         => $str,
				'enter'         => $str,
				'confirm_main_site' => $bol,
			),
			'write',
			static function ( $a ) {
				return gend_society_theme_sections_style( (array) $a );
			}
		);
		return $tools;
	},
	30
);

// When the brand palette changes (onboarding's style guide, the Design Studio), the sections follow it: colours
// nobody chose by hand are set from the new palette.
add_action(
	'gend_society_brand_applied',
	static function () {
		if ( get_option( 'gend_society_tsc_follow' ) ) {
			gend_society_theme_sections_style( array() );
		}
	}
);
add_action(
	'save_post_wp_global_styles',
	static function () {
		static $queued = false;
		// Only sites whose sections were styled from the brand (onboarding, or on request) follow it automatically.
		if ( $queued || ! get_option( 'gend_society_tsc_follow' ) ) {
			return;
		}
		$queued = true;
		// After the request has saved everything (the palette may be written in several steps).
		add_action(
			'shutdown',
			static function () {
				if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
					wp_clean_theme_json_cache();
				}
				gend_society_theme_sections_style( array() );
			},
			5
		);
	}
);


/* ── Building the sections (onboarding and chat): dashboards, popups, visitor pages, their wording ─────── */

/**
 * The editable wording of a page: text between tags outside live sections, scripts, styles and kept assets.
 *
 * @param string $content Page content.
 * @return string[]
 */
function gend_society_tsc_words( $content ) {
	$c = preg_replace( '#<(script|style|textarea|select|svg)\b.*?</\1>#is', '', (string) $content );
	// The hidden assets kept by Make it editable.
	while ( function_exists( 'gend_society_ldp_find' ) && ( $el = gend_society_ldp_find( $c, '<div\b[^>]*class="[^"]*\bgs-mk-assets\b[^"]*"[^>]*>' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		$c = substr( $c, 0, $el[0] ) . substr( $c, $el[1] );
	}
	$out = array();
	if ( preg_match_all( '#>([^<>]+)<#', $c, $m ) ) {
		foreach ( $m[1] as $t ) {
			$t = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $t, ENT_QUOTES ) ) );
			if ( '' !== $t && mb_strlen( $t ) <= 400 && preg_match( '/\p{L}{2,}/u', $t ) && false === strpos( $t, '{{' ) && ! preg_match( '#^(https?:|/|www\.)#', $t ) ) {
				$out[ $t ] = true;
			}
		}
	}
	return array_keys( $out );
}

/**
 * Replaces wording in a page (whole text nodes only; live sections and tokens are never touched).
 *
 * @param string $content Content.
 * @param array  $texts   from => to.
 * @param int    $n       Replacements made.
 * @return string
 */
function gend_society_tsc_reword( $content, array $texts, &$n = 0 ) {
	$keep = array();
	$c    = preg_replace_callback(
		'#<(script|style|textarea|select)\b.*?</\1>#is',
		static function ( $m ) use ( &$keep ) {
			$keep[] = $m[0];
			return "\x03" . ( count( $keep ) - 1 ) . "\x03";
		},
		(string) $content
	);
	$c = preg_replace_callback(
		'#>([^<>]+)<#',
		static function ( $m ) use ( $texts, &$n ) {
			$t = trim( preg_replace( '/\s+/', ' ', html_entity_decode( $m[1], ENT_QUOTES ) ) );
			if ( '' === $t || ! isset( $texts[ $t ] ) ) {
				return $m[0];
			}
			preg_match( '/^\s*/', $m[1], $lead );
			preg_match( '/\s*$/', $m[1], $trail );
			++$n;
			return '>' . $lead[0] . esc_html( $texts[ $t ] ) . $trail[0] . '<';
		},
		$c
	);
	return preg_replace_callback(
		"#\x03(\\d+)\x03#",
		static function ( $m ) use ( $keep ) {
			return $keep[ (int) $m[1] ];
		},
		$c
	);
}

add_filter(
	'gend_society_chat_tools',
	static function ( array $tools ) {
		$str = array( 'type' => 'string' );
		$obj = array( 'type' => 'object' );
		$add = static function ( $name, $description, $parameters, $risk, $run ) use ( &$tools ) {
			$tools[ $name ] = array(
				'name'        => $name,
				'description' => $description,
				'parameters'  => $parameters,
				'area'        => 'app.theme_builder',
				'pages'       => array( 'site-editor.php', 'gs-design-studio' ),
				'risk'        => $risk,
				'cap'         => 'edit_theme_options',
				'run'         => $run,
				'risk_for'    => null,
			);
		};
		$add(
			'app_dashboard_build',
			'Build a dashboard\'s pages: every tab of the dashboard (wallet: gend_wallet, points wallet: psoo_wallet_dashboard, vendor: psoo_vendor_dashboard, project manager: psoo_project_manager_groups, affiliate: affiliate_sales_dashboard) gets its page, split into its wording (editable) and its live sections; or dashboard "project_popups" lays out the project workspace and task popups. Pages already designed are left as they are. Returns the page ids (word them with app_pages_wording).',
			array( 'dashboard' => $str ),
			'write',
			static function ( $a ) {
				$tag = sanitize_key( (string) ( $a['dashboard'] ?? '' ) );
				if ( 'project_popups' === $tag ) {
					$out = array();
					foreach ( array( 'workspace', 'task' ) as $k ) {
						$r     = gend_society_chat_tools_rest_json( 'POST', '/gend-society/v1/pm-popup-page', array( 'kind' => $k ) );
						$out[] = array( 'popup' => $k, 'page_id' => (int) ( $r['pageId'] ?? 0 ) );
					}
					return array( 'pages' => $out );
				}
				$all = function_exists( 'gend_society_dp_dashboards' ) ? gend_society_dp_dashboards() : array();
				if ( ! isset( $all[ $tag ] ) || ! empty( $all[ $tag ]['noPages'] ) ) {
					return array( 'error' => 'Unknown dashboard. app_sections_map lists them.' );
				}
				if ( ! shortcode_exists( $tag ) ) {
					return array( 'error' => 'This dashboard is not on this site.' );
				}
				$out = array();
				foreach ( array_keys( $all[ $tag ]['tabs'] ) as $k ) {
					$r     = gend_society_chat_tools_rest_json( 'POST', '/gend-society/v1/dashboard-tab-page', array( 'tag' => $tag, 'tab' => $k ) );
					$out[] = array( 'tab' => $k, 'label' => $all[ $tag ]['tabs'][ $k ], 'page_id' => (int) ( $r['pageId'] ?? 0 ) );
				}
				return array( 'pages' => $out );
			}
		);
		$add(
			'app_visitor_pages_build',
			'Build the group pages visitors see: for every group tab with a built-in visitor page (business plan, organization, marketing, projects, payments, proposals…), a page for signed-out visitors and one for signed-in non-members, starting as editable content filled in for each group. Tabs that already have such a page are left as they are. Returns the page ids (word them with app_pages_wording).',
			array(),
			'write',
			static function () {
				$vtabs = (array) apply_filters( 'gend_society_sp_visitor_tabs', array() );
				if ( ! $vtabs || ! function_exists( 'gend_society_sp_audience_pages' ) ) {
					return array( 'pages' => array(), 'note' => 'This site has no group visitor pages.' );
				}
				$out = array();
				foreach ( array_keys( $vtabs ) as $slug ) {
					$have = array( 'out' => 0, 'in' => 0 );
					foreach ( gend_society_sp_audience_pages( 'groups', $slug ) as $p ) {
						$aud = gend_society_sp_clean_audience( get_post_meta( $p->ID, '_gs_audience', true ) );
						if ( 'out' === $aud['who'] ) {
							$have['out'] = (int) $p->ID;
						} elseif ( in_array( 'non-member', (array) $aud['roles'], true ) ) {
							$have['in'] = (int) $p->ID;
						}
					}
					foreach ( array( 'out', 'in' ) as $as ) {
						$id = $have[ $as ];
						if ( ! $id ) {
							$r  = gend_society_chat_tools_rest_json(
								'POST',
								'/gend-society/v1/social-pages/groups/page',
								array(
									'slug'     => $slug,
									'start'    => 'visitor-' . $as,
									'title'    => ucwords( str_replace( '-', ' ', $slug ) ) . ( 'out' === $as ? ' — visitors' : ' — non-members' ),
									'audience' => 'out' === $as ? array( 'who' => 'out' ) : array( 'who' => 'in', 'roles' => array( 'non-member' ) ),
								)
							);
							$id = (int) ( $r['id'] ?? 0 );
						}
						$out[] = array( 'tab' => $slug, 'for' => 'out' === $as ? 'signed-out visitors' : 'signed-in non-members', 'page_id' => $id );
					}
				}
				return array( 'pages' => $out );
			}
		);
		$add(
			'app_pages_wording',
			'The wording of section pages (ids from app_dashboard_build, app_visitor_pages_build or app_sections_map). Without texts: returns each page\'s editable wording (headings, text, button labels; live sections and {{tokens}} are not included). With texts {shown text: new text}: replaces those whole texts on those pages (previous versions kept as revisions).',
			array(
				'ids'   => array( 'type' => 'array', 'items' => array( 'type' => 'number' ) ),
				'texts' => $obj,
			),
			'write',
			static function ( $a ) {
				$ids   = array_slice( array_map( 'intval', (array) ( $a['ids'] ?? array() ) ), 0, 40 );
				$texts = array();
				foreach ( (array) ( $a['texts'] ?? array() ) as $from => $to ) {
					$from = trim( (string) $from );
					$to   = trim( wp_strip_all_tags( (string) $to ) );
					if ( '' !== $from && '' !== $to && $from !== $to && false === strpos( $from, '{{' ) ) {
						$texts[ $from ] = mb_substr( $to, 0, 600 );
					}
				}
				$out = array();
				foreach ( $ids as $id ) {
					$p = get_post( $id );
					if ( ! $p || ! in_array( $p->post_type, gend_society_tsc_types(), true ) ) {
						continue;
					}
					if ( ! $texts ) {
						$out[] = array( 'id' => $id, 'title' => get_the_title( $p ), 'texts' => array_slice( gend_society_tsc_words( $p->post_content ), 0, 150 ) );
						continue;
					}
					if ( wp_check_post_lock( $id ) ) {
						$out[] = array( 'id' => $id, 'skipped' => 'open in the editor' );
						continue;
					}
					$n   = 0;
					$new = gend_society_tsc_reword( $p->post_content, $texts, $n );
					if ( $n ) {
						wp_save_post_revision( $id );
						wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $new ) ) );
					}
					$out[] = array( 'id' => $id, 'replaced' => $n );
				}
				return array( 'pages' => $out );
			}
		);
		return $tools;
	},
	31
);
