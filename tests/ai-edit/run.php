<?php
/**
 * Stand-alone checks for inc/ai-edit-access.php (no WordPress needed): php tests/ai-edit/run.php
 *
 * Covers the request verification (grant HMAC, Ed25519 with the domain prefix, claims, replay), the operation allow
 * list, the query / body filters, the active-content rule, the Confirm claim and the live / level gates of a write.
 * Exit code 0 = all passed. Dev only: tests/ is not shipped in any build (bin/build-dist.js).
 */

// phpcs:ignoreFile -- test harness with WordPress stubs.

if ( ! defined( 'ABSPATH' ) && 'cli' !== PHP_SAPI ) {
	exit; // Command line only.
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['opts']  = array();
$GLOBALS['posts'] = array();

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
}
class WP_User {
	public $ID = 0;
}
class WP_REST_Request {}
class WP_REST_Response {}

function is_wp_error( $x ) {
	return $x instanceof WP_Error;
}
function __( $s ) {
	return $s;
}
function add_action() {}
function add_filter() {}
function apply_filters( $hook, $value ) {
	return $value;
}
function do_action() {}
function get_option( $k, $d = false ) {
	return array_key_exists( $k, $GLOBALS['opts'] ) ? $GLOBALS['opts'][ $k ] : $d;
}
function update_option( $k, $v ) {
	$GLOBALS['opts'][ $k ] = $v;
	return true;
}
function delete_option( $k ) {
	unset( $GLOBALS['opts'][ $k ] );
	return true;
}
function home_url( $p = '' ) {
	return 'https://www.example.org' . $p;
}
function wp_parse_url( $u, $c = -1 ) {
	return parse_url( $u, $c );
}
function sanitize_text_field( $s ) {
	return trim( strip_tags( (string) $s ) );
}
function sanitize_key( $s ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) );
}
function wp_next_scheduled() {
	return true;
}
function post_type_exists( $t ) {
	return in_array( $t, array( 'post', 'page' ), true );
}
function get_post( $id ) {
	return $GLOBALS['posts'][ $id ] ?? null;
}
function get_block_template( $id ) {
	return 'theme//header' === $id ? (object) array( 'content' => '<!-- wp:site-title /-->' ) : null;
}
class Fake_WPDB {
	public $options = 'wp_options';
	public function prepare( $q, ...$a ) {
		return array( $q, $a );
	}
	public function query( $p ) {
		$name = $p[1][0];
		if ( array_key_exists( $name, $GLOBALS['opts'] ) ) {
			return 0;
		}
		$GLOBALS['opts'][ $name ] = $p[1][1];
		return 1;
	}
}
$GLOBALS['wpdb'] = new Fake_WPDB();

require dirname( __DIR__, 2 ) . '/inc/ai-edit-access.php';

// ---- fixtures ------------------------------------------------------------------------------------------------------
$hub_kp  = sodium_crypto_sign_keypair();
$grant   = random_bytes( 32 );
$install = '0b6f1a52-3c1e-4c39-9d7a-2f3c8c0d1e55';
$now     = 1798000000;

function reset_site( $level = 'edit' ) {
	global $hub_kp, $grant, $install;
	$GLOBALS['opts'] = array(
		'gend_society_ai_edit_level' => $level,
		'gend_society_ai_edit_key'   => base64_encode( $grant ),
		'gend_society_install_token' => 'tok',
		'gend_society_install_id'    => $install,
		'gend_society_gend_pubkey'   => base64_encode( sodium_crypto_sign_publickey( $hub_kp ) ),
	);
}

function envelope( array $over = array() ) {
	global $install, $now;
	return array_merge(
		array(
			'v'          => 1,
			'typ'        => 'gend-ai-edit',
			'install_id' => $install,
			'aud'        => 'https://example.org/',
			'iat'        => $now,
			'exp'        => $now + 120,
			'jti'        => bin2hex( random_bytes( 12 ) ),
			'actor'      => array(
				'id'   => 7,
				'name' => 'Owner',
			),
			'group_id'   => 224,
			'op'         => array(
				'method' => 'GET',
				'route'  => '/wp/v2/pages',
			),
		),
		$over
	);
}

