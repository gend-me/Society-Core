<?php
/**
 * Live dashboards, advanced: the same [gs_live] widgets with a period switch, a comparison with the period before,
 * trends, sortable tables and links to the lists behind them, plus eight more widgets (revenue by product, customers,
 * refunds, proposal value, workload, commissions, rewards, funnel).
 *
 * Only a widget that uses a new attribute (range, compare, view, refresh) or a new type renders here: every other
 * [gs_live] renders exactly as before in inc/live-widgets.php. Each widget reads the web app's own data and shows
 * nothing when its plugin is off. Team numbers are cached for five minutes per type and period (the cache helper in
 * live-widgets.php); a viewer's own numbers are never cached.
 *
 * GET gs/v1/live re-renders one widget for its period switch and auto-refresh, with the shortcode's own access rule.
 * gend_society_live_verify() renders every widget of a saved Projects dashboard and reports ok / empty / off / error.
 *
 * Sources: WooCommerce orders and refunds (wc_get_orders), the Projects tables ({prefix}pm_projects, pm_tasks,
 * pm_assignees, pm_boards), Sales Team proposals (st_proposal posts, _stp_* meta) and commissions (order meta
 * _aas_referrer_id, _aas_commission_amount, _aas_paid, _aas_payout_time), the myCRED log (mycred()->log_table),
 * Content Campaigns funnel tracking ({prefix}bm_post_visit_log, {prefix}bm_post_conversions) and BuddyPress.
 *
 * @package gend-society
 */

defined( 'ABSPATH' ) || exit;

/** The types added here. Their descriptions are in GEND_SOCIETY_LIVE_TYPES with the others. */
const GEND_SOCIETY_LIVE_PRO_NEW = array( 'revenue_by_product', 'customers', 'refunds', 'proposals', 'workload', 'commissions', 'rewards', 'funnel' );

/** Periods a widget can show, in days. */
const GEND_SOCIETY_LIVE_RANGES = array( 7, 30, 90, 365 );

/**
 * Every type: the views it supports (first is the default) and whether it covers a period.
 *
 * @return array<string, array{views: string[], ranged: bool, label: string}>
 */
function gend_society_live_pro_spec() {
	return array(
		'sales'              => array( 'views' => array( 'chart', 'tiles', 'table' ), 'ranged' => true, 'label' => __( 'Sales', 'gend-society' ) ),
		'top_products'       => array( 'views' => array( 'list', 'table' ), 'ranged' => true, 'label' => __( 'Best sellers', 'gend-society' ) ),
		'projects'           => array( 'views' => array( 'list', 'table' ), 'ranged' => false, 'label' => __( 'Projects', 'gend-society' ) ),
		'tasks'              => array( 'views' => array( 'list', 'table', 'tiles' ), 'ranged' => true, 'label' => __( 'Tasks', 'gend-society' ) ),
		'pipeline'           => array( 'views' => array( 'list', 'table' ), 'ranged' => false, 'label' => __( 'Proposals by stage', 'gend-society' ) ),
		'community'          => array( 'views' => array( 'tiles', 'table' ), 'ranged' => true, 'label' => __( 'Community', 'gend-society' ) ),
		'my_orders'          => array( 'views' => array( 'list', 'table' ), 'ranged' => true, 'label' => __( 'Your orders', 'gend-society' ) ),
		'my_projects'        => array( 'views' => array( 'list' ), 'ranged' => false, 'label' => __( 'Your deliveries', 'gend-society' ) ),
		'revenue_by_product' => array( 'views' => array( 'table', 'list' ), 'ranged' => true, 'label' => __( 'Revenue by product', 'gend-society' ) ),
		'customers'          => array( 'views' => array( 'tiles', 'chart', 'table' ), 'ranged' => true, 'label' => __( 'Customers', 'gend-society' ) ),
		'refunds'            => array( 'views' => array( 'tiles', 'chart', 'table', 'list' ), 'ranged' => true, 'label' => __( 'Refunds', 'gend-society' ) ),
		'proposals'          => array( 'views' => array( 'list', 'table', 'tiles' ), 'ranged' => false, 'label' => __( 'Proposal value', 'gend-society' ) ),
		'workload'           => array( 'views' => array( 'table', 'list' ), 'ranged' => false, 'label' => __( 'Workload', 'gend-society' ) ),
		'commissions'        => array( 'views' => array( 'tiles', 'chart', 'table' ), 'ranged' => true, 'label' => __( 'Commissions', 'gend-society' ) ),
		'rewards'            => array( 'views' => array( 'chart', 'tiles', 'table' ), 'ranged' => true, 'label' => __( 'Rewards', 'gend-society' ) ),
		'funnel'             => array( 'views' => array( 'list', 'table', 'tiles' ), 'ranged' => true, 'label' => __( 'Visits to sales', 'gend-society' ) ),
	);
}

/** Every widget type the shortcode knows. */
function gend_society_live_known_types() {
	return array_keys( gend_society_live_pro_spec() );
}

