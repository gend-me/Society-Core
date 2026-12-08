<?php
/**
 * Live data blocks for custom dashboards (owner 2026-12-01): every dashboard section a business needs, as a
 * block with settings - sales and store, projects, warehouse (from WooCommerce stock) and HR (team members,
 * hiring from Talk Flows applications). The custom dashboards the onboarding chat builds use the same data.
 *
 * - Live data: one block per [gs_live] type (inc/live-widgets*.php), plus a generic Live Data block the builder
 *   turns existing [gs_live] widgets into. Options: view, date range, compare, auto refresh, title.
 * - Warehouse: Stock Levels, Low Stock, Stock Value, Stock Movement (units sold per product).
 * - HR: Team Members (by role), Hiring Pipeline (applicants per posting and stage). Workload per person is the
 *   Workload live data block.
 * Team data shows only to the site's team (same rule as [gs_live]); every block takes the dashboard look
 * (card, radius, hover, entrance animation) from inc/live-dashboards.php.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Look attributes (inc/live-dashboards.php), or none. */
function gend_society_ldb_look() {
	return function_exists( 'gend_society_ld_look_defaults' ) ? gend_society_ld_look_defaults() : array();
}

/** Wrap in the look. */
function gend_society_ldb_wrap( $html, $a, $base ) {
	return function_exists( 'gend_society_ld_look' ) ? gend_society_ld_look( $html, $a, $base ) : $html;
}

/** Whether the viewer is the site's team. */
function gend_society_ldb_team() {
	return function_exists( 'gend_society_live_is_team' ) ? gend_society_live_is_team() : current_user_can( 'edit_posts' );
}

/** Group, tag, label for every block here: tag => [ slug, label, description, category ]. */
function gend_society_ldb_defs() {
	$out = array(
		'gend_live_data' => array( 'live-data', __( 'Live Data', 'gend-society' ), __( 'Any live data widget: choose the data, the view and the period.', 'gend-society' ), 'gend-dashboards' ),
	);
	$cats = array(
		'sales'              => 'gend-data-sales',
		'top_products'       => 'gend-data-sales',
		'revenue_by_product' => 'gend-data-sales',
		'customers'          => 'gend-data-sales',
		'refunds'            => 'gend-data-sales',
		'commissions'        => 'gend-data-sales',
		'funnel'             => 'gend-data-sales',
		'my_orders'          => 'gend-data-sales',
		'projects'           => 'gend-data-projects',
		'tasks'              => 'gend-data-projects',
		'pipeline'           => 'gend-data-projects',
		'proposals'          => 'gend-data-projects',
		'my_projects'        => 'gend-data-projects',
		'workload'           => 'gend-data-hr',
		'community'          => 'gend-data-hr',
		'rewards'            => 'gend-data-sales',
	);
	$spec = function_exists( 'gend_society_live_pro_spec' ) ? gend_society_live_pro_spec() : array();
	foreach ( $spec as $type => $s ) {
		$out[ 'gend_live_' . $type ] = array( 'data-' . str_replace( '_', '-', $type ), $s['label'], sprintf( /* translators: %s: widget name */ __( '%s, live, with its views and period.', 'gend-society' ), $s['label'] ), isset( $cats[ $type ] ) ? $cats[ $type ] : 'gend-dashboards' );
	}
	$out += array(
		'gend_stock_levels'   => array( 'stock-levels', __( 'Stock Levels', 'gend-society' ), __( 'Products with their stock on hand and status.', 'gend-society' ), 'gend-data-warehouse' ),
		'gend_low_stock'      => array( 'low-stock', __( 'Low Stock', 'gend-society' ), __( 'Products at or below their low-stock point, and the ones out of stock.', 'gend-society' ), 'gend-data-warehouse' ),
		'gend_stock_value'    => array( 'stock-value', __( 'Stock Value', 'gend-society' ), __( 'Units on hand, stock value, low and out of stock counts.', 'gend-society' ), 'gend-data-warehouse' ),
		'gend_stock_movement' => array( 'stock-movement', __( 'Stock Movement', 'gend-society' ), __( 'Units sold per product over a period (stock going out).', 'gend-society' ), 'gend-data-warehouse' ),
		'gend_team_members'   => array( 'team-members', __( 'Team Members', 'gend-society' ), __( 'The people on the team and their roles.', 'gend-society' ), 'gend-data-hr' ),
		'gend_hiring'         => array( 'hiring-pipeline', __( 'Hiring Pipeline', 'gend-society' ), __( 'Applicants per open posting and stage (Talk Flows applications).', 'gend-society' ), 'gend-data-hr' ),
	);
	return $out;
}

