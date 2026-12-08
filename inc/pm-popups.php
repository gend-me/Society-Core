<?php
/**
 * The project workspace (the sidebar popup) and the task popup, designed in the GenD Builder
 * (owner 2026-12-01: "edit the workspace project page which on gend.me is a sidebar popup and edit the task popup").
 *
 * The projects plugin prints both shells once per page (psoo_pm_render_drawer_and_task_modal; filter
 * psoo_pm_drawer_task_modal_html) and its script fills them. Here each shell is cut into blocks that keep the
 * plugin's element ids, so the script still finds them wherever they are placed:
 *  - workspace: Workspace Header (back button + project name), Workspace Area (the tabs, tasks, files, chat the
 *    script draws) - plus any other blocks (text, buttons, forms) around them;
 *  - task popup: Task Title, Task Assignee & Due Date, Task Description, Subtasks, Task Contract, Time Tracking.
 * Design Studio > Store > Project Pages has "Workspace & task popups": Edit layout opens each in the builder, and
 * the workspace's tabs (Tasks, Milestones, Files, Members, Time, Chat) can be renamed, reordered and hidden.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** kind => [ title, layout ] */
function gend_society_pmp_kinds() {
	return array(
		'workspace' => __( 'Project workspace popup', 'gend-society' ),
		'task'      => __( 'Task popup', 'gend-society' ),
	);
}

/** tag => [ slug, label, description, kind, selector of the original part ] */
function gend_society_pmp_parts() {
	return array(
		'gend_pm_ws_header'     => array( 'pm-workspace-header', __( 'Workspace Header', 'gend-society' ), __( 'The project workspace’s back button and project name.', 'gend-society' ), 'workspace', '<div\b[^>]*class="psoo-pm-drawer__header"[^>]*>' ),
		'gend_pm_ws_area'       => array( 'pm-workspace-area', __( 'Workspace Area', 'gend-society' ), __( 'The project’s description, tabs (tasks, milestones, files, members, time, chat) and their contents.', 'gend-society' ), 'workspace', '<div\b[^>]*id="psoo-pm-drawer-body"[^>]*>' ),
		'gend_pm_task_title'    => array( 'pm-task-title', __( 'Task Title', 'gend-society' ), __( 'The task’s name and the close button.', 'gend-society' ), 'task', '<div\b[^>]*class="psoo-pm-modal__header"[^>]*>' ),
		'gend_pm_task_meta'     => array( 'pm-task-assignee-due', __( 'Task Assignee & Due Date', 'gend-society' ), __( 'Who the task is assigned to and when it is due.', 'gend-society' ), 'task', '<div\b[^>]*class="psoo-pm-task-meta-bar"[^>]*>' ),
		'gend_pm_task_desc'     => array( 'pm-task-description', __( 'Task Description', 'gend-society' ), __( 'The task’s description with its save button.', 'gend-society' ), 'task', '<div\b[^>]*class="psoo-pm-task-description"[^>]*>' ),
		'gend_pm_task_subtasks' => array( 'pm-task-subtasks', __( 'Subtasks', 'gend-society' ), __( 'The task’s subtasks and the add-subtask row.', 'gend-society' ), 'task', '<div\b[^>]*class="psoo-pm-task-subtasks"[^>]*>' ),
		'gend_pm_task_contract' => array( 'pm-task-contract', __( 'Task Contract', 'gend-society' ), __( 'The task’s contract: price, status and its actions.', 'gend-society' ), 'task', '<div\b[^>]*id="psoo-pm-task-contract-wrap"[^>]*>' ),
		'gend_pm_task_time'     => array( 'pm-task-time-tracking', __( 'Time Tracking', 'gend-society' ), __( 'Start / stop timer and log time by hand.', 'gend-society' ), 'task', '<div\b[^>]*class="psoo-pm-time-tracker-widget"[^>]*>' ),
	);
}

