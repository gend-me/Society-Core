<?php
/**
 * Fast pages (inc/static-pages.php + inc/static-serve.php): unit checks without WordPress.
 *
 *   php tests/static-pages/run.php      (PHP 8.1+, ext sodium + zip; exit 1 on any failure)
 *
 * Covers the security-relevant pure parts: path keys, the signed X-GenD-Static header, the guest/request rules,
 * bundle signature checks (bound to the install, no rollback, size + sha256) and the zip unpacker's allow-list
 * (path traversal, PHP files, PHP in pages, oversize entries, mismatched page rows). Never touches a database.
 *
 * @package gend-society
 */

// phpcs:ignoreFile -- test harness with minimal WordPress stubs.

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/gs-static-test-mu' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );

$GLOBALS['gs_test_options'] = array();
$GLOBALS['gs_test_upload']  = sys_get_temp_dir() . '/gs-static-test-up-' . bin2hex( random_bytes( 4 ) );
@mkdir( $GLOBALS['gs_test_upload'], 0777, true );

class WP_Error {
	public $code, $message, $data;
	public function __construct( $code = '', $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function __( $s ) { return $s; }
function esc_html__( $s ) { return $s; }
function apply_filters( $h, $v ) { return $v; }
function add_action() {}
function add_filter() {}
function is_admin() { return false; }
function is_multisite() { return false; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['gs_test_options'] ) ? $GLOBALS['gs_test_options'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['gs_test_options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['gs_test_options'][ $k ] ); }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['gs_test_upload'], 'baseurl' => 'https://example.test/wp-content/uploads', 'error' => false ); }
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( $s, '/\\' ); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || @mkdir( $d, 0777, true ); }
function wp_generate_password( $n ) { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); }
function wp_delete_file( $f ) { @unlink( $f ); }
function wp_normalize_path( $p ) { return str_replace( '\\', '/', $p ); }
function plugin_basename( $f ) { return 'gend-society/gend-society.php'; }

require dirname( __DIR__, 2 ) . '/inc/static-pages.php';

$fails = 0;
$n     = 0;
function check( string $name, bool $ok ) {
	global $fails, $n;
	$n++;
	if ( ! $ok ) {
		$fails++;
	}
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
}

/* ---- path keys ---- */
check( 'key of /about/ is 32 hex', 1 === preg_match( '/^[0-9a-f]{32}$/', gend_society_static_path_key( '/about/' ) ) );
foreach ( array( '', 'about/', '/a/../b/', '//evil.test/', "/a\0b/", '/a b/', '/a\\b/' ) as $bad ) {
	check( 'key refuses ' . json_encode( $bad ), '' === gend_society_static_path_key( $bad ) );
}

/* ---- signed header ---- */
$secret  = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
$install = '6f1c1d0e-1111-4222-8333-944455556666';
$now     = 1798000000;
$hdr     = static function ( string $purpose, string $job = 'job12345abc', ?int $exp = null, ?int $t = null, ?string $sec = null, ?string $inst = null ) use ( $secret, $install, $now ) {
	$exp = $exp ?? $now + 3600;
	$t   = $t ?? $now;
	$key = gend_society_static_job_key( $sec ?? $secret, $inst ?? $install, $job, $exp );
	return 'v1.' . $job . '.' . $exp . '.' . $t . '.' . hash_hmac( 'sha256', $purpose . '|' . $t, $key );
};
check( 'header verifies', gend_society_static_verify_header( $hdr( 'render' ), 'render', $secret, $install, $now ) );
check( 'header bound to purpose', ! gend_society_static_verify_header( $hdr( 'render' ), 'manifest', $secret, $install, $now ) );
check( 'header bound to install', ! gend_society_static_verify_header( $hdr( 'render', 'job12345abc', null, null, null, 'other-install' ), 'render', $secret, $install, $now ) );
check( 'header wrong secret', ! gend_society_static_verify_header( $hdr( 'render', 'job12345abc', null, null, str_repeat( 'x', 43 ) ), 'render', $secret, $install, $now ) );
check( 'header expired job', ! gend_society_static_verify_header( $hdr( 'render', 'job12345abc', $now - 1 ), 'render', $secret, $install, $now ) );
check( 'header job too long-lived', ! gend_society_static_verify_header( $hdr( 'render', 'job12345abc', $now + 4 * 3600 ), 'render', $secret, $install, $now ) );
check( 'header stale timestamp', ! gend_society_static_verify_header( $hdr( 'render', 'job12345abc', null, $now - 301 ), 'render', $secret, $install, $now ) );
$tampered = $hdr( 'render' );
$tampered[ strlen( $tampered ) - 1 ] = '0' === substr( $tampered, -1 ) ? '1' : '0';
check( 'header tampered', ! gend_society_static_verify_header( $tampered, 'render', $secret, $install, $now ) );
check( 'header garbage', ! gend_society_static_verify_header( 'v1.x.y.z.w', 'render', $secret, $install, $now ) );
check( 'header short secret refused', ! gend_society_static_verify_header( $hdr( 'render', 'job12345abc', null, null, 'short' ), 'render', 'short', $install, $now ) );

/* ---- request rules ---- */
$srv = array( 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/about/?utm_source=x' );
check( 'guest GET with utm is eligible', '/about/' === gend_society_static_request_eligible( $srv, array( 'utm_source' => 'x' ), array( '_ga' => '1' ) ) );
check( 'POST not eligible', '' === gend_society_static_request_eligible( array( 'REQUEST_METHOD' => 'POST' ) + $srv, array(), array() ) );
check( 'other query not eligible', '' === gend_society_static_request_eligible( $srv, array( 's' => 'x' ), array() ) );
check( 'logged-in cookie not eligible', '' === gend_society_static_request_eligible( $srv, array(), array( 'wordpress_logged_in_abc' => '1' ) ) );
check( 'cart cookie not eligible', '' === gend_society_static_request_eligible( $srv, array(), array( 'woocommerce_items_in_cart' => '1' ) ) );
check( 'session cookie not eligible', '' === gend_society_static_request_eligible( $srv, array(), array( 'wp_woocommerce_session_x' => '1' ) ) );
check( 'post password cookie not eligible', '' === gend_society_static_request_eligible( $srv, array(), array( 'wp-postpass_abc' => '1' ) ) );
foreach ( array( '/wp-admin/', '/wp-login.php', '/wp-json/x', '/feed/', '/x.php', '/sitemap.xml', '/blog/wp-content/x' ) as $p ) {
	check( 'path not eligible ' . $p, '' === gend_society_static_request_eligible( array( 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $p ), array(), array() ) );
}

/* ---- bundles ---- */
$kp  = sodium_crypto_sign_keypair();
$pub = base64_encode( sodium_crypto_sign_publickey( $kp ) );
$mk  = static function ( array $entries, ?array $build_json = null, string $build = '20261226T120000-ab12' ) {
	$f   = tempnam( sys_get_temp_dir(), 'gsz' );
	$zip = new ZipArchive();
	$zip->open( $f, ZipArchive::OVERWRITE );
	$key = gend_society_static_path_key( '/about/' );
	$bj  = $build_json ?? array(
		'build' => $build,
		'pages' => array( array( 'path' => '/about/', 'key' => $key ) ),
	);
	$zip->addFromString( 'build.json', json_encode( $bj ) );
	foreach ( $entries as $name => $data ) {
		$zip->addFromString( $name, $data );
	}
	$zip->close();
	return $f;
};
$key   = gend_society_static_path_key( '/about/' );
$good  = array(
	'pages/d/' . $key . '.html'   => '<!DOCTYPE html><html><head><link rel="stylesheet" href="__GEND_STATIC_ASSETS__/0123456789abcdef.css"></head><body>About</body></html>',
	'pages/m/' . $key . '.html'   => '<!DOCTYPE html><html><body>About m</body></html>',
	'assets/0123456789abcdef.css' => 'body{color:red}',
);
$sign  = static function ( string $file, string $build, int $created, string $inst ) use ( $kp ) {
	$m              = array(
		'build'      => $build,
		'sha256'     => hash_file( 'sha256', $file ),
		'size'       => filesize( $file ),
		'created_at' => $created,
	);
	$m['signature'] = base64_encode( sodium_crypto_sign_detached( gend_society_static_signed_message( $inst, $m ), sodium_crypto_sign_secretkey( $kp ) ) );
	return $m;
};
$t0 = time();
$z  = $mk( $good );
$m  = $sign( $z, '20261226T120000-ab12', $t0, $install );
check( 'bundle signature verifies', true === gend_society_static_verify_manifest( $z, $m, $pub, $install, 0, $t0 ) );
check( 'bundle for another install refused', is_wp_error( gend_society_static_verify_manifest( $z, $m, $pub, 'another-install', 0, $t0 ) ) );
check( 'bundle older than live refused (no rollback)', is_wp_error( gend_society_static_verify_manifest( $z, $m, $pub, $install, $t0, $t0 ) ) );
check( 'bundle too old refused', is_wp_error( gend_society_static_verify_manifest( $z, $m, $pub, $install, 0, $t0 + 21 * 3600 ) ) );
$m2           = $m;
$m2['sha256'] = str_repeat( 'a', 64 );
check( 'bundle sha256 mismatch refused', is_wp_error( gend_society_static_verify_manifest( $z, $m2, $pub, $install, 0, $t0 ) ) );
$m3           = $m;
$m3['size']   = $m['size'] + 1;
check( 'bundle size mismatch refused', is_wp_error( gend_society_static_verify_manifest( $z, $m3, $pub, $install, 0, $t0 ) ) );
$other = sodium_crypto_sign_keypair();
check( 'bundle signed by another key refused', is_wp_error( gend_society_static_verify_manifest( $z, $m, base64_encode( sodium_crypto_sign_publickey( $other ) ), $install, 0, $t0 ) ) );
$m4          = $m;
$m4['build'] = '../../evil';
check( 'bundle build id pattern', is_wp_error( gend_society_static_verify_manifest( $z, $m4, $pub, $install, 0, $t0 ) ) );

$base = gend_society_static_base_dir();
check( 'base dir made with .htaccess', '' !== $base && is_file( $base . '/.htaccess' ) );
$r = gend_society_static_unpack( $z, $base, '20261226T120000-ab12', 'https://example.test/wp-content/uploads/gend-static/20261226T120000-ab12/assets/' );
check( 'good bundle unpacks', is_array( $r ) && 1 === $r['pages'] );
$html = is_array( $r ) ? (string) file_get_contents( $r['dir'] . '/pages/d/' . $key . '.html' ) : '';
check( 'asset placeholder rewritten', false !== strpos( $html, 'https://example.test/wp-content/uploads/gend-static/20261226T120000-ab12/assets/0123456789abcdef.css' ) );
check( 'file_for finds desktop copy', is_array( $r ) && '' !== gend_society_static_file_for( array( 'dir' => $r['dir'] ), '/about/', false ) );
check( 'file_for finds mobile copy', is_array( $r ) && '' !== gend_society_static_file_for( array( 'dir' => $r['dir'] ), '/about/', true ) );
check( 'file_for misses unbuilt path', is_array( $r ) && '' === gend_society_static_file_for( array( 'dir' => $r['dir'] ), '/contact/', false ) );
check( 'file_for skips stale path', is_array( $r ) && '' === gend_society_static_file_for( array( 'dir' => $r['dir'], 'stale' => array( $key => true ) ), '/about/', false ) );
check( 'file_for skips everything when stale_all', is_array( $r ) && '' === gend_society_static_file_for( array( 'dir' => $r['dir'], 'stale_all' => true ), '/about/', false ) );

$bad_cases = array(
	'traversal name'        => $good + array( '../evil.php' => '<?php echo 1;' ),
	'php file'              => $good + array( 'pages/d/' . str_repeat( 'a', 32 ) . '.php' => '<?php echo 1;' ),
	'nested traversal'      => $good + array( 'pages/d/../../x.html' => 'x' ),
	'other folder'          => $good + array( 'wp-config.html' => 'x' ),
	'htaccess'              => $good + array( 'assets/.htaccess' => 'x' ),
	'php inside html'       => array_merge( $good, array( 'pages/m/' . $key . '.html' => '<html><?php system("id"); ?></html>' ) ),
	'oversize entry'        => array_merge( $good, array( 'assets/0123456789abcdef.css' => str_repeat( 'a', GEND_SOCIETY_STATIC_MAX_ENTRY + 1 ) ) ),
);
foreach ( $bad_cases as $label => $entries ) {
	$zb = $mk( $entries, null, '20261226T120001-ab12' );
	$rb = gend_society_static_unpack( $zb, $base, '20261226T120001-ab12', 'https://x/' );
	check( 'unpack refuses ' . $label, is_wp_error( $rb ) && ! is_dir( $base . '/20261226T120001-ab12' ) );
	@unlink( $zb );
}
$zb = $mk( $good, array( 'build' => '20261226T120002-ab12', 'pages' => array( array( 'path' => '/contact/', 'key' => $key ) ) ), '20261226T120002-ab12' );
check( 'unpack refuses page row whose key does not match its path', is_wp_error( gend_society_static_unpack( $zb, $base, '20261226T120002-ab12', 'https://x/' ) ) );
@unlink( $zb );
$zb = $mk( $good, array( 'build' => 'something-else', 'pages' => array() ), '20261226T120003-ab12' );
check( 'unpack refuses build.json for another build', is_wp_error( gend_society_static_unpack( $zb, $base, '20261226T120003-ab12', 'https://x/' ) ) );
@unlink( $zb );
check( 'no temp folders left behind', array() === glob( $base . '/.*.tmp', GLOB_ONLYDIR ) );

/* ---- drop-in ---- */
check( 'drop-in source lints as PHP with our mark', false !== strpos( gend_society_static_dropin_source(), GEND_SOCIETY_STATIC_DROPIN_MARK ) );

gend_society_static_rmdir( $base . '/20261226T120000-ab12' );
check( 'rmdir removed the build', ! is_dir( $base . '/20261226T120000-ab12' ) );
check( 'rmdir refuses a folder outside uploads/gend-static', ( static function () {
	$outside = sys_get_temp_dir() . '/gs-static-outside-' . bin2hex( random_bytes( 3 ) );
	@mkdir( $outside );
	gend_society_static_rmdir( $outside );
	$still = is_dir( $outside );
	@rmdir( $outside );
	return $still;
} )() );
@unlink( $z );

echo "\n" . ( $n - $fails ) . '/' . $n . " passed\n";
exit( $fails ? 1 : 0 );