/** Options per block (one list for the shortcodes and the editors). */
function gend_society_ldb_atts( $tag ) {
	$data = array(
		'view'    => '',
		'range'   => '30',
		'compare' => 'no',
		'refresh' => '0',
		'title'   => '',
	);
	if ( 'gend_live_data' === $tag ) {
		return array_merge( array( 'type' => 'sales' ), $data, gend_society_ldb_look() );
	}
	if ( 0 === strpos( $tag, 'gend_live_' ) ) {
		return array_merge( $data, gend_society_ldb_look() );
	}
	$own = array(
		'gend_stock_levels'   => array(
			'limit'    => '20',
			'sort'     => 'low',
			'category' => '',
			'show_sku' => 'yes',
			'title'    => '',
		),
		'gend_low_stock'      => array(
			'limit'        => '10',
			'include_out'  => 'yes',
			'title'        => '',
		),
		'gend_stock_value'    => array( 'title' => '' ),
		'gend_stock_movement' => array(
			'range' => '30',
			'limit' => '10',
			'title' => '',
		),
		'gend_team_members'   => array(
			'role'      => '',
			'limit'     => '24',
			'layout'    => 'cards',
			'show_role' => 'yes',
			'title'     => '',
		),
		'gend_hiring'         => array(
			'posting' => '',
			'title'   => '',
		),
	);
	return isset( $own[ $tag ] ) ? array_merge( $own[ $tag ], gend_society_ldb_look() ) : array();
}

/* ── Live data ─────────────────────────────────────────────────────────── */

/**
 * A [gs_live] widget with the block's options and look.
 *
 * @param string $type Widget type.
 * @param array  $a    Attributes.
 * @return string
 */
function gend_society_ldb_live( $type, $a ) {
	if ( ! shortcode_exists( 'gs_live' ) ) {
		return '';
	}
	$args = array(
		'type'  => $type,
		'range' => (int) $a['range'],
		'title' => $a['title'],
	);
	if ( '' !== $a['view'] ) {
		$args['view'] = $a['view'];
	}
	if ( 'yes' === $a['compare'] ) {
		$args['compare'] = 'yes';
	}
	if ( (int) $a['refresh'] > 0 ) {
		$args['refresh'] = (int) $a['refresh'];
	}
	$html = function_exists( 'gend_society_live_pro_shortcode' ) ? gend_society_live_pro_shortcode( $args ) : do_shortcode( '[gs_live type="' . esc_attr( $type ) . '"]' );
	if ( '' === trim( (string) $html ) && function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing() ) {
		$html = '<div class="gs-field-note">' . esc_html__( 'Live data shows here for the site’s team (nothing to show for this period yet).', 'gend-society' ) . '</div>';
	}
	return gend_society_ldb_wrap( (string) $html, $a, 'gs-dash-live gs-dash-live-' . sanitize_html_class( $type ) );
}

/* ── Warehouse (WooCommerce stock) ─────────────────────────────────────── */

/**
 * Products that track stock.
 *
 * @param array $args Extra wc_get_products args.
 * @return WC_Product[]
 */