/** The original shells (the plugin's own render, without this module). */
function gend_society_pmp_original() {
	static $html = null;
	if ( null === $html ) {
		$html = '';
		if ( function_exists( 'psoo_pm_render_drawer_and_task_modal' ) ) {
			$GLOBALS['gend_society_pmp_off'] = true;
			ob_start();
			psoo_pm_render_drawer_and_task_modal();
			$html = (string) ob_get_clean();
			unset( $GLOBALS['gend_society_pmp_off'] );
		}
	}
	return $html;
}

/**
 * One part's HTML.
 *
 * @param string $tag Part tag.
 * @return string
 */
function gend_society_pmp_part( $tag ) {
	$parts = gend_society_pmp_parts();
	if ( ! isset( $parts[ $tag ] ) || ! function_exists( 'gend_society_ldp_find' ) ) {
		return '';
	}
	$html = gend_society_pmp_original();
	$el   = $html ? gend_society_ldp_find( $html, $parts[ $tag ][4] ) : null;
	if ( ! $el ) {
		return '';
	}
	$out  = substr( $html, $el[0], $el[1] - $el[0] );
	$edit = function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing();
	if ( $edit ) {
		// Editors run no scripts: the parts the script fills show sample content in the plugin's own markup.
		if ( 'gend_pm_ws_header' === $tag ) {
			$out = str_replace( '<h2 class="psoo-pm-drawer__title" id="psoo-pm-drawer-project-title"></h2>', '<h2 class="psoo-pm-drawer__title" id="psoo-pm-drawer-project-title">' . esc_html__( 'Website launch', 'gend-society' ) . '</h2>', $out );
		} elseif ( 'gend_pm_task_title' === $tag ) {
			$out = str_replace( 'id="psoo-pm-task-modal-title"></h2>', 'id="psoo-pm-task-modal-title">' . esc_html__( 'Design the home page', 'gend-society' ) . '</h2>', $out );
		} elseif ( 'gend_pm_ws_area' === $tag ) {
			$out = preg_replace( '#(<div\b[^>]*id="psoo-pm-drawer-body"[^>]*>).*?(</div>)$#s', '$1' . gend_society_pmp_area_sample() . '$2', $out );
		} elseif ( 'gend_pm_task_contract' === $tag ) {
			$out = str_replace( '<div id="psoo-pm-task-contract-body">', '<div id="psoo-pm-task-contract-body"><p class="psoo-pm-hint">' . esc_html__( 'The task’s contract shows here: its price, status and actions.', 'gend-society' ) . '</p>', $out );
		} elseif ( 'gend_pm_task_subtasks' === $tag ) {
			$out = str_replace( 'id="psoo-pm-task-modal-subtasks-wrap" style="margin-bottom: 12px;">', 'id="psoo-pm-task-modal-subtasks-wrap" style="margin-bottom: 12px;"><div class="psoo-pm-task-row"><span class="psoo-pm-task-title">' . esc_html__( 'Pick the colours', 'gend-society' ) . '</span></div><div class="psoo-pm-task-row"><span class="psoo-pm-task-title">' . esc_html__( 'Write the headline', 'gend-society' ) . '</span></div>', $out );
		}
	}
	return $out;
}

