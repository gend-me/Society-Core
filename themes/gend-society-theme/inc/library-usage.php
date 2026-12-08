<?php
/**
 * Canvas Block Library, round 8 (2026-12-08): template use on web apps counts toward popularity.
 *
 * Web app: each use of a library template (a canvas insert) adds one to an anonymous daily tally kept in an option
 * (day => template => kind => count: no person, no page). Once a day the finished days go to gend.me, signed with
 * this container's Ed25519 key (Gend_GS_Collab_Sync_Crypto, the rail project sync uses), and are dropped when gend.me
 * accepts them. Days gend.me never accepts are dropped after 35 days.
 *
 * gend.me (the registry): POST gend-builder/v1/library/usage checks the signature against the install's public key
 * on its site record, takes each day once per install, caps the counts, and adds them to the download log as
 * anonymous rows (source app, no user, no site), so the daily popularity refresh and Leo's search ranking count them.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_BUILDER_LIB_USAGE_OPT  = 'gsb_lib_usage';      // Web app: day => slug => kind => n.
const GEND_BUILDER_LIB_USAGE_SEEN = 'gsb_lib_usage_seen'; // gend.me: install id => days already taken.
const GEND_BUILDER_LIB_USAGE_KEEP = 35;                   // Days a web app keeps a tally gend.me has not taken.
const GEND_BUILDER_LIB_USAGE_KINDS = array( 'insert', 'html', 'prompt', 'page' );

/**
 * The signing helper (gend-society inc/collab), loaded on demand.
 *
 * @return bool Whether it is available.
 */
function gend_builder_lib_usage_crypto() {
	if ( ! class_exists( 'Gend_GS_Collab_Sync_Crypto' ) ) {
		$f = dirname( __DIR__, 3 ) . '/inc/collab/class-collab-sync-crypto.php';
		if ( file_exists( $f ) ) {
			require_once $f;
		}
	}
	return class_exists( 'Gend_GS_Collab_Sync_Crypto' );
}

/* --------------------------------------------------------------------------------------------
 * Web app: the tally and the daily report.
 * ------------------------------------------------------------------------------------------ */

/**
 * Adds one use to today's anonymous tally (called by gend_builder_lib_bump() on sites that are not on gend.me).
 *
 * @param string $slug family/variant.
 * @param string $kind insert|html|prompt|page.
 */
function gend_builder_lib_usage_tally( $slug, $kind = 'insert' ) {
	$slug = strtolower( (string) $slug );
	if ( ! preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $slug ) ) {
		return;
	}
	$kind = in_array( $kind, GEND_BUILDER_LIB_USAGE_KINDS, true ) ? $kind : 'insert';
	$day  = gmdate( 'Ymd' );
	$t    = get_option( GEND_BUILDER_LIB_USAGE_OPT, array() );
	$t    = is_array( $t ) ? $t : array();
	if ( ! isset( $t[ $day ][ $slug ] ) && isset( $t[ $day ] ) && count( $t[ $day ] ) >= 400 ) {
		return; // A day holds at most 400 templates.
	}
	$t[ $day ][ $slug ][ $kind ] = min( 1000, (int) ( $t[ $day ][ $slug ][ $kind ] ?? 0 ) + 1 );
	update_option( GEND_BUILDER_LIB_USAGE_OPT, $t, false );
}

/**
 * Sends the finished days to gend.me and drops the ones it took. Runs daily on web apps.
 *
 * @return array{sent:int,accepted:array,error?:string}
 */