function gend_society_ldb_stock_products( $args = array() ) {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return array();
	}
	return wc_get_products(
		array_merge(
			array(
				'status'       => 'publish',
				'manage_stock' => true,
				'limit'        => 200,
				'type'         => array( 'simple', 'variation', 'variable' ),
			),
			$args
		)
	);
}

/** A small table. */
function gend_society_ldb_table( $title, array $head, array $rows ) {
	$h = '' !== trim( (string) $title ) ? '<h3 class="gs-live__title">' . esc_html( $title ) . '</h3>' : '';
	$t = '<table class="gs-ldb-table"><thead><tr>';
	foreach ( $head as $c ) {
		$t .= '<th>' . esc_html( $c ) . '</th>';
	}
	$t .= '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$t .= '<tr>';
		foreach ( $r as $c ) {
			$t .= '<td>' . $c . '</td>';
		}
		$t .= '</tr>';
	}
	return '<div class="gs-live gs-ldb">' . $h . $t . '</tbody></table></div>';
}

/** A note for editors when there is nothing to show, else nothing. */
function gend_society_ldb_none( $text ) {
	return function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing() ? '<div class="gs-field-note">' . esc_html( $text ) . '</div>' : '';
}

/** [gend_stock_levels] */
function gend_society_ldb_stock_levels( $atts ) {
	$a = shortcode_atts( gend_society_ldb_atts( 'gend_stock_levels' ), $atts, 'gend_stock_levels' );
	if ( ! gend_society_ldb_team() ) {
		return '';
	}
	$args = array();
	if ( '' !== trim( $a['category'] ) ) {
		$args['category'] = array( sanitize_title( $a['category'] ) );
	}
	$items = gend_society_ldb_stock_products( $args );
	usort(
		$items,
		static function ( $x, $y ) use ( $a ) {
			if ( 'name' === $a['sort'] ) {
				return strcasecmp( $x->get_name(), $y->get_name() );
			}
			$d = (int) $x->get_stock_quantity() - (int) $y->get_stock_quantity();
			return 'high' === $a['sort'] ? -$d : $d;
		}
	);
	$rows = array();
	foreach ( array_slice( $items, 0, max( 1, min( 100, (int) $a['limit'] ) ) ) as $p ) {
		$q      = (int) $p->get_stock_quantity();
		$status = 'outofstock' === $p->get_stock_status() ? __( 'Out of stock', 'gend-society' ) : ( 'onbackorder' === $p->get_stock_status() ? __( 'Backorder', 'gend-society' ) : __( 'In stock', 'gend-society' ) );
		$row    = array( '<a href="' . esc_url( get_edit_post_link( $p->get_id() ) ? get_edit_post_link( $p->get_id() ) : get_permalink( $p->get_id() ) ) . '">' . esc_html( $p->get_name() ) . '</a>' );
		if ( 'no' !== $a['show_sku'] ) {
			$row[] = esc_html( $p->get_sku() );
		}
		$row[]  = '<strong>' . esc_html( number_format_i18n( $q ) ) . '</strong>';
		$row[]  = '<span class="gs-ldb-status is-' . esc_attr( $p->get_stock_status() ) . '">' . esc_html( $status ) . '</span>';
		$rows[] = $row;
	}
	if ( ! $rows ) {
		return gend_society_ldb_none( __( 'No products track their stock yet (turn on Manage stock on a product).', 'gend-society' ) );
	}
	$head = array( __( 'Product', 'gend-society' ) );
	if ( 'no' !== $a['show_sku'] ) {
		$head[] = __( 'SKU', 'gend-society' );
	}
	$head[] = __( 'On hand', 'gend-society' );
	$head[] = __( 'Status', 'gend-society' );
	return gend_society_ldb_wrap( gend_society_ldb_table( $a['title'], $head, $rows ), $a, 'gs-dash-stock' );
}

