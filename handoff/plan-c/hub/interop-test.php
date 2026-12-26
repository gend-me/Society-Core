<?php
/**
 * Interop: the hub's gdc-ai-edit.php and the plugin's ai-edit-access.php, both real files, in one process with stubs.
 *   php tests/interop.php <plugin inc/ai-edit-access.php> <hub gdc-ai-edit.php>
 * 1. Plugin grant -> hub permission + grant handler (install signature, canonical JSON, sealed box to the hub's X25519).
 * 2. Hub gdc_ai_edit_remote() -> plugin verify + run (Ed25519 + HMAC, claims), read and write, with and without Confirm.
 * 3. Revoke on the site -> the hub's next call is refused.
 */
namespace WP_Ultimo\Helpers {
	final class Install_Record {
		public string $type = 'membership';
		public $membership;
		public $site = null;
		public array $meta = array();
		public function __construct() {
			$this->membership = new \Fake_Membership();
		}
		public function get_meta( string $k, $d = '' ) {
			return array_key_exists( $k, $this->meta ) ? $this->meta[ $k ] : $d;
		}
		public function update_meta( string $k, $v ): void {
			$this->meta[ $k ] = $v;
		}
		public function delete_meta( string $k ): void {
			unset( $this->meta[ $k ] );
		}
		public function state(): string {
			return 'connected' === ( $this->meta['gdc_connection_state'] ?? '' ) ? 'connected' : 'disconnected';
		}
		public function group_id(): int {
			return (int) ( $this->meta['gdc_bp_group_id'] ?? 0 );
		}
		public function install_id(): string {
			return (string) ( $this->meta['gdc_install_id'] ?? '' );
		}
		public function holder_id(): int {
			return 212;
		}
		public static function from_membership( $m ) {
			return $GLOBALS['record'];
		}
	}
	final class Self_Hosted_Helper {
		public static function get_signing_keypair() {
			$kp = $GLOBALS['hub_kp'];
			return array( 'secret' => sodium_crypto_sign_secretkey( $kp ), 'public' => sodium_crypto_sign_publickey( $kp ) );
		}
		public static function sign_body( $b ) {
			return base64_encode( sodium_crypto_sign_detached( (string) $b, self::get_signing_keypair()['secret'] ) );
		}
		public static function verify_install_signature( $pub, $msg, $sig ): bool {
			$p = base64_decode( (string) $pub, true );
			$s = base64_decode( (string) $sig, true );
			return is_string( $p ) && is_string( $s ) && 64 === strlen( $s ) && sodium_crypto_sign_verify_detached( $s, $msg, $p );
		}
		public static function is_uuid_v4( $id ): bool {
			return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string) $id );
		}
		public static function rate_limit( $b, $l, $w = 60 ): bool {
			return true;
		}
	}
}