function gend_builder_lib_usage_push() {
	$t = get_option( GEND_BUILDER_LIB_USAGE_OPT, array() );
	$t = is_array( $t ) ? $t : array();
	$today  = gmdate( 'Ymd' );
	$oldest = gmdate( 'Ymd', time() - GEND_BUILDER_LIB_USAGE_KEEP * DAY_IN_SECONDS );
	foreach ( array_keys( $t ) as $d ) {
		if ( ! preg_match( '/^\d{8}$/', (string) $d ) || (string) $d < $oldest ) {
			unset( $t[ $d ] );
		}
	}
	$days = array_filter( $t, static fn( $d ) => (string) $d < $today, ARRAY_FILTER_USE_KEY );
	ksort( $days );
	$days = array_slice( $days, 0, 7, true ); // A week at a time.
	update_option( GEND_BUILDER_LIB_USAGE_OPT, $t, false );
	if ( ! $days ) {
		return array( 'sent' => 0, 'accepted' => array() );
	}
	if ( ! gend_builder_lib_usage_crypto() || '' === Gend_GS_Collab_Sync_Crypto::install_id() ) {
		return array( 'sent' => 0, 'accepted' => array(), 'error' => 'not a paired web app' );
	}
	$body = wp_json_encode(
		array(
			'type'       => 'library_usage',
			'install_id' => Gend_GS_Collab_Sync_Crypto::install_id(),
			'ts'         => time(),
			'days'       => $days,
		)
	);
	$sig = Gend_GS_Collab_Sync_Crypto::sign_body( (string) $body );
	if ( null === $sig ) {
		return array( 'sent' => 0, 'accepted' => array(), 'error' => 'no signing key' );
	}
	$res = wp_remote_post(
		gend_builder_lib_remote_base() . '/wp-json/' . GEND_BUILDER_LIB_NS . '/library/usage',
		array(
			'timeout' => 15,
			'headers' => array(
				'Content-Type'                         => 'application/json',
				Gend_GS_Collab_Sync_Crypto::SIG_HEADER => $sig,
			),
			'body'    => $body,
		)
	);
	if ( is_wp_error( $res ) ) {
		return array( 'sent' => count( $days ), 'accepted' => array(), 'error' => $res->get_error_message() );
	}
	$out      = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$accepted = array_values( array_filter( array_map( 'strval', (array) ( $out['accepted'] ?? array() ) ), static fn( $d ) => isset( $days[ $d ] ) ) );
	if ( $accepted ) {
		$t = get_option( GEND_BUILDER_LIB_USAGE_OPT, array() );
		$t = is_array( $t ) ? $t : array();
		foreach ( $accepted as $d ) {
			unset( $t[ $d ] );
		}
		update_option( GEND_BUILDER_LIB_USAGE_OPT, $t, false );
	}
	$r = array( 'sent' => count( $days ), 'accepted' => $accepted );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		$r['error'] = 'gend.me answered ' . (int) wp_remote_retrieve_response_code( $res );
	}
	return $r;
}

add_action(
	'init',
	static function () {
		if ( gend_builder_lib_registry_blog() > 0 ) {
			return; // gend.me and its sub-sites count directly.
		}
		if ( ! wp_next_scheduled( 'gend_builder_lib_usage_push' ) ) {
			wp_schedule_event( time() + wp_rand( HOUR_IN_SECONDS, 6 * HOUR_IN_SECONDS ), 'daily', 'gend_builder_lib_usage_push' );
		}
	},
	30
);
add_action( 'gend_builder_lib_usage_push', 'gend_builder_lib_usage_push' );

/* --------------------------------------------------------------------------------------------
 * gend.me: taking a web app's report.
 * ------------------------------------------------------------------------------------------ */

add_action(
	'rest_api_init',
	static function () {
		if ( ! gend_builder_lib_is_registry() ) {
			return;
		}
		register_rest_route(
			GEND_BUILDER_LIB_NS,
			'/library/usage',
			array(
				'methods'             => 'POST',
				// The Ed25519 signature is the authentication: the callback verifies it against the install's key.
				'permission_callback' => '__return_true',
				'callback'            => 'gend_builder_lib_usage_receive',
			)
		);
	}
);

/**
 * Takes a signed usage report from a web app.
 *
 * @param WP_REST_Request $req Request.
 * @return WP_REST_Response|array
 */