function sign_env( array $env, $prefix = GEND_SOCIETY_AI_EDIT_PREFIX, $key = null, $sk = null ) {
	global $hub_kp, $grant;
	$body = json_encode( $env, JSON_UNESCAPED_SLASHES );
	$sig  = base64_encode( sodium_crypto_sign_detached( $prefix . $body, $sk ?? sodium_crypto_sign_secretkey( $hub_kp ) ) );
	$mac  = hash_hmac( 'sha256', $prefix . $body, $key ?? $grant );
	return array( $body, $sig, $mac );
}

$fails = 0;
$count = 0;
function check( $name, $cond ) {
	global $fails, $count;
	++$count;
	if ( ! $cond ) {
		++$fails;
		echo "FAIL  $name\n";
	} else {
		echo "ok    $name\n";
	}
}
function code_of( $r ) {
	return is_wp_error( $r ) ? $r->get_error_code() : 'ok';
}

// ---- verification --------------------------------------------------------------------------------------------------
reset_site();
list( $b, $s, $m ) = sign_env( envelope() );
check( 'valid request verifies', is_array( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );
check( 'same request again is a replay', 'gend_ai_edit_replay' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

list( $b, $s, $m ) = sign_env( envelope(), '' );
check( 'signature without the ai-edit prefix (another gend.me route) is refused', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( $b, $s, hash_hmac( 'sha256', GEND_SOCIETY_AI_EDIT_PREFIX . $b, $grant ), $now ) ) );

list( $b, $s, $m ) = sign_env( envelope(), GEND_SOCIETY_AI_EDIT_PREFIX, random_bytes( 32 ) );
check( 'wrong grant key (HMAC) is refused', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

$other = sodium_crypto_sign_keypair();
list( $b, $s, $m ) = sign_env( envelope(), GEND_SOCIETY_AI_EDIT_PREFIX, null, sodium_crypto_sign_secretkey( $other ) );
check( 'right grant key but not gend.me\'s signing key is refused', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

list( $b, $s, $m ) = sign_env( envelope( array( 'install_id' => '11111111-1111-4111-8111-111111111111' ) ) );
check( 'another install id is refused', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

list( $b, $s, $m ) = sign_env( envelope( array( 'aud' => 'https://other.example/' ) ) );
check( 'another site address is refused', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

list( $b, $s, $m ) = sign_env( envelope( array( 'iat' => $now - 400, 'exp' => $now - 200 ) ) );
check( 'expired request is refused', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

list( $b, $s, $m ) = sign_env( envelope( array( 'exp' => $now + 3600 ) ) );
check( 'lifetime over 5 minutes is refused', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

list( $b, $s, $m ) = sign_env( envelope( array( 'iat' => $now + 600, 'exp' => $now + 700 ) ) );
check( 'request from the future is refused', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

list( $b, $s, $m ) = sign_env( envelope( array( 'typ' => 'support' ) ) );
check( 'wrong typ is refused', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

list( $b, $s, $m ) = sign_env( envelope( array( 'op' => array( 'method' => 'DELETE', 'route' => '/wp/v2/pages/5' ) ) ) );
check( 'DELETE is refused at verification', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

list( $b, $s, $m ) = sign_env( envelope() );
check( 'tampered body is refused', 'gend_ai_edit_refused' === code_of( gend_society_ai_edit_verify( str_replace( '/wp/v2/pages', '/wp/v2/users', $b ), $s, $m, $now ) ) );

reset_site( 'off' );
list( $b, $s, $m ) = sign_env( envelope() );
check( 'access turned off refuses everything', 'gend_ai_edit_off' === code_of( gend_society_ai_edit_verify( $b, $s, $m, $now ) ) );

reset_site();
unset( $GLOBALS['opts']['gend_society_ai_edit_key'] );
check( 'no grant key = off', 'off' === gend_society_ai_edit_level() );

reset_site();
unset( $GLOBALS['opts']['gend_society_install_token'] );
check( 'disconnected = off', 'off' === gend_society_ai_edit_level() );

// ---- allow list ----------------------------------------------------------------------------------------------------
check( 'GET pages list allowed', 'list' === ( gend_society_ai_edit_match( 'GET', '/wp/v2/pages' )['kind'] ?? '' ) );
check( 'POST page update allowed', 'update' === ( gend_society_ai_edit_match( 'POST', '/wp/v2/pages/12' )['kind'] ?? '' ) );
check( 'template part update allowed', 'part_update' === ( gend_society_ai_edit_match( 'POST', '/wp/v2/template-parts/theme//header' )['kind'] ?? '' ) );
foreach ( array(
	array( 'POST', '/wp/v2/users' ),
	array( 'GET', '/wp/v2/users' ),
	array( 'POST', '/wp/v2/settings' ),
	array( 'GET', '/wp/v2/settings' ),
	array( 'POST', '/wp/v2/plugins' ),
	array( 'POST', '/wp/v2/media' ),
	array( 'GET', '/wp/v2/pages/12/revisions' ),
	array( 'POST', '/wp/v2/pages/12/autosaves' ),
	array( 'GET', '/wc/v3/orders' ),
	array( 'POST', '/wp/v2/global-styles/1' ),
	array( 'POST', '/wp/v2/pages/0' ),
	array( 'POST', '/wp/v2/pages/12?x' ),
	array( 'POST', '/wp/v2/template-parts/../../x' ),
	array( 'POST', '/gs/v1/ai-edit' ),
	array( 'POST', '/' ),
) as $op ) {
	check( 'refused: ' . implode( ' ', $op ), is_wp_error( gend_society_ai_edit_match( $op[0], $op[1] ) ) );
}

$q = gend_society_ai_edit_clean_query(
	array(
		'context'  => 'edit',
		'per_page' => 500,
		'author'   => 1,
		'_fields'  => 'id,slug',
		'status'   => 'trash',
		'search'   => 'x',
	)
);
check( 'query keeps known args only', array( 'context' => 'edit', 'per_page' => 100, 'search' => 'x', '_fields' => 'id,slug' ) == $q );
$bd = gend_society_ai_edit_clean_body(
	array( 'kind' => 'update' ),
	array(
		'content'  => 'a',
		'author'   => 1,
		'password' => 'x',
		'meta'     => array(),
		'template' => 'x',
	)
);
check( 'body keeps title/content/excerpt/status only', array( 'content' => 'a' ) === $bd );
check( 'trash status refused', is_wp_error( gend_society_ai_edit_clean_body( array( 'kind' => 'update' ), array( 'status' => 'trash' ) ) ) );
check( 'theme part body keeps content only', array( 'content' => 'x' ) === gend_society_ai_edit_clean_body( array( 'kind' => 'part_update' ), array( 'content' => 'x', 'title' => 'y' ) ) );

// ---- active content ------------------------------------------------------------------------------------------------
$page = '<style>.a{color:red}</style><p>Hi</p><script>track()</script><img src="a.png" onload="x()">';
check( 'keeping scripts as they are is fine', ! gend_society_ai_edit_active_added( $page, str_replace( 'Hi', 'Hello', $page ) ) );
check( 'removing a script is fine', ! gend_society_ai_edit_active_added( $page, str_replace( '<script>track()</script>', '', $page ) ) );
check( 'editing a style rule in place is fine', ! gend_society_ai_edit_active_added( $page, str_replace( 'red', 'blue', $page ) ) );
check( 'new script refused', gend_society_ai_edit_active_added( $page, $page . '<script>steal()</script>' ) );
check( 'changed script refused', gend_society_ai_edit_active_added( $page, str_replace( 'track()', 'steal()', $page ) ) );
check( 'new handler refused', gend_society_ai_edit_active_added( '<p>x</p>', '<p onclick="x()">x</p>' ) );
check( 'slash-separated handler refused', gend_society_ai_edit_active_added( '<p>x</p>', '<svg/onload=alert(1)>' ) );
check( 'entity-encoded javascript: URL refused', gend_society_ai_edit_active_added( '<a href="/">x</a>', '<a href="java&#115;cript:alert(1)">x</a>' ) );
check( 'tab-split javascript: URL refused', gend_society_ai_edit_active_added( '', "<a href=\"java\tscript:x\">x</a>" ) );
check( 'srcdoc iframe refused', gend_society_ai_edit_active_added( '', '<iframe srcdoc="<b>x</b>"></iframe>' ) );
check( 'plain youtube iframe fine', ! gend_society_ai_edit_active_added( '', '<iframe src="https://www.youtube.com/embed/x"></iframe>' ) );
check( 'new <style> block refused', gend_society_ai_edit_active_added( '<p>x</p>', '<style>p{}</style><p>x</p>' ) );
check( 'unclosed script refused', gend_society_ai_edit_active_added( '', '<script src=//evil>' ) );
check( 'meta refresh refused', gend_society_ai_edit_active_added( '', '<meta http-equiv="refresh" content="0;url=//x">' ) );
check( 'block markup with JSON fine', ! gend_society_ai_edit_active_added( '', '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group"></div><!-- /wp:group -->' ) );

// ---- confirm claim -------------------------------------------------------------------------------------------------
reset_site();
$c = array( 'confirm' => array( 'id' => 'abcdefghijklmnopqrstuvwx', 'at' => $now - 30, 'by' => 7 ) );
check( 'confirm use 1', gend_society_ai_edit_confirm_ok( $c, $now ) );
check( 'confirm use 2', gend_society_ai_edit_confirm_ok( $c, $now ) );
check( 'confirm use 3', gend_society_ai_edit_confirm_ok( $c, $now ) );
check( 'confirm use 4 refused', ! gend_society_ai_edit_confirm_ok( $c, $now ) );
check( 'stale confirm refused', ! gend_society_ai_edit_confirm_ok( array( 'confirm' => array( 'id' => 'zzzzzzzzzzzzzzzzzzzzzzzz', 'at' => $now - 2000 ) ), $now ) );
check( 'no confirm refused', ! gend_society_ai_edit_confirm_ok( array(), $now ) );
check( 'bad confirm id refused', ! gend_society_ai_edit_confirm_ok( array( 'confirm' => array( 'id' => '../x', 'at' => $now ) ), $now ) );

// ---- write gates (stop before WordPress runs anything) -------------------------------------------------------------
$GLOBALS['posts'] = array(
	5 => (object) array( 'post_type' => 'page', 'post_status' => 'publish', 'post_password' => '', 'post_title' => 'Home', 'post_excerpt' => '', 'post_content' => '<p>a</p>' ),
	6 => (object) array( 'post_type' => 'page', 'post_status' => 'draft', 'post_password' => '', 'post_title' => 'Draft', 'post_excerpt' => '', 'post_content' => '<p>b</p>' ),
	7 => (object) array( 'post_type' => 'post', 'post_status' => 'draft', 'post_password' => '', 'post_title' => 'Post', 'post_excerpt' => '', 'post_content' => '' ),
);
function run_op( $method, $route, $body = null, $extra = array() ) {
	return gend_society_ai_edit_run( envelope( $extra + array( 'op' => array( 'method' => $method, 'route' => $route, 'body' => $body ) ) ) );
}
reset_site( 'read' );
check( 'read level: write refused', 'gend_ai_edit_read_only' === code_of( run_op( 'POST', '/wp/v2/pages/6', array( 'content' => 'x' ) ) ) );
reset_site( 'edit' );
check( 'edit of a published page needs confirm', 'gend_ai_edit_confirm_required' === code_of( run_op( 'POST', '/wp/v2/pages/5', array( 'content' => '<p>z</p>' ) ) ) );
check( 'publishing a draft needs confirm', 'gend_ai_edit_confirm_required' === code_of( run_op( 'POST', '/wp/v2/pages/6', array( 'status' => 'publish' ) ) ) );
check( 'creating as published needs confirm', 'gend_ai_edit_confirm_required' === code_of( run_op( 'POST', '/wp/v2/pages', array( 'title' => 't', 'content' => 'c', 'status' => 'publish' ) ) ) );
check( 'header part needs confirm', 'gend_ai_edit_confirm_required' === code_of( run_op( 'POST', '/wp/v2/template-parts/theme//header', array( 'content' => '<!-- wp:site-title /-->' ) ) ) );
check( 'post id used with the pages route is refused', 'rest_post_invalid_id' === code_of( run_op( 'POST', '/wp/v2/pages/7', array( 'content' => 'x' ) ) ) );
check( 'products on a site without them: 404', 'rest_no_route' === code_of( run_op( 'POST', '/wp/v2/product/9', array( 'content' => 'x' ) ) ) );
check( 'draft edit adding a script refused', 'gend_ai_edit_active_content' === code_of( run_op( 'POST', '/wp/v2/pages/6', array( 'content' => '<p>b</p><script>x()</script>' ) ) ) );
$cf = array( 'confirm' => array( 'id' => 'qqqqqqqqqqqqqqqqqqqqqqqq', 'at' => time(), 'by' => 7 ) );
check( 'confirmed live edit adding a script still refused', 'gend_ai_edit_active_content' === code_of( run_op( 'POST', '/wp/v2/pages/5', array( 'content' => '<script>x()</script>' ), $cf ) ) );

echo "\n$count checks, $fails failed\n";
exit( $fails ? 1 : 0 );
