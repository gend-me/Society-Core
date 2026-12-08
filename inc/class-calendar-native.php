<?php
/**
 * gend-society — Native personal calendar events.
 *
 * The calendar used to be a pure aggregator (project tasks, Content Campaigns posts, booked meetings): a member
 * could not create an event of their own. This adds the missing store + tools:
 *
 *   - events (title, time, all-day, location, video link, description, colour, visibility)
 *   - recurrence (daily / weekly on chosen days / monthly by date or nth weekday / yearly, until / count) with
 *     "this event / this and following / all events" editing via override rows + exceptions
 *   - attendees with invitation e-mails, ICS attachments and RSVP (accept / maybe / decline) by link or in-app
 *   - reminders (e-mail, per event, several offsets) sent by a 5-minute cron tick
 *   - subscribable ICS feed (Google / Outlook / Apple), ICS import, search
 *
 * Output joins the existing aggregator as source `ev` (see Gend_GS_Calendar_Source_Native), in the locked
 * 11-field event shape plus additive fields.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Gend_GS_Calendar_Native {

	const NS     = 'gs/v1';
	const DB_VER = '1';
	const CRON   = 'gs_cal_reminders_tick';
	const MAX_ITER = 4000;

	/* ------------------------------------------------------------------ boot */

	public static function init() : void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) );
		// gend.me blocks anonymous REST calls site-wide; the two public routes below authenticate by an unguessable token.
		add_filter( 'rest_authentication_errors', array( __CLASS__, 'allow_token_routes' ), 999 );
		add_action( self::CRON, array( __CLASS__, 'send_due_reminders' ) );
		// Tables are created lazily (first calendar request on a site), never for every request of every subsite;
		// the reminder tick is scheduled only on sites that have them.
		add_action( 'init', function () {
			if ( get_option( 'gs_cal_native_db_ver' ) === self::DB_VER && ! wp_next_scheduled( self::CRON ) ) {
				wp_schedule_event( time() + 120, 'gs_five_minutes', self::CRON );
			}
		}, 30 );
	}

	private static function is_installed() : bool { return get_option( 'gs_cal_native_db_ver' ) === self::DB_VER; }

	/** Opt the token-verified public routes (RSVP link, ICS feed) out of the site-wide "authorization required" REST block. */
	public static function allow_token_routes( $result ) {
		if ( ! is_wp_error( $result ) ) { return $result; }
		$route = '';
		if ( isset( $GLOBALS['wp'] ) && ! empty( $GLOBALS['wp']->query_vars['rest_route'] ) ) { $route = (string) $GLOBALS['wp']->query_vars['rest_route']; }
		elseif ( ! empty( $_SERVER['REQUEST_URI'] ) ) { $route = preg_replace( '#^/wp-json#', '', (string) wp_parse_url( (string) $_SERVER['REQUEST_URI'], PHP_URL_PATH ) ); }
		if ( preg_match( '#^/gs/v1/calendar/(rsvp/[a-f0-9]{32}/(accepted|declined|tentative)|feed/[A-Za-z0-9]{32}\.ics)$#', $route ) ) { return null; }
		return $result;
	}

	public static function cron_schedules( $s ) {
		$s['gs_five_minutes'] = array( 'interval' => 300, 'display' => 'Every five minutes' );
		return $s;
	}

	public static function t_events() : string    { global $wpdb; return $wpdb->prefix . 'gs_cal_events'; }
	public static function t_attendees() : string { global $wpdb; return $wpdb->prefix . 'gs_cal_attendees'; }
	public static function t_reminders() : string { global $wpdb; return $wpdb->prefix . 'gs_cal_reminders_sent'; }

	public static function maybe_install() : void {
		if ( get_option( 'gs_cal_native_db_ver' ) === self::DB_VER ) { return; }
		global $wpdb;
		$cc = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( "CREATE TABLE " . self::t_events() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			owner_id BIGINT UNSIGNED NOT NULL,
			parent_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			orig_start_utc DATETIME NULL,
			ext_uid VARCHAR(190) NOT NULL DEFAULT '',
			title VARCHAR(190) NOT NULL DEFAULT '',
			description TEXT NULL,
			location VARCHAR(255) NOT NULL DEFAULT '',
			video_url VARCHAR(500) NOT NULL DEFAULT '',
			starts_utc DATETIME NOT NULL,
			ends_utc DATETIME NOT NULL,
			all_day TINYINT(1) NOT NULL DEFAULT 0,
			tz VARCHAR(64) NOT NULL DEFAULT 'UTC',
			color VARCHAR(16) NOT NULL DEFAULT '',
			rrule TEXT NULL,
			exdates_json TEXT NULL,
			reminders_json TEXT NULL,
			visibility VARCHAR(12) NOT NULL DEFAULT 'default',
			status VARCHAR(12) NOT NULL DEFAULT 'confirmed',
			created_ts INT UNSIGNED NOT NULL DEFAULT 0,
			updated_ts INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY idx_owner_start (owner_id, starts_utc),
			KEY idx_parent (parent_id),
			KEY idx_ext (owner_id, ext_uid)
		) $cc;" );
		dbDelta( "CREATE TABLE " . self::t_attendees() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			event_id BIGINT UNSIGNED NOT NULL,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			email VARCHAR(190) NOT NULL DEFAULT '',
			name VARCHAR(140) NOT NULL DEFAULT '',
			status VARCHAR(14) NOT NULL DEFAULT 'needs_action',
			token CHAR(32) NOT NULL DEFAULT '',
			invited_ts INT UNSIGNED NOT NULL DEFAULT 0,
			responded_ts INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY idx_event (event_id),
			KEY idx_user (user_id),
			KEY idx_token (token)
		) $cc;" );
		dbDelta( "CREATE TABLE " . self::t_reminders() . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			event_id BIGINT UNSIGNED NOT NULL,
			occ_utc DATETIME NOT NULL,
			minutes INT NOT NULL DEFAULT 0,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			sent_ts INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_rem (event_id, occ_utc, minutes, user_id)
		) $cc;" );
		update_option( 'gs_cal_native_db_ver', self::DB_VER, false );
		if ( ! wp_next_scheduled( self::CRON ) ) { wp_schedule_event( time() + 120, 'gs_five_minutes', self::CRON ); }
	}

	/* ---------------------------------------------------------------- routes */

	public static function register_routes() : void {
		// Only requests for the calendar API create the tables (see init()).
		if ( isset( $_SERVER['REQUEST_URI'] ) && strpos( (string) $_SERVER['REQUEST_URI'], 'gs/v1/calendar' ) !== false ) { self::maybe_install(); }
		$auth = array( __CLASS__, 'can_use' );
		register_rest_route( self::NS, '/calendar/event', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route_create' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/calendar/event/(?P<id>\d+)', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'route_get' ), 'permission_callback' => $auth ),
			array( 'methods' => 'POST,PATCH,PUT', 'callback' => array( __CLASS__, 'route_update' ), 'permission_callback' => $auth ),
			array( 'methods' => 'DELETE', 'callback' => array( __CLASS__, 'route_delete' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/calendar/event/(?P<id>\d+)/move', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route_move' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/calendar/event/(?P<id>\d+)/rsvp', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route_rsvp' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/calendar/rsvp/(?P<token>[a-f0-9]{32})/(?P<resp>accepted|declined|tentative)', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'route_rsvp_link' ), 'permission_callback' => '__return_true' ), // verifies the token itself
		) );
		register_rest_route( self::NS, '/calendar/search', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'route_search' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/calendar/feed/info', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'route_feed_info' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/calendar/feed/rotate', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route_feed_rotate' ), 'permission_callback' => $auth ),
		) );
		register_rest_route( self::NS, '/calendar/feed/(?P<token>[A-Za-z0-9]{32})\.ics', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'route_feed' ), 'permission_callback' => '__return_true' ), // verifies the token itself
		) );
		register_rest_route( self::NS, '/calendar/import', array(
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'route_import' ), 'permission_callback' => $auth ),
		) );
	}

	public static function can_use() : bool { return is_user_logged_in(); }

	/* --------------------------------------------------------------- helpers */

	private static function now() : int { return time(); }

	private static function mysql( int $ts ) : string { return gmdate( 'Y-m-d H:i:s', $ts ); }

	private static function ts( string $mysql_utc ) : int {
		$d = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $mysql_utc, new DateTimeZone( 'UTC' ) );
		return $d ? $d->getTimestamp() : 0;
	}

	private static function iso( int $ts ) : string { return gmdate( 'Y-m-d\TH:i:s\Z', $ts ); }

	/** Any ISO-ish input → unix ts (UTC). 0 on failure. */
	private static function parse_ts( $v ) : int {
		$v = trim( (string) $v );
		if ( $v === '' ) { return 0; }
		$t = strtotime( $v );
		return $t ? (int) $t : 0;
	}

	private static function member_tz( int $uid ) : string {
		return class_exists( 'Gend_GS_Calendar_Events_REST' ) ? Gend_GS_Calendar_Events_REST::get_member_timezone( $uid ) : ( wp_timezone_string() ?: 'UTC' );
	}

	private static function valid_tz( string $tz ) : string {
		try { new DateTimeZone( $tz ); return $tz; } catch ( \Throwable $e ) { return 'UTC'; }
	}

	/** Per-bucket counter (same transient approach as the public booking routes). True = over the limit. */
	private static function rate_limited( string $bucket, int $limit, int $window = 60 ) : bool {
		$key = 'gs_cal_rl_' . md5( $bucket );
		$n = (int) get_transient( $key );
		if ( $n >= $limit ) { return true; }
		set_transient( $key, $n + 1, $window );
		return false;
	}

	private static function client_ip() : string { return sanitize_text_field( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ); }

	private static function err( string $code, string $msg, int $status = 400 ) : WP_Error {
		return new WP_Error( 'gs_cal_' . $code, $msg, array( 'status' => $status ) );
	}

	private static function row( int $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_events() . ' WHERE id = %d', $id ), ARRAY_A );
	}

	private static function attendees_of( int $event_id ) : array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t_attendees() . ' WHERE event_id = %d ORDER BY id', $event_id ), ARRAY_A );
	}

	/* ----------------------------------------------------------- recurrence */

	/** Validate/normalise an rrule payload → array|null. */
	public static function normalize_rrule( $r ) : ?array {
		if ( ! is_array( $r ) || empty( $r['freq'] ) ) { return null; }
		$freq = strtolower( (string) $r['freq'] );
		if ( ! in_array( $freq, array( 'daily', 'weekly', 'monthly', 'yearly' ), true ) ) { return null; }
		$out = array( 'freq' => $freq, 'interval' => max( 1, min( 99, (int) ( $r['interval'] ?? 1 ) ) ) );
		if ( $freq === 'weekly' ) {
			$days = array();
			foreach ( (array) ( $r['byday'] ?? array() ) as $d ) {
				$d = strtoupper( substr( (string) $d, 0, 2 ) );
				if ( in_array( $d, array( 'SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA' ), true ) ) { $days[ $d ] = $d; }
			}
			if ( $days ) { $out['byday'] = array_values( $days ); }
		}
		if ( $freq === 'monthly' ) {
			$out['mode'] = ( ( $r['mode'] ?? 'date' ) === 'nth_weekday' ) ? 'nth_weekday' : 'date';
		}
		if ( ! empty( $r['until'] ) ) {
			$u = self::parse_ts( $r['until'] );
			if ( $u ) { $out['until'] = gmdate( 'Y-m-d\TH:i:s\Z', $u ); }
		} elseif ( ! empty( $r['count'] ) ) {
			$out['count'] = max( 1, min( 1000, (int) $r['count'] ) );
		}
		return $out;
	}

	/**
	 * Occurrence start timestamps (UTC) of a series that fall inside [from, to) — plus those that merely overlap it.
	 * Wall-clock times follow the event's own timezone across DST.
	 *
	 * @return int[]
	 */
	public static function occurrences( array $ev, int $from, int $to ) : array {
		$start = self::ts( $ev['starts_utc'] );
		$end   = self::ts( $ev['ends_utc'] );
		$dur   = max( 0, $end - $start );
		$rule  = ! empty( $ev['rrule'] ) ? json_decode( (string) $ev['rrule'], true ) : null;
		if ( ! is_array( $rule ) ) {
			return ( $start < $to && max( $end, $start + 1 ) > $from ) ? array( $start ) : array();
		}
		$ex = array();
		foreach ( (array) json_decode( (string) ( $ev['exdates_json'] ?? '[]' ), true ) as $x ) { $ex[ self::ts( (string) $x ) ] = true; }

		$tz   = new DateTimeZone( ! empty( $ev['all_day'] ) ? 'UTC' : self::valid_tz( (string) $ev['tz'] ) );
		$base = ( new DateTimeImmutable( '@' . $start ) )->setTimezone( $tz );
		$until = ! empty( $rule['until'] ) ? self::parse_ts( $rule['until'] ) : PHP_INT_MAX;
		$max   = ! empty( $rule['count'] ) ? (int) $rule['count'] : PHP_INT_MAX;
		$step  = max( 1, (int) ( $rule['interval'] ?? 1 ) );
		$freq  = $rule['freq'];

		$out = array(); $n = 0; $iter = 0;
		$emit = function ( DateTimeImmutable $d ) use ( &$out, &$n, $from, $to, $dur, $ex, $until, $max, $start ) {
			$t = $d->getTimestamp();
			if ( $t < $start || $t > $until || $n >= $max ) { return false; }
			$n++;
			if ( $t < $to && $t + max( $dur, 1 ) > $from && ! isset( $ex[ $t ] ) ) { $out[] = $t; }
			return true;
		};

		if ( $freq === 'daily' ) {
			for ( $i = 0; $iter++ < self::MAX_ITER; $i++ ) {
				$d = $base->modify( '+' . ( $i * $step ) . ' days' );
				if ( $d->getTimestamp() >= $to && $d->getTimestamp() > $until ) { break; }
				if ( $d->getTimestamp() >= $to ) { break; }
				if ( ! $emit( $d ) ) { break; }
			}
		} elseif ( $freq === 'weekly' ) {
			$map  = array( 'SU' => 0, 'MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6 );
			$days = ! empty( $rule['byday'] ) ? array_map( function ( $c ) use ( $map ) { return $map[ $c ]; }, $rule['byday'] ) : array( (int) $base->format( 'w' ) );
			sort( $days );
			$week0 = $base->modify( '-' . (int) $base->format( 'w' ) . ' days' ); // Sunday of the first week
			for ( $w = 0; $iter++ < self::MAX_ITER; $w++ ) {
				$sun = $week0->modify( '+' . ( $w * $step ) . ' weeks' );
				if ( $sun->getTimestamp() >= $to + 7 * 86400 ) { break; }
				$stop = false;
				foreach ( $days as $dow ) {
					$d = $sun->modify( '+' . $dow . ' days' )->setTime( (int) $base->format( 'G' ), (int) $base->format( 'i' ), (int) $base->format( 's' ) );
					if ( $d->getTimestamp() < $start ) { continue; }
					if ( $d->getTimestamp() >= $to ) { $stop = true; break; }
					if ( ! $emit( $d ) ) { $stop = true; break; }
				}
				if ( $stop ) { break; }
			}
		} elseif ( $freq === 'monthly' ) {
			$mode = $rule['mode'] ?? 'date';
			$dom  = (int) $base->format( 'j' );
			$dow  = (int) $base->format( 'w' );
			$nth  = (int) ceil( $dom / 7 );
			for ( $m = 0; $iter++ < self::MAX_ITER; $m++ ) {
				$first = $base->modify( 'first day of this month' )->modify( '+' . ( $m * $step ) . ' months' );
				if ( $first->getTimestamp() >= $to + 32 * 86400 ) { break; }
				$h = (int) $base->format( 'G' ); $i = (int) $base->format( 'i' ); $s = (int) $base->format( 's' );
				if ( $mode === 'nth_weekday' ) {
					$lead = ( $dow - (int) $first->format( 'w' ) + 7 ) % 7;
					$day  = 1 + $lead + ( $nth - 1 ) * 7;
					if ( $day > (int) $first->format( 't' ) ) { continue; }
				} else {
					$day = $dom;
					if ( $day > (int) $first->format( 't' ) ) { continue; } // e.g. the 31st skips short months
				}
				$d = $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), $day )->setTime( $h, $i, $s );
				if ( $d->getTimestamp() >= $to ) { break; }
				if ( ! $emit( $d ) ) { break; }
			}
		} else { // yearly
			for ( $y = 0; $iter++ < self::MAX_ITER; $y++ ) {
				$d = $base->modify( '+' . ( $y * $step ) . ' years' );
				if ( $d->getTimestamp() >= $to ) { break; }
				if ( ! $emit( $d ) ) { break; }
			}
		}
		return $out;
	}

	/* --------------------------------------------------- payload → columns */

	/**
	 * Validate an incoming event payload. $base is the existing row for updates (missing keys keep their value).
	 *
	 * @return array|WP_Error  columns for the events table + 'attendees' (array|null) + 'rrule_set' (bool)
	 */
	private static function sanitize( array $p, int $uid, ?array $base = null ) {
		$o = array();
		$tz = array_key_exists( 'tz', $p ) ? self::valid_tz( (string) $p['tz'] ) : ( $base['tz'] ?? self::member_tz( $uid ) );
		$o['tz'] = $tz;

		$title = array_key_exists( 'title', $p ) ? trim( sanitize_text_field( (string) $p['title'] ) ) : ( $base['title'] ?? '' );
		if ( $title === '' ) { return self::err( 'title', 'A title is required.' ); }
		$o['title'] = mb_substr( $title, 0, 190 );

		$all_day = array_key_exists( 'all_day', $p ) ? ( ! empty( $p['all_day'] ) ? 1 : 0 ) : (int) ( $base['all_day'] ?? 0 );
		$o['all_day'] = $all_day;

		$s = array_key_exists( 'start', $p ) ? self::parse_ts( $p['start'] ) : ( $base ? self::ts( $base['starts_utc'] ) : 0 );
		$e = array_key_exists( 'end', $p ) ? self::parse_ts( $p['end'] ) : ( $base ? self::ts( $base['ends_utc'] ) : 0 );
		if ( $s <= 0 ) { return self::err( 'start', 'A start time is required.' ); }
		if ( $all_day ) {
			// all-day: whole UTC days, inclusive end
			$s = (int) ( floor( $s / 86400 ) * 86400 );
			if ( $e <= 0 || $e < $s ) { $e = $s; }
			$e = (int) ( floor( $e / 86400 ) * 86400 ) + 86399;
		} else {
			if ( $e <= $s ) { $e = $s + 3600; }
		}
		if ( $e - $s > 366 * 86400 ) { return self::err( 'range', 'An event cannot be longer than a year.' ); }
		$o['starts_utc'] = self::mysql( $s );
		$o['ends_utc']   = self::mysql( $e );

		$o['location']    = array_key_exists( 'location', $p ) ? mb_substr( sanitize_text_field( (string) $p['location'] ), 0, 255 ) : ( $base['location'] ?? '' );
		$o['description'] = array_key_exists( 'description', $p ) ? mb_substr( sanitize_textarea_field( (string) $p['description'] ), 0, 5000 ) : ( $base['description'] ?? '' );
		if ( array_key_exists( 'video_url', $p ) ) {
			$u = trim( (string) $p['video_url'] );
			$o['video_url'] = ( $u !== '' && preg_match( '#^https://#i', $u ) ) ? esc_url_raw( $u ) : '';
		} else { $o['video_url'] = $base['video_url'] ?? ''; }
		$color = array_key_exists( 'color', $p ) ? (string) $p['color'] : ( $base['color'] ?? '' );
		$o['color'] = preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ? strtolower( $color ) : '';
		$vis = array_key_exists( 'visibility', $p ) ? (string) $p['visibility'] : ( $base['visibility'] ?? 'default' );
		$o['visibility'] = $vis === 'private' ? 'private' : 'default';

		if ( array_key_exists( 'rrule', $p ) ) {
			$r = self::normalize_rrule( $p['rrule'] );
			$o['rrule'] = $r ? wp_json_encode( $r ) : null;
			$o['rrule_set'] = true;
		} else { $o['rrule'] = $base['rrule'] ?? null; $o['rrule_set'] = false; }

		if ( array_key_exists( 'reminders', $p ) ) {
			$rem = array();
			foreach ( (array) $p['reminders'] as $m ) { $m = (int) $m; if ( $m >= 0 && $m <= 40320 ) { $rem[ $m ] = $m; } }
			rsort( $rem );
			$o['reminders_json'] = wp_json_encode( array_values( array_slice( $rem, 0, 5 ) ) );
		} else { $o['reminders_json'] = $base['reminders_json'] ?? wp_json_encode( array( 10 ) ); }

		$o['attendees'] = null;
		if ( array_key_exists( 'attendees', $p ) ) {
			$seen = array(); $list = array();
			foreach ( (array) $p['attendees'] as $a ) {
				if ( ! is_array( $a ) ) { continue; }
				$au = (int) ( $a['user_id'] ?? 0 );
				$email = '';
				$name = sanitize_text_field( (string) ( $a['name'] ?? '' ) );
				if ( $au > 0 ) {
					$u = get_userdata( $au );
					if ( ! $u ) { continue; }
					$email = strtolower( $u->user_email ); if ( $name === '' ) { $name = $u->display_name; }
				} else {
					$email = strtolower( sanitize_email( (string) ( $a['email'] ?? '' ) ) );
					if ( ! is_email( $email ) ) { continue; }
					$known = get_user_by( 'email', $email );
					if ( $known ) { $au = (int) $known->ID; if ( $name === '' ) { $name = $known->display_name; } }
				}
				if ( $au === $uid || isset( $seen[ $email ] ) ) { continue; }
				$seen[ $email ] = true;
				$list[] = array( 'user_id' => $au, 'email' => $email, 'name' => mb_substr( $name, 0, 140 ) );
				if ( count( $list ) >= 50 ) { break; }
			}
			$o['attendees'] = $list;
		}
		return $o;
	}

	private static function cols( array $o ) : array {
		unset( $o['attendees'], $o['rrule_set'] );
		return $o;
	}

	/* ------------------------------------------------------------- creation */

	public static function route_create( WP_REST_Request $req ) {
		global $wpdb;
		$uid = get_current_user_id();
		$p = (array) $req->get_json_params();
		$o = self::sanitize( $p, $uid, null );
		if ( is_wp_error( $o ) ) { return $o; }
		$row = self::cols( $o );
		$row['owner_id'] = $uid; $row['created_ts'] = self::now(); $row['updated_ts'] = self::now(); $row['status'] = 'confirmed';
		if ( $wpdb->insert( self::t_events(), $row ) === false ) { return self::err( 'db', 'Could not save the event.', 500 ); }
		$id = (int) $wpdb->insert_id;
		if ( ! empty( $o['attendees'] ) ) { self::set_attendees( $id, $o['attendees'], $uid, 'invite' ); }
		return rest_ensure_response( self::detail( $id, $uid ) );
	}

	/** Replace an event's attendee list; new people get an invitation e-mail. */
	private static function set_attendees( int $event_id, array $list, int $owner, string $mail_kind ) : void {
		global $wpdb;
		$existing = array();
		foreach ( self::attendees_of( $event_id ) as $a ) { $existing[ $a['email'] ] = $a; }
		$keep = array(); $new = array();
		foreach ( $list as $a ) {
			$keep[ $a['email'] ] = true;
			if ( isset( $existing[ $a['email'] ] ) ) {
				$wpdb->update( self::t_attendees(), array( 'name' => $a['name'], 'user_id' => (int) $a['user_id'] ), array( 'id' => (int) $existing[ $a['email'] ]['id'] ) );
				continue;
			}
			$row = array( 'event_id' => $event_id, 'user_id' => (int) $a['user_id'], 'email' => $a['email'], 'name' => $a['name'],
				'status' => 'needs_action', 'token' => wp_generate_password( 32, false, false ), 'invited_ts' => self::now() );
			$row['token'] = strtolower( preg_replace( '/[^a-f0-9]/i', '', bin2hex( random_bytes( 16 ) ) ) );
			$wpdb->insert( self::t_attendees(), $row );
			$new[] = $row;
		}
		foreach ( $existing as $email => $a ) {
			if ( ! isset( $keep[ $email ] ) ) {
				$wpdb->delete( self::t_attendees(), array( 'id' => (int) $a['id'] ) );
				self::mail_attendee( $a, self::row( $event_id ), 'cancel' );
			}
		}
		$ev = self::row( $event_id );
		foreach ( $new as $a ) { self::mail_attendee( $a, $ev, $mail_kind ); }
	}

	/* ---------------------------------------------------------------- detail */

	private static function detail( int $id, int $uid, ?int $occ_ts = null ) : array {
		$ev = self::row( $id );
		if ( ! $ev ) { return array(); }
		$att = self::attendees_of( $id );
		$is_owner = (int) $ev['owner_id'] === $uid;
		$mine = null;
		foreach ( $att as $a ) { if ( (int) $a['user_id'] === $uid ) { $mine = $a; } }
		$base_start = self::ts( $ev['starts_utc'] ); $base_end = self::ts( $ev['ends_utc'] );
		$s = $occ_ts ?: $base_start;
		return array(
			'event_id' => (int) $ev['id'], 'parent_id' => (int) $ev['parent_id'],
			'title' => $ev['title'], 'description' => (string) $ev['description'], 'location' => $ev['location'], 'video_url' => $ev['video_url'],
			'start' => self::iso( $s ), 'end' => self::iso( $s + max( 0, $base_end - $base_start ) ),
			'all_day' => (bool) $ev['all_day'], 'tz' => $ev['tz'], 'color' => $ev['color'], 'visibility' => $ev['visibility'],
			'rrule' => $ev['rrule'] ? json_decode( $ev['rrule'], true ) : null,
			'reminders' => array_map( 'intval', (array) json_decode( (string) $ev['reminders_json'], true ) ),
			'is_owner' => $is_owner, 'my_status' => $mine ? $mine['status'] : ( $is_owner ? 'accepted' : '' ),
			'attendees' => ( $is_owner || $mine ) ? array_map( function ( $a ) {
				return array( 'user_id' => (int) $a['user_id'], 'email' => $a['email'], 'name' => $a['name'], 'status' => $a['status'] );
			}, $att ) : array(),
		);
	}

	public static function route_get( WP_REST_Request $req ) {
		$uid = get_current_user_id(); $id = (int) $req['id'];
		$ev = self::row( $id );
		if ( ! $ev || ! self::can_view( $ev, $uid ) ) { return self::err( 'nf', 'Event not found.', 404 ); }
		return rest_ensure_response( self::detail( $id, $uid, self::parse_ts( $req->get_param( 'occurrence' ) ) ?: null ) );
	}

	private static function can_view( array $ev, int $uid ) : bool {
		if ( (int) $ev['owner_id'] === $uid ) { return true; }
		global $wpdb;
		$root = (int) $ev['parent_id'] ?: (int) $ev['id'];
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t_attendees() . ' WHERE event_id IN (%d,%d) AND user_id = %d', $ev['id'], $root, $uid ) );
	}

	/* ---------------------------------------------------------------- update */

	/**
	 * scope: this | following | all   (only meaningful for recurring events; `occurrence` = the occurrence start the user touched)
	 */
	public static function route_update( WP_REST_Request $req ) {
		global $wpdb;
		$uid = get_current_user_id(); $id = (int) $req['id'];
		$ev = self::row( $id );
		if ( ! $ev || (int) $ev['owner_id'] !== $uid ) { return self::err( 'nf', 'Event not found.', 404 ); }
		$p = (array) $req->get_json_params();
		$scope = in_array( $p['scope'] ?? 'all', array( 'this', 'following', 'all' ), true ) ? ( $p['scope'] ?? 'all' ) : 'all';
		$occ = self::parse_ts( $p['occurrence'] ?? '' );
		$recurring = ! empty( $ev['rrule'] ) || (int) $ev['parent_id'] > 0;
		$out_id = $id;

		if ( ! $recurring || $scope === 'all' && (int) $ev['parent_id'] === 0 ) {
			// single event, or the whole series: shift the series by the delta the user applied to the occurrence they edited
			if ( $recurring && $occ && isset( $p['start'] ) ) {
				$delta = self::parse_ts( $p['start'] ) - $occ;
				$p['start'] = self::iso( self::ts( $ev['starts_utc'] ) + $delta );
				if ( isset( $p['end'] ) ) { $p['end'] = self::iso( self::ts( $ev['ends_utc'] ) + $delta ); }
			}
			$o = self::sanitize( $p, $uid, $ev );
			if ( is_wp_error( $o ) ) { return $o; }
			$row = self::cols( $o ); $row['updated_ts'] = self::now();
			$wpdb->update( self::t_events(), $row, array( 'id' => $id ) );
			if ( $o['attendees'] !== null ) { self::set_attendees( $id, $o['attendees'], $uid, 'invite' ); }
			self::notify_update( $id, $uid );
		} elseif ( $scope === 'this' ) {
			if ( ! $occ ) { return self::err( 'occ', 'occurrence is required for a single-occurrence edit.' ); }
			$master_id = (int) $ev['parent_id'] ?: $id;
			$master = self::row( $master_id );
			$over = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_events() . ' WHERE parent_id = %d AND orig_start_utc = %s', $master_id, self::mysql( $occ ) ), ARRAY_A );
			$basis = $over ?: $master;
			$dur = self::ts( $master['ends_utc'] ) - self::ts( $master['starts_utc'] );
			if ( ! $over ) { $basis['starts_utc'] = self::mysql( $occ ); $basis['ends_utc'] = self::mysql( $occ + $dur ); }
			unset( $p['rrule'] ); // an occurrence cannot recur
			$o = self::sanitize( $p, $uid, $basis );
			if ( is_wp_error( $o ) ) { return $o; }
			$row = self::cols( $o ); $row['rrule'] = null; $row['updated_ts'] = self::now();
			if ( $over ) { $wpdb->update( self::t_events(), $row, array( 'id' => (int) $over['id'] ) ); $out_id = (int) $over['id']; }
			else {
				$row += array( 'owner_id' => $uid, 'parent_id' => $master_id, 'orig_start_utc' => self::mysql( $occ ), 'created_ts' => self::now(), 'status' => 'confirmed' );
				$wpdb->insert( self::t_events(), $row ); $out_id = (int) $wpdb->insert_id;
			}
		} else { // following
			if ( ! $occ ) { return self::err( 'occ', 'occurrence is required.' ); }
			$master_id = (int) $ev['parent_id'] ?: $id;
			$master = self::row( $master_id );
			if ( $occ <= self::ts( $master['starts_utc'] ) ) { // "following" from the first occurrence == the whole series
				$req2 = new WP_REST_Request( 'POST' ); $req2->set_url_params( array( 'id' => $master_id ) );
				$p['scope'] = 'all'; $req2->set_body( wp_json_encode( $p ) ); $req2->set_header( 'content-type', 'application/json' );
				return self::route_update( $req2 );
			}
			$rule = $master['rrule'] ? json_decode( $master['rrule'], true ) : array();
			$rule['until'] = self::iso( $occ - 1 ); unset( $rule['count'] );
			$wpdb->update( self::t_events(), array( 'rrule' => wp_json_encode( $rule ), 'updated_ts' => self::now() ), array( 'id' => $master_id ) );
			$dur = self::ts( $master['ends_utc'] ) - self::ts( $master['starts_utc'] );
			$basis = $master; $basis['starts_utc'] = self::mysql( $occ ); $basis['ends_utc'] = self::mysql( $occ + $dur );
			$basis['rrule'] = $master['rrule'] ? wp_json_encode( array_diff_key( json_decode( $master['rrule'], true ), array( 'until' => 1 ) ) ) : null;
			$o = self::sanitize( $p, $uid, $basis );
			if ( is_wp_error( $o ) ) { return $o; }
			$row = self::cols( $o ); $row['owner_id'] = $uid; $row['created_ts'] = self::now(); $row['updated_ts'] = self::now(); $row['status'] = 'confirmed';
			$wpdb->insert( self::t_events(), $row ); $out_id = (int) $wpdb->insert_id;
			// carry the attendees over to the new series
			$att = array();
			foreach ( self::attendees_of( $master_id ) as $a ) { $att[] = array( 'user_id' => (int) $a['user_id'], 'email' => $a['email'], 'name' => $a['name'] ); }
			if ( $o['attendees'] !== null ) { $att = $o['attendees']; }
			if ( $att ) { self::set_attendees( $out_id, $att, $uid, 'invite' ); }
		}
		return rest_ensure_response( self::detail( $out_id, $uid ) );
	}

	/** Drag / resize: a light update of start & end only. */
	public static function route_move( WP_REST_Request $req ) {
		$p = (array) $req->get_json_params();
		$keep = array_intersect_key( $p, array_flip( array( 'start', 'end', 'occurrence', 'scope', 'all_day' ) ) );
		if ( empty( $keep['scope'] ) ) { $keep['scope'] = 'this'; }
		$r = new WP_REST_Request( 'POST' );
		$r->set_url_params( array( 'id' => (int) $req['id'] ) );
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $keep ) );
		return self::route_update( $r );
	}

	/* ---------------------------------------------------------------- delete */

	public static function route_delete( WP_REST_Request $req ) {
		global $wpdb;
		$uid = get_current_user_id(); $id = (int) $req['id'];
		$ev = self::row( $id );
		if ( ! $ev || (int) $ev['owner_id'] !== $uid ) { return self::err( 'nf', 'Event not found.', 404 ); }
		$scope = in_array( $req->get_param( 'scope' ), array( 'this', 'following', 'all' ), true ) ? $req->get_param( 'scope' ) : 'all';
		$occ = self::parse_ts( $req->get_param( 'occurrence' ) );
		$master_id = (int) $ev['parent_id'] ?: $id;
		$recurring = ! empty( $ev['rrule'] ) || (int) $ev['parent_id'] > 0;

		if ( ! $recurring || $scope === 'all' ) {
			self::mail_all_attendees( $master_id, 'cancel' );
			$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::t_events() . ' WHERE id = %d OR parent_id = %d', $master_id, $master_id ) ) );
			foreach ( $ids as $i ) { $wpdb->delete( self::t_attendees(), array( 'event_id' => $i ) ); $wpdb->delete( self::t_events(), array( 'id' => $i ) ); }
		} elseif ( $scope === 'this' ) {
			if ( ! $occ ) { return self::err( 'occ', 'occurrence is required.' ); }
			$master = self::row( $master_id );
			$ex = (array) json_decode( (string) $master['exdates_json'], true );
			$ex[] = self::mysql( $occ );
			$wpdb->update( self::t_events(), array( 'exdates_json' => wp_json_encode( array_values( array_unique( $ex ) ) ), 'updated_ts' => self::now() ), array( 'id' => $master_id ) );
			$wpdb->delete( self::t_events(), array( 'parent_id' => $master_id, 'orig_start_utc' => self::mysql( $occ ) ) );
		} else { // following
			if ( ! $occ ) { return self::err( 'occ', 'occurrence is required.' ); }
			$master = self::row( $master_id );
			if ( $occ <= self::ts( $master['starts_utc'] ) ) { return self::route_delete_all( $master_id ); }
			$rule = json_decode( (string) $master['rrule'], true ) ?: array();
			$rule['until'] = self::iso( $occ - 1 ); unset( $rule['count'] );
			$wpdb->update( self::t_events(), array( 'rrule' => wp_json_encode( $rule ), 'updated_ts' => self::now() ), array( 'id' => $master_id ) );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t_events() . ' WHERE parent_id = %d AND orig_start_utc >= %s', $master_id, self::mysql( $occ ) ) );
		}
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	private static function route_delete_all( int $master_id ) {
		global $wpdb;
		self::mail_all_attendees( $master_id, 'cancel' );
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::t_events() . ' WHERE id = %d OR parent_id = %d', $master_id, $master_id ) ) as $i ) {
			$wpdb->delete( self::t_attendees(), array( 'event_id' => (int) $i ) ); $wpdb->delete( self::t_events(), array( 'id' => (int) $i ) );
		}
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/* ------------------------------------------------------------------ RSVP */

	public static function route_rsvp( WP_REST_Request $req ) {
		global $wpdb;
		$uid = get_current_user_id(); $id = (int) $req['id'];
		$ev = self::row( $id );
		if ( ! $ev ) { return self::err( 'nf', 'Event not found.', 404 ); }
		$root = (int) $ev['parent_id'] ?: $id;
		$status = (string) ( $req->get_json_params()['status'] ?? '' );
		if ( ! in_array( $status, array( 'accepted', 'declined', 'tentative' ), true ) ) { return self::err( 'status', 'Invalid response.' ); }
		$a = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_attendees() . ' WHERE event_id = %d AND user_id = %d', $root, $uid ), ARRAY_A );
		if ( ! $a ) { return self::err( 'nf', 'You are not invited to this event.', 403 ); }
		$wpdb->update( self::t_attendees(), array( 'status' => $status, 'responded_ts' => self::now() ), array( 'id' => (int) $a['id'] ) );
		self::notify_rsvp( self::row( $root ), $a, $status );
		return rest_ensure_response( self::detail( $id, $uid ) );
	}

	public static function route_rsvp_link( WP_REST_Request $req ) {
		global $wpdb;
		if ( self::rate_limited( 'rsvp:' . self::client_ip(), 20 ) ) { status_header( 429 ); self::page( 'Too many requests', 'Please wait a minute and try again.' ); return; }
		$a = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t_attendees() . ' WHERE token = %s', (string) $req['token'] ), ARRAY_A );
		$resp = (string) $req['resp'];
		$ev = $a ? self::row( (int) $a['event_id'] ) : null;
		if ( ! $a || ! $ev ) { self::page( 'Link not valid', 'This invitation link is no longer valid.' ); return; }
		if ( ! $req->get_param( 'c' ) ) {
			// First visit (often an e-mail scanner / preview bot): show the details and ask for a click — record nothing.
			$ask = array( 'accepted' => 'Yes, I will attend', 'declined' => 'No, I cannot attend', 'tentative' => 'Maybe' );
			$confirm = add_query_arg( 'c', '1', rest_url( self::NS . '/calendar/rsvp/' . $a['token'] . '/' . $resp ) );
			self::page( esc_html( $ev['title'] ), esc_html( self::human( self::ts( $ev['starts_utc'] ), $ev['tz'], (bool) $ev['all_day'] ) ) . '<br><br>'
				. '<a href="' . esc_url( $confirm ) . '" style="display:inline-block;padding:12px 22px;border-radius:999px;background:linear-gradient(135deg,#b608c9,#6ec1e4);color:#fff;font-weight:700;text-decoration:none">' . esc_html( $ask[ $resp ] ) . '</a>' );
			return;
		}
		$wpdb->update( self::t_attendees(), array( 'status' => $resp, 'responded_ts' => self::now() ), array( 'id' => (int) $a['id'] ) );
		self::notify_rsvp( $ev, $a, $resp );
		$word = array( 'accepted' => 'accepted', 'declined' => 'declined', 'tentative' => 'marked as maybe' );
		self::page( 'Thanks — your response is saved', 'You ' . $word[ $resp ] . ' “' . esc_html( $ev['title'] ) . '” on ' . esc_html( self::human( self::ts( $ev['starts_utc'] ), $ev['tz'], (bool) $ev['all_day'] ) ) . '.' );
	}

	private static function page( string $title, string $body ) : void {
		if ( http_response_code() !== 429 ) { status_header( 200 ); }
		nocache_headers(); header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $title ) . '</title></head>'
			. '<body style="margin:0;background:#0d1020;color:#e8edf5;font-family:Inter,Segoe UI,system-ui,sans-serif;display:grid;place-items:center;min-height:100vh">'
			. '<div style="max-width:440px;margin:24px;padding:32px;border-radius:24px;background:linear-gradient(160deg,rgba(255,255,255,.1),rgba(255,255,255,.03));border:1px solid rgba(255,255,255,.16);text-align:center">'
			. '<div style="font-size:42px">📅</div><h1 style="font-size:20px;margin:12px 0 8px">' . esc_html( $title ) . '</h1><p style="color:#b6c2d6;line-height:1.5;margin:0">' . $body . '</p>'
			. '<p style="margin:22px 0 0"><a href="' . esc_url( home_url( '/' ) ) . '" style="color:#6ec1e4">Back to ' . esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</a></p></div></body></html>';
		if ( ! defined( 'GS_CAL_TESTING' ) ) { exit; }
	}

	/* ------------------------------------------------------------ e-mailing */

	private static function human( int $ts, string $tz, bool $all_day = false ) : string {
		$d = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( new DateTimeZone( $all_day ? 'UTC' : self::valid_tz( $tz ) ) );
		return $all_day ? $d->format( 'l, F j, Y' ) . ' (all day)' : $d->format( 'l, F j, Y \a\t g:i A T' );
	}

	private static function rrule_text( ?array $r ) : string {
		if ( ! $r ) { return ''; }
		$n = (int) ( $r['interval'] ?? 1 );
		$u = array( 'daily' => 'day', 'weekly' => 'week', 'monthly' => 'month', 'yearly' => 'year' )[ $r['freq'] ] ?? '';
		$t = $n > 1 ? "Every $n {$u}s" : 'Every ' . $u;
		if ( ! empty( $r['byday'] ) ) { $t .= ' on ' . implode( ', ', $r['byday'] ); }
		if ( ! empty( $r['until'] ) ) { $t .= ' until ' . gmdate( 'M j, Y', self::parse_ts( $r['until'] ) ); }
		if ( ! empty( $r['count'] ) ) { $t .= ', ' . (int) $r['count'] . ' times'; }
		return $t;
	}

	private static function mail_attendee( array $a, ?array $ev, string $kind ) : void {
		if ( ! $ev || empty( $a['email'] ) ) { return; }
		$owner = get_userdata( (int) $ev['owner_id'] );
		$oname = $owner ? $owner->display_name : 'A member';
		$when  = self::human( self::ts( $ev['starts_utc'] ), $ev['tz'], (bool) $ev['all_day'] );
		$rule  = self::rrule_text( $ev['rrule'] ? json_decode( $ev['rrule'], true ) : null );
		$verbs = array( 'invite' => 'invited you to', 'update' => 'updated', 'cancel' => 'cancelled' );
		$subject = ( $kind === 'cancel' ? 'Cancelled: ' : ( $kind === 'update' ? 'Updated: ' : 'Invitation: ' ) ) . $ev['title'] . ' — ' . $when;
		$btn = function ( $label, $resp, $bg ) use ( $a ) {
			$url = rest_url( self::NS . '/calendar/rsvp/' . $a['token'] . '/' . $resp );
			return '<a href="' . esc_url( $url ) . '" style="display:inline-block;margin:0 6px 6px 0;padding:11px 20px;border-radius:999px;background:' . $bg . ';color:#fff;font-weight:700;text-decoration:none">' . $label . '</a>';
		};
		$html = '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:0 auto;padding:24px;color:#1f2937">'
			. '<p style="margin:0 0 6px;color:#6b7280">' . esc_html( $oname ) . ' ' . $verbs[ $kind ] . '</p>'
			. '<h2 style="margin:0 0 14px;font-size:22px">' . esc_html( $ev['title'] ) . '</h2>'
			. '<p style="margin:0 0 4px"><strong>When:</strong> ' . esc_html( $when ) . '</p>'
			. ( $rule ? '<p style="margin:0 0 4px"><strong>Repeats:</strong> ' . esc_html( $rule ) . '</p>' : '' )
			. ( $ev['location'] ? '<p style="margin:0 0 4px"><strong>Where:</strong> ' . esc_html( $ev['location'] ) . '</p>' : '' )
			. ( $ev['video_url'] ? '<p style="margin:0 0 4px"><strong>Video:</strong> <a href="' . esc_url( $ev['video_url'] ) . '">' . esc_html( $ev['video_url'] ) . '</a></p>' : '' )
			. ( $ev['description'] ? '<p style="margin:12px 0 0;white-space:pre-wrap">' . esc_html( $ev['description'] ) . '</p>' : '' )
			. ( $kind !== 'cancel' ? '<p style="margin:22px 0 4px"><strong>Will you attend?</strong></p><p style="margin:0">' . $btn( 'Yes', 'accepted', '#16a34a' ) . $btn( 'Maybe', 'tentative', '#d97706' ) . $btn( 'No', 'declined', '#dc2626' ) . '</p>' : '' )
			. '</div>';
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $owner ) { $headers[] = 'Reply-To: ' . $owner->display_name . ' <' . $owner->user_email . '>'; }
		$tmp = null;
		$ics = self::ics_document( array( $ev ), $kind === 'cancel' ? 'CANCEL' : 'REQUEST', $a['email'] );
		$path = wp_tempnam( 'gs-invite.ics' );
		if ( $path && file_put_contents( $path, $ics ) !== false ) { $tmp = $path; }
		wp_mail( $a['email'], $subject, $html, $headers, $tmp ? array( $tmp ) : array() );
		if ( $tmp ) { @unlink( $tmp ); }
	}

	private static function mail_all_attendees( int $event_id, string $kind ) : void {
		$ev = self::row( $event_id );
		foreach ( self::attendees_of( $event_id ) as $a ) { self::mail_attendee( $a, $ev, $kind ); }
	}

	private static function notify_update( int $id, int $uid ) : void {
		$ev = self::row( $id );
		foreach ( self::attendees_of( $id ) as $a ) {
			if ( (int) $a['invited_ts'] >= self::now() - 2 ) { continue; } // just invited — already mailed
			self::mail_attendee( $a, $ev, 'update' );
		}
	}

	private static function notify_rsvp( ?array $ev, array $a, string $status ) : void {
		if ( ! $ev ) { return; }
		$owner = get_userdata( (int) $ev['owner_id'] );
		if ( ! $owner ) { return; }
		$who = $a['name'] ?: $a['email'];
		$w = array( 'accepted' => 'accepted', 'declined' => 'declined', 'tentative' => 'might attend' );
		wp_mail( $owner->user_email, $who . ' ' . $w[ $status ] . ': ' . $ev['title'],
			'<p><strong>' . esc_html( $who ) . '</strong> ' . esc_html( $w[ $status ] ) . ' “' . esc_html( $ev['title'] ) . '” (' . esc_html( self::human( self::ts( $ev['starts_utc'] ), $ev['tz'], (bool) $ev['all_day'] ) ) . ').</p>',
			array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/* ------------------------------------------------------------ reminders */

	public static function send_due_reminders() : void {
		global $wpdb;
		if ( ! self::is_installed() || get_transient( 'gs_cal_rem_lock' ) ) { return; }
		set_transient( 'gs_cal_rem_lock', 1, 120 );
		$now = self::now();
		$horizon = $now + 2 * 86400; // longest offset we honour is 14 days, but those are re-checked as the day approaches
		$t = self::t_events();
		// masters + singles whose series could produce an occurrence in the next window (recurring: any series not ended)
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM $t WHERE parent_id = 0 AND status = 'confirmed' AND ( rrule IS NOT NULL OR ( starts_utc <= %s AND ends_utc >= %s ) OR starts_utc BETWEEN %s AND %s ) LIMIT 2000",
			self::mysql( $now + 14 * 86400 ), self::mysql( $now ), self::mysql( $now ), self::mysql( $now + 14 * 86400 )
		), ARRAY_A );
		foreach ( (array) $rows as $ev ) {
			$mins = array_map( 'intval', (array) json_decode( (string) $ev['reminders_json'], true ) );
			if ( ! $mins ) { continue; }
			$maxm = max( $mins );
			foreach ( self::series_occurrences( $ev, $now, $now + $maxm * 60 + 600 ) as $occ ) {
				foreach ( $mins as $m ) {
					$fire = $occ - $m * 60;
					if ( $fire > $now || $fire < $now - 900 ) { continue; } // due now (within the last 15 minutes)
					foreach ( self::recipients( $ev ) as $r ) {
						$ins = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . self::t_reminders() . ' (event_id, occ_utc, minutes, user_id, sent_ts) VALUES (%d,%s,%d,%d,%d)', $ev['id'], self::mysql( $occ ), $m, (int) $r['user_id'], $now ) );
						if ( $ins ) { self::mail_reminder( $r, $ev, $occ, $m ); }
					}
				}
			}
		}
		// keep the de-duplication log small
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t_reminders() . ' WHERE sent_ts < %d', $now - 30 * 86400 ) );
		delete_transient( 'gs_cal_rem_lock' );
	}

	/** Occurrences of a master incl. override replacements (start timestamps in window, original times for non-overridden). */
	private static function series_occurrences( array $master, int $from, int $to ) : array {
		global $wpdb;
		$list = self::occurrences( $master, $from, $to );
		if ( ! empty( $master['rrule'] ) ) {
			$over = $wpdb->get_results( $wpdb->prepare( 'SELECT orig_start_utc, starts_utc, status FROM ' . self::t_events() . ' WHERE parent_id = %d', $master['id'] ), ARRAY_A );
			$moved = array(); $extra = array();
			foreach ( (array) $over as $o ) { $moved[ self::ts( $o['orig_start_utc'] ) ] = true; if ( $o['status'] === 'confirmed' ) { $s = self::ts( $o['starts_utc'] ); if ( $s >= $from && $s < $to ) { $extra[] = $s; } } }
			$list = array_values( array_filter( $list, function ( $t ) use ( $moved ) { return ! isset( $moved[ $t ] ); } ) );
			$list = array_merge( $list, $extra );
		}
		return $list;
	}

	private static function recipients( array $ev ) : array {
		$out = array();
		$owner = get_userdata( (int) $ev['owner_id'] );
		if ( $owner ) { $out[] = array( 'user_id' => (int) $owner->ID, 'email' => $owner->user_email, 'name' => $owner->display_name ); }
		foreach ( self::attendees_of( (int) $ev['id'] ) as $a ) {
			if ( $a['status'] === 'declined' ) { continue; }
			$out[] = array( 'user_id' => (int) $a['user_id'] ?: 900000000 + (int) $a['id'], 'email' => $a['email'], 'name' => $a['name'] );
		}
		return $out;
	}

	private static function mail_reminder( array $r, array $ev, int $occ, int $minutes ) : void {
		$lead = $minutes >= 1440 ? round( $minutes / 1440 ) . ' day(s)' : ( $minutes >= 60 ? round( $minutes / 60 ) . ' hour(s)' : ( $minutes === 0 ? 'now' : $minutes . ' minutes' ) );
		$when = self::human( $occ, $ev['tz'], (bool) $ev['all_day'] );
		wp_mail( $r['email'], 'Reminder: ' . $ev['title'] . ( $minutes ? ' in ' . $lead : ' — starting now' ),
			'<div style="font-family:Segoe UI,Arial,sans-serif;max-width:520px"><h2 style="margin:0 0 8px">' . esc_html( $ev['title'] ) . '</h2><p style="margin:0 0 4px"><strong>' . esc_html( $when ) . '</strong></p>'
			. ( $ev['location'] ? '<p style="margin:0 0 4px">📍 ' . esc_html( $ev['location'] ) . '</p>' : '' )
			. ( $ev['video_url'] ? '<p style="margin:0">🎥 <a href="' . esc_url( $ev['video_url'] ) . '">Join the video call</a></p>' : '' ) . '</div>',
			array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/* --------------------------------------------------------------- search */

	public static function route_search( WP_REST_Request $req ) {
		global $wpdb;
		$uid = get_current_user_id();
		$q = trim( (string) $req->get_param( 'q' ) );
		if ( mb_strlen( $q ) < 2 ) { return rest_ensure_response( array( 'items' => array() ) ); }
		$like = '%' . $wpdb->esc_like( $q ) . '%';
		$items = array();
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT e.* FROM ' . self::t_events() . ' e WHERE e.parent_id = 0 AND e.status = %s AND ( e.owner_id = %d OR e.id IN ( SELECT event_id FROM ' . self::t_attendees() . ' WHERE user_id = %d ) )
			 AND ( e.title LIKE %s OR e.description LIKE %s OR e.location LIKE %s ) ORDER BY e.starts_utc DESC LIMIT 40',
			'confirmed', $uid, $uid, $like, $like, $like ), ARRAY_A );
		foreach ( (array) $rows as $e ) {
			$items[] = array( 'id' => 'ev-' . $e['id'], 'source' => 'ev', 'title' => $e['title'], 'start' => self::iso( self::ts( $e['starts_utc'] ) ), 'end' => self::iso( self::ts( $e['ends_utc'] ) ),
				'all_day' => (bool) $e['all_day'], 'location' => $e['location'], 'recurring' => ! empty( $e['rrule'] ) );
		}
		$mt = Gend_GS_Availability_Schema::table_meetings();
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $mt ) ) ) {
			$ms = $wpdb->get_results( $wpdb->prepare(
				"SELECT id, title, guest_name, guest_email, meeting_type, starts_at_utc, ends_at_utc FROM $mt WHERE status = 'booked' AND ( member_id = %d OR guest_user_id = %d )
				 AND ( title LIKE %s OR guest_name LIKE %s OR guest_email LIKE %s ) ORDER BY starts_at_utc DESC LIMIT 20", $uid, $uid, $like, $like, $like ), ARRAY_A );
			foreach ( (array) $ms as $m ) {
				$items[] = array( 'id' => 'mtg-' . $m['id'], 'source' => 'mtg', 'title' => ( $m['title'] ?: ucfirst( $m['meeting_type'] ) . ' meeting' ) . ( $m['guest_name'] ? ' · ' . $m['guest_name'] : '' ),
					'start' => str_replace( ' ', 'T', $m['starts_at_utc'] ) . 'Z', 'end' => str_replace( ' ', 'T', $m['ends_at_utc'] ) . 'Z', 'all_day' => false, 'location' => '', 'recurring' => false );
			}
		}
		usort( $items, function ( $a, $b ) { return strcmp( $b['start'], $a['start'] ); } );
		return rest_ensure_response( array( 'items' => array_slice( $items, 0, 50 ) ) );
	}

	/* ---------------------------------------------------------- ICS (feed) */

	private static function ics_escape( string $s ) : string {
		return str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), $s );
	}

	private static function ics_fold( string $line ) : string {
		$out = '';
		while ( strlen( $line ) > 73 ) { $out .= substr( $line, 0, 73 ) . "\r\n "; $line = substr( $line, 73 ); }
		return $out . $line;
	}

	/** One VEVENT per supplied (already single-occurrence) row. Rows: events-table shape. */
	private static function vevent( array $e, ?int $occ_start = null, string $uid_suffix = '' ) : array {
		$s = $occ_start ?: self::ts( $e['starts_utc'] );
		$dur = max( 0, self::ts( $e['ends_utc'] ) - self::ts( $e['starts_utc'] ) );
		$L = array( 'BEGIN:VEVENT', 'UID:gs-ev-' . $e['id'] . $uid_suffix . '@' . wp_parse_url( home_url(), PHP_URL_HOST ), 'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ) );
		if ( ! empty( $e['all_day'] ) ) {
			$L[] = 'DTSTART;VALUE=DATE:' . gmdate( 'Ymd', $s );
			$L[] = 'DTEND;VALUE=DATE:' . gmdate( 'Ymd', $s + $dur + 1 );
		} else {
			$L[] = 'DTSTART:' . gmdate( 'Ymd\THis\Z', $s );
			$L[] = 'DTEND:' . gmdate( 'Ymd\THis\Z', $s + max( $dur, 60 ) );
		}
		$L[] = 'SUMMARY:' . self::ics_escape( (string) $e['title'] );
		if ( ! empty( $e['description'] ) ) { $L[] = 'DESCRIPTION:' . self::ics_escape( (string) $e['description'] ); }
		if ( ! empty( $e['location'] ) ) { $L[] = 'LOCATION:' . self::ics_escape( (string) $e['location'] ); }
		if ( ! empty( $e['video_url'] ) ) { $L[] = 'URL:' . $e['video_url']; }
		$L[] = 'STATUS:CONFIRMED';
		$L[] = 'END:VEVENT';
		return $L;
	}

	private static function ics_document( array $events, string $method = 'PUBLISH', string $attendee_email = '' ) : string {
		$L = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//gend.me//Member Calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:' . $method, 'X-WR-CALNAME:gend.me' );
		foreach ( $events as $e ) {
			$v = self::vevent( $e );
			if ( $attendee_email ) {
				$org = get_userdata( (int) $e['owner_id'] );
				array_splice( $v, count( $v ) - 1, 0, array(
					'ORGANIZER;CN=' . self::ics_escape( $org ? $org->display_name : 'gend.me' ) . ':mailto:' . ( $org ? $org->user_email : 'no-reply@gend.me' ),
					'ATTENDEE;RSVP=TRUE:mailto:' . $attendee_email,
				) );
				if ( $method === 'CANCEL' ) { $v = array_map( function ( $l ) { return $l === 'STATUS:CONFIRMED' ? 'STATUS:CANCELLED' : $l; }, $v ); }
				if ( ! empty( $e['rrule'] ) ) {
					$r = json_decode( (string) $e['rrule'], true );
					$f = array( 'daily' => 'DAILY', 'weekly' => 'WEEKLY', 'monthly' => 'MONTHLY', 'yearly' => 'YEARLY' )[ $r['freq'] ] ?? '';
					if ( $f ) {
						$rr = 'RRULE:FREQ=' . $f . ';INTERVAL=' . (int) ( $r['interval'] ?? 1 );
						if ( ! empty( $r['byday'] ) ) { $rr .= ';BYDAY=' . implode( ',', $r['byday'] ); }
						if ( ! empty( $r['until'] ) ) { $rr .= ';UNTIL=' . gmdate( 'Ymd\THis\Z', self::parse_ts( $r['until'] ) ); }
						if ( ! empty( $r['count'] ) ) { $rr .= ';COUNT=' . (int) $r['count']; }
						array_splice( $v, count( $v ) - 1, 0, array( $rr ) );
					}
				}
			}
			$L = array_merge( $L, $v );
		}
		$L[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( __CLASS__, 'ics_fold' ), $L ) ) . "\r\n";
	}

	private static function feed_token( int $uid, bool $create = true ) : string {
		$t = (string) get_user_meta( $uid, 'gs_cal_feed_token', true );
		if ( $t === '' && $create ) { $t = bin2hex( random_bytes( 16 ) ); update_user_meta( $uid, 'gs_cal_feed_token', $t ); }
		return $t;
	}

	public static function route_feed_info( WP_REST_Request $req ) {
		$uid = get_current_user_id();
		$tok = self::feed_token( $uid );
		$url = rest_url( self::NS . '/calendar/feed/' . $tok . '.ics' );
		$booking = '';
		global $wpdb;
		$at = Gend_GS_Availability_Schema::table_availability();
		$st = (string) $wpdb->get_var( $wpdb->prepare( "SELECT share_token FROM $at WHERE user_id = %d", $uid ) );
		if ( $st !== '' ) { $booking = home_url( '/calendar-book/' . $st . '/' ); }
		return rest_ensure_response( array( 'feed_url' => $url, 'webcal_url' => preg_replace( '#^https?://#', 'webcal://', $url ), 'booking_url' => $booking ) );
	}

	public static function route_feed_rotate( WP_REST_Request $req ) {
		delete_user_meta( get_current_user_id(), 'gs_cal_feed_token' );
		return self::route_feed_info( $req );
	}

	public static function route_feed( WP_REST_Request $req ) {
		$tok = (string) $req['token'];
		if ( self::rate_limited( 'feed-ip:' . self::client_ip(), 30 ) || self::rate_limited( 'feed-tok:' . $tok, 30 ) ) {
			status_header( 429 ); header( 'Content-Type: text/plain' ); header( 'Retry-After: 60' ); echo 'Too many requests';
			if ( ! defined( 'GS_CAL_TESTING' ) ) { exit; }
			return;
		}
		$users = get_users( array( 'meta_key' => 'gs_cal_feed_token', 'meta_value' => $tok, 'number' => 1, 'fields' => 'ID' ) );
		if ( ! $users || strlen( $tok ) !== 32 ) { status_header( 404 ); header( 'Content-Type: text/plain' ); echo 'Not found'; exit; }
		$uid = (int) $users[0];
		$from = self::now() - 30 * 86400; $to = self::now() + 400 * 86400;
		$src = new Gend_GS_Calendar_Source_Native();
		// Private events go out as "Busy" with no details (as_viewer): the feed URL is a secret link that may leak.
		$events = $src->read_events( $uid, self::mysql( $from ), self::mysql( $to ), true );
		if ( class_exists( 'Gend_GS_Calendar_Source_Meetings' ) ) {
			$mt = new Gend_GS_Calendar_Source_Meetings();
			if ( $mt->is_available() ) { $events = array_merge( $events, $mt->read_events( $uid, self::mysql( $from ), self::mysql( $to ) ) ); }
		}
		$L = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//gend.me//Member Calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:gend.me calendar', 'REFRESH-INTERVAL;VALUE=DURATION:PT1H' );
		foreach ( $events as $e ) {
			$s = self::parse_ts( $e['start'] ); $en = self::parse_ts( $e['end'] ?: $e['start'] );
			$row = array( 'id' => preg_replace( '/[^A-Za-z0-9]/', '', (string) $e['id'] ), 'title' => $e['title'], 'description' => $e['description'] ?? '', 'location' => $e['location'] ?? '',
				'video_url' => '', /* video-call links are never put in the feed */ 'all_day' => ! empty( $e['all_day'] ) ? 1 : 0, 'starts_utc' => self::mysql( $s ), 'ends_utc' => self::mysql( max( $en, $s ) ) );
			$L = array_merge( $L, self::vevent( $row, $s ) );
		}
		$L[] = 'END:VCALENDAR';
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="gend-calendar.ics"' );
		echo implode( "\r\n", array_map( array( __CLASS__, 'ics_fold' ), $L ) ) . "\r\n";
		if ( ! defined( 'GS_CAL_TESTING' ) ) { exit; }
	}

	/* --------------------------------------------------------------- import */

	public static function route_import( WP_REST_Request $req ) {
		global $wpdb;
		$uid = get_current_user_id();
		$ics = (string) ( $req->get_json_params()['ics'] ?? '' );
		if ( strlen( $ics ) > 2000000 || stripos( $ics, 'BEGIN:VCALENDAR' ) === false ) { return self::err( 'ics', 'That does not look like an .ics calendar file.' ); }
		$ics = preg_replace( "/\r?\n[ \t]/", '', $ics ); // unfold
		$mtz = self::member_tz( $uid );
		$made = 0; $skipped = 0;
		preg_match_all( '/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $blocks );
		foreach ( array_slice( $blocks[1], 0, 500 ) as $b ) {
			$p = array();
			foreach ( preg_split( '/\r?\n/', trim( $b ) ) as $line ) {
				if ( ! preg_match( '/^([A-Z\-]+)((?:;[^:]*)?):(.*)$/', $line, $m ) ) { continue; }
				$p[ $m[1] ] = array( 'params' => $m[2], 'value' => $m[3] );
			}
			if ( empty( $p['DTSTART'] ) ) { $skipped++; continue; }
			$dt = function ( array $f ) use ( $mtz ) {
				$v = trim( $f['value'] );
				if ( preg_match( '/VALUE=DATE(?!-)/', $f['params'] ) || preg_match( '/^\d{8}$/', $v ) ) {
					$d = DateTimeImmutable::createFromFormat( 'Ymd', substr( $v, 0, 8 ), new DateTimeZone( 'UTC' ) );
					return array( $d ? $d->setTime( 0, 0 )->getTimestamp() : 0, true );
				}
				$tz = 'UTC';
				if ( preg_match( '/TZID=([^;:]+)/', $f['params'], $tm ) ) { $tz = $tm[1]; } elseif ( substr( $v, -1 ) !== 'Z' ) { $tz = $mtz; }
				try { $d = new DateTimeImmutable( rtrim( $v, 'Z' ), new DateTimeZone( self::valid_tz( $tz ) ) ); return array( $d->getTimestamp(), false ); } catch ( \Throwable $e ) { return array( 0, false ); }
			};
			list( $s, $all ) = $dt( $p['DTSTART'] );
			$e = $s + 3600;
			if ( ! empty( $p['DTEND'] ) ) { list( $e ) = $dt( $p['DTEND'] ); if ( $all ) { $e -= 1; } }
			if ( $s <= 0 ) { $skipped++; continue; }
			$uidx = isset( $p['UID'] ) ? mb_substr( trim( $p['UID']['value'] ), 0, 190 ) : '';
			if ( $uidx !== '' && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t_events() . ' WHERE owner_id = %d AND ext_uid = %s', $uid, $uidx ) ) ) { $skipped++; continue; }
			$rule = null;
			if ( ! empty( $p['RRULE'] ) ) {
				$kv = array();
				foreach ( explode( ';', $p['RRULE']['value'] ) as $part ) { $x = explode( '=', $part, 2 ); if ( count( $x ) === 2 ) { $kv[ strtoupper( $x[0] ) ] = $x[1]; } }
				$freq = strtolower( $kv['FREQ'] ?? '' );
				$r = array( 'freq' => $freq, 'interval' => (int) ( $kv['INTERVAL'] ?? 1 ) );
				if ( ! empty( $kv['BYDAY'] ) ) { $r['byday'] = array_map( function ( $d ) { return preg_replace( '/[^A-Z]/', '', $d ); }, explode( ',', $kv['BYDAY'] ) ); }
				if ( ! empty( $kv['UNTIL'] ) ) { $r['until'] = gmdate( 'Y-m-d\TH:i:s\Z', (int) strtotime( $kv['UNTIL'] ) ); }
				if ( ! empty( $kv['COUNT'] ) ) { $r['count'] = (int) $kv['COUNT']; }
				$rule = self::normalize_rrule( $r );
			}
			$un = function ( $v ) { return str_replace( array( '\n', '\N', '\,', '\;', '\\\\' ), array( "\n", "\n", ',', ';', '\\' ), $v ); };
			$o = self::sanitize( array(
				'title' => $un( $p['SUMMARY']['value'] ?? '(untitled)' ), 'description' => $un( $p['DESCRIPTION']['value'] ?? '' ), 'location' => $un( $p['LOCATION']['value'] ?? '' ),
				'start' => self::iso( $s ), 'end' => self::iso( max( $e, $s ) ), 'all_day' => $all, 'tz' => $mtz, 'rrule' => $rule, 'reminders' => array(),
			), $uid, null );
			if ( is_wp_error( $o ) ) { $skipped++; continue; }
			$row = self::cols( $o );
			$row['owner_id'] = $uid; $row['ext_uid'] = $uidx; $row['created_ts'] = self::now(); $row['updated_ts'] = self::now(); $row['status'] = 'confirmed';
			if ( $wpdb->insert( self::t_events(), $row ) ) { $made++; } else { $skipped++; }
		}
		return rest_ensure_response( array( 'imported' => $made, 'skipped' => $skipped ) );
	}
}