namespace {
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'MB_IN_BYTES', 1048576 );
	define( 'GDC_CONNECT_RATE_INSTALL', 120 );

	class Fake_Membership {}
	class WP_Error {
		public $code, $message, $data;
		public function __construct( $c = '', $m = '', $d = null ) {
			$this->code = $c; $this->message = $m; $this->data = $d;
		}
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
	}
	class WP_User { public $ID = 0; public $display_name = 'Owner'; }
	class WP_REST_Request {
		public $json;
		public function __construct( $json = array() ) { $this->json = $json; }
		public function get_json_params() { return $this->json; }
		public function offsetGet( $k ) { return null; }
	}
	class WP_REST_Response {}
	class Gend_Compliance {
		public static $events = array();
		public static function audit( $e, $t = '', $id = 0, array $d = array() ) { self::$events[] = array( $e, $d ); }
	}

	$GLOBALS['opts'] = array();
	$GLOBALS['posts'] = array();
	function is_wp_error( $x ) { return $x instanceof WP_Error; }
	function __( $s ) { return $s; }
	function add_action() {}
	function add_filter() {}
	function apply_filters( $h, $v ) { return $v; }
	function do_action() {}
	function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d; }
	function update_option( $k, $v ) { $GLOBALS['opts'][ $k ] = $v; return true; }
	function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
	function home_url( $p = '' ) { return 'https://shop.example.org' . $p; }
	function network_home_url( $p = '' ) { return 'https://gend.me' . $p; }
	function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
	function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
	function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
	function wp_next_scheduled() { return true; }
	function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
	function esc_url_raw( $u ) { return $u; }
	function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
	function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
	function wp_generate_uuid4() { return sprintf( '%04x%04x-%04x-4%03x-a%03x-%04x%04x%04x', ...array_map( fn() => random_int( 0, 0xfff ), range( 1, 8 ) ) ); }
	function get_current_user_id() { return $GLOBALS['uid']; }
	function get_userdata( $id ) { $u = new WP_User(); $u->ID = $id; return $u; }
	function groups_is_user_admin( $u, $g ) { return 7 === $u; }
	function groups_is_user_banned() { return false; }
	function wu_get_memberships() { return array( new Fake_Membership() ); }
	function rest_ensure_response( $d ) { return $d; }
	function register_rest_route() {}
	function gdc_connect_rest_namespace() { return 'gdc-app-manager/v1'; }
	function gdc_connect_rate_or_error() { return null; }
	function gdc_connect_unauthorized() { return new WP_Error( 'unauthorized', 'no', array( 'status' => 401 ) ); }
	function gdc_connect_resolve_request( $r ) { return 'tok' === $GLOBALS['bearer'] ? $GLOBALS['record'] : null; }
	function post_type_exists( $t ) { return in_array( $t, array( 'post', 'page' ), true ); }
	function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
	function get_block_template() { return null; }
	function get_role() { return true; }
	function add_role() {}
	function username_exists() { return false; }
	function wp_generate_password() { return 'pw'; }
	function wp_insert_user() { return 99; }
	function update_user_meta() {}
	function get_user_meta() { return 1; }
	class Fake_WPDB {
		public $options = 'wp_options';
		public function prepare( $q, ...$a ) { return array( $q, $a ); }
		public function query( $p ) {
			$n = $p[1][0];
			if ( array_key_exists( $n, $GLOBALS['opts'] ) ) return 0;
			$GLOBALS['opts'][ $n ] = $p[1][1];
			return 1;
		}
	}
	$GLOBALS['wpdb'] = new Fake_WPDB();

	// Plugin helpers from connect-flow.php / portal-connect.php (same code paths, test install key).
	function gend_society_connect_identity() { return array( 'install_id' => $GLOBALS['install'] ); }
	function gend_society_connect_sign( $m ) { return base64_encode( sodium_crypto_sign_detached( $m, sodium_crypto_sign_secretkey( $GLOBALS['site_kp'] ) ) ); }
	function gend_society_connect_canonical_json( array $b ) { unset( $b['sig'] ); ksort( $b ); return (string) wp_json_encode( $b, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }
	function gend_society_portal_connect_install_endpoint( $r ) { return 'https://gend.me/wp-json/gdc-app-manager/v1/install/' . $GLOBALS['install'] . '/' . $r; }
	function get_current_user_id_plugin() { return 1; }

	// Transport: plugin -> hub grant, hub -> plugin call.
	function wp_remote_post( $url, $args ) {
		$GLOBALS['bearer'] = substr( $args['headers']['Authorization'], 7 );
		$req  = new WP_REST_Request( json_decode( $args['body'], true ) );
		$perm = gdc_ai_edit_rest_grant_permission( $req );
		$out  = true === $perm ? gdc_ai_edit_rest_grant( $req ) : $perm;
		return is_wp_error( $out ) ? array( 'code' => 401, 'body' => json_encode( array( 'code' => $out->code, 'message' => $out->message ) ) ) : array( 'code' => 200, 'body' => json_encode( $out ) );
	}
	function wp_safe_remote_post( $url, $args ) {
		$GLOBALS['last_url'] = $url;
		$hub_uid = $GLOBALS['uid'];
		$env = gend_society_ai_edit_verify( $args['body'], $args['headers']['X-Gend-Signature'], $args['headers']['X-Gend-Grant-Mac'] );
		if ( is_wp_error( $env ) ) {
			return array( 'code' => $env->data['status'] ?? 401, 'body' => json_encode( array( 'code' => $env->code, 'message' => $env->message ) ) );
		}
		$GLOBALS['last_env'] = $env;
		$GLOBALS['uid'] = 0;
		$out = gend_society_ai_edit_run( $env );
		$GLOBALS['uid'] = $hub_uid;
		if ( is_wp_error( $out ) ) {
			return array( 'code' => $out->data['status'] ?? 400, 'body' => json_encode( array( 'code' => $out->code, 'message' => $out->message ) ) );
		}
		return array( 'code' => 200, 'body' => json_encode( array( 'ok' => true, 'status' => $out['status'], 'data' => $out['data'] ) ) );
	}
	function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
	function wp_remote_retrieve_body( $r ) { return $r['body']; }
	function get_bloginfo( $k ) { return 'name' === $k ? 'Shop' : 'Tagline'; }

	require $argv[1];
	require $argv[2];

	// Plugin's run() needs a user + REST for actual writes: stub the last step (the gates before it are real).
	function gend_society_ai_edit_user_id_stub() {}

	$GLOBALS['hub_kp']  = sodium_crypto_sign_keypair();
	$GLOBALS['site_kp'] = sodium_crypto_sign_keypair();
	$GLOBALS['install'] = '0b6f1a52-3c1e-4c39-9d7a-2f3c8c0d1e55';
	$GLOBALS['uid']     = 1;
	$GLOBALS['opts']    = array(
		'gend_society_install_token' => 'tok',
		'gend_society_install_id'    => $GLOBALS['install'],
		'gend_society_gend_pubkey'   => base64_encode( sodium_crypto_sign_publickey( $GLOBALS['hub_kp'] ) ),
		'gend_society_ai_edit_user'  => 0,
	);
	$GLOBALS['record'] = new WP_Ultimo\Helpers\Install_Record();
	$GLOBALS['record']->meta = array(
		'gdc_connection_state'        => 'connected',
		'gdc_bp_group_id'             => 224,
		'gdc_install_id'              => $GLOBALS['install'],
		'gdc_external_url'            => 'https://shop.example.org/',
		'gdc_society_pubkey'          => base64_encode( sodium_crypto_sign_publickey( $GLOBALS['site_kp'] ) ),
		'gdc_install_token_issued_at' => 1700000000,
	);

	$fails = 0; $n = 0;
	function check( $name, $c ) { global $fails, $n; ++$n; if ( ! $c ) { ++$fails; echo "FAIL  $name\n"; } else { echo "ok    $name\n"; } }

	// 1. grant
	$g = gend_society_ai_edit_grant( 'edit' );
	check( 'plugin grant accepted by hub', true === $g );
	$rec = $GLOBALS['record'];
	check( 'hub stored a sealed key, not the raw one', '' !== $rec->get_meta( 'gdc_ai_edit_key' ) && false === strpos( base64_decode( $rec->get_meta( 'gdc_ai_edit_key' ) ), gend_society_ai_edit_key_raw() ) );
	check( 'hub opens the same key', hash_equals( gend_society_ai_edit_key_raw(), gdc_ai_edit_load_key( $rec ) ) );
	check( 'kid matches on both sides', get_option( 'gend_society_ai_edit_kid' ) === $rec->get_meta( 'gdc_ai_edit_kid' ) );
	check( 'grant bound to the current install token', gdc_ai_edit_grant_ok( $rec ) );

	$GLOBALS['bearer'] = '';
	$req = new WP_REST_Request( array( 'action' => 'revoke', 'ts' => time() + 1, 'nonce' => 'x', 'sig' => 'AAAA' ) );
	check( 'grant route refuses a bad signature', is_wp_error( gdc_ai_edit_rest_grant_permission( $req ) ) );

	// 2. calls
	$GLOBALS['uid'] = 7;
	$site = gdc_ai_edit_site_for( 7, 224 );
	check( 'group admin gets a descriptor without any password', is_array( $site ) && '' === $site['pass'] && '' === $site['user'] );
	check( 'non-admin is refused', is_wp_error( gdc_ai_edit_site_for( 8, 224 ) ) );

	$r = gdc_ai_edit_remote( $site, '/wp-json/' );
	check( 'site info read works end to end', ! empty( $r['ok'] ) && 'Shop' === ( $r['data']['name'] ?? '' ) );
	check( 'call goes to ?rest_route=/gs/v1/ai-edit on the proved address', 'https://shop.example.org/?rest_route=/gs/v1/ai-edit' === $GLOBALS['last_url'] );
	check( 'envelope names the caller', 7 === ( $GLOBALS['last_env']['actor']['id'] ?? 0 ) );

	$GLOBALS['posts'] = array( 5 => (object) array( 'post_type' => 'page', 'post_status' => 'publish', 'post_password' => '', 'post_title' => 'Home', 'post_excerpt' => '', 'post_content' => '<p>a</p>' ) );
	$r = gdc_ai_edit_remote( $site, '/wp-json/wp/v2/pages/5', 'POST', array( 'content' => '<p>b</p>' ) );
	check( 'live page edit without Confirm: site answers 428', 428 === ( $r['status'] ?? 0 ) );

	$GLOBALS['gdc_ai_edit_confirm'] = array( 'id' => 'abcdefghijklmnopqrstuvwx', 'at' => time(), 'by' => 7, 'group_id' => 224 );
	$r = gdc_ai_edit_remote( $site, '/wp-json/wp/v2/pages/5', 'POST', array( 'content' => '<p>b</p><script>x</script>' ) );
	check( 'with Confirm the claim reaches the site (next gate: active content 422)', 422 === ( $r['status'] ?? 0 ) && 'abcdefghijklmnopqrstuvwx' === ( $GLOBALS['last_env']['confirm']['id'] ?? '' ) );
	$GLOBALS['gdc_ai_edit_confirm'] = array( 'id' => 'abcdefghijklmnopqrstuvwy', 'at' => time(), 'by' => 7, 'group_id' => 999 );
	gdc_ai_edit_remote( $site, '/wp-json/wp/v2/pages/5', 'POST', array( 'content' => '<p>b</p>' ) );
	check( 'a Confirm for another group is not sent', ! isset( $GLOBALS['last_env']['confirm'] ) );
	unset( $GLOBALS['gdc_ai_edit_confirm'] );

	$r = gdc_ai_edit_remote( $site, '/wp-json/wp/v2/users', 'POST', array( 'username' => 'x' ) );
	check( 'users route refused by the site', 403 === ( $r['status'] ?? 0 ) );
	$r = gdc_ai_edit_remote( $site, '/wp-json/wp/v2/pages/5', 'DELETE' );
	check( 'DELETE refused on the hub', 403 === ( $r['status'] ?? 0 ) );

	// read-only level on the site wins even if the hub thinks edit
	update_option( 'gend_society_ai_edit_level', 'read' );
	$r = gdc_ai_edit_remote( $site, '/wp-json/wp/v2/pages', 'POST', array( 'title' => 't', 'content' => 'c' ) );
	check( 'site read-only level refuses writes', 403 === ( $r['status'] ?? 0 ) );
	update_option( 'gend_society_ai_edit_level', 'edit' );

	// 3. revoke on the site (hub unreachable): next call refused, and the hub stops
	gend_society_ai_edit_forget();
	$r = gdc_ai_edit_remote( $site, '/wp-json/' );
	check( 'after the site turns it off, calls are refused', isset( $r['error'] ) && 403 === ( $r['status'] ?? 0 ) );
	check( 'hub dropped its copy on the site\'s "off" answer', 'off' === $rec->get_meta( 'gdc_ai_edit_level' ) && '' === $rec->get_meta( 'gdc_ai_edit_key', '' ) );

	// reconnect voids an old grant
	$g = gend_society_ai_edit_grant( 'edit' );
	$rec->update_meta( 'gdc_install_token_issued_at', 1800000000 );
	check( 'a new install token (reconnect) voids the grant', is_wp_error( gdc_ai_edit_site_for( 7, 224 ) ) );

	check( 'audit events recorded on the hub', count( Gend_Compliance::$events ) >= 3 );

	echo "\n$n checks, $fails failed\n";
	exit( $fails ? 1 : 0 );
}