function gend_builder_lib_usage_receive( WP_REST_Request $req ) {
	if ( ! gend_builder_lib_usage_crypto() ) {
		return new WP_REST_Response( array( 'error' => 'signing helper unavailable' ), 500 );
	}
	$v = Gend_GS_Collab_Sync_Crypto::verify_container_request( $req );
	if ( $v instanceof WP_REST_Response ) {
		return $v;
	}
	$payload = (array) $v['payload'];
	$install = (string) $v['install_id'];
	if ( 'library_usage' !== ( $payload['type'] ?? '' ) || ! is_array( $payload['days'] ?? null ) ) {
		return new WP_REST_Response( array( 'error' => 'not a usage report' ), 400 );
	}
	return gend_builder_lib_usage_take( $install, (array) $payload['days'] );
}

/**
 * Adds a verified report's days to the download log, each day once per install.
 *
 * @param string $install Install id (verified).
 * @param array  $days    day => slug => kind => n.
 * @return array{ok:bool,accepted:array,rows:int}
 */
function gend_builder_lib_usage_take( $install, array $days ) {
	global $wpdb;
	$today  = gmdate( 'Ymd' );
	$oldest = gmdate( 'Ymd', time() - GEND_BUILDER_LIB_USAGE_KEEP * DAY_IN_SECONDS );
	$seen   = get_option( GEND_BUILDER_LIB_USAGE_SEEN, array() );
	$seen   = is_array( $seen ) ? $seen : array();
	$mine   = array_values( array_filter( (array) ( $seen[ $install ] ?? array() ), static fn( $d ) => (string) $d >= $oldest ) );
	$ids    = array();
	$rows   = 0;
	$accepted = array();
	gend_builder_lib_log_install();
	$table = gend_builder_lib_log_table();
	foreach ( array_slice( $days, 0, 7, true ) as $day => $slugs ) {
		$day = (string) $day;
		if ( ! preg_match( '/^\d{8}$/', $day ) || $day >= $today || $day < $oldest || ! is_array( $slugs ) ) {
			continue;
		}
		$accepted[] = $day; // Taken (or already taken): the web app can drop it.
		if ( in_array( $day, $mine, true ) ) {
			continue;
		}
		$mine[]  = $day;
		$at      = substr( $day, 0, 4 ) . '-' . substr( $day, 4, 2 ) . '-' . substr( $day, 6, 2 ) . ' 12:00:00';
		$values  = array();
		$per_day = 0;
		foreach ( array_slice( $slugs, 0, 400, true ) as $slug => $kinds ) {
			$slug = strtolower( (string) $slug );
			if ( ! preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $slug ) || ! is_array( $kinds ) ) {
				continue;
			}
			if ( ! array_key_exists( $slug, $ids ) ) {
				$p             = gend_builder_lib_find( $slug );
				$ids[ $slug ]  = $p && 'publish' === $p->post_status ? (int) $p->ID : 0;
			}
			if ( ! $ids[ $slug ] ) {
				continue;
			}
			$n_slug = 0;
			foreach ( $kinds as $kind => $n ) {
				$kind = (string) $kind;
				$n    = min( 50, max( 0, (int) $n ) ); // One web app counts at most 50 uses of a template a day.
				if ( ! in_array( $kind, GEND_BUILDER_LIB_USAGE_KINDS, true ) || ! $n ) {
					continue;
				}
				for ( $i = 0; $i < $n && $per_day < 500; $i++, $per_day++, $n_slug++ ) { // At most 500 rows a day per web app.
					$values[] = $wpdb->prepare( '(%d, %s, %s, 0, 0, %s)', $ids[ $slug ], $kind, 'app', $at );
				}
			}
			if ( $n_slug ) {
				update_post_meta( $ids[ $slug ], '_gsb_downloads', (int) get_post_meta( $ids[ $slug ], '_gsb_downloads', true ) + $n_slug );
			}
		}
		foreach ( array_chunk( $values, 100 ) as $chunk ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- our log table; every row was prepared above.
			$wpdb->query( "INSERT INTO {$table} (variant_id, kind, source, user_id, site_id, created_at) VALUES " . implode( ',', $chunk ) );
			$rows += count( $chunk );
		}
	}
	sort( $mine );
	$seen[ $install ] = array_slice( $mine, -60 );
	update_option( GEND_BUILDER_LIB_USAGE_SEEN, $seen, false );
	return array(
		'ok'       => true,
		'accepted' => $accepted,
		'rows'     => $rows,
	);
}