/** Whether a [gs_live] renders here: a new type, or a new attribute on an existing one. */
function gend_society_live_pro_wants( array $atts ) {
	$type = sanitize_key( (string) ( $atts['type'] ?? '' ) );
	if ( in_array( $type, GEND_SOCIETY_LIVE_PRO_NEW, true ) ) {
		return true;
	}
	foreach ( array( 'range', 'compare', 'view', 'refresh' ) as $k ) {
		if ( isset( $atts[ $k ] ) && '' !== trim( (string) $atts[ $k ] ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The widget's settings from shortcode attributes or a request.
 *
 * @param array $in     Attributes.
 * @param bool  $strict true for requests: anything outside the allow-lists is refused instead of defaulted.
 * @return array|null
 */
function gend_society_live_pro_args( array $in, $strict = false ) {
	$type = sanitize_key( (string) ( $in['type'] ?? '' ) );
	$spec = gend_society_live_pro_spec();
	if ( ! isset( $spec[ $type ] ) ) {
		return null;
	}
	$s     = $spec[ $type ];
	$range = (int) ( $in['range'] ?? ( $in['days'] ?? 30 ) );
	if ( ! in_array( $range, GEND_SOCIETY_LIVE_RANGES, true ) ) {
		if ( $strict ) {
			return null;
		}
		$range = 30;
	}
	$view = sanitize_key( (string) ( $in['view'] ?? '' ) );
	if ( '' === $view ) {
		$view = $s['views'][0];
	} elseif ( ! in_array( $view, $s['views'], true ) ) {
		if ( $strict ) {
			return null;
		}
		$view = $s['views'][0];
	}
	$refresh = (int) ( $in['refresh'] ?? 0 );
	return array(
		'type'    => $type,
		'range'   => $range,
		'view'    => $view,
		'compare' => $s['ranged'] && in_array( strtolower( trim( (string) ( $in['compare'] ?? '' ) ) ), array( '1', 'true', 'yes', 'on' ), true ),
		'refresh' => $refresh > 0 ? max( 30, min( 3600, $refresh ) ) : 0,
		'title'   => trim( sanitize_text_field( (string) ( $in['title'] ?? '' ) ) ),
		'ranged'  => $s['ranged'],
		'label'   => $s['label'],
	);
}

/** The same rule as the shortcode: team widgets for the team, the viewer's own for anyone signed in. */
function gend_society_live_pro_may( $type ) {
	return 0 === strpos( (string) $type, 'my_' ) ? is_user_logged_in() : gend_society_live_is_team();
}

/** [gs_live] with a new attribute or type. */
function gend_society_live_pro_shortcode( array $atts ) {
	$a = gend_society_live_pro_args( $atts );
	if ( null === $a || ! gend_society_live_pro_may( $a['type'] ) ) {
		return '';
	}
	$body = gend_society_live_pro_body( $a );
	if ( '' === $body ) {
		return '';
	}
	gend_society_live_assets();
	gend_society_live_pro_assets();
	return gend_society_live_pro_wrap( $a, $body );
}

function gend_society_live_pro_assets() {
	$file = 'assets/live-widgets-pro.js';
	wp_enqueue_script( 'gend-society-live-pro', GEND_SOCIETY_URL . $file, array(), GEND_SOCIETY_VERSION . '.' . (int) @filemtime( GEND_SOCIETY_DIR . $file ), true );
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	wp_localize_script(
		'gend-society-live-pro',
		'gsLivePro',
		array(
			'rest'    => esc_url_raw( rest_url( 'gs/v1/live' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
			'error'   => __( 'The latest numbers could not be loaded.', 'gend-society' ),
			'retry'   => __( 'Try again', 'gend-society' ),
			/* translators: %s: the period shown, e.g. "Last 30 days". */
			'showing' => __( 'Showing %s', 'gend-society' ),
			/* translators: 1: column name, 2: ascending or descending */
			'sorted'  => __( 'Sorted by %1$s, %2$s', 'gend-society' ),
			'asc'     => __( 'ascending', 'gend-society' ),
			'desc'    => __( 'descending', 'gend-society' ),
			'prev'    => __( 'Previous period', 'gend-society' ),
			/* translators: %s: the first day of the week. */
			'weekOf'  => __( 'Week of %s', 'gend-society' ),
		)
	);
}

/** The card around a widget: its heading, period switch, body and a status line for screen readers. */
function gend_society_live_pro_wrap( array $a, $body ) {
	$id   = wp_unique_id( 'gs-live-' );
	$head = '';
	if ( '' !== $a['title'] ) {
		$head .= '<h3 class="gs-live__title" id="' . esc_attr( $id ) . '-t">' . esc_html( $a['title'] ) . '</h3>';
	}
	if ( $a['ranged'] ) {
		/* translators: %s: widget title */
		$group = '' !== $a['title'] ? sprintf( __( 'Period for %s', 'gend-society' ), $a['title'] ) : sprintf( __( 'Period for %s', 'gend-society' ), $a['label'] );
		$head .= '<div class="gs-live__range" role="group" aria-label="' . esc_attr( $group ) . '">';
		foreach ( GEND_SOCIETY_LIVE_RANGES as $r ) {
			$short = 365 === $r ? __( '1y', 'gend-society' ) : $r . __( 'd', 'gend-society' );
			$long  = gend_society_live_pro_span( $r );
			$head .= '<button type="button" class="gs-live__range-btn" data-range="' . (int) $r . '" aria-pressed="' . ( $r === $a['range'] ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $long ) . '" title="' . esc_attr( $long ) . '">' . esc_html( $short ) . '</button>';
		}
		$head .= '</div>';
	}
	return '<div class="gs-live gs-live--pro gs-live--' . esc_attr( str_replace( '_', '-', $a['type'] ) ) . ' gs-live--view-' . esc_attr( $a['view'] ) . '" id="' . esc_attr( $id ) . '"'
		. ' data-type="' . esc_attr( $a['type'] ) . '" data-range="' . (int) $a['range'] . '" data-view="' . esc_attr( $a['view'] ) . '" data-compare="' . ( $a['compare'] ? '1' : '0' ) . '" data-refresh="' . (int) $a['refresh'] . '"'
		. ( '' !== $a['title'] ? ' aria-labelledby="' . esc_attr( $id ) . '-t" role="region"' : '' ) . '>'
		. ( '' !== $head ? '<div class="gs-live__head">' . $head . '</div>' : '' )
		. '<div class="gs-live__body">' . $body . '</div><p class="gs-live__sr" role="status"></p></div>';
}

// ---- Formatting ----

function gend_society_live_pro_cur() {
	return function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '';
}

/** "Last 30 days", "Last 12 months". */
function gend_society_live_pro_span( $days ) {
	/* translators: %d: number of days */
	return 365 === (int) $days ? __( 'Last 12 months', 'gend-society' ) : sprintf( __( 'Last %d days', 'gend-society' ), (int) $days );
}

/** "the 30 days before", for comparisons. */
function gend_society_live_pro_before( $days ) {
	/* translators: %d: number of days */
	return 365 === (int) $days ? __( 'the 12 months before', 'gend-society' ) : sprintf( __( 'the %d days before', 'gend-society' ), (int) $days );
}

/** A value as text. */
function gend_society_live_pro_fmt( $v, $fmt ) {
	switch ( $fmt ) {
		case 'money':
			return gend_society_live_pro_cur() . number_format_i18n( (float) $v, 2 );
		case 'pct':
			return number_format_i18n( (float) $v, 1 ) . '%';
		case 'int':
			return number_format_i18n( (float) $v );
		case 'date':
			return $v ? wp_date( get_option( 'date_format' ), (int) $v ) : __( 'No date', 'gend-society' );
		default:
			return (string) $v;
	}
}

/** A big number that counts up (live-widgets.js), its finished value as the text. */
function gend_society_live_pro_num( $v, $fmt ) {
	if ( 'money' === $fmt ) {
		return gend_society_live_num( $v, 2, gend_society_live_pro_cur() );
	}
	if ( 'pct' === $fmt ) {
		return '<b class="gs-live__num" data-count="' . esc_attr( (string) round( (float) $v, 1 ) ) . '" data-decimals="1" data-prefix="" data-suffix="%">' . esc_html( number_format_i18n( (float) $v, 1 ) . '%' ) . '</b>';
	}
	return gend_society_live_num( $v );
}

// ---- Periods ----

/** [from, to] timestamps of the period, or of the one before it ($back = 1). */
function gend_society_live_pro_window( $days, $back = 0 ) {
	$to = time() - (int) $back * (int) $days * DAY_IN_SECONDS;
	return array( $to - (int) $days * DAY_IN_SECONDS, $to );
}

/** Trend points: one a day, or one a week over a year. */
function gend_society_live_pro_step( $days ) {
	return $days > 90 ? 7 : 1;
}

function gend_society_live_pro_zeros( $days ) {
	return array_fill( 0, (int) ceil( $days / gend_society_live_pro_step( $days ) ), 0.0 );
}

/** Which trend point a moment falls in, or -1. */
function gend_society_live_pro_bucket( $ts, $from, $days ) {
	$step = gend_society_live_pro_step( $days );
	$i    = (int) floor( ( (int) $ts - (int) $from ) / ( $step * DAY_IN_SECONDS ) );
	return ( $i >= 0 && $i < (int) ceil( $days / $step ) ) ? $i : -1;
}

// ---- Links to the lists behind the numbers ----

function gend_society_live_pro_orders_url() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
		return admin_url( 'admin.php?page=wc-orders' );
	}
	return admin_url( 'edit.php?post_type=shop_order' );
}

/** The page with the team's project board, or ''. */
function gend_society_live_pro_projects_url() {
	static $url = null;
	if ( null === $url ) {
		$pid = function_exists( 'gend_society_sb_find_page_with' ) ? (int) gend_society_sb_find_page_with( 'psoo_pm_group_projects' ) : 0;
		$url = $pid ? (string) get_permalink( $pid ) : '';
	}
	return $url;
}

function gend_society_live_pro_sales_team_url() {
	return admin_url( 'admin.php?page=st_sales_team' );
}

// ---- Data: each model is ['kpis', 'series', 'cols', 'rows', 'has', 'empty', 'link', 'at'], or null when its plugin is off ----

/**
 * One widget's numbers for a period. Team numbers come from the five-minute cache; a viewer's own never do.
 *
 * @param string $type Type.
 * @param int    $days Period.
 * @param int    $back 0 for this period, 1 for the one before.
 * @return array|null
 */
function gend_society_live_pro_model( $type, $days, $back = 0 ) {
	$fn   = 'gend_society_live_pro_m_' . $type;
	$spec = gend_society_live_pro_spec();
	if ( ! isset( $spec[ $type ] ) || ! function_exists( $fn ) ) {
		return null;
	}
	if ( 0 === strpos( $type, 'my_' ) ) {
		return $fn( (int) $days, (int) $back );
	}
	$key = 'pro:' . $type . ':' . ( $spec[ $type ]['ranged'] ? (int) $days . ':' . (int) $back : 'now' );
	$got = gend_society_live_cached(
		$key,
		static function () use ( $fn, $days, $back ) {
			$m = $fn( (int) $days, (int) $back );
			return null === $m ? array( 'off' => 1 ) : $m;
		}
	);
	return ! empty( $got['off'] ) ? null : $got;
}

/** Paid orders created in [from, to). null when the store is off. */
function gend_society_live_pro_orders( $from, $to ) {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return null;
	}
	return wc_get_orders(
		array(
			'status'       => array_map( static fn( $s ) => 'wc-' . $s, wc_get_is_paid_statuses() ),
			'type'         => 'shop_order',
			'date_created' => (int) $from . '...' . (int) $to,
			'limit'        => 1000,
		)
	);
}

function gend_society_live_pro_kpi( $label, $value, $fmt = 'int', $good = 'up', $cmp = true ) {
	return array( 'label' => $label, 'value' => (float) $value, 'fmt' => $fmt, 'good' => $good, 'cmp' => $cmp );
}

function gend_society_live_pro_m_sales( $days, $back ) {
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	$orders            = gend_society_live_pro_orders( $from, $to );
	if ( null === $orders ) {
		return null;
	}
	$series  = gend_society_live_pro_zeros( $days );
	$revenue = 0.0;
	$people  = array();
	foreach ( $orders as $o ) {
		$total    = (float) $o->get_total() - (float) $o->get_total_refunded();
		$revenue += $total;
		$b        = $o->get_date_created() ? gend_society_live_pro_bucket( $o->get_date_created()->getTimestamp(), $from, $days ) : -1;
		if ( $b >= 0 ) {
			$series[ $b ] += $total;
		}
		$people[ $o->get_customer_id() ? 'u' . $o->get_customer_id() : 'e' . strtolower( (string) $o->get_billing_email() ) ] = 1;
	}
	$count = count( $orders );
	return array(
		'kpis'   => array(
			gend_society_live_pro_kpi( __( 'Revenue', 'gend-society' ), $revenue, 'money' ),
			gend_society_live_pro_kpi( __( 'Orders', 'gend-society' ), $count ),
			gend_society_live_pro_kpi( __( 'Customers', 'gend-society' ), count( $people ) ),
			gend_society_live_pro_kpi( __( 'Average order', 'gend-society' ), $count ? $revenue / $count : 0, 'money' ),
		),
		'series' => array( 'label' => 1 === gend_society_live_pro_step( $days ) ? __( 'Revenue per day', 'gend-society' ) : __( 'Revenue per week', 'gend-society' ), 'values' => $series, 'fmt' => 'money', 'kpi' => 0, 'from' => $from, 'step' => gend_society_live_pro_step( $days ) ),
		'has'    => $count > 0,
		'empty'  => array( 'text' => __( 'Revenue, orders and customers show here, day by day, as soon as your first sale comes in.', 'gend-society' ), 'action' => __( 'Add a product', 'gend-society' ), 'url' => admin_url( 'post-new.php?post_type=product' ) ),
		'link'   => array( 'label' => __( 'All orders', 'gend-society' ), 'url' => gend_society_live_pro_orders_url() ),
		'at'     => time(),
	);
}

/** Quantity and revenue per product in a period. */
function gend_society_live_pro_by_product( $from, $to ) {
	$orders = gend_society_live_pro_orders( $from, $to );
	if ( null === $orders ) {
		return null;
	}
	$rows = array();
	foreach ( $orders as $o ) {
		foreach ( $o->get_items() as $item ) {
			$pid = (int) $item->get_product_id();
			$key = $pid ? 'p' . $pid : 'n' . md5( (string) $item->get_name() );
			if ( ! isset( $rows[ $key ] ) ) {
				$rows[ $key ] = array( 'name' => (string) $item->get_name(), 'pid' => $pid, 'qty' => 0, 'rev' => 0.0 );
			}
			$rows[ $key ]['qty'] += (int) $item->get_quantity();
			$rows[ $key ]['rev'] += (float) $item->get_total();
		}
	}
	return $rows;
}

function gend_society_live_pro_product_link( $pid ) {
	return $pid ? admin_url( 'post.php?post=' . (int) $pid . '&action=edit' ) : '';
}

function gend_society_live_pro_m_top_products( $days, $back ) {
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	$rows              = gend_society_live_pro_by_product( $from, $to );
	if ( null === $rows ) {
		return null;
	}
	uasort( $rows, static fn( $a, $b ) => $b['qty'] <=> $a['qty'] );
	$rows = array_slice( $rows, 0, 8 );
	$top  = $rows ? max( 1, max( array_column( $rows, 'qty' ) ) ) : 1;
	$out  = array();
	foreach ( $rows as $r ) {
		$out[] = array(
			'label' => $r['name'],
			'url'   => gend_society_live_pro_product_link( $r['pid'] ),
			/* translators: %s: number sold */
			'note'  => sprintf( _n( '%s sold', '%s sold', $r['qty'], 'gend-society' ), number_format_i18n( $r['qty'] ) ),
			'bar'   => $r['qty'] / $top * 100,
			'cells' => array( $r['qty'], $r['rev'] ),
		);
	}
	return array(
		'kpis'  => array( gend_society_live_pro_kpi( __( 'Items sold', 'gend-society' ), array_sum( array_column( $rows, 'qty' ) ) ) ),
		'cols'  => array( array( __( 'Product', 'gend-society' ), 'text' ), array( __( 'Sold', 'gend-society' ), 'int' ), array( __( 'Revenue', 'gend-society' ), 'money' ) ),
		'rows'  => $out,
		'has'   => (bool) $out,
		'empty' => array( 'text' => __( 'Your best sellers show here once orders come in.', 'gend-society' ), 'action' => __( 'See your products', 'gend-society' ), 'url' => admin_url( 'edit.php?post_type=product' ) ),
		'link'  => array( 'label' => __( 'All products', 'gend-society' ), 'url' => admin_url( 'edit.php?post_type=product' ) ),
		'at'    => time(),
	);
}

function gend_society_live_pro_m_revenue_by_product( $days, $back ) {
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	$rows              = gend_society_live_pro_by_product( $from, $to );
	if ( null === $rows ) {
		return null;
	}
	uasort( $rows, static fn( $a, $b ) => $b['rev'] <=> $a['rev'] );
	$total = array_sum( array_column( $rows, 'rev' ) );
	$top   = $rows ? max( 0.01, max( array_column( $rows, 'rev' ) ) ) : 1;
	$out   = array();
	foreach ( array_slice( $rows, 0, 20 ) as $r ) {
		$share = $total > 0 ? $r['rev'] / $total * 100 : 0;
		$out[] = array(
			'label' => $r['name'],
			'url'   => gend_society_live_pro_product_link( $r['pid'] ),
			/* translators: 1: revenue, 2: share of revenue */
			'note'  => sprintf( __( '%1$s · %2$s of revenue', 'gend-society' ), gend_society_live_pro_fmt( $r['rev'], 'money' ), gend_society_live_pro_fmt( $share, 'pct' ) ),
			'bar'   => max( 0, $r['rev'] ) / $top * 100,
			'cells' => array( $r['rev'], $r['qty'], $share ),
		);
	}
	$first = reset( $rows );
	return array(
		'kpis'  => array(
			gend_society_live_pro_kpi( __( 'Product revenue', 'gend-society' ), $total, 'money' ),
			gend_society_live_pro_kpi( __( 'Products sold', 'gend-society' ), count( $rows ) ),
			gend_society_live_pro_kpi( __( 'Top product share', 'gend-society' ), $first && $total > 0 ? $first['rev'] / $total * 100 : 0, 'pct', 'up', false ),
		),
		'cols'  => array( array( __( 'Product', 'gend-society' ), 'text' ), array( __( 'Revenue', 'gend-society' ), 'money' ), array( __( 'Sold', 'gend-society' ), 'int' ), array( __( 'Share', 'gend-society' ), 'pct' ) ),
		'rows'  => $out,
		'has'   => (bool) $out,
		'empty' => array( 'text' => __( 'Each product\'s revenue and share of sales shows here once orders come in.', 'gend-society' ), 'action' => __( 'See your products', 'gend-society' ), 'url' => admin_url( 'edit.php?post_type=product' ) ),
		'link'  => array( 'label' => __( 'All orders', 'gend-society' ), 'url' => gend_society_live_pro_orders_url() ),
		'at'    => time(),
	);
}

/** New and returning customers: returning means a paid order before the period. */
function gend_society_live_pro_m_customers( $days, $back ) {
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	$orders            = gend_society_live_pro_orders( $from, $to );
	if ( null === $orders ) {
		return null;
	}
	$seen = array();
	foreach ( $orders as $o ) {
		$cid   = (int) $o->get_customer_id();
		$email = strtolower( (string) $o->get_billing_email() );
		if ( ! $cid && '' === $email ) {
			continue;
		}
		$k  = $cid ? 'u' . $cid : 'e' . $email;
		$ts = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : $from;
		if ( ! isset( $seen[ $k ] ) ) {
			$seen[ $k ] = array( 'id' => $cid, 'email' => $email, 'n' => 0, 'first' => $ts );
		}
		++$seen[ $k ]['n'];
		$seen[ $k ]['first'] = min( $seen[ $k ]['first'], $ts );
	}
	$paid    = array_map( static fn( $s ) => 'wc-' . $s, wc_get_is_paid_statuses() );
	$new     = 0;
	$repeat  = 0;
	$series  = gend_society_live_pro_zeros( $days );
	$checked = 0;
	foreach ( $seen as $c ) {
		$before = false;
		// Bounded: a store with more customers than this in one period counts the rest as new.
		if ( $checked++ < 300 ) {
			$q      = array( 'type' => 'shop_order', 'status' => $paid, 'date_created' => '<' . (int) $from, 'limit' => 1, 'return' => 'ids' );
			$q     += $c['id'] ? array( 'customer_id' => $c['id'] ) : array( 'billing_email' => $c['email'] );
			$before = (bool) wc_get_orders( $q );
		}
		if ( ! $before ) {
			++$new;
			$b = gend_society_live_pro_bucket( $c['first'], $from, $days );
			if ( $b >= 0 ) {
				$series[ $b ] += 1;
			}
		}
		if ( $before || $c['n'] > 1 ) {
			++$repeat;
		}
	}
	$all = count( $seen );
	return array(
		'kpis'   => array(
			gend_society_live_pro_kpi( __( 'Customers', 'gend-society' ), $all ),
			gend_society_live_pro_kpi( __( 'New', 'gend-society' ), $new ),
			gend_society_live_pro_kpi( __( 'Returning', 'gend-society' ), $all - $new ),
			gend_society_live_pro_kpi( __( 'Bought more than once', 'gend-society' ), $all ? $repeat / $all * 100 : 0, 'pct' ),
		),
		'series' => array( 'label' => 1 === gend_society_live_pro_step( $days ) ? __( 'New customers per day', 'gend-society' ) : __( 'New customers per week', 'gend-society' ), 'values' => $series, 'fmt' => 'int', 'kpi' => 1, 'from' => $from, 'step' => gend_society_live_pro_step( $days ) ),
		'has'    => $all > 0,
		'empty'  => array( 'text' => __( 'New and returning customers, and how many buy again, show here after your first sales.', 'gend-society' ), 'action' => __( 'Add a product', 'gend-society' ), 'url' => admin_url( 'post-new.php?post_type=product' ) ),
		'link'   => array( 'label' => __( 'All orders', 'gend-society' ), 'url' => gend_society_live_pro_orders_url() ),
		'at'     => time(),
	);
}

function gend_society_live_pro_m_refunds( $days, $back ) {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return null;
	}
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	$refunds           = wc_get_orders( array( 'type' => 'shop_order_refund', 'date_created' => (int) $from . '...' . (int) $to, 'limit' => 500, 'orderby' => 'date', 'order' => 'DESC' ) );
	$gross             = 0.0;
	foreach ( (array) gend_society_live_pro_orders( $from, $to ) as $o ) {
		$gross += (float) $o->get_total();
	}
	$series = gend_society_live_pro_zeros( $days );
	$amount = 0.0;
	$rows   = array();
	foreach ( $refunds as $r ) {
		$amt     = abs( (float) $r->get_amount() );
		$amount += $amt;
		$ts      = $r->get_date_created() ? $r->get_date_created()->getTimestamp() : 0;
		$b       = $ts ? gend_society_live_pro_bucket( $ts, $from, $days ) : -1;
		if ( $b >= 0 ) {
			$series[ $b ] += $amt;
		}
		if ( count( $rows ) < 8 ) {
			$parent = wc_get_order( $r->get_parent_id() );
			$reason = trim( wp_strip_all_tags( (string) $r->get_reason() ) );
			/* translators: %s: order number */
			$label  = $parent ? sprintf( __( 'Order #%s', 'gend-society' ), $parent->get_order_number() ) : __( 'Order', 'gend-society' );
			$rows[] = array(
				'label' => $label,
				'url'   => $parent && method_exists( $parent, 'get_edit_order_url' ) ? $parent->get_edit_order_url() : '',
				'note'  => '' !== $reason ? $reason : __( 'No reason given', 'gend-society' ),
				'meta'  => gend_society_live_pro_fmt( $amt, 'money' ) . ( $ts ? ' · ' . gend_society_live_pro_fmt( $ts, 'date' ) : '' ),
				'cells' => array( $amt, $ts, '' !== $reason ? $reason : '—' ),
			);
		}
	}
	return array(
		'kpis'   => array(
			gend_society_live_pro_kpi( __( 'Refunded', 'gend-society' ), $amount, 'money', 'down' ),
			gend_society_live_pro_kpi( __( 'Refunds', 'gend-society' ), count( $refunds ), 'int', 'down' ),
			gend_society_live_pro_kpi( __( 'Share of sales', 'gend-society' ), $gross > 0 ? $amount / $gross * 100 : 0, 'pct', 'down' ),
		),
		'series' => array( 'label' => 1 === gend_society_live_pro_step( $days ) ? __( 'Refunded per day', 'gend-society' ) : __( 'Refunded per week', 'gend-society' ), 'values' => $series, 'fmt' => 'money', 'kpi' => 0, 'from' => $from, 'step' => gend_society_live_pro_step( $days ) ),
		'cols'   => array( array( __( 'Order', 'gend-society' ), 'text' ), array( __( 'Amount', 'gend-society' ), 'money' ), array( __( 'Date', 'gend-society' ), 'date' ), array( __( 'Reason', 'gend-society' ), 'text' ) ),
		'rows'   => $rows,
		'has'    => (bool) $refunds,
		'empty'  => array( 'text' => __( 'No refunds in this period. Any refund you give shows here with its amount and reason.', 'gend-society' ), 'action' => __( 'See orders', 'gend-society' ), 'url' => gend_society_live_pro_orders_url() ),
		'link'   => array( 'label' => __( 'All orders', 'gend-society' ), 'url' => gend_society_live_pro_orders_url() ),
		'at'     => time(),
	);
}

/** The stage of each live proposal (templates left out), as the pipeline widget reads it. */
function gend_society_live_pro_proposal_ids() {
	$ids = get_posts( array( 'post_type' => 'st_proposal', 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'numberposts' => 300, 'fields' => 'ids' ) );
	return array_values( array_filter( $ids, static fn( $id ) => 'template' !== get_post_meta( $id, '_stp_subtab', true ) && 'templates' !== get_post_meta( $id, '_stp_subtab', true ) ) );
}

function gend_society_live_pro_stage_labels() {
	return array( 'draft' => __( 'Drafts', 'gend-society' ), 'sent' => __( 'Sent', 'gend-society' ), 'viewed' => __( 'Viewed', 'gend-society' ), 'agreed' => __( 'Agreed', 'gend-society' ) );
}

function gend_society_live_pro_m_pipeline( $days, $back ) {
	if ( ! post_type_exists( 'st_proposal' ) ) {
		return null;
	}
	$stages = array_fill_keys( array_keys( gend_society_live_pro_stage_labels() ), 0 );
	foreach ( gend_society_live_pro_proposal_ids() as $id ) {
		$s             = (string) get_post_meta( $id, '_stp_assigned_stage', true );
		$s             = isset( $stages[ $s ] ) ? $s : 'draft';
		$stages[ $s ] += 1;
	}
	$top  = max( 1, max( $stages ) );
	$rows = array();
	foreach ( gend_society_live_pro_stage_labels() as $s => $label ) {
		$rows[] = array( 'label' => $label, 'note' => number_format_i18n( $stages[ $s ] ), 'bar' => $stages[ $s ] / $top * 100, 'cells' => array( $stages[ $s ] ), 'url' => gend_society_live_pro_sales_team_url() );
	}
	return array(
		'kpis'  => array( gend_society_live_pro_kpi( __( 'Proposals', 'gend-society' ), array_sum( $stages ) ) ),
		'cols'  => array( array( __( 'Stage', 'gend-society' ), 'text' ), array( __( 'Proposals', 'gend-society' ), 'int' ) ),
		'rows'  => $rows,
		'has'   => array_sum( $stages ) > 0,
		'empty' => array( 'text' => __( 'Proposals you send move along here as clients view and agree to them.', 'gend-society' ), 'action' => __( 'Open the Sales Team', 'gend-society' ), 'url' => gend_society_live_pro_sales_team_url() ),
		'link'  => array( 'label' => __( 'All proposals', 'gend-society' ), 'url' => gend_society_live_pro_sales_team_url() ),
		'at'    => time(),
	);
}

/** What a proposal is worth: its milestones' products as the Sales Team prices them, else the amounts it shows. */
function gend_society_live_pro_proposal_value( $id ) {
	$ms      = get_post_meta( $id, '_stp_milestones', true );
	$ms      = is_array( $ms ) ? $ms : array();
	$value   = 0.0;
	$credits = 0.0;
	if ( class_exists( 'ST_Proposals' ) && method_exists( 'ST_Proposals', 'calc_milestone_totals' ) ) {
		$t       = (array) ST_Proposals::calc_milestone_totals( $ms, (float) get_post_meta( $id, '_stp_proposal_discount', true ) );
		$value   = (float) ( $t['store_net'] ?? 0 );
		$credits = (float) ( $t['credits_net'] ?? 0 );
	}
	if ( $value <= 0 ) {
		foreach ( $ms as $m ) {
			$value += is_array( $m ) && isset( $m['amount'] ) && is_numeric( $m['amount'] ) ? max( 0.0, (float) $m['amount'] ) : 0.0;
		}
	}
	return array( $value, $credits );
}

function gend_society_live_pro_m_proposals( $days, $back ) {
	if ( ! post_type_exists( 'st_proposal' ) ) {
		return null;
	}
	$stages = array();
	foreach ( array_keys( gend_society_live_pro_stage_labels() ) as $s ) {
		$stages[ $s ] = array( 'n' => 0, 'v' => 0.0, 'c' => 0.0 );
	}
	foreach ( gend_society_live_pro_proposal_ids() as $id ) {
		$s = (string) get_post_meta( $id, '_stp_assigned_stage', true );
		$s = isset( $stages[ $s ] ) ? $s : 'draft';
		list( $v, $c )      = gend_society_live_pro_proposal_value( $id );
		$stages[ $s ]['n'] += 1;
		$stages[ $s ]['v'] += $v;
		$stages[ $s ]['c'] += $c;
	}
	$by_value = max( array_column( $stages, 'v' ) ) > 0;
	$top      = max( 0.01, max( array_column( $stages, $by_value ? 'v' : 'n' ) ) );
	$rows     = array();
	foreach ( gend_society_live_pro_stage_labels() as $s => $label ) {
		$st = $stages[ $s ];
		/* translators: %s: number of proposals */
		$note = sprintf( _n( '%s proposal', '%s proposals', $st['n'], 'gend-society' ), number_format_i18n( $st['n'] ) ) . ' · ' . gend_society_live_pro_fmt( $st['v'], 'money' )
			/* translators: %s: number of credits */
			. ( $st['c'] > 0 ? ' · ' . sprintf( __( '%s credits', 'gend-society' ), number_format_i18n( $st['c'] ) ) : '' );
		$rows[] = array( 'label' => $label, 'note' => $note, 'bar' => ( $by_value ? $st['v'] : $st['n'] ) / $top * 100, 'url' => gend_society_live_pro_sales_team_url(), 'cells' => array( $st['n'], $st['v'] ) );
	}
	$sent = $stages['sent']['n'] + $stages['viewed']['n'] + $stages['agreed']['n'];
	$all  = array_sum( array_column( $stages, 'n' ) );
	return array(
		'kpis'  => array(
			gend_society_live_pro_kpi( __( 'Open value', 'gend-society' ), $stages['draft']['v'] + $stages['sent']['v'] + $stages['viewed']['v'], 'money' ),
			gend_society_live_pro_kpi( __( 'Agreed value', 'gend-society' ), $stages['agreed']['v'], 'money' ),
			gend_society_live_pro_kpi( __( 'Agreed of those sent', 'gend-society' ), $sent ? $stages['agreed']['n'] / $sent * 100 : 0, 'pct' ),
		),
		'cols'  => array( array( __( 'Stage', 'gend-society' ), 'text' ), array( __( 'Proposals', 'gend-society' ), 'int' ), array( __( 'Value', 'gend-society' ), 'money' ) ),
		'rows'  => $rows,
		'has'   => $all > 0,
		'empty' => array( 'text' => __( 'What your proposals are worth at each stage shows here once you write the first one.', 'gend-society' ), 'action' => __( 'Open the Sales Team', 'gend-society' ), 'url' => gend_society_live_pro_sales_team_url() ),
		'link'  => array( 'label' => __( 'All proposals', 'gend-society' ), 'url' => gend_society_live_pro_sales_team_url() ),
		'at'    => time(),
	);
}

function gend_society_live_pro_m_projects( $days, $back ) {
	global $wpdb;
	$pm = gend_society_live_pm();
	if ( '' === $pm ) {
		return null;
	}
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix only
	$rows = (array) $wpdb->get_results(
		"SELECT p.id, p.title,
			(SELECT COUNT(*) FROM {$pm}tasks t WHERE t.project_id = p.id) AS tasks,
			(SELECT COUNT(*) FROM {$pm}tasks t WHERE t.project_id = p.id AND t.status = 1) AS done,
			(SELECT COUNT(*) FROM {$pm}boards b WHERE b.project_id = p.id AND b.type = 'milestone') AS milestones
		FROM {$pm}projects p WHERE p.status <> 3 ORDER BY p.updated_at DESC LIMIT 12",
		ARRAY_A
	);
	// phpcs:enable
	$url = gend_society_live_pro_projects_url();
	$out = array();
	foreach ( $rows as $r ) {
		$tasks = (int) $r['tasks'];
		$done  = (int) $r['done'];
		$pct   = $tasks ? $done / $tasks * 100 : 0;
		$out[] = array(
			'label' => (string) $r['title'],
			'url'   => $url,
			/* translators: 1: tasks done, 2: all tasks, 3: milestones */
			'note'  => sprintf( __( '%1$d of %2$d tasks · %3$d milestones', 'gend-society' ), $done, $tasks, (int) $r['milestones'] ),
			'bar'   => $pct,
			'cells' => array( $done, $tasks, (int) $r['milestones'], $pct ),
		);
	}
	return array(
		'kpis'  => array( gend_society_live_pro_kpi( __( 'Projects', 'gend-society' ), count( $out ) ) ),
		'cols'  => array( array( __( 'Project', 'gend-society' ), 'text' ), array( __( 'Done', 'gend-society' ), 'int' ), array( __( 'Tasks', 'gend-society' ), 'int' ), array( __( 'Milestones', 'gend-society' ), 'int' ), array( __( 'Progress', 'gend-society' ), 'pct' ) ),
		'rows'  => $out,
		'has'   => (bool) $out,
		'empty' => array( 'text' => __( 'Each delivery project shows here with its progress and milestones.', 'gend-society' ), 'action' => __( 'Open projects', 'gend-society' ), 'url' => '' !== $url ? $url : admin_url( 'admin.php?page=psoo-projects' ) ),
		'link'  => '' !== $url ? array( 'label' => __( 'Project board', 'gend-society' ), 'url' => $url ) : array(),
		'at'    => time(),
	);
}

function gend_society_live_pro_m_tasks( $days, $back ) {
	global $wpdb;
	$pm = gend_society_live_pm();
	if ( '' === $pm ) {
		return null;
	}
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix only
	$rows = (array) $wpdb->get_results(
		"SELECT t.title, t.due_date, p.title AS project FROM {$pm}tasks t LEFT JOIN {$pm}projects p ON p.id = t.project_id
		WHERE t.status = 0 ORDER BY (t.due_date IS NULL), t.due_date ASC, t.created_at DESC LIMIT 10",
		ARRAY_A
	);
	$open = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$pm}tasks WHERE status = 0" );
	$late = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$pm}tasks WHERE status = 0 AND due_date IS NOT NULL AND due_date < %s", current_time( 'mysql' ) ) );
	$done = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$pm}tasks WHERE status = 1 AND completed_at >= %s AND completed_at < %s", wp_date( 'Y-m-d H:i:s', $from ), wp_date( 'Y-m-d H:i:s', $to ) ) );
	// phpcs:enable
	$now = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- compared with stored local times
	$url = gend_society_live_pro_projects_url();
	$out = array();
	foreach ( $rows as $r ) {
		$due   = $r['due_date'] ? strtotime( (string) $r['due_date'] ) : 0;
		$late1 = $due && $due < $now;
		$out[] = array(
			'label' => (string) $r['title'],
			'url'   => $url,
			'note'  => (string) ( $r['project'] ?? '' ),
			'meta'  => $due ? ( $late1 ? __( 'Overdue', 'gend-society' ) . ' · ' : '' ) . wp_date( get_option( 'date_format' ), $due ) : __( 'No due date', 'gend-society' ),
			'late'  => $late1,
			'cells' => array( (string) ( $r['project'] ?? '' ), $due ),
		);
	}
	return array(
		'kpis'  => array(
			gend_society_live_pro_kpi( __( 'Open', 'gend-society' ), $open, 'int', 'down', false ),
			gend_society_live_pro_kpi( __( 'Overdue', 'gend-society' ), $late, 'int', 'down', false ),
			gend_society_live_pro_kpi( __( 'Done', 'gend-society' ), $done ),
		),
		'cols'  => array( array( __( 'Task', 'gend-society' ), 'text' ), array( __( 'Project', 'gend-society' ), 'text' ), array( __( 'Due', 'gend-society' ), 'date' ) ),
		'rows'  => $out,
		'has'   => $open + $done > 0,
		'empty' => array( 'text' => __( 'Nothing is waiting. Each new order adds its delivery tasks here, soonest due first.', 'gend-society' ), 'action' => __( 'Open projects', 'gend-society' ), 'url' => '' !== $url ? $url : admin_url( 'admin.php?page=psoo-projects' ) ),
		'link'  => '' !== $url ? array( 'label' => __( 'Project board', 'gend-society' ), 'url' => $url ) : array(),
		'at'    => time(),
	);
}