/** [gend_low_stock] */
function gend_society_ldb_low_stock( $atts ) {
	$a = shortcode_atts( gend_society_ldb_atts( 'gend_low_stock' ), $atts, 'gend_low_stock' );
	if ( ! gend_society_ldb_team() ) {
		return '';
	}
	$point = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
	$rows  = array();
	foreach ( gend_society_ldb_stock_products() as $p ) {
		$q   = (int) $p->get_stock_quantity();
		$low = method_exists( $p, 'get_low_stock_amount' ) && '' !== (string) $p->get_low_stock_amount() ? (int) $p->get_low_stock_amount() : $point;
		$out = 'outofstock' === $p->get_stock_status() || $q <= 0;
		if ( ( $out && 'no' === $a['include_out'] ) || ( ! $out && $q > $low ) ) {
			continue;
		}
		$rows[ $q . '-' . $p->get_id() ] = array( esc_html( $p->get_name() ), '<strong>' . esc_html( number_format_i18n( $q ) ) . '</strong>', $out ? '<span class="gs-ldb-status is-outofstock">' . esc_html__( 'Out of stock', 'gend-society' ) . '</span>' : '<span class="gs-ldb-status is-low">' . esc_html( sprintf( /* translators: %d: units */ __( 'Low (reorder at %d)', 'gend-society' ), $low ) ) . '</span>' );
	}
	ksort( $rows, SORT_NATURAL );
	$rows = array_slice( array_values( $rows ), 0, max( 1, min( 100, (int) $a['limit'] ) ) );
	if ( ! $rows ) {
		return gend_society_ldb_none( __( 'Nothing is low on stock.', 'gend-society' ) );
	}
	return gend_society_ldb_wrap( gend_society_ldb_table( $a['title'] ? $a['title'] : __( 'Low stock', 'gend-society' ), array( __( 'Product', 'gend-society' ), __( 'On hand', 'gend-society' ), __( 'Status', 'gend-society' ) ), $rows ), $a, 'gs-dash-low-stock' );
}

/** [gend_stock_value] */
function gend_society_ldb_stock_value( $atts ) {
	$a = shortcode_atts( gend_society_ldb_atts( 'gend_stock_value' ), $atts, 'gend_stock_value' );
	if ( ! gend_society_ldb_team() ) {
		return '';
	}
	$items = gend_society_ldb_stock_products();
	if ( ! $items ) {
		return gend_society_ldb_none( __( 'No products track their stock yet.', 'gend-society' ) );
	}
	$point = (int) get_option( 'woocommerce_notify_low_stock_amount', 2 );
	$units = 0;
	$value = 0.0;
	$low   = 0;
	$out   = 0;
	foreach ( $items as $p ) {
		$q      = max( 0, (int) $p->get_stock_quantity() );
		$units += $q;
		$value += $q * (float) $p->get_price();
		if ( 'outofstock' === $p->get_stock_status() || $q <= 0 ) {
			++$out;
		} elseif ( $q <= $point ) {
			++$low;
		}
	}
	$tiles = array(
		array( __( 'Units on hand', 'gend-society' ), number_format_i18n( $units ) ),
		array( __( 'Stock value', 'gend-society' ), function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( $value ) ) : number_format_i18n( $value, 2 ) ),
		array( __( 'Low stock', 'gend-society' ), number_format_i18n( $low ) ),
		array( __( 'Out of stock', 'gend-society' ), number_format_i18n( $out ) ),
	);
	$h = '' !== trim( $a['title'] ) ? '<h3 class="gs-live__title">' . esc_html( $a['title'] ) . '</h3>' : '';
	$t = '';
	foreach ( $tiles as $x ) {
		$t .= '<div class="gs-ldb-tile"><span>' . esc_html( $x[0] ) . '</span><strong>' . esc_html( $x[1] ) . '</strong></div>';
	}
	return gend_society_ldb_wrap( '<div class="gs-live gs-ldb">' . $h . '<div class="gs-ldb-tiles">' . $t . '</div></div>', $a, 'gs-dash-stock-value' );
}