/** What the workspace area looks like with a project open (editors only; on the site the script draws it). */
function gend_society_pmp_area_sample() {
	$tabs = gend_society_pmp_ws_tabs();
	$nav  = '';
	$i    = 0;
	foreach ( $tabs as $key => $t ) {
		if ( ! empty( $t['hidden'] ) ) {
			continue;
		}
		$nav .= '<button class="psoo-pm-drawer-tab' . ( 0 === $i++ ? ' psoo-pm-drawer-tab--active' : '' ) . ( 'chat' === $key ? ' psoo-pm-drawer-tab--chat' : '' ) . '" data-dtab="' . esc_attr( $key ) . '">' . esc_html( $t['label'] ) . '</button>';
	}
	$task = static function ( $t ) {
		return '<div class="psoo-pm-task-row"><input type="checkbox" class="psoo-pm-task-check" disabled> <span class="psoo-pm-task-title">' . esc_html( $t ) . '</span></div>';
	};
	return '<div class="psoo-pm-drawer__description psoo-pm-rich"><p>' . esc_html__( 'A new website for the spring launch: pages, copy and the store.', 'gend-society' ) . '</p></div>'
		. '<nav class="psoo-pm-drawer-tabs">' . $nav . '</nav>'
		. '<div class="psoo-pm-drawer-panel psoo-pm-drawer-panel--active" data-dpanel="tasks"><div id="psoo-pm-task-lists-wrap">'
		. '<div class="psoo-pm-list-block"><div class="psoo-pm-list-block__header"><span class="psoo-pm-list-block__title">' . esc_html__( 'Design', 'gend-society' ) . '</span></div><div class="psoo-pm-list-block__body">' . $task( __( 'Design the home page', 'gend-society' ) ) . $task( __( 'Pick the brand colours', 'gend-society' ) ) . '</div></div>'
		. '<div class="psoo-pm-list-block"><div class="psoo-pm-list-block__header"><span class="psoo-pm-list-block__title">' . esc_html__( 'Content', 'gend-society' ) . '</span></div><div class="psoo-pm-list-block__body">' . $task( __( 'Write the About page', 'gend-society' ) ) . '</div></div>'
		. '</div></div>';
}

add_action(
	'init',
	static function () {
		foreach ( gend_society_pmp_parts() as $tag => $d ) {
			add_shortcode(
				$tag,
				static function () use ( $tag ) {
					return gend_society_pmp_part( $tag );
				}
			);
		}
	},
	5
);
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		foreach ( gend_society_pmp_parts() as $tag => $d ) {
			$blocks[ $d[0] ] = array(
				'tag'      => $tag,
				'category' => 'gend-projects',
			);
		}
		return $blocks;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		foreach ( gend_society_pmp_parts() as $tag => $d ) {
			$info[ $tag ] = array(
				'label'       => $d[1],
				'description' => $d[2],
				'shows'       => array(),
				'audience'    => '',
			);
		}
		return $info;
	}
);
// Only offered on the popups' own layouts.
add_filter(
	'gend_society_block_contexts',
	static function ( $map ) {
		foreach ( gend_society_pmp_parts() as $d ) {
			$map[ 'gend-society/live-' . $d[0] ] = array( 'gs_dash_page' );
		}
		return $map;
	}
);

/* ── The layouts ───────────────────────────────────────────────────────── */

/**
 * The layout page of a popup.
 *
 * @param string $kind workspace|task.
 * @param bool   $any  Drafts too.
 * @return WP_Post|null
 */