/** Open and overdue tasks per person (pm_assignees), plus the open tasks nobody has. */
function gend_society_live_pro_m_workload( $days, $back ) {
	global $wpdb;
	$pm = gend_society_live_pm();
	if ( '' === $pm || $pm . 'assignees' !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $pm . 'assignees' ) ) ) {
		return null;
	}
	$now  = current_time( 'mysql' );
	$week = wp_date( 'Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix only
	$rows = (array) $wpdb->get_results(
		$wpdb->prepare(
			"SELECT a.assigned_to AS uid, COUNT(DISTINCT t.id) AS open_n,
				COUNT(DISTINCT CASE WHEN t.due_date IS NOT NULL AND t.due_date < %s THEN t.id END) AS late_n,
				COUNT(DISTINCT CASE WHEN t.due_date IS NOT NULL AND t.due_date >= %s AND t.due_date < %s THEN t.id END) AS soon_n
			FROM {$pm}assignees a JOIN {$pm}tasks t ON t.id = a.task_id
			WHERE t.status = 0 GROUP BY a.assigned_to ORDER BY open_n DESC LIMIT 20",
			$now,
			$now,
			$week
		),
		ARRAY_A
	);
	$none = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$pm}tasks t WHERE t.status = 0 AND NOT EXISTS (SELECT 1 FROM {$pm}assignees a WHERE a.task_id = t.id)" );
	$open = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$pm}tasks WHERE status = 0" );
	$late = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$pm}tasks WHERE status = 0 AND due_date IS NOT NULL AND due_date < %s", $now ) );
	// phpcs:enable
	$url = gend_society_live_pro_projects_url();
	$top = max( 1, $none, $rows ? max( array_map( 'intval', array_column( $rows, 'open_n' ) ) ) : 0 );
	$out = array();
	foreach ( $rows as $r ) {
		$u     = get_userdata( (int) $r['uid'] );
		$out[] = array(
			'label' => $u ? (string) $u->display_name : __( 'Former member', 'gend-society' ),
			'url'   => $url,
			/* translators: 1: open tasks, 2: overdue tasks */
			'note'  => sprintf( __( '%1$s open · %2$s overdue', 'gend-society' ), number_format_i18n( (int) $r['open_n'] ), number_format_i18n( (int) $r['late_n'] ) ),
			'bar'   => (int) $r['open_n'] / $top * 100,
			'cells' => array( (int) $r['open_n'], (int) $r['late_n'], (int) $r['soon_n'] ),
		);
	}
	if ( $none ) {
		$out[] = array(
			'label' => __( 'Not assigned', 'gend-society' ),
			'url'   => $url,
			/* translators: %s: open tasks */
			'note'  => sprintf( __( '%s open', 'gend-society' ), number_format_i18n( $none ) ),
			'bar'   => $none / $top * 100,
			'cells' => array( $none, '', '' ),
		);
	}
	return array(
		'kpis'  => array(
			gend_society_live_pro_kpi( __( 'Open tasks', 'gend-society' ), $open, 'int', 'down', false ),
			gend_society_live_pro_kpi( __( 'Overdue', 'gend-society' ), $late, 'int', 'down', false ),
			gend_society_live_pro_kpi( __( 'People with tasks', 'gend-society' ), count( $rows ), 'int', 'up', false ),
		),
		'cols'  => array( array( __( 'Person', 'gend-society' ), 'text' ), array( __( 'Open', 'gend-society' ), 'int' ), array( __( 'Overdue', 'gend-society' ), 'int' ), array( __( 'Due in 7 days', 'gend-society' ), 'int' ) ),
		'rows'  => $out,
		'has'   => (bool) $out,
		'empty' => array( 'text' => __( 'Each person\'s open and overdue tasks show here once tasks are assigned.', 'gend-society' ), 'action' => __( 'Assign tasks', 'gend-society' ), 'url' => '' !== $url ? $url : admin_url( 'admin.php?page=psoo-projects' ) ),
		'link'  => '' !== $url ? array( 'label' => __( 'Project board', 'gend-society' ), 'url' => $url ) : array(),
		'at'    => time(),
	);
}