/**
 * Aggregator adapter: native events (owned + invited-to) for the visible window, recurrences expanded.
 */
class Gend_GS_Calendar_Source_Native {

	public function is_available() : bool {
		Gend_GS_Calendar_Native::maybe_install();
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', Gend_GS_Calendar_Native::t_events() ) );
	}

	/**
	 * @param bool $as_viewer true when the result is shown to SOMEONE ELSE (shared / public calendar view):
	 *                        private events then come back as "Busy" with no details, even for the owner's own rows.
	 */
	public function read_events( int $user_id, string $from_utc, string $to_utc, bool $as_viewer = false ) : array {
		global $wpdb;
		$from = strtotime( str_replace( 'T', ' ', rtrim( $from_utc, 'Z' ) ) . ' UTC' );
		$to   = strtotime( str_replace( 'T', ' ', rtrim( $to_utc, 'Z' ) ) . ' UTC' );
		$te = Gend_GS_Calendar_Native::t_events(); $ta = Gend_GS_Calendar_Native::t_attendees();
		$mine = array( $user_id );
		// series I own + series I am invited to (masters/singles only; overrides are loaded per master)
		$masters = $wpdb->get_results( $wpdb->prepare(
			"SELECT e.* FROM $te e WHERE e.parent_id = 0 AND e.status = 'confirmed'
			   AND ( e.owner_id = %d OR e.id IN ( SELECT event_id FROM $ta WHERE user_id = %d AND status <> 'declined' ) )
			   AND ( e.rrule IS NOT NULL OR ( e.starts_utc < %s AND e.ends_utc >= %s ) )
			 LIMIT 3000", $user_id, $user_id, gmdate( 'Y-m-d H:i:s', $to ), gmdate( 'Y-m-d H:i:s', $from ) ), ARRAY_A );
		if ( ! $masters ) { return array(); }
		$ids = array_map( 'intval', array_column( $masters, 'id' ) );
		$ph = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$over = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $te WHERE parent_id IN ($ph) AND status = 'confirmed'", ...$ids ), ARRAY_A );
		$over_by = array(); $moved = array();
		foreach ( (array) $over as $o ) { $over_by[ (int) $o['parent_id'] ][] = $o; $moved[ (int) $o['parent_id'] ][ strtotime( $o['orig_start_utc'] . ' UTC' ) ] = true; }
		$att_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $ta WHERE event_id IN ($ph) ORDER BY id", ...$ids ), ARRAY_A );
		$att_by = array();
		foreach ( (array) $att_rows as $a ) { $att_by[ (int) $a['event_id'] ][] = $a; }

		$out = array();
		foreach ( $masters as $m ) {
			$mid = (int) $m['id'];
			$is_owner = (int) $m['owner_id'] === $user_id;
			$att = $att_by[ $mid ] ?? array();
			$my = null; foreach ( $att as $a ) { if ( (int) $a['user_id'] === $user_id ) { $my = $a; } }
			$dur = strtotime( $m['ends_utc'] . ' UTC' ) - strtotime( $m['starts_utc'] . ' UTC' );
			$occs = Gend_GS_Calendar_Native::occurrences( $m, $from, $to );
			$skip = $moved[ $mid ] ?? array();
			foreach ( $occs as $s ) {
				if ( isset( $skip[ $s ] ) ) { continue; }
				$out[] = $this->shape( $m, $s, $s + $dur, $is_owner, $my, $att, ! empty( $m['rrule'] ), $s, 0, $as_viewer );
			}
			foreach ( $over_by[ $mid ] ?? array() as $o ) {
				$os = strtotime( $o['starts_utc'] . ' UTC' ); $oe = strtotime( $o['ends_utc'] . ' UTC' );
				if ( $os < $to && $oe >= $from ) { $out[] = $this->shape( $o, $os, $oe, $is_owner, $my, $att, true, strtotime( $o['orig_start_utc'] . ' UTC' ), $mid, $as_viewer ); }
			}
		}
		return $out;
	}

	private function shape( array $e, int $s, int $en, bool $is_owner, ?array $my, array $att, bool $recurring, int $occ, int $master_id = 0, bool $as_viewer = false ) : array {
		$private = ( $e['visibility'] === 'private' ) && ( ! $is_owner || $as_viewer );
		if ( $as_viewer ) { $is_owner = false; $my = null; $att = array(); }
		$ev = array(
			'id'        => 'ev-' . (int) $e['id'] . '~' . gmdate( 'YmdHis', $occ ),
			'source'    => 'ev',
			'type'      => 'event',
			'title'     => $private ? 'Busy' : (string) $e['title'],
			'start'     => gmdate( 'Y-m-d\TH:i:s\Z', $s ),
			'end'       => gmdate( 'Y-m-d\TH:i:s\Z', $en ),
			'all_day'   => (bool) $e['all_day'],
			'color'     => $e['color'] !== '' ? $e['color'] : '#f59e0b',
			'status'    => $my ? ( $my['status'] === 'needs_action' ? 'invited' : $my['status'] ) : 'confirmed',
			'url'       => '',
			'busy'      => true,
			'event_id'  => (int) $e['id'],
			'series_id' => $master_id ?: (int) $e['id'],
			'occurrence' => gmdate( 'Y-m-d\TH:i:s\Z', $occ ),
			'recurring' => $recurring,
			'is_owner'  => $is_owner,
			'my_status' => $my ? $my['status'] : ( $is_owner ? 'accepted' : '' ),
			'can_edit'  => $is_owner,
		);
		if ( ! $private ) {
			$ev['location'] = (string) $e['location']; $ev['description'] = (string) $e['description']; $ev['video_url'] = (string) $e['video_url'];
			$ev['tz'] = (string) $e['tz']; $ev['reminders'] = array_map( 'intval', (array) json_decode( (string) $e['reminders_json'], true ) );
			$ev['rrule'] = ! empty( $e['rrule'] ) ? json_decode( (string) $e['rrule'], true ) : null;
			$ev['visibility'] = (string) $e['visibility'];
			if ( $is_owner || $my ) {
				$ev['attendees'] = array_map( function ( $a ) { return array( 'user_id' => (int) $a['user_id'], 'name' => $a['name'], 'email' => $a['email'], 'status' => $a['status'] ); }, $att );
			}
		}
		return $ev;
	}
}

Gend_GS_Calendar_Native::init();