/** [gend_stock_movement] - units sold per product in the period. */
function gend_society_ldb_stock_movement( $atts ) {
	$a = shortcode_atts( gend_society_ldb_atts( 'gend_stock_movement' ), $atts, 'gend_stock_movement' );
	if ( ! gend_society_ldb_team() || ! function_exists( 'wc_get_orders' ) ) {
		return '';
	}
	$days  = in_array( (int) $a['range'], array( 7, 30, 90, 365 ), true ) ? (int) $a['range'] : 30;
	$key   = 'gend_ldb_move_' . $days;
	$units = get_transient( $key );
	if ( ! is_array( $units ) ) {
		$units = array();
		foreach ( wc_get_orders( array( 'status' => array( 'wc-processing', 'wc-completed' ), 'date_created' => '>' . ( time() - $days * DAY_IN_SECONDS ), 'limit' => 500, 'type' => 'shop_order' ) ) as $o ) {
			foreach ( $o->get_items() as $it ) {
				$name           = $it->get_name();
				$units[ $name ] = ( isset( $units[ $name ] ) ? $units[ $name ] : 0 ) + (int) $it->get_quantity();
			}
		}
		arsort( $units );
		set_transient( $key, $units, 5 * MINUTE_IN_SECONDS );
	}
	$rows = array();
	foreach ( array_slice( $units, 0, max( 1, min( 50, (int) $a['limit'] ) ), true ) as $name => $n ) {
		$rows[] = array( esc_html( $name ), '<strong>' . esc_html( number_format_i18n( $n ) ) . '</strong>' );
	}
	if ( ! $rows ) {
		return gend_society_ldb_none( __( 'No stock went out in this period.', 'gend-society' ) );
	}
	/* translators: %d: days */
	return gend_society_ldb_wrap( gend_society_ldb_table( $a['title'] ? $a['title'] : sprintf( __( 'Stock out, last %d days', 'gend-society' ), $days ), array( __( 'Product', 'gend-society' ), __( 'Units', 'gend-society' ) ), $rows ), $a, 'gs-dash-stock-movement' );
}

/* ── HR ────────────────────────────────────────────────────────────────── */