/** An order meta value, wherever the store keeps it (the Sales Team writes post meta). */
function gend_society_live_pro_order_meta( $o, $key ) {
	$v = $o->get_meta( $key, true );
	return '' !== (string) $v ? $v : get_post_meta( $o->get_id(), $key, true );
}

/** Referral commissions the Sales Team recorded on this store's paid orders. */
function gend_society_live_pro_m_commissions( $days, $back ) {
	if ( ! function_exists( 'aas_get_default_referral_program' ) ) {
		return null;
	}
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	$orders            = gend_society_live_pro_orders( $from, $to );
	if ( null === $orders ) {
		return null;
	}
	$series = gend_society_live_pro_zeros( $days );
	$by     = array();
	$earned = 0.0;
	$wait   = 0.0;
	$sales  = 0;
	$rev    = 0.0;
	foreach ( $orders as $o ) {
		$ref = (int) gend_society_live_pro_order_meta( $o, '_aas_referrer_id' );
		if ( ! $ref ) {
			continue;
		}
		$amt     = (float) gend_society_live_pro_order_meta( $o, '_aas_commission_amount' );
		$earned += $amt;
		++$sales;
		$rev += (float) $o->get_total();
		if ( 'yes' !== strtolower( (string) gend_society_live_pro_order_meta( $o, '_aas_paid' ) ) ) {
			$wait += $amt;
		}
		$b = $o->get_date_created() ? gend_society_live_pro_bucket( $o->get_date_created()->getTimestamp(), $from, $days ) : -1;
		if ( $b >= 0 ) {
			$series[ $b ] += $amt;
		}
		if ( ! isset( $by[ $ref ] ) ) {
			$by[ $ref ] = array( 'n' => 0, 'rev' => 0.0, 'amt' => 0.0 );
		}
		++$by[ $ref ]['n'];
		$by[ $ref ]['rev'] += (float) $o->get_total();
		$by[ $ref ]['amt'] += $amt;
	}
	uasort( $by, static fn( $a, $b ) => $b['amt'] <=> $a['amt'] );
	$top  = $by ? max( 0.01, max( array_column( $by, 'amt' ) ) ) : 1;
	$rows = array();
	foreach ( array_slice( $by, 0, 10, true ) as $uid => $r ) {
		$u      = get_userdata( (int) $uid );
		$rows[] = array(
			'label' => $u ? (string) $u->display_name : __( 'Former member', 'gend-society' ),
			/* translators: 1: commission, 2: number of sales */
			'note'  => sprintf( _n( '%1$s from %2$s sale', '%1$s from %2$s sales', $r['n'], 'gend-society' ), gend_society_live_pro_fmt( $r['amt'], 'money' ), number_format_i18n( $r['n'] ) ),
			'bar'   => $r['amt'] / $top * 100,
			'cells' => array( $r['n'], $r['rev'], $r['amt'] ),
		);
	}
	$aff = function_exists( 'gend_society_sb_affiliate_dashboard_url' ) ? (string) gend_society_sb_affiliate_dashboard_url() : '';
	return array(
		'kpis'   => array(
			gend_society_live_pro_kpi( __( 'Commission earned', 'gend-society' ), $earned, 'money' ),
			gend_society_live_pro_kpi( __( 'Referred sales', 'gend-society' ), $sales ),
			gend_society_live_pro_kpi( __( 'Referred revenue', 'gend-society' ), $rev, 'money' ),
			gend_society_live_pro_kpi( __( 'Not paid yet', 'gend-society' ), $wait, 'money', 'down' ),
		),
		'series' => array( 'label' => 1 === gend_society_live_pro_step( $days ) ? __( 'Commission per day', 'gend-society' ) : __( 'Commission per week', 'gend-society' ), 'values' => $series, 'fmt' => 'money', 'kpi' => 0, 'from' => $from, 'step' => gend_society_live_pro_step( $days ) ),
		'cols'   => array( array( __( 'Referrer', 'gend-society' ), 'text' ), array( __( 'Sales', 'gend-society' ), 'int' ), array( __( 'Revenue', 'gend-society' ), 'money' ), array( __( 'Commission', 'gend-society' ), 'money' ) ),
		'rows'   => $rows,
		'has'    => $sales > 0,
		'empty'  => array( 'text' => __( 'Commissions show here when someone\'s referral link brings in a sale.', 'gend-society' ), 'action' => '' !== $aff ? __( 'Open the affiliate page', 'gend-society' ) : __( 'Open the Sales Team', 'gend-society' ), 'url' => '' !== $aff ? $aff : gend_society_live_pro_sales_team_url() ),
		'link'   => array( 'label' => __( 'Sales Team', 'gend-society' ), 'url' => gend_society_live_pro_sales_team_url() ),
		'at'     => time(),
	);
}

