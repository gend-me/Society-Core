<?php
/**
 * Interop: does the GenD Society plugin accept what the Plan D builder made?
 *   php interop.php <plugin dir> <zip> <build> <install_id> <site secret> <X-GenD-Static header>
 * Signs the zip the way the hub does (Ed25519 over gend-static-bundle|v1|...), with a throwaway key.
 */
// phpcs:ignoreFile
[, $plugin, $zip, $build, $install, $secret, $header] = $argv;
define( 'ABSPATH', __DIR__ . '/' );
define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/gs-interop-mu' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
$GLOBALS['o']  = array( 'gend_society_static_secret' => $secret, 'gend_society_install_id' => $install );
$GLOBALS['up'] = sys_get_temp_dir() . '/gs-interop-up-' . bin2hex( random_bytes( 3 ) );
@mkdir( $GLOBALS['up'], 0777, true );
class WP_Error { public $c, $m; function __construct( $c = '', $m = '' ) { $this->c = $c; $this->m = $m; } function get_error_message() { return $this->m; } function get_error_code() { return $this->c; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function __( $s ) { return $s; }
function apply_filters( $h, $v ) { return $v; }
function add_action() {}
function add_filter() {}
function is_admin() { return false; }
function is_multisite() { return false; }
function get_option( $k, $d = false ) { return $GLOBALS['o'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['o'][ $k ] = $v; }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['up'], 'baseurl' => 'https://member.example/wp-content/uploads', 'error' => false ); }
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function wp_mkdir_p( $d ) { return is_dir( $d ) || @mkdir( $d, 0777, true ); }
function wp_generate_password( $n ) { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); }
function wp_delete_file( $f ) { @unlink( $f ); }
function wp_normalize_path( $p ) { return str_replace( '\\', '/', $p ); }
function plugin_basename( $f ) { return 'gend-society/gend-society.php'; }
$_SERVER['HTTP_X_GEND_STATIC'] = $header;
require $plugin . '/inc/static-pages.php';

echo gend_society_static_verify_header( $header, 'render' ) ? "HEADER OK\n" : "HEADER BAD\n";
$kp = sodium_crypto_sign_keypair();
$m  = array( 'build' => $build, 'sha256' => hash_file( 'sha256', $zip ), 'size' => filesize( $zip ), 'created_at' => time() );
$m['signature'] = base64_encode( sodium_crypto_sign_detached( gend_society_static_signed_message( $install, $m ), sodium_crypto_sign_secretkey( $kp ) ) );
$pub = base64_encode( sodium_crypto_sign_publickey( $kp ) );
$ok  = gend_society_static_verify_manifest( $zip, $m, $pub, $install, 0, time() );
echo true === $ok ? "VERIFY OK\n" : 'VERIFY BAD ' . $ok->get_error_message() . "\n";
$base = gend_society_static_base_dir();
$r    = gend_society_static_unpack( $zip, $base, $build, 'https://member.example/wp-content/uploads/gend-static/' . $build . '/assets/' );
echo is_array( $r ) ? 'UNPACK OK ' . $r['pages'] . "\n" : 'UNPACK BAD ' . $r->get_error_message() . "\n";
$t = $zip . '.t';
$b = file_get_contents( $zip );
$b[ intdiv( strlen( $b ), 2 ) ] = chr( ord( $b[ intdiv( strlen( $b ), 2 ) ] ) ^ 1 );
file_put_contents( $t, $b );
echo is_wp_error( gend_society_static_verify_manifest( $t, $m, $pub, $install, 0, time() ) ) ? "TAMPER REFUSED\n" : "TAMPER ACCEPTED\n";
@unlink( $t );
if ( is_array( $r ) ) {
	$f = gend_society_static_file_for( array( 'dir' => $r['dir'] ), '/about/', true );
	echo '' !== $f && false !== strpos( (string) file_get_contents( $f ), 'gend-static/' . $build . '/assets/' ) ? "SERVE FILE OK\n" : "SERVE FILE MISSING\n";
}