/** [gend_team_members] - this site's people (not customers), by role. */
function gend_society_ldb_team_members( $atts ) {
	$a = shortcode_atts( gend_society_ldb_atts( 'gend_team_members' ), $atts, 'gend_team_members' );
	if ( ! is_user_logged_in() ) {
		return '';
	}
	$limit = max( 1, min( 100, (int) $a['limit'] ) );
	$args  = array(
		'blog_id' => get_current_blog_id(),
		'number'  => min( 400, $limit * 4 + 20 ), // Room for the accounts skipped below.
		'orderby' => 'display_name',
		'fields'  => array( 'ID', 'display_name' ),
	);
	if ( '' !== $a['role'] ) {
		$args['role__in'] = array_map( 'sanitize_key', explode( ',', $a['role'] ) );
	} else {
		// Customers and AI agent accounts are not the team (agents are users with role ai_agent, not members).
		$args['role__not_in'] = array( 'customer', 'subscriber', 'ai_agent' );
	}
	$users = get_users( $args );
	if ( ! $users ) {
		return gend_society_ldb_none( __( 'Nobody on the team yet.', 'gend-society' ) );
	}
	$names = wp_roles()->get_names();
	$out   = '';
	$kept  = 0;
	foreach ( $users as $u ) {
		if ( $kept >= $limit ) {
			break;
		}
		// Not people: AI agents and the department (money) accounts.
		if ( ( function_exists( 'gend_is_agent_user' ) && gend_is_agent_user( $u->ID ) ) || metadata_exists( 'user', $u->ID, 'department_total' ) ) {
			continue;
		}
		$ud = get_userdata( $u->ID );
		// System accounts (ledgers, pools) have no real address: empty, .invalid or a gend.me system domain.
		$mail = $ud ? strtolower( (string) $ud->user_email ) : '';
		if ( '' === $mail || preg_match( '/(\.invalid|@accounts\.gend\.me|@agents\.gend\.me)$/', $mail ) || apply_filters( 'gend_society_team_member_skip', false, $u->ID ) ) {
			continue;
		}
		$role  = $ud && $ud->roles ? translate_user_role( $names[ $ud->roles[0] ] ?? $ud->roles[0] ) : '';
		$url   = function_exists( 'bp_members_get_user_url' ) ? bp_members_get_user_url( $u->ID ) : '';
		$inner = get_avatar( $u->ID, 'list' === $a['layout'] ? 36 : 64 ) . '<span class="gs-ldb-person__text"><strong>' . esc_html( $u->display_name ) . '</strong>' . ( 'no' !== $a['show_role'] && $role ? '<small>' . esc_html( $role ) . '</small>' : '' ) . '</span>';
		$out  .= $url ? '<a class="gs-ldb-person" href="' . esc_url( $url ) . '">' . $inner . '</a>' : '<div class="gs-ldb-person">' . $inner . '</div>';
		++$kept;
	}
	if ( ! $kept ) {
		return gend_society_ldb_none( __( 'Nobody on the team yet.', 'gend-society' ) );
	}
	$h = '' !== trim( $a['title'] ) ? '<h3 class="gs-live__title">' . esc_html( $a['title'] ) . '</h3>' : '';
	return gend_society_ldb_wrap( '<div class="gs-live gs-ldb">' . $h . '<div class="gs-ldb-people is-' . esc_attr( 'list' === $a['layout'] ? 'list' : 'cards' ) . '">' . $out . '</div></div>', $a, 'gs-dash-team-members' );
}