/** Points of the site's own point type issued and spent (the myCRED log). */
function gend_society_live_pro_m_rewards( $days, $back ) {
	global $wpdb;
	if ( ! function_exists( 'mycred' ) ) {
		return null;
	}
	$type = defined( 'MYCRED_DEFAULT_TYPE_KEY' ) ? MYCRED_DEFAULT_TYPE_KEY : 'mycred_default';
	if ( function_exists( 'gend_society_hb_on_subsite' ) && function_exists( 'gend_society_hb_network_point_types' ) && gend_society_hb_on_subsite() && in_array( $type, gend_society_hb_network_point_types(), true ) ) {
		return null;
	}
	$m   = mycred( $type );
	$log = is_object( $m ) && ! empty( $m->log_table ) ? (string) $m->log_table : '';
	if ( '' === $log || $log !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $log ) ) ) {
		return null;
	}
	$name              = is_object( $m ) && method_exists( $m, 'plural' ) ? wp_strip_all_tags( (string) $m->plural() ) : __( 'Points', 'gend-society' );
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	$step              = gend_society_live_pro_step( $days ) * DAY_IN_SECONDS;
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the log table name comes from myCRED
	$tot  = (array) $wpdb->get_row( $wpdb->prepare( "SELECT SUM(CASE WHEN creds > 0 THEN creds ELSE 0 END) AS i, SUM(CASE WHEN creds < 0 THEN -creds ELSE 0 END) AS s, COUNT(DISTINCT CASE WHEN creds > 0 THEN user_id END) AS p FROM {$log} WHERE ctype = %s AND time >= %d AND time < %d", $type, $from, $to ), ARRAY_A );
	$bins = (array) $wpdb->get_results( $wpdb->prepare( "SELECT FLOOR((time - %d) / %d) AS b, SUM(CASE WHEN creds > 0 THEN creds ELSE 0 END) AS i FROM {$log} WHERE ctype = %s AND time >= %d AND time < %d GROUP BY b", $from, $step, $type, $from, $to ), ARRAY_A );
	$refs = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ref, SUM(CASE WHEN creds > 0 THEN creds ELSE 0 END) AS i, SUM(CASE WHEN creds < 0 THEN -creds ELSE 0 END) AS s FROM {$log} WHERE ctype = %s AND time >= %d AND time < %d GROUP BY ref ORDER BY i DESC, s DESC LIMIT 8", $type, $from, $to ), ARRAY_A );
	// phpcs:enable
	$series = gend_society_live_pro_zeros( $days );
	foreach ( $bins as $b ) {
		$i = (int) $b['b'];
		if ( isset( $series[ $i ] ) ) {
			$series[ $i ] = (float) $b['i'];
		}
	}
	$top  = $refs ? max( 1, max( array_map( static fn( $r ) => max( (float) $r['i'], (float) $r['s'] ), $refs ) ) ) : 1;
	$rows = array();
	foreach ( $refs as $r ) {
		$label  = ucfirst( trim( str_replace( array( '_', '-' ), ' ', sanitize_key( (string) $r['ref'] ) ) ) );
		$rows[] = array(
			'label' => '' !== $label ? $label : __( 'Other', 'gend-society' ),
			/* translators: 1: points given, 2: points spent */
			'note'  => sprintf( __( '%1$s given · %2$s spent', 'gend-society' ), number_format_i18n( (float) $r['i'] ), number_format_i18n( (float) $r['s'] ) ),
			'bar'   => max( (float) $r['i'], (float) $r['s'] ) / $top * 100,
			'cells' => array( (float) $r['i'], (float) $r['s'] ),
		);
	}
	$issued = (float) ( $tot['i'] ?? 0 );
	$spent  = (float) ( $tot['s'] ?? 0 );
	return array(
		'kpis'   => array(
			/* translators: %s: name of the points */
			gend_society_live_pro_kpi( sprintf( __( '%s given', 'gend-society' ), $name ), $issued ),
			/* translators: %s: name of the points */
			gend_society_live_pro_kpi( sprintf( __( '%s spent', 'gend-society' ), $name ), $spent ),
			gend_society_live_pro_kpi( __( 'Members earning', 'gend-society' ), (int) ( $tot['p'] ?? 0 ) ),
		),
		/* translators: %s: name of the points */
		'series' => array( 'label' => sprintf( 1 === gend_society_live_pro_step( $days ) ? __( '%s given per day', 'gend-society' ) : __( '%s given per week', 'gend-society' ), $name ), 'values' => $series, 'fmt' => 'int', 'kpi' => 0, 'from' => $from, 'step' => gend_society_live_pro_step( $days ) ),
		'cols'   => array( array( __( 'Reason', 'gend-society' ), 'text' ), array( __( 'Given', 'gend-society' ), 'int' ), array( __( 'Spent', 'gend-society' ), 'int' ) ),
		'rows'   => $rows,
		'has'    => $issued + $spent > 0,
		/* translators: %s: name of the points */
		'empty'  => array( 'text' => sprintf( __( '%s show here as members earn and spend them.', 'gend-society' ), $name ), 'action' => __( 'Open the Point Bank', 'gend-society' ), 'url' => admin_url( 'admin.php?page=gdc-reward-point-bank' ) ),
		'link'   => array(),
		'at'     => time(),
	);
}