function gend_society_pmp_page( $kind, $any = false ) {
	$ids = get_posts(
		array(
			'post_type'      => 'gs_dash_page',
			'post_status'    => $any ? array( 'publish', 'draft' ) : 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_gs_pm_popup', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- two posts.
			'meta_value'     => $kind, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	return $ids ? get_post( (int) $ids[0] ) : null;
}

/**
 * Starting layout: the plugin's own arrangement, as blocks.
 *
 * @param string $kind workspace|task.
 * @return string
 */
function gend_society_pmp_default( $kind ) {
	$ph = static function ( $slug ) {
		return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live"><div data-gs-live-block="gend-society/live-' . $slug . '"></div></div>';
	};
	if ( 'workspace' === $kind ) {
		$html = '<section data-gsb="section" class="gs-pmp gs-pmp--workspace">' . $ph( 'pm-workspace-header' ) . $ph( 'pm-workspace-area' ) . '</section>';
	} else {
		$html = '<section data-gsb="section" class="gs-pmp gs-pmp--task">' . $ph( 'pm-task-title' )
			. '<div data-gsb="container" class="psoo-pm-modal__body psoo-pm-task-modal-grid">'
			. '<div data-gsb="container" class="psoo-pm-task-modal-main">' . $ph( 'pm-task-assignee-due' ) . $ph( 'pm-task-description' ) . $ph( 'pm-task-subtasks' ) . '</div>'
			. '<div data-gsb="container" class="psoo-pm-task-modal-sidebar">' . $ph( 'pm-task-contract' ) . $ph( 'pm-task-time-tracking' ) . '</div>'
			. '</div></section>';
	}
	return "<!-- wp:html -->\n" . $html . "\n<!-- /wp:html -->";
}

/* ── On the site: the designed layouts replace the shells' insides ─────── */

add_filter(
	'psoo_pm_drawer_task_modal_html',
	static function ( $html ) {
		if ( ! empty( $GLOBALS['gend_society_pmp_off'] ) || ! function_exists( 'gend_society_ldp_find' ) ) {
			return $html;
		}
		$swap = static function ( $html, $kind, $open_re ) {
			$p = gend_society_pmp_page( $kind );
			if ( ! $p || trim( (string) $p->post_content ) === trim( gend_society_pmp_default( $kind ) ) ) {
				return $html; // Not designed yet: exactly as it was.
			}
			$el = gend_society_ldp_find( $html, $open_re );
			if ( ! $el || ! preg_match( '#^<div\b[^>]*>#', substr( $html, $el[0] ), $open ) ) {
				return $html;
			}
			$GLOBALS['gend_society_pmp_off'] = true; // The parts read the original shells.
			$inner                           = do_shortcode( do_blocks( $p->post_content ) );
			unset( $GLOBALS['gend_society_pmp_off'] );
			return substr( $html, 0, $el[0] ) . $open[0] . '<div class="gs-pmp-page" data-page="' . (int) $p->ID . '">' . $inner . '</div></div>' . substr( $html, $el[1] );
		};
		$html = $swap( $html, 'workspace', '<div\b[^>]*class="psoo-pm-drawer__content"[^>]*>' );
		$html = $swap( $html, 'task', '<div\b[^>]*class="psoo-pm-modal__box psoo-pm-modal__box--large"[^>]*>' );
		return $html . gend_society_pmp_tabs_script();
	}
);

/* ── The workspace's tabs (rename / reorder / hide) ────────────────────── */

/** key => [ label, hidden ] in order. */
function gend_society_pmp_ws_tabs() {
	$def = array(
		'tasks'      => __( 'Tasks', 'gend-society' ),
		'milestones' => __( 'Milestones', 'gend-society' ),
		'files'      => __( 'Files', 'gend-society' ),
		'members'    => __( 'Members', 'gend-society' ),
		'time'       => __( 'Time', 'gend-society' ),
		'chat'       => __( 'Chat', 'gend-society' ),
	);
	$s     = function_exists( 'gend_society_dp_get' ) ? gend_society_dp_get( 'psoo_pm_workspace' ) : array( 'order' => array(), 'tabs' => array() );
	$order = array_values( array_unique( array_merge( array_intersect( (array) $s['order'], array_keys( $def ) ), array_keys( $def ) ) ) );
	$out   = array();
	foreach ( $order as $k ) {
		$t         = isset( $s['tabs'][ $k ] ) ? (array) $s['tabs'][ $k ] : array();
		$out[ $k ] = array(
			'label'  => isset( $t['label'] ) && '' !== trim( (string) $t['label'] ) ? (string) $t['label'] : $def[ $k ],
			'hidden' => ! empty( $t['hidden'] ),
			'custom' => isset( $t['label'] ) && '' !== trim( (string) $t['label'] ),
		);
	}
	return $out;
}

/** Applies the tab choices whenever the script draws the workspace (only when something was changed). */
function gend_society_pmp_tabs_script() {
	$tabs = gend_society_pmp_ws_tabs();
	$s    = function_exists( 'gend_society_dp_get' ) ? gend_society_dp_get( 'psoo_pm_workspace' ) : array( 'order' => array(), 'tabs' => array() );
	if ( ! $s['order'] && ! $s['tabs'] ) {
		return '';
	}
	$cfg = array();
	foreach ( $tabs as $k => $t ) {
		$cfg[] = array( $k, $t['custom'] ? $t['label'] : '', $t['hidden'] );
	}
	return '<script>(function(){var C=' . wp_json_encode( $cfg ) . ';function fix(nav){if(!nav||nav.__gsPmp)return;nav.__gsPmp=1;var first=null;C.forEach(function(c){var b=nav.querySelector(\'[data-dtab="\'+c[0]+\'"]\');if(!b)return;nav.appendChild(b);if(c[1]){for(var i=b.childNodes.length-1;i>=0;i--){var n=b.childNodes[i];if(n.nodeType===3&&n.nodeValue.trim()){n.nodeValue=c[1];break;}}}if(c[2]){b.style.display="none";if(b.classList.contains("psoo-pm-drawer-tab--active"))b.__gsWasActive=1;}else if(!first)first=b;});var act=nav.querySelector(".psoo-pm-drawer-tab--active");if(act&&act.style.display==="none"&&first)first.click();}'
		. 'var mo=new MutationObserver(function(){document.querySelectorAll("#psoo-pm-drawer-body .psoo-pm-drawer-tabs").forEach(fix);});function go(){var b=document.getElementById("psoo-pm-drawer-body")||document.body;mo.observe(document.body,{childList:true,subtree:true});document.querySelectorAll(".psoo-pm-drawer-tabs").forEach(fix);}if(document.body)go();else document.addEventListener("DOMContentLoaded",go);})();</script>';
}

// The workspace's tabs in Project Pages (same rename / reorder / hide rows as the other dashboards; no pages).
add_filter(
	'gend_society_dp_areas',
	static function ( $areas ) {
		if ( isset( $areas['projects'] ) ) {
			$areas['projects']['dashboards'][] = array(
				'tag'     => 'psoo_pm_workspace',
				'title'   => __( 'Project workspace tabs', 'gend-society' ),
				'button'  => '.psoo-pm-drawer-tab[data-dtab="%s"]',
				'panel'   => '.psoo-pm-drawer-panel[data-dpanel="%s"]',
				'tabs'    => array(
					'tasks'      => __( 'Tasks', 'gend-society' ),
					'milestones' => __( 'Milestones', 'gend-society' ),
					'files'      => __( 'Files', 'gend-society' ),
					'members'    => __( 'Members', 'gend-society' ),
					'time'       => __( 'Time', 'gend-society' ),
					'chat'       => __( 'Chat', 'gend-society' ),
				),
				'attr'    => 'data-dtab',
				'noPages' => true,
			);
			$areas['projects']['pmPopups'] = true;
		}
		return $areas;
	}
);
add_filter(
	'gend_society_dp_area_data',
	static function ( $out ) {
		if ( empty( $out['pmPopups'] ) && ( ! isset( $out['title'] ) || false === strpos( (string) wp_json_encode( $out ), 'psoo_pm_workspace' ) ) ) {
			return $out;
		}
		$list = array();
		foreach ( gend_society_pmp_kinds() as $k => $title ) {
			$p      = gend_society_pmp_page( $k, true );
			$list[] = array(
				'kind'     => $k,
				'title'    => $title,
				'about'    => 'workspace' === $k ? __( 'The sidebar that opens with a project: its header, its tabs and anything you add around them.', 'gend-society' ) : __( 'The popup that opens with a task: title, assignee and due date, description, subtasks, contract and time tracking - each a block you can move, restyle or remove.', 'gend-society' ),
				'pageId'   => $p ? (int) $p->ID : 0,
				'designed' => $p && trim( (string) $p->post_content ) !== trim( gend_society_pmp_default( $k ) ),
				'editUrl'  => $p ? admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ) : '',
			);
		}
		$out['pmLayouts'] = $list;
		return $out;
	},
	30
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-society/v1',
			'/pm-popup-page',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'edit_theme_options' );
				},
				'callback'            => static function ( WP_REST_Request $r ) {
					$kind  = sanitize_key( (string) $r->get_param( 'kind' ) );
					$kinds = gend_society_pmp_kinds();
					if ( ! isset( $kinds[ $kind ] ) ) {
						return new WP_Error( 'gs_pmp', __( 'Unknown popup.', 'gend-society' ), array( 'status' => 400 ) );
					}
					if ( $r->get_param( 'reset' ) ) {
						$p = gend_society_pmp_page( $kind, true );
						if ( $p ) {
							wp_update_post( wp_slash( array( 'ID' => $p->ID, 'post_content' => gend_society_pmp_default( $kind ) ) ) );
						}
						return rest_ensure_response( array( 'reset' => true ) );
					}
					$p = gend_society_pmp_page( $kind, true );
					if ( ! $p ) {
						$id = wp_insert_post(
							wp_slash(
								array(
									'post_type'    => 'gs_dash_page',
									'post_status'  => 'publish',
									'post_title'   => $kinds[ $kind ],
									'post_content' => gend_society_pmp_default( $kind ),
								)
							),
							true
						);
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						update_post_meta( $id, '_gs_pm_popup', $kind );
						$p = get_post( $id );
					}
					return rest_ensure_response( array( 'pageId' => (int) $p->ID, 'editUrl' => admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ) ) );
				},
			)
		);
	}
);