/** [gend_hiring] - applicants per open posting and stage. */
function gend_society_ldb_hiring( $atts ) {
	$a = shortcode_atts( gend_society_ldb_atts( 'gend_hiring' ), $atts, 'gend_hiring' );
	if ( ! gend_society_ldb_team() || ! function_exists( 'em_job_open_postings' ) ) {
		return '';
	}
	global $wpdb;
	$rows = array();
	foreach ( em_job_open_postings() as $p ) {
		if ( '' !== $a['posting'] && (int) $a['posting'] !== (int) $p->ID ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- counts for a team dashboard.
		$counts = $wpdb->get_results( $wpdb->prepare( "SELECT st.meta_value AS stage, COUNT(*) AS n FROM {$wpdb->postmeta} pp JOIN {$wpdb->postmeta} st ON st.post_id = pp.post_id AND st.meta_key = '_em_application_stage' WHERE pp.meta_key = '_em_posting_id' AND pp.meta_value = %s GROUP BY st.meta_value", (string) $p->ID ) );
		$total  = 0;
		$chips  = '';
		foreach ( (array) $counts as $c ) {
			$total += (int) $c->n;
			$chips .= '<span class="gs-ldb-chip">' . esc_html( $c->stage ) . ' <strong>' . esc_html( number_format_i18n( (int) $c->n ) ) . '</strong></span>';
		}
		$title  = function_exists( 'em_job_fields' ) ? em_job_fields( $p )['title'] : get_the_title( $p );
		$rows[] = array( esc_html( $title ), '<strong>' . esc_html( number_format_i18n( $total ) ) . '</strong>', $chips ? $chips : '&ndash;' );
	}
	if ( ! $rows ) {
		return gend_society_ldb_none( __( 'No open postings.', 'gend-society' ) );
	}
	return gend_society_ldb_wrap( gend_society_ldb_table( $a['title'] ? $a['title'] : __( 'Hiring pipeline', 'gend-society' ), array( __( 'Posting', 'gend-society' ), __( 'Applicants', 'gend-society' ), __( 'By stage', 'gend-society' ) ), $rows ), $a, 'gs-dash-hiring' );
}

/* ── Registration ──────────────────────────────────────────────────────── */

add_action(
	'init',
	static function () {
		add_shortcode(
			'gend_live_data',
			static function ( $atts ) {
				$atts = (array) $atts;
				if ( isset( $atts['days'] ) && ! isset( $atts['range'] ) ) {
					$atts['range'] = $atts['days']; // [gs_live days=...] turned into this block.
				}
				$a = shortcode_atts( gend_society_ldb_atts( 'gend_live_data' ), $atts, 'gend_live_data' );
				return gend_society_ldb_live( sanitize_key( $a['type'] ), $a );
			}
		);
		foreach ( function_exists( 'gend_society_live_pro_spec' ) ? array_keys( gend_society_live_pro_spec() ) : array() as $type ) {
			add_shortcode(
				'gend_live_' . $type,
				static function ( $atts ) use ( $type ) {
					return gend_society_ldb_live( $type, shortcode_atts( gend_society_ldb_atts( 'gend_live_' . $type ), $atts, 'gend_live_' . $type ) );
				}
			);
		}
		add_shortcode( 'gend_stock_levels', 'gend_society_ldb_stock_levels' );
		add_shortcode( 'gend_low_stock', 'gend_society_ldb_low_stock' );
		add_shortcode( 'gend_stock_value', 'gend_society_ldb_stock_value' );
		add_shortcode( 'gend_stock_movement', 'gend_society_ldb_stock_movement' );
		add_shortcode( 'gend_team_members', 'gend_society_ldb_team_members' );
		add_shortcode( 'gend_hiring', 'gend_society_ldb_hiring' );
	},
	6
);

add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		foreach ( gend_society_ldb_defs() as $tag => $d ) {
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
			'gend-data-sales'     => __( 'Sales & store data', 'gend-society' ),
			'gend-data-projects'  => __( 'Project data', 'gend-society' ),
			'gend-data-warehouse' => __( 'Warehouse', 'gend-society' ),
			'gend-data-hr'        => __( 'People & HR', 'gend-society' ),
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
		foreach ( gend_society_ldb_defs() as $tag => $d ) {
			$info[ $tag ] = array(
				'label'       => $d[1],
				'description' => $d[2],
				'shows'       => array(),
				'audience'    => __( 'The site’s team.', 'gend-society' ),
			);
		}
		return $info;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$roles = function_exists( 'gend_society_lbsite_roles_generic' ) ? gend_society_lbsite_roles_generic() : array();
		foreach ( array_keys( gend_society_ldb_defs() ) as $tag ) {
			$schema[ $tag ] = array( 'colors' => $roles );
		}
		return $schema;
	},
	20
);
add_filter(
	'gend_society_lb_feature_atts',
	static function ( $atts, $tag ) {
		$own = gend_society_ldb_atts( $tag );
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
		$spec  = function_exists( 'gend_society_live_pro_spec' ) ? gend_society_live_pro_spec() : array();
		$range = array( array( '7', __( 'Last 7 days', 'gend-society' ) ), array( '30', __( 'Last 30 days', 'gend-society' ) ), array( '90', __( 'Last 90 days', 'gend-society' ) ), array( '365', __( 'Last 12 months', 'gend-society' ) ) );
		$view  = static function ( $views ) {
			return array_merge( array( array( '', __( 'Default', 'gend-society' ) ) ), array_map( static function ( $v ) {
				return array( $v, ucfirst( $v ) );
			}, $views ) );
		};
		$all_views = array();
		$types     = array();
		foreach ( $spec as $type => $s ) {
			$opts[ 'gend_live_' . $type ]['view']  = $view( $s['views'] );
			$opts[ 'gend_live_' . $type ]['range'] = $range;
			$all_views                             = array_unique( array_merge( $all_views, $s['views'] ) );
			$types[]                               = array( $type, $s['label'] );
		}
		$opts['gend_live_data']['type']       = $types;
		$opts['gend_live_data']['view']       = $view( $all_views );
		$opts['gend_live_data']['range']      = $range;
		$opts['gend_stock_levels']['sort']    = array( array( 'low', __( 'Lowest stock first', 'gend-society' ) ), array( 'high', __( 'Highest stock first', 'gend-society' ) ), array( 'name', __( 'By name', 'gend-society' ) ) );
		$opts['gend_stock_movement']['range'] = $range;
		$opts['gend_team_members']['layout']  = array( array( 'cards', __( 'Cards', 'gend-society' ) ), array( 'list', __( 'List', 'gend-society' ) ) );
		$roles                                = array( array( '', __( 'Everyone on the team', 'gend-society' ) ) );
		foreach ( wp_roles()->get_names() as $k => $l ) {
			$roles[] = array( $k, translate_user_role( $l ) );
		}
		$opts['gend_team_members']['role'] = $roles;
		$posts                             = array( array( '', __( 'All open postings', 'gend-society' ) ) );
		foreach ( function_exists( 'em_job_open_postings' ) ? em_job_open_postings() : array() as $p ) {
			$posts[] = array( (string) $p->ID, get_the_title( $p ) );
		}
		$opts['gend_hiring']['posting'] = $posts;
		// The dashboard look choices (inc/live-dashboards.php) for every block here.
		foreach ( array_keys( gend_society_ldb_defs() ) as $tag ) {
			foreach ( array( 'card', 'hover', 'animation' ) as $k ) {
				if ( isset( $opts['gend_team_dashboard'][ $k ] ) && ! isset( $opts[ $tag ][ $k ] ) ) {
					$opts[ $tag ][ $k ] = $opts['gend_team_dashboard'][ $k ];
				}
			}
		}
		return $opts;
	},
	20
);