/** People who visited (distinct visits), sent an enquiry and bought, from Content Campaigns' own tracking. */
function gend_society_live_pro_m_funnel( $days, $back ) {
	global $wpdb;
	if ( ! class_exists( 'BM_Funnel_Tracking' ) || ! method_exists( 'BM_Funnel_Tracking', 'conversions_table' ) ) {
		return null;
	}
	$v = BM_Funnel_Tracking::table();
	$c = BM_Funnel_Tracking::conversions_table();
	if ( $v !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $v ) ) || $c !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $c ) ) ) {
		return null;
	}
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	// Both tables store the site's local time (current_time('mysql')).
	$f = wp_date( 'Y-m-d H:i:s', $from );
	$t = wp_date( 'Y-m-d H:i:s', $to );
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from the tracking class
	$visits = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT session_id) FROM {$v} WHERE visited_at >= %s AND visited_at < %s", $f, $t ) );
	$conv   = array( 'lead' => 0, 'purchase' => 0 );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT conv_type, COUNT(*) AS n FROM {$c} WHERE created_at >= %s AND created_at < %s AND conv_type IN ('lead', 'purchase') GROUP BY conv_type", $f, $t ), ARRAY_A ) as $r ) {
		$conv[ (string) $r['conv_type'] ] = (int) $r['n'];
	}
	// phpcs:enable
	$top   = max( 1, $visits, $conv['lead'], $conv['purchase'] );
	$share = static fn( $n ) => $visits ? $n / $visits * 100 : 0;
	$steps = array(
		array( __( 'Visitors', 'gend-society' ), $visits ),
		array( __( 'Enquiries', 'gend-society' ), $conv['lead'] ),
		array( __( 'Sales', 'gend-society' ), $conv['purchase'] ),
	);
	$rows = array();
	foreach ( $steps as $i => $s ) {
		$rows[] = array(
			'label' => $s[0],
			/* translators: 1: number, 2: share of visitors */
			'note'  => $i ? sprintf( __( '%1$s · %2$s of visitors', 'gend-society' ), number_format_i18n( $s[1] ), gend_society_live_pro_fmt( $share( $s[1] ), 'pct' ) ) : number_format_i18n( $s[1] ),
			'bar'   => $s[1] / $top * 100,
			'cells' => array( $s[1], $i ? $share( $s[1] ) : 100 ),
		);
	}
	return array(
		'kpis'  => array(
			gend_society_live_pro_kpi( __( 'Visitors', 'gend-society' ), $visits ),
			gend_society_live_pro_kpi( __( 'Enquiries', 'gend-society' ), $conv['lead'] ),
			gend_society_live_pro_kpi( __( 'Sales', 'gend-society' ), $conv['purchase'] ),
			gend_society_live_pro_kpi( __( 'Visitors who bought', 'gend-society' ), $share( $conv['purchase'] ), 'pct' ),
		),
		'cols'  => array( array( __( 'Step', 'gend-society' ), 'text' ), array( __( 'People', 'gend-society' ), 'int' ), array( __( 'Of visitors', 'gend-society' ), 'pct' ) ),
		'rows'  => $rows,
		'has'   => $visits + $conv['lead'] + $conv['purchase'] > 0,
		'empty' => array( 'text' => __( 'Visits show here as people arrive, enquiries when they send a form, and sales when they buy.', 'gend-society' ), 'action' => __( 'Add an enquiry form', 'gend-society' ), 'url' => admin_url( 'admin.php?page=talk-flows' ) ),
		'link'  => array(),
		'at'    => time(),
	);
}

function gend_society_live_pro_m_community( $days, $back ) {
	global $wpdb;
	if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'members' ) ) {
		return null;
	}
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	$since             = gmdate( 'Y-m-d H:i:s', $from );
	$until             = gmdate( 'Y-m-d H:i:s', $to );
	$all               = new WP_User_Query( array( 'blog_id' => get_current_blog_id(), 'number' => 1, 'fields' => 'ID', 'count_total' => true ) );
	$new               = new WP_User_Query( array( 'blog_id' => get_current_blog_id(), 'number' => 1, 'fields' => 'ID', 'count_total' => true, 'date_query' => array( array( 'after' => $since, 'before' => $until, 'inclusive' => true, 'column' => 'user_registered' ) ) ) );
	$kpis              = array(
		gend_society_live_pro_kpi( __( 'Members', 'gend-society' ), (int) $all->get_total(), 'int', 'up', false ),
		gend_society_live_pro_kpi( __( 'New members', 'gend-society' ), (int) $new->get_total() ),
	);
	if ( bp_is_active( 'activity' ) ) {
		$t      = buddypress()->activity->table_name;
		$kpis[] = gend_society_live_pro_kpi( __( 'Posts and updates', 'gend-society' ), (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE date_recorded >= %s AND date_recorded < %s AND is_spam = 0", $since, $until ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- BuddyPress table name
	}
	if ( function_exists( 'gend_society_ch_group_count' ) ) {
		$kpis[] = gend_society_live_pro_kpi( __( 'Groups', 'gend-society' ), (int) gend_society_ch_group_count(), 'int', 'up', false );
	}
	return array(
		'kpis'  => $kpis,
		'has'   => true,
		'empty' => array(),
		'link'  => function_exists( 'bp_get_members_directory_permalink' ) ? array( 'label' => __( 'Members', 'gend-society' ), 'url' => bp_get_members_directory_permalink() ) : array(),
		'at'    => time(),
	);
}

function gend_society_live_pro_m_my_orders( $days, $back ) {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return null;
	}
	list( $from, $to ) = gend_society_live_pro_window( $days, $back );
	$orders            = wc_get_orders( array( 'customer_id' => get_current_user_id(), 'limit' => 20, 'type' => 'shop_order', 'date_created' => (int) $from . '...' . (int) $to ) );
	$rows              = array();
	foreach ( $orders as $o ) {
		$ts     = $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0;
		$rows[] = array(
			/* translators: %s: order number */
			'label'  => sprintf( __( 'Order #%s', 'gend-society' ), $o->get_order_number() ),
			'url'    => $o->get_view_order_url(),
			'note'   => $ts ? gend_society_live_pro_fmt( $ts, 'date' ) : '',
			'chip'   => wc_get_order_status_name( $o->get_status() ),
			'status' => $o->get_status(),
			'strong' => gend_society_live_pro_fmt( $o->get_total(), 'money' ),
			'cells'  => array( $ts, wc_get_order_status_name( $o->get_status() ), (float) $o->get_total() ),
		);
	}
	$shop = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : '';
	return array(
		'kpis'  => array( gend_society_live_pro_kpi( __( 'Orders', 'gend-society' ), count( $rows ) ) ),
		'cols'  => array( array( __( 'Order', 'gend-society' ), 'text' ), array( __( 'Date', 'gend-society' ), 'date' ), array( __( 'Status', 'gend-society' ), 'text' ), array( __( 'Total', 'gend-society' ), 'money' ) ),
		'rows'  => $rows,
		'has'   => (bool) $rows,
		'empty' => array( 'text' => __( 'Your orders show here with where each one is.', 'gend-society' ), 'action' => '' !== $shop ? __( 'Visit the shop', 'gend-society' ) : '', 'url' => $shop ),
		'link'  => function_exists( 'wc_get_account_endpoint_url' ) ? array( 'label' => __( 'All your orders', 'gend-society' ), 'url' => wc_get_account_endpoint_url( 'orders' ) ) : array(),
		'at'    => time(),
	);
}

function gend_society_live_pro_m_my_projects( $days, $back ) {
	global $wpdb;
	$pm = gend_society_live_pm();
	if ( '' === $pm || ! function_exists( 'wc_get_orders' ) ) {
		return null;
	}
	$tasks = array();
	foreach ( wc_get_orders( array( 'customer_id' => get_current_user_id(), 'limit' => 20, 'type' => 'shop_order' ) ) as $o ) {
		foreach ( $o->get_items() as $item ) {
			$tid = (int) $item->get_meta( '_psoo_pm_task_id' );
			if ( $tid ) {
				$tasks[ $tid ] = array( 'product' => (string) $item->get_name(), 'date' => $o->get_date_created() ? $o->get_date_created()->date_i18n( get_option( 'date_format' ) ) : '', 'url' => $o->get_view_order_url() );
			}
		}
	}
	$rows = array();
	if ( $tasks ) {
		$ids  = implode( ',', array_map( 'intval', array_keys( $tasks ) ) );
		$done = $wpdb->get_results( "SELECT t.id, t.status FROM {$pm}tasks t WHERE t.id IN ($ids)", OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prefix table, ids cast to int
		foreach ( $tasks as $tid => $t ) {
			$ok     = isset( $done[ $tid ] ) && 1 === (int) $done[ $tid ]->status;
			$rows[] = array(
				'label' => $t['product'],
				'url'   => $t['url'],
				/* translators: %s: date bought */
				'note'  => ( $ok ? __( 'Delivered', 'gend-society' ) : __( 'In progress', 'gend-society' ) ) . ' · ' . sprintf( __( 'Bought %s', 'gend-society' ), $t['date'] ),
				'bar'   => $ok ? 100 : null,
				'cells' => array(),
			);
		}
	}
	$shop = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'shop' ) : '';
	return array(
		'kpis'  => array(),
		'rows'  => $rows,
		'has'   => (bool) $rows,
		'empty' => array( 'text' => __( 'When you buy a service, its delivery shows here with every step.', 'gend-society' ), 'action' => '' !== $shop ? __( 'See our services', 'gend-society' ) : '', 'url' => $shop ),
		'link'  => array(),
		'at'    => time(),
	);
}

// ---- Rendering ----

/** A widget's inside: its view, its empty state, and a footer with the time and the list behind it. */
function gend_society_live_pro_body( array $a ) {
	$m = gend_society_live_pro_model( $a['type'], $a['range'] );
	if ( null === $m ) {
		return '';
	}
	if ( empty( $m['has'] ) ) {
		return gend_society_live_pro_empty( (array) ( $m['empty'] ?? array() ) );
	}
	$prev = $a['compare'] ? gend_society_live_pro_model( $a['type'], $a['range'], 1 ) : null;
	$span = $a['ranged'] ? gend_society_live_pro_span( $a['range'] ) : '';
	$kpis = (array) ( $m['kpis'] ?? array() );
	$rows = (array) ( $m['rows'] ?? array() );
	$ser  = $m['series'] ?? null;
	$caption = ( '' !== $a['title'] ? $a['title'] : $a['label'] ) . ( '' !== $span ? ' · ' . $span : '' );
	switch ( $a['view'] ) {
		case 'chart':
			$out = gend_society_live_pro_tiles( $kpis, $prev, $a, null ) . ( $ser ? gend_society_live_pro_chart( $ser, $prev['series'] ?? null, $a ) : '' );
			break;
		case 'table':
			$out = $rows ? gend_society_live_pro_table( (array) $m['cols'], $rows, $caption ) : gend_society_live_pro_kpi_table( $kpis, $prev, $a, $caption );
			break;
		case 'list':
			$out = $rows ? gend_society_live_pro_list( $rows ) : gend_society_live_pro_tiles( $kpis, $prev, $a, $ser );
			if ( $rows && in_array( $a['type'], array( 'tasks', 'refunds' ), true ) ) {
				$out = gend_society_live_pro_tiles( $kpis, $prev, $a, null ) . $out;
			}
			break;
		default:
			$out = gend_society_live_pro_tiles( $kpis, $prev, $a, $ser );
	}
	return $out . gend_society_live_pro_foot( $m );
}

/**
 * The change against the period before, as an arrow, a percentage and a sentence for screen readers.
 *
 * @param array $k    The KPI now.
 * @param float $was  Its value in the period before.
 * @param int   $days Period.
 */