/* ── The builder canvas: inside the popup's own frame, with its styles ── */

add_filter(
	'gend_builder_canvas_frame',
	static function ( $frame, $post ) {
		$kind = $post ? (string) get_post_meta( $post->ID, '_gs_pm_popup', true ) : '';
		if ( '' === $kind ) {
			return $frame;
		}
		if ( 'workspace' === $kind ) {
			return array( '<div class="psoo-pm-app gs-pmp-frame"><div class="psoo-pm-drawer gs-pmp-frame__drawer"><div class="psoo-pm-drawer__content">', '</div></div></div>' );
		}
		return array( '<div class="psoo-pm-app gs-pmp-frame"><div class="psoo-pm-modal gs-pmp-frame__modal"><div class="psoo-pm-modal__box psoo-pm-modal__box--large">', '</div></div></div>' );
	},
	10,
	2
);
add_action(
	'gend_builder_canvas_context',
	static function ( $is_tpl, $post_id ) {
		if ( ! $post_id || '' === (string) get_post_meta( $post_id, '_gs_pm_popup', true ) ) {
			return;
		}
		add_action(
			'wp_enqueue_scripts',
			static function () {
				if ( ! defined( 'PSOO_URL' ) ) {
					return;
				}
				wp_enqueue_style( 'dashicons' );
				wp_enqueue_style( 'psoo-pm-admin', PSOO_URL . 'assets/pm-admin.css', array(), defined( 'PSOO_VERSION' ) ? PSOO_VERSION : null );
				// The shells are fixed overlays on the site; in the builder they sit in the page at their width.
				wp_add_inline_style( 'psoo-pm-admin', '.gs-pmp-frame{padding:32px 0}.gs-pmp-frame .psoo-pm-drawer,.gs-pmp-frame .psoo-pm-modal{position:relative!important;inset:auto!important;display:block!important;z-index:auto!important;background:none!important}.gs-pmp-frame .psoo-pm-drawer__content{position:relative!important;inset:auto!important;transform:none!important;margin:0 0 0 auto;height:auto!important;min-height:80vh}.gs-pmp-frame .psoo-pm-modal__box{position:relative!important;inset:auto!important;transform:none!important;margin:0 auto;max-height:none!important}.gs-pmp-frame #gsb-root{max-width:none;padding:0;margin:0}' );
			},
			30
		);
	},
	10,
	2
);