// Styles for the warehouse and HR blocks (the live data widgets bring their own).
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_register_style( 'gend-society-ldb', false, array(), GEND_SOCIETY_VERSION );
		wp_add_inline_style( 'gend-society-ldb', '.gs-ldb-table{width:100%;border-collapse:collapse;font-size:.92rem}.gs-ldb-table th,.gs-ldb-table td{padding:10px 12px;text-align:left;border-bottom:1px solid rgba(255,255,255,.08)}.gs-ldb-table th{font-size:.72rem;letter-spacing:.06em;text-transform:uppercase;opacity:.65}.gs-ldb-status{display:inline-block;padding:3px 10px;border-radius:999px;font-size:.75rem;font-weight:600;background:rgba(34,197,94,.14);color:#4ade80}.gs-ldb-status.is-outofstock{background:rgba(239,68,68,.14);color:#f87171}.gs-ldb-status.is-low,.gs-ldb-status.is-onbackorder{background:rgba(245,158,11,.14);color:#fbbf24}.gs-ldb-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px}.gs-ldb-tile{padding:16px;border-radius:14px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);display:flex;flex-direction:column;gap:6px}.gs-ldb-tile span{font-size:.75rem;opacity:.65;text-transform:uppercase;letter-spacing:.06em}.gs-ldb-tile strong{font-size:1.5rem}.gs-ldb-people.is-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px}.gs-ldb-people.is-list{display:grid;gap:8px}.gs-ldb-person{display:flex;align-items:center;gap:12px;padding:12px;border-radius:14px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.08);color:inherit;text-decoration:none}.gs-ldb-people.is-cards .gs-ldb-person{flex-direction:column;text-align:center}.gs-ldb-person img{border-radius:50%}.gs-ldb-person__text{display:flex;flex-direction:column}.gs-ldb-person small{opacity:.65}.gs-ldb-chip{display:inline-block;margin:2px 6px 2px 0;padding:3px 10px;border-radius:999px;background:rgba(255,255,255,.06);font-size:.78rem}' );
		wp_enqueue_style( 'gend-society-ldb' );
	}
);