function gend_society_live_pro_delta( array $k, $was, $days ) {
	$now    = (float) $k['value'];
	$was    = (float) $was;
	$before = gend_society_live_pro_before( $days );
	if ( abs( $now - $was ) < 0.005 ) {
		$dir  = 'flat';
		$vis  = '0%';
		/* translators: %s: "the 30 days before" */
		$text = sprintf( __( 'No change from %s.', 'gend-society' ), $before );
	} elseif ( abs( $was ) < 0.005 ) {
		$dir  = $now > 0 ? 'up' : 'down';
		$vis  = __( 'New', 'gend-society' );
		/* translators: 1: "the 30 days before" */
		$text = sprintf( __( 'Up from none in %s.', 'gend-society' ), $before );
	} else {
		$pct  = ( $now - $was ) / abs( $was ) * 100;
		$dir  = $pct > 0 ? 'up' : 'down';
		$vis  = ( $pct > 0 ? '+' : '−' ) . number_format_i18n( abs( $pct ), abs( $pct ) < 10 ? 1 : 0 ) . '%';
		$text = 'up' === $dir
			/* translators: 1: percentage, 2: previous value, 3: "the 30 days before" */
			? sprintf( __( 'Up %1$s from %2$s in %3$s.', 'gend-society' ), number_format_i18n( abs( $pct ), 1 ) . '%', gend_society_live_pro_fmt( $was, $k['fmt'] ), $before )
			/* translators: 1: percentage, 2: previous value, 3: "the 30 days before" */
			: sprintf( __( 'Down %1$s from %2$s in %3$s.', 'gend-society' ), number_format_i18n( abs( $pct ), 1 ) . '%', gend_society_live_pro_fmt( $was, $k['fmt'] ), $before );
	}
	$tone  = 'flat' === $dir ? 'flat' : ( $dir === $k['good'] ? 'good' : 'bad' );
	$arrow = array( 'up' => 'M5 1.5 9 8.5H1z', 'down' => 'M5 8.5 1 1.5h8z', 'flat' => 'M1 4h8v2H1z' );
	return '<span class="gs-live__delta gs-live__delta--' . esc_attr( $dir ) . ' is-' . esc_attr( $tone ) . '"><span class="gs-live__delta-vis" aria-hidden="true"><svg class="gs-live__arrow" viewBox="0 0 10 10" focusable="false"><path d="' . esc_attr( $arrow[ $dir ] ) . '"/></svg>' . esc_html( $vis ) . '</span><span class="gs-live__sr">' . esc_html( $text ) . '</span></span>';
}

/**
 * KPI tiles, with the change and a small trend where there is one.
 *
 * @param array      $kpis KPIs.
 * @param array|null $prev The period before.
 * @param array      $a    Widget settings.
 * @param array|null $ser  The trend, drawn on the tile it belongs to.
 */
function gend_society_live_pro_tiles( array $kpis, $prev, array $a, $ser ) {
	if ( ! $kpis ) {
		return '';
	}
	$out = '<div class="gs-live__tiles">';
	foreach ( $kpis as $i => $k ) {
		$was  = is_array( $prev ) && ! empty( $k['cmp'] ) && isset( $prev['kpis'][ $i ] ) ? $prev['kpis'][ $i ]['value'] : null;
		$out .= '<div class="gs-live__tile" style="--i:' . (int) $i . '"><span class="gs-live__label">' . esc_html( $k['label'] ) . '</span>' . gend_society_live_pro_num( $k['value'], $k['fmt'] )
			. ( null !== $was ? gend_society_live_pro_delta( $k, $was, $a['range'] ) : '' )
			. ( is_array( $ser ) && (int) ( $ser['kpi'] ?? -1 ) === (int) $i ? gend_society_live_pro_spark( (array) $ser['values'] ) : '' )
			. '</div>';
	}
	return $out . '</div>';
}

/** A small decorative trend (the numbers are on the tile and in the chart and table views). */
function gend_society_live_pro_spark( array $values ) {
	$n = count( $values );
	if ( $n < 2 ) {
		return '';
	}
	$max = max( 0.0001, max( $values ) );
	$pts = array();
	foreach ( array_values( $values ) as $i => $v ) {
		$pts[] = round( $i * 120 / ( $n - 1 ), 1 ) . ',' . round( 30 - max( 0, (float) $v ) / $max * 26, 1 );
	}
	$line = 'M' . implode( ' L', $pts );
	return '<svg class="gs-live__spark" viewBox="0 0 120 32" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path class="gs-live__spark-area" d="' . esc_attr( $line . ' L120,32 L0,32 Z' ) . '"/><path class="gs-live__spark-line" d="' . esc_attr( $line ) . '"/></svg>';
}

/**
 * The trend as an area that draws itself in, the period before as a dashed line, with a hover and keyboard readout.
 *
 * @param array      $ser  Series.
 * @param array|null $prev The series of the period before.
 * @param array      $a    Widget settings.
 */
function gend_society_live_pro_chart( array $ser, $prev, array $a ) {
	$values = array_map( 'floatval', array_values( (array) $ser['values'] ) );
	$n      = count( $values );
	if ( $n < 2 ) {
		return '';
	}
	$old = is_array( $prev ) ? array_map( 'floatval', array_values( (array) ( $prev['values'] ?? array() ) ) ) : array();
	$old = count( $old ) === $n ? $old : array();
	$w   = 600;
	$h   = 160;
	$max = max( 0.0001, max( $values ), $old ? max( $old ) : 0 );
	$y   = static fn( $v ) => round( $h - 4 - max( 0, $v ) / $max * ( $h - 16 ), 1 );
	$pts = array();
	foreach ( $values as $i => $v ) {
		$pts[] = round( $i * $w / ( $n - 1 ), 1 ) . ',' . $y( $v );
	}
	$line = 'M' . implode( ' L', $pts );
	$dash = '';
	if ( $old ) {
		$p2 = array();
		foreach ( $old as $i => $v ) {
			$p2[] = round( $i * $w / ( $n - 1 ), 1 ) . ',' . $y( $v );
		}
		$dash = '<path class="gs-live__prev" d="' . esc_attr( 'M' . implode( ' L', $p2 ) ) . '"/>';
	}
	$fmt  = (string) $ser['fmt'];
	$sum  = array_sum( $values );
	$peak = array_search( max( $values ), $values, true );
	$when = wp_date( get_option( 'date_format' ), (int) $ser['from'] + (int) $peak * (int) $ser['step'] * DAY_IN_SECONDS );
	/* translators: 1: chart name, 2: period, 3: total, 4: highest value, 5: its date */
	$summary = sprintf( __( '%1$s, %2$s: %3$s in total, highest %4$s on %5$s.', 'gend-society' ), $ser['label'], gend_society_live_pro_span( $a['range'] ), gend_society_live_pro_fmt( $sum, $fmt ), gend_society_live_pro_fmt( $values[ $peak ], $fmt ), $when );
	if ( $old ) {
		/* translators: 1: "the 30 days before", 2: total */
		$summary .= ' ' . sprintf( __( 'In %1$s: %2$s.', 'gend-society' ), gend_society_live_pro_before( $a['range'] ), gend_society_live_pro_fmt( array_sum( $old ), $fmt ) );
	}
	$legend = $old ? '<span class="gs-live__legend" aria-hidden="true"><i class="gs-live__key"></i>' . esc_html( gend_society_live_pro_span( $a['range'] ) ) . '<i class="gs-live__key gs-live__key--prev"></i>' . esc_html( ucfirst( gend_society_live_pro_before( $a['range'] ) ) ) . '</span>' : '';
	return '<figure class="gs-live__chart gs-live__chart--pro" data-values="' . esc_attr( wp_json_encode( array_map( static fn( $v ) => round( $v, 2 ), $values ) ) ) . '"'
		. ( $old ? ' data-prev="' . esc_attr( wp_json_encode( array_map( static fn( $v ) => round( $v, 2 ), $old ) ) ) . '"' : '' )
		. ' data-from="' . (int) $ser['from'] . '" data-step="' . (int) $ser['step'] . '" data-fmt="' . esc_attr( $fmt ) . '" data-prefix="' . esc_attr( 'money' === $fmt ? gend_society_live_pro_cur() : '' ) . '">'
		. '<div class="gs-live__plot" tabindex="0" role="img" aria-label="' . esc_attr( $summary ) . '">'
		. '<span class="gs-live__axis" aria-hidden="true"><span>' . esc_html( gend_society_live_pro_fmt( $max, $fmt ) ) . '</span><span>0</span></span>'
		. '<svg viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true" focusable="false">'
		. '<path class="gs-live__grid" d="M0,' . ( $h - 4 ) . ' H' . $w . ' M0,' . round( $h - 4 - ( $h - 16 ) / 2, 1 ) . ' H' . $w . '"/>'
		. $dash . '<path class="gs-live__area" d="' . esc_attr( $line . ' L' . $w . ',' . $h . ' L0,' . $h . ' Z' ) . '"/>'
		. '<path class="gs-live__line" pathLength="1" d="' . esc_attr( $line ) . '"/></svg>'
		. '<i class="gs-live__cross" hidden></i><span class="gs-live__tip" aria-hidden="true" hidden></span></div>'
		. '<figcaption>' . esc_html( $ser['label'] ) . $legend . '</figcaption></figure>';
}

/** Rows as a table whose columns sort (live-widgets-pro.js), stacked into cards when the widget is narrow. */
function gend_society_live_pro_table( array $cols, array $rows, $caption ) {
	$id  = wp_unique_id( 'gs-live-tbl-' );
	$out = '<div class="gs-live__table-wrap" role="region" tabindex="0" aria-labelledby="' . esc_attr( $id ) . '-c"><table class="gs-live__table" id="' . esc_attr( $id ) . '"><caption id="' . esc_attr( $id ) . '-c" class="gs-live__sr">' . esc_html( $caption ) . '</caption><thead><tr>';
	foreach ( $cols as $c ) {
		$num  = 'text' !== $c[1];
		$out .= '<th scope="col" data-type="' . ( $num ? 'number' : 'text' ) . '"' . ( $num ? ' class="is-num"' : '' ) . '><button type="button" class="gs-live__sort" commandfor="' . esc_attr( $id ) . '" command="--sort">' . esc_html( $c[0] )
			. '<svg class="gs-live__sort-icon" viewBox="0 0 10 14" aria-hidden="true" focusable="false"><path class="gs-live__sort-up" d="M5 1 9 6H1z"/><path class="gs-live__sort-down" d="M5 13 1 8h8z"/></svg></button></th>';
	}
	$out .= '</tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$label = (string) $r['label'];
		$out  .= '<tr' . ( ! empty( $r['late'] ) ? ' class="is-late"' : '' ) . '><th scope="row" data-value="' . esc_attr( $label ) . '">' . ( ! empty( $r['url'] ) ? '<a href="' . esc_url( $r['url'] ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label ) ) . '</th>';
		foreach ( array_slice( $cols, 1 ) as $j => $c ) {
			$v    = $r['cells'][ $j ] ?? '';
			$num  = 'text' !== $c[1];
			$show = ( '' === $v && $num ) ? '—' : gend_society_live_pro_fmt( $v, $c[1] );
			$out .= '<td data-label="' . esc_attr( $c[0] ) . '" data-value="' . esc_attr( $num ? (string) ( is_numeric( $v ) ? $v : -1 ) : (string) $v ) . '"' . ( $num ? ' class="is-num"' : '' ) . '>' . esc_html( $show ) . '</td>';
		}
		$out .= '</tr>';
	}
	return $out . '</tbody></table></div>';
}

/** KPIs as a small table: this period, the one before and the change. */
function gend_society_live_pro_kpi_table( array $kpis, $prev, array $a, $caption ) {
	if ( ! $kpis ) {
		return '';
	}
	$cmp = is_array( $prev );
	$out = '<div class="gs-live__table-wrap" role="region" tabindex="0" aria-label="' . esc_attr( $caption ) . '"><table class="gs-live__table gs-live__table--kpi"><caption class="gs-live__sr">' . esc_html( $caption ) . '</caption><thead><tr>'
		. '<th scope="col">' . esc_html__( 'Measure', 'gend-society' ) . '</th><th scope="col" class="is-num">' . esc_html( $a['ranged'] ? gend_society_live_pro_span( $a['range'] ) : __( 'Now', 'gend-society' ) ) . '</th>'
		. ( $cmp ? '<th scope="col" class="is-num">' . esc_html( ucfirst( gend_society_live_pro_before( $a['range'] ) ) ) . '</th><th scope="col" class="is-num">' . esc_html__( 'Change', 'gend-society' ) . '</th>' : '' ) . '</tr></thead><tbody>';
	foreach ( $kpis as $i => $k ) {
		$was  = $cmp && ! empty( $k['cmp'] ) && isset( $prev['kpis'][ $i ] ) ? $prev['kpis'][ $i ]['value'] : null;
		$out .= '<tr><th scope="row">' . esc_html( $k['label'] ) . '</th><td class="is-num" data-label="' . esc_attr( $a['ranged'] ? gend_society_live_pro_span( $a['range'] ) : __( 'Now', 'gend-society' ) ) . '">' . esc_html( gend_society_live_pro_fmt( $k['value'], $k['fmt'] ) ) . '</td>'
			. ( $cmp ? '<td class="is-num" data-label="' . esc_attr( ucfirst( gend_society_live_pro_before( $a['range'] ) ) ) . '">' . esc_html( null !== $was ? gend_society_live_pro_fmt( $was, $k['fmt'] ) : '—' ) . '</td><td class="is-num" data-label="' . esc_attr__( 'Change', 'gend-society' ) . '">' . ( null !== $was ? gend_society_live_pro_delta( $k, $was, $a['range'] ) : '—' ) . '</td>' : '' ) . '</tr>';
	}
	return $out . '</tbody></table></div>';
}

/** Rows as bars (with a measure) or as a list, each linked to what it counts. */
function gend_society_live_pro_list( array $rows ) {
	$bars = (bool) array_filter( $rows, static fn( $r ) => array_key_exists( 'bar', $r ) );
	$out  = '<ul class="' . ( $bars ? 'gs-live__rows' : 'gs-live__list' ) . '">';
	foreach ( $rows as $i => $r ) {
		$label = ! empty( $r['url'] ) ? '<a href="' . esc_url( $r['url'] ) . '">' . esc_html( (string) $r['label'] ) . '</a>' : esc_html( (string) $r['label'] );
		if ( $bars ) {
			$bar  = null === ( $r['bar'] ?? null ) ? '<div class="gs-live__bar is-moving"><i></i></div>'
				: '<div class="gs-live__bar"><i style="--w:' . esc_attr( (string) round( max( 0, min( 100, (float) $r['bar'] ) ), 1 ) ) . '%"></i></div>';
			$out .= '<li class="gs-live__row' . ( ! empty( $r['late'] ) ? ' is-late' : '' ) . '" style="--i:' . (int) $i . '"><div class="gs-live__row-head"><b>' . $label . '</b><span>' . esc_html( (string) ( $r['note'] ?? '' ) ) . '</span></div>' . $bar . '</li>';
		} else {
			$meta = isset( $r['chip'] ) ? '<em class="gs-live__chip gs-live__chip--' . esc_attr( (string) ( $r['status'] ?? '' ) ) . '">' . esc_html( (string) $r['chip'] ) . '</em>' : '<em>' . esc_html( (string) ( $r['meta'] ?? '' ) ) . '</em>';
			$out .= '<li style="--i:' . (int) $i . '"' . ( ! empty( $r['late'] ) ? ' class="is-late"' : '' ) . '><b>' . $label . '</b><span>' . esc_html( (string) ( $r['note'] ?? '' ) ) . '</span>' . $meta
				. ( isset( $r['strong'] ) ? '<strong>' . esc_html( (string) $r['strong'] ) . '</strong>' : '' ) . '</li>';
		}
	}
	return $out . '</ul>';
}

/** What will show here, and the one thing that makes it show. */
function gend_society_live_pro_empty( array $e ) {
	$text = (string) ( $e['text'] ?? '' );
	if ( '' === $text ) {
		return '';
	}
	return '<div class="gs-live__empty-state"><svg class="gs-live__empty-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 19h16M7 16V11M12 16V7M17 16v-3"/></svg>'
		. '<p class="gs-live__empty">' . esc_html( $text ) . '</p>'
		. ( ! empty( $e['url'] ) && ! empty( $e['action'] ) ? '<a class="gs-live__cta" href="' . esc_url( $e['url'] ) . '">' . esc_html( (string) $e['action'] ) . '</a>' : '' ) . '</div>';
}

function gend_society_live_pro_foot( array $m ) {
	$at   = (int) ( $m['at'] ?? 0 );
	$link = (array) ( $m['link'] ?? array() );
	if ( ! $at && empty( $link['url'] ) ) {
		return '';
	}
	return '<div class="gs-live__foot">'
		/* translators: %s: time */
		. ( $at ? '<span>' . sprintf( esc_html__( 'Updated %s', 'gend-society' ), '<time datetime="' . esc_attr( gmdate( 'c', $at ) ) . '">' . esc_html( wp_date( get_option( 'time_format' ), $at ) ) . '</time>' ) . '</span>' : '' )
		. ( ! empty( $link['url'] ) ? '<a class="gs-live__more" href="' . esc_url( $link['url'] ) . '">' . esc_html( (string) $link['label'] ) . '<span aria-hidden="true"> →</span></a>' : '' )
		. '</div>';
}

// ---- REST: one widget again, for its period switch and auto-refresh ----

add_action( 'rest_api_init', 'gend_society_live_pro_rest' );
function gend_society_live_pro_rest() {
	register_rest_route(
		'gs/v1',
		'/live',
		array(
			'methods'             => 'GET',
			'callback'            => 'gend_society_live_pro_rest_get',
			// The shortcode's own rule: team widgets for the team; a viewer's widgets for that signed-in person only.
			'permission_callback' => static function ( WP_REST_Request $req ) {
				$type = sanitize_key( (string) $req->get_param( 'type' ) );
				return in_array( $type, gend_society_live_known_types(), true ) && gend_society_live_pro_may( $type );
			},
			'args'                => array(
				'type'    => array( 'type' => 'string', 'required' => true, 'enum' => gend_society_live_known_types() ),
				'range'   => array( 'type' => 'integer' ),
				'view'    => array( 'type' => 'string', 'enum' => array( 'tiles', 'chart', 'table', 'list' ) ),
				'compare' => array( 'type' => 'string', 'enum' => array( '0', '1' ) ),
				'title'   => array( 'type' => 'string' ),
			),
		)
	);
}

function gend_society_live_pro_rest_get( WP_REST_Request $req ) {
	$a = gend_society_live_pro_args(
		array(
			'type'    => (string) $req->get_param( 'type' ),
			'range'   => null !== $req->get_param( 'range' ) ? (int) $req->get_param( 'range' ) : 30,
			'view'    => (string) $req->get_param( 'view' ),
			'compare' => (string) $req->get_param( 'compare' ),
			'title'   => (string) $req->get_param( 'title' ),
		),
		true
	);
	if ( null === $a ) {
		return new WP_Error( 'gs_live_bad', __( 'That widget, period or view is not available.', 'gend-society' ), array( 'status' => 400 ) );
	}
	$res = rest_ensure_response( array( 'html' => gend_society_live_pro_body( $a ), 'label' => $a['ranged'] ? gend_society_live_pro_span( $a['range'] ) : '' ) );
	// The team's or the viewer's own numbers: never kept by a browser or proxy cache.
	$res->header( 'Cache-Control', 'private, no-store' );
	return $res;
}

// ---- Dashboards: what counts as live, and checking a saved one ----

/**
 * The [gs_live] widgets in some content, as their attributes.
 *
 * @param string $content Section content.
 * @return array[]
 */
function gend_society_live_widgets_in( $content ) {
	$out = array();
	if ( preg_match_all( '/' . get_shortcode_regex( array( 'gs_live' ) ) . '/s', (string) $content, $m, PREG_SET_ORDER ) ) {
		foreach ( $m as $x ) {
			if ( '[' === $x[1] && ']' === $x[6] ) {
				continue; // [[gs_live]] is escaped text, not a widget.
			}
			$atts  = shortcode_parse_atts( $x[3] );
			$out[] = is_array( $atts ) ? $atts : array();
		}
	}
	return $out;
}

/** '' when a dashboard section has at least one live widget of a known type, else why not. */
function gend_society_live_section_problem( $content ) {
	foreach ( gend_society_live_widgets_in( $content ) as $atts ) {
		if ( in_array( sanitize_key( (string) ( $atts['type'] ?? '' ) ), gend_society_live_known_types(), true ) ) {
			return '';
		}
	}
	/* translators: %s: list of widget types */
	return sprintf( __( 'has no live widget. Each section needs at least one [gs_live type="TYPE"] with one of these types: %s.', 'gend-society' ), implode( ', ', gend_society_live_known_types() ) );
}

/**
 * Renders each widget of a saved Projects dashboard as the current user and reports, per section, ok (shows data),
 * empty (shows, no data yet), off (its plugin is not on here) or error.
 *
 * @param string $dashboard_id Dashboard id (slug).
 * @return array
 */
function gend_society_live_verify( $dashboard_id ) {
	if ( ! function_exists( 'psoo_dash_get' ) ) {
		return array( 'error' => 'Dashboards are not available on this web app.' );
	}
	$dash = psoo_dash_get( (string) $dashboard_id );
	if ( ! $dash ) {
		return array( 'error' => 'There is no dashboard with that id.' );
	}
	$sections = array();
	$overall  = array();
	foreach ( (array) $dash['sections'] as $s ) {
		$widgets = array();
		foreach ( gend_society_live_widgets_in( (string) $s['content'] ) as $atts ) {
			$type = sanitize_key( (string) ( $atts['type'] ?? '' ) );
			$a    = gend_society_live_pro_args( $atts );
			try {
				if ( null === $a ) {
					$st = 'error';
				} else {
					$m  = gend_society_live_pro_model( $a['type'], $a['range'] );
					$st = null === $m ? 'off' : ( empty( $m['has'] ) ? 'empty' : 'ok' );
					// It must also render for this person.
					if ( 'off' !== $st && '' === gend_society_live_shortcode( $atts ) ) {
						$st = 'error';
					}
				}
			} catch ( \Throwable $e ) {
				$st = 'error';
			}
			$widgets[] = array( 'type' => $type, 'status' => $st );
		}
		$st         = gend_society_live_worst( array_column( $widgets, 'status' ) );
		$overall[]  = $st;
		$sections[] = array( 'title' => (string) $s['title'], 'status' => $st, 'widgets' => $widgets );
	}
	return array( 'id' => (string) $dash['id'], 'title' => (string) $dash['title'], 'status' => gend_society_live_worst( $overall ), 'sections' => $sections );
}

/** One status for several: error if any, else ok if any, else empty if any, else off. Nothing at all is an error. */
function gend_society_live_worst( array $have ) {
	if ( ! $have || in_array( 'error', $have, true ) ) {
		return 'error';
	}
	foreach ( array( 'ok', 'empty' ) as $st ) {
		if ( in_array( $st, $have, true ) ) {
			return $st;
		}
	}
	return 'off';
}

/** The chat's read tool for the check above, beside projects_dashboard_save (same area, page and capability). */
add_filter(
	'gend_society_chat_tools',
	static function ( array $tools ) {
		$tools['projects_dashboard_verify'] = array(
			'name'        => 'projects_dashboard_verify',
			'description' => 'Check a Projects dashboard (id) as it renders now: for each section, ok (shows data), empty (shows, no data yet), off (its feature is not on) or error.',
			'parameters'  => array( 'id' => array( 'type' => 'string' ) ),
			'area'        => 'social.project_services',
			'pages'       => array( 'psoo-projects' ),
			'risk'        => 'read',
			'cap'         => 'manage_options',
			'run'         => static function ( $a ) {
				return gend_society_live_verify( sanitize_title( (string) ( $a['id'] ?? '' ) ) );
			},
			'risk_for'    => null,
		);
		return $tools;
	},
	20
);
