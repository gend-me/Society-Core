<?php
/**
 * Fast pages (inc/static-pages.php, inc/static-serve.php, inc/static-transform.php): unit checks without WordPress.
 *
 *   php tests/static-pages/run.php      (PHP 8.1+; exit 1 on any failure)
 *
 * Covers the security-relevant pure parts: path keys, the render HMAC header, the guest/request rules, the file
 * writer's allow-list (no traversal, no PHP), build folder removal, serving rules (stale, nonce age, variants), the
 * render checks, the exclusion reasons, and the CSS/script transform. Never touches a database or the network.
 *
 * @package gend-society
 */

// phpcs:ignoreFile -- test harness with minimal WordPress stubs.

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPINC', 'wp-includes' );
define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/gs-static-test-mu-' . bin2hex( random_bytes( 3 ) ) );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'GEND_SOCIETY_FILE', dirname( __DIR__, 2 ) . '/gend-society.php' ); // the plugin's main file (the free build names it gend-app.php)

$GLOBALS['gs_test_options'] = array();
$GLOBALS['gs_test_site']    = array();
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
function register_deactivation_hook() {}
function is_admin() { return false; }
function is_multisite() { return false; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['gs_test_options'] ) ? $GLOBALS['gs_test_options'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['gs_test_options'][ $k ] = $v; return true; }
function add_option( $k, $v ) { if ( array_key_exists( $k, $GLOBALS['gs_test_options'] ) ) { return false; } $GLOBALS['gs_test_options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['gs_test_options'][ $k ] ); }
function get_site_option( $k, $d = false ) { return $GLOBALS['gs_test_site'][ $k ] ?? $d; }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['gs_test_upload'], 'baseurl' => 'https://example.test/wp-content/uploads', 'error' => false ); }
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function untrailingslashit( $s ) { return rtrim( $s, '/\\' ); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || @mkdir( $d, 0777, true ); }
function wp_generate_password( $n ) { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); }
function wp_delete_file( $f ) { @unlink( $f ); }
function wp_normalize_path( $p ) { return str_replace( '\\', '/', $p ); }
function plugin_basename( $f ) { return 'gend-society/gend-society.php'; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_salt( $s ) { return 'test-auth-key-and-salt-' . $s . '-0123456789abcdef0123456789abcdef'; }

// The render's cache-busting arg is stripped when the module loads.
$_SERVER['HTTP_X_GEND_STATIC_RENDER'] = 'v1.x';
$_SERVER['REQUEST_URI']               = '/about/?gs_static_render=123&utm_source=x';
$_SERVER['QUERY_STRING']              = 'gs_static_render=123&utm_source=x';
$_GET                                 = array( 'gs_static_render' => '123', 'utm_source' => 'x' );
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

check( 'render arg removed from $_GET', ! isset( $_GET['gs_static_render'] ) && isset( $_GET['utm_source'] ) );
check( 'render arg removed from REQUEST_URI', '/about/?utm_source=x' === $_SERVER['REQUEST_URI'] );
check( 'render arg removed from QUERY_STRING', 'utm_source=x' === $_SERVER['QUERY_STRING'] );
unset( $_SERVER['HTTP_X_GEND_STATIC_RENDER'] );

/* ---- path keys ---- */
check( 'key of /about/ is 32 hex', 1 === preg_match( '/^[0-9a-f]{32}$/', gend_society_static_path_key( '/about/' ) ) );
check( 'non-ASCII path gets a hashed key', 1 === preg_match( '/^[0-9a-f]{32}$/', gend_society_static_path_key( '/caf%C3%A9/' ) ) );
foreach ( array( '', 'about/', '/a/../b/', '//evil.test/', "/a\0b/", '/a b/', '/a\\b/' ) as $bad ) {
	check( 'key refuses ' . json_encode( $bad ), '' === gend_society_static_path_key( $bad ) );
}

/* ---- render header (HMAC, 5 minutes, bound to the path) ---- */
$key = gend_society_static_render_key();
$now = 1798000000;
$hv  = static function ( string $path, int $t ) use ( $key ) {
	return 'v1.' . $t . '.' . gend_society_static_render_sig( $key, $t, $path );
};
check( 'render key derived from wp_salt (64 hex)', 1 === preg_match( '/^[0-9a-f]{64}$/', $key ) );
check( 'render header verifies', gend_society_static_verify_render( $hv( '/about/', $now ), '/about/', $key, $now ) );
check( 'render header within 300 s', gend_society_static_verify_render( $hv( '/about/', $now - 290 ), '/about/', $key, $now ) );
check( 'render header refused after 5 minutes', ! gend_society_static_verify_render( $hv( '/about/', $now - 301 ), '/about/', $key, $now ) );
check( 'render header refused from the future', ! gend_society_static_verify_render( $hv( '/about/', $now + 301 ), '/about/', $key, $now ) );
check( 'render header bound to the path', ! gend_society_static_verify_render( $hv( '/about/', $now ), '/contact/', $key, $now ) );
check( 'render header refused with another key', ! gend_society_static_verify_render( $hv( '/about/', $now ), '/about/', str_repeat( 'a', 64 ), $now ) );
$tam = $hv( '/about/', $now );
$tam[ strlen( $tam ) - 1 ] = '0' === $tam[ strlen( $tam ) - 1 ] ? '1' : '0';
check( 'tampered render header refused', ! gend_society_static_verify_render( $tam, '/about/', $key, $now ) );
check( 'garbage render header refused', ! gend_society_static_verify_render( 'v2.' . $now . '.' . str_repeat( 'a', 64 ), '/about/', $key, $now ) );
check( 'empty key never verifies', ! gend_society_static_verify_render( $hv( '/about/', $now ), '/about/', '', $now ) );

/* ---- guest request rules ---- */
$ua  = array( 'HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/130' );
$req = static function ( array $server = array(), array $get = array(), array $cookies = array() ) use ( $ua ) {
	return gend_society_static_request_eligible( array_merge( array( 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/about/' ), $ua, $server ), $get, $cookies );
};
check( 'guest GET eligible', '/about/' === $req() );
check( 'HEAD eligible', '/about/' === $req( array( 'REQUEST_METHOD' => 'HEAD' ) ) );
check( 'POST not eligible', '' === $req( array( 'REQUEST_METHOD' => 'POST' ) ) );
check( 'utm_* and fbclid ignored', '/about/' === $req( array(), array( 'utm_source' => 'x', 'fbclid' => 'y' ) ) );
check( 'other query not eligible', '' === $req( array(), array( 's' => 'x' ) ) );
check( 'logged-in cookie not eligible', '' === $req( array(), array(), array( 'wordpress_logged_in_abc' => '1' ) ) );
check( 'cart cookie not eligible', '' === $req( array(), array(), array( 'woocommerce_items_in_cart' => '1' ) ) );
check( 'comment author cookie not eligible', '' === $req( array(), array(), array( 'comment_author_abc' => 'x' ) ) );
check( 'post password cookie not eligible', '' === $req( array(), array(), array( 'wp-postpass_abc' => 'x' ) ) );
check( 'unrelated cookie eligible', '/about/' === $req( array(), array(), array( '_ga' => 'x' ) ) );
check( 'consent without click id not eligible', '' === $req( array(), array(), array( 'gm_consent' => 'a1m1' ) ) );
check( 'render header never served static', '' === $req( array( 'HTTP_X_GEND_STATIC_RENDER' => 'anything' ) ) );
check( 'X-BM-Static never served static', '' === $req( array( 'HTTP_X_BM_STATIC' => '1' ) ) );
check( 'AI crawler not served static', '' === $req( array( 'HTTP_USER_AGENT' => 'Mozilla/5.0 GPTBot/1.0' ) ) );
check( 'empty user agent not served static', '' === gend_society_static_request_eligible( array( 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/' ), array(), array() ) );
foreach ( array( '/wp-admin/', '/wp-login.php', '/wp-json/x', '/x.php', '/sitemap.xml', '/feed/', '/a/feed' ) as $p ) {
	check( 'path ' . $p . ' not eligible', '' === $req( array( 'REQUEST_URI' => $p ) ) );
}
check( 'mobile UA detected', gend_society_static_is_mobile( array( 'HTTP_USER_AGENT' => 'Mozilla/5.0 (Linux; Android 14) Mobile' ) ) );
check( 'client hint ?0 = desktop', ! gend_society_static_is_mobile( array( 'HTTP_SEC_CH_UA_MOBILE' => '?0', 'HTTP_USER_AGENT' => 'Android' ) ) );

/* ---- writer allow-list ---- */
$base  = gend_society_static_base_dir();
$build = gend_society_static_new_build_id();
$bdir  = $base . '/' . $build;
$k     = gend_society_static_path_key( '/about/' );
check( 'base dir made with deny .htaccess', '' !== $base && false !== strpos( (string) file_get_contents( $base . '/.htaccess' ), 'php' ) );
check( 'build id shape', gend_society_static_valid_build_id( $build ) && ! gend_society_static_valid_build_id( '../x' ) && ! gend_society_static_valid_build_id( 'b1-x' ) );
check( 'writes a page', gend_society_static_write( $bdir, 'pages/d/' . $k . '.html', '<html>ok</html>' ) && is_file( $bdir . '/pages/d/' . $k . '.html' ) );
check( 'writes an asset', gend_society_static_write( $bdir, 'assets/0123456789abcdef.css', 'a{}' ) );
foreach ( array( '../x.html', 'pages/d/../../x.html', 'pages/d/' . $k . '.php', 'pages/x/' . $k . '.html', 'assets/x.php', 'assets/0123456789abcdef.css.php', 'evil.php', '.htaccess', 'pages/d/' . $k . '.html/../../a' ) as $bad ) {
	check( 'writer refuses ' . $bad, ! gend_society_static_write( $bdir, $bad, 'x' ) );
}
check( 'writer refuses PHP in content', ! gend_society_static_write( $bdir, 'pages/m/' . $k . '.html', '<html><?php echo 1; ?></html>' ) );
check( 'writer refuses short open tag', ! gend_society_static_write( $bdir, 'pages/m/' . $k . '.html', '<?= 1 ?>' ) );
check( 'writer refuses a folder that is not a build', ! gend_society_static_write( $base . '/notabuild', 'pages/d/' . $k . '.html', 'x' ) );
$php_files = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	if ( preg_match( '/\.(php|phtml|phar)$/i', $f->getFilename() ) ) {
		$php_files[] = $f->getPathname();
	}
}
check( 'no PHP file anywhere under uploads/gend-static', array() === $php_files );

/* ---- serving rules ---- */
update_option( 'gend_society_static_live', array( 'on' => true, 'build' => $build, 'dir' => $bdir, 'created_at' => time(), 'variants' => 1 ) );
$live = gend_society_static_live();
check( 'live record serves', is_array( $live ) );
check( 'file for /about/', $bdir . '/pages/d/' . $k . '.html' === gend_society_static_file_for( $live, '/about/', false ) );
check( 'one variant: mobile gets the desktop copy', $bdir . '/pages/d/' . $k . '.html' === gend_society_static_file_for( $live, '/about/', true ) );
check( 'unknown path falls through', '' === gend_society_static_file_for( $live, '/nope/', false ) );
check( 'stale path falls through', '' === gend_society_static_file_for( array_merge( $live, array( 'stale' => array( $k => true ) ) ), '/about/', false ) );
check( 'two variants: mobile without m copy falls through', '' === gend_society_static_file_for( array_merge( $live, array( 'variants' => 2 ) ), '/about/', true ) );
gend_society_static_write( $bdir, 'pages/m/' . $k . '.html', '<html>m</html>' );
check( 'two variants: mobile copy', $bdir . '/pages/m/' . $k . '.html' === gend_society_static_file_for( array_merge( $live, array( 'variants' => 2 ) ), '/about/', true ) );
$kn = gend_society_static_path_key( '/form/' );
gend_society_static_write( $bdir, 'pages/d/' . $kn . '.n.html', '<html>nonce</html>' );
check( 'fresh nonce page served', '' !== gend_society_static_file_for( $live, '/form/', false ) );
check( 'nonce page older than 10 h falls through', '' === gend_society_static_file_for( $live, '/form/', false, time() + 10 * 3600 + 5 ) );
update_option( 'gend_society_static_live', array_merge( $live, array( 'stale_all' => true ) ) );
check( 'stale_all stops serving', null === gend_society_static_live() );
update_option( 'gend_society_static_live', array_merge( $live, array( 'paused' => true ) ) );
check( 'paused stops serving', null === gend_society_static_live() );
update_option( 'gend_society_static_live', array_merge( $live, array( 'created_at' => time() - 9 * 86400 ) ) );
check( 'build older than 8 days stops serving', null === gend_society_static_live() );
update_option( 'gend_society_static_live', $live );

/* ---- removal and cleanup ---- */
$old  = 'b20200101000000-aaaaaa';
$prev = 'b20200102000000-bbbbbb';
foreach ( array( $old, $prev ) as $b ) {
	gend_society_static_write( $base . '/' . $b, 'build.json', '{}' );
}
@mkdir( $base . '/keepme' );
gend_society_static_cleanup( array( $build, $prev ) );
check( 'cleanup removes old builds', ! is_dir( $base . '/' . $old ) );
check( 'cleanup keeps live and previous', is_dir( $bdir ) && is_dir( $base . '/' . $prev ) );
check( 'cleanup leaves folders that are not builds', is_dir( $base . '/keepme' ) );
gend_society_static_rmdir( $base . '/keepme' );
check( 'rmdir refuses a non-build folder', is_dir( $base . '/keepme' ) );
$outside = sys_get_temp_dir() . '/b20200101000000-cccccc';
@mkdir( $outside );
gend_society_static_rmdir( $outside );
check( 'rmdir refuses a build-named folder outside uploads/gend-static', is_dir( $outside ) );
@rmdir( $outside );
gend_society_static_remove_path( $bdir, $kn );
check( 'remove_path deletes nonce copy', ! is_file( $bdir . '/pages/d/' . $kn . '.n.html' ) );

/* ---- render checks ---- */
$okh  = array( 'x-gend-static-render' => 'ok', 'content-type' => 'text/html; charset=UTF-8' );
$page = '<!doctype html><html><head><title>x</title></head><body>hi</body></html>';
check( 'good render accepted', '' === gend_society_static_check_response( 200, $okh, $page ) );
check( '404 refused', '' !== gend_society_static_check_response( 404, $okh, $page ) );
check( 'redirect refused', 'redirects elsewhere' === gend_society_static_check_response( 301, $okh, $page ) );
check( 'unverified render refused (cache answered)', '' !== gend_society_static_check_response( 200, array( 'content-type' => 'text/html' ), $page ) );
check( 'cookie-setting page refused', 'sets a cookie for guests' === gend_society_static_check_response( 200, $okh + array( 'set-cookie' => array( 'PHPSESSID=1' ) ), $page ) );
check( 'private page refused', '' !== gend_society_static_check_response( 200, $okh + array( 'cache-control' => 'no-cache, must-revalidate, max-age=0, no-store, private' ), $page ) );
check( 'non-HTML refused', '' !== gend_society_static_check_response( 200, array( 'x-gend-static-render' => 'ok', 'content-type' => 'application/json' ), $page ) );
check( 'incomplete page refused', '' !== gend_society_static_check_response( 200, $okh, '<html><body>cut' ) );
check( 'PHP tags refused', '' !== gend_society_static_check_response( 200, $okh, '<html><?php x(); ?></html>' ) );
check( 'noindex page refused', 'noindex' === gend_society_static_check_response( 200, $okh, '<html><head><meta name="robots" content="noindex, nofollow"></head></html>' ) );
check( 'index robots meta accepted', '' === gend_society_static_check_response( 200, $okh, '<html><head><meta name="robots" content="max-image-preview:large"></head></html>' ) );

/* ---- exclusion reasons ---- */
$pre = array( '/cart', '/login' );
$sc  = array( 'woocommerce_checkout', 'wp:woocommerce/cart' );
check( 'clean page builds', '' === gend_society_static_exclusion_reason( '/about/', 'Hello', false, false, $pre, $sc ) );
check( 'shop page excluded', '' !== gend_society_static_exclusion_reason( '/basket/', '', false, true, $pre, $sc ) );
check( 'login path excluded', '' !== gend_society_static_exclusion_reason( '/login/', '', false, false, $pre, $sc ) );
check( 'prefix matches whole segments only', '' === gend_society_static_exclusion_reason( '/login-tips/', '', false, false, $pre, $sc ) && '' !== gend_society_static_exclusion_reason( '/login', '', false, false, $pre, $sc ) && '' !== gend_society_static_exclusion_reason( '/cart/x/', '', false, false, $pre, $sc ) );
check( 'prefix ending in a dash matches anything after it', '' !== gend_society_static_exclusion_reason( '/wp-signup.html', '', false, false, array( '/wp-' ), $sc ) );
check( 'SEO noindex excluded', 'noindex' === gend_society_static_exclusion_reason( '/a/', '', true, false, $pre, $sc ) );
check( 'personal shortcode excluded', '' !== gend_society_static_exclusion_reason( '/a/', 'x [woocommerce_checkout] y', false, false, $pre, $sc ) );
check( 'personal block excluded', '' !== gend_society_static_exclusion_reason( '/a/', '<!-- wp:woocommerce/cart -->', false, false, $pre, $sc ) );
check( 'similar shortcode name not excluded', '' === gend_society_static_exclusion_reason( '/a/', '[woocommerce_checkout_extra]', false, false, $pre, $sc ) );

/* ---- transform ---- */
$root = sys_get_temp_dir() . '/gs-static-test-site-' . bin2hex( random_bytes( 3 ) );
@mkdir( $root . '/wp-content/themes/t/css', 0777, true );
@mkdir( $root . '/wp-includes/css', 0777, true );
file_put_contents( $root . '/wp-content/themes/t/css/a.css', "/* c */\n.a { color : red ; background: url(../img/a.png) }\n.s::before{content:\"  /* keep */  \"}\n" );
file_put_contents( $root . '/wp-content/themes/t/css/b.css', "@charset \"UTF-8\";\n.b  >  .c { margin: 0 auto; }\na :hover { x: calc(1px + 2px) }\n.d{background:url('data:image/png;base64,AAA=')}\n" );
file_put_contents( $root . '/wp-content/themes/t/css/imp.css', "@import url(x.css);\n.i{}" );
file_put_contents( $root . '/wp-includes/css/blocks.css', str_repeat( ".blk{padding:1px}\n", 900 ) );
file_put_contents( $root . '/wp-content/secret.php', '<?php // not css' );
$ctx = array(
	'host'       => 'example.test',
	'roots'      => array( '/wp-content/' => $root . '/wp-content', '/wp-includes/' => $root . '/wp-includes', '/' => $root ),
	'assets_url' => 'https://example.test/wp-content/uploads/gend-static/' . $build . '/assets',
	'inline_max' => 2048,
	'defer_js'   => false,
);
$html = '<html><head>'
	. '<link rel="stylesheet" id="a-css" href="https://example.test/wp-content/themes/t/css/a.css?' . 'ver=1" media="all" />' . "\n"
	. "<link rel='stylesheet' href='/wp-content/themes/t/css/b.css' />\n"
	. '<style id="inline">.x{}</style>'
	. '<link rel="stylesheet" href="/wp-includes/css/blocks.css">'
	. '<link rel="stylesheet" href="https://cdn.other.test/x.css">'
	. '<link rel="stylesheet" href="/wp-content/themes/t/css/imp.css">'
	. '<link rel="stylesheet" href="/wp-content/themes/t/css/a.css" media="print">'
	. '<link rel="stylesheet" href="/wp-content/../wp-content/themes/t/css/a.css">'
	. '<link rel="stylesheet" href="/wp-content/secret.php">'
	. '<noscript><link rel="stylesheet" href="/wp-content/themes/t/css/a.css"></noscript>'
	. '<!-- <link rel="stylesheet" href="/wp-content/themes/t/css/b.css"> -->'
	. '<script type="application/json" id="cfg">{"nonce":"abcdef0123","a":1}</script>'
	. '</head><body>x</body></html>';
$t = gend_society_static_transform( $html, $ctx );
$o = $t['html'];
check( 'adjacent same-origin CSS combined into one inline block', 1 === substr_count( $o, '<style id="gs-static-' ) && false === strpos( $o, 'id="a-css"' ) );
check( 'combined CSS keeps order a then b', strpos( $o, '.a{' ) < strpos( $o, '.b>.c{' ) );
check( 'url() made root-relative', false !== strpos( $o, 'url(/wp-content/themes/t/img/a.png)' ) );
check( 'data: url untouched', false !== strpos( $o, "url('data:image/png;base64,AAA=')" ) );
check( 'comments dropped, strings kept', false === strpos( $o, '/* c */' ) && false !== strpos( $o, '"  /* keep */  "' ) );
check( 'space before :hover kept', false !== strpos( $o, 'a :hover{' ) );
check( 'calc spaces kept', false !== strpos( $o, 'calc(1px + 2px)' ) );
check( '@charset removed', false === stripos( $o, '@charset' ) );
check( 'inline <style> between runs untouched', false !== strpos( $o, '<style id="inline">.x{}</style>' ) );
check( 'large run written as hashed asset file', 1 === count( $t['assets'] ) && 1 === preg_match( '/^[0-9a-f]{16}\.css$/', (string) array_key_first( $t['assets'] ) ) );
check( 'asset link points at the build assets', false !== strpos( $o, '/gend-static/' . $build . '/assets/' . array_key_first( $t['assets'] ) ) );
check( 'cross-origin CSS untouched', false !== strpos( $o, 'https://cdn.other.test/x.css' ) );
check( '@import CSS untouched', false !== strpos( $o, 'imp.css' ) );
check( 'print CSS untouched', false !== strpos( $o, 'media="print"' ) );
check( 'traversal href untouched', false !== strpos( $o, '/wp-content/../wp-content/' ) );
check( '.php stylesheet never read', false !== strpos( $o, 'secret.php' ) && false === strpos( $o, 'not css' ) );
check( 'noscript link untouched', false !== strpos( $o, '<noscript><link rel="stylesheet" href="/wp-content/themes/t/css/a.css"></noscript>' ) );
check( 'commented link untouched', false !== strpos( $o, '<!-- <link rel="stylesheet" href="/wp-content/themes/t/css/b.css"> -->' ) );
check( 'inline JSON untouched', false !== strpos( $o, '<script type="application/json" id="cfg">{"nonce":"abcdef0123","a":1}</script>' ) );
$t2 = gend_society_static_transform( $html, $ctx );
check( 'same CSS gives the same asset name (dedupe across pages)', array_keys( $t['assets'] ) === array_keys( $t2['assets'] ) );
check( 'local css file lookup refuses traversal', '' === gend_society_static_local_css_file( '/wp-content/../../etc/x.css', $ctx['roots'] ) );
check( 'resolve path', '/wp-content/themes/t/img/a.png?' . 'v=1' === gend_society_static_resolve_path( '/wp-content/themes/t/css/', '../img/a.png?' . 'v=1' ) );
check( 'minify string with brace', '.a{content:"}; {"}' === gend_society_static_minify_css( ".a { content: \"}; {\" ; }" ) );

$js = '<html><head>'
	. '<script src="/wp-includes/js/jquery/jquery.min.js" id="jquery-core-js"></script>'
	. '<script src="/wp-content/plugins/p/early.js"></script>'
	. '<script>var cfg = 1;</script>'
	. '</head><body>'
	. '<script src="/wp-content/plugins/p/late.js"></script>'
	. '<script src="https://cdn.other.test/x.js"></script>'
	. '<script type="module" src="/wp-content/m.js"></script>'
	. '<script async src="/wp-content/a.js"></script>'
	. '<script type="application/ld+json">{"@type":"Thing"}</script>'
	. '<!-- <script>later()</script> -->'
	. '<script src="/wp-content/plugins/p/last.js" id="last-js"></script>'
	. '</body></html>';
$off = gend_society_static_transform( $js, $ctx );
check( 'scripts untouched when the switch is off', $js === $off['html'] );
$on  = gend_society_static_transform( $js, array_merge( $ctx, array( 'defer_js' => true ) ) );
$oj  = $on['html'];
check( 'script after the last inline script deferred', false !== strpos( $oj, 'late.js" defer>' ) && false !== strpos( $oj, 'last.js" id="last-js" defer>' ) );
check( 'script before an inline script not deferred', false !== strpos( $oj, 'early.js"></script>' ) );
check( 'jQuery never deferred', false !== strpos( $oj, 'id="jquery-core-js"></script>' ) );
check( 'cross-origin script not deferred', false !== strpos( $oj, 'cdn.other.test/x.js"></script>' ) );
check( 'module and async left alone', false !== strpos( $oj, 'type="module" src="/wp-content/m.js"></script>' ) && false !== strpos( $oj, '<script async src="/wp-content/a.js"></script>' ) );
check( 'commented inline script ignored', 2 === $on['stats']['deferred'] );
check( 'JSON-LD untouched', false !== strpos( $oj, '<script type="application/ld+json">{"@type":"Thing"}</script>' ) );

/* ---- page facts ---- */
check( 'nonce detected (input)', gend_society_static_has_nonce( '<input type="hidden" name="_wpnonce" value="a1b2c3d4e5" />' ) );
check( 'nonce detected (JSON)', gend_society_static_has_nonce( 'var x = {"restNonce":"a1b2c3d4e5"};' ) );
check( 'no nonce on a plain page', ! gend_society_static_has_nonce( $page ) );
check( 'same view compares equal across nonces/comments', gend_society_static_normalize_for_compare( "<p>a</p><!-- t1 --> n=a1b2c3d4e5" ) === gend_society_static_normalize_for_compare( "<p>a</p>\n<!-- t2 --> n=ffffffffff" ) );
check( 'different views compare different', gend_society_static_normalize_for_compare( '<nav class="mobile">' ) !== gend_society_static_normalize_for_compare( '<nav class="desktop">' ) );

/* ---- drop-in ---- */
$src = gend_society_static_dropin_source();
check( 'drop-in carries the mark', false !== strpos( $src, GEND_SOCIETY_STATIC_DROPIN_MARK ) );
check( 'drop-in is inert unless the plugin is active', false !== strpos( $src, "get_option( 'active_plugins'" ) );
check( 'drop-in lints as PHP', false !== strpos( $src, '<?php' ) && false === strpos( $src, 'secret' ) );
check( 'drop-in written', gend_society_static_dropin_sync( true ) && is_file( gend_society_static_dropin_path() ) );
check( 'drop-in removed', gend_society_static_dropin_sync( false ) && ! is_file( gend_society_static_dropin_path() ) );
file_put_contents( gend_society_static_dropin_path(), "<?php // someone else's file\n" );
check( 'foreign file with our name never overwritten', ! gend_society_static_dropin_sync( true ) && false !== strpos( (string) file_get_contents( gend_society_static_dropin_path() ), 'someone else' ) );
gend_society_static_dropin_sync( false );
check( 'foreign file with our name never removed', is_file( gend_society_static_dropin_path() ) );
@unlink( gend_society_static_dropin_path() );

/* ---- page selection (owner decision 2026-12-26) ---- */
$items = array(
	array( 'key' => 'home', 'type' => 'home', 'reason' => '' ),
	array( 'key' => 'p2', 'type' => 'page', 'reason' => '' ),
	array( 'key' => 'p3', 'type' => 'page', 'reason' => 'cart, checkout or account page' ),
	array( 'key' => 'p4', 'type' => 'post', 'reason' => '' ),
	array( 'key' => 'p5', 'type' => 'product', 'reason' => '' ),
);
check( 'default selection: home + published pages, no posts, no excluded', array( 'home' => 1, 'p2' => 1 ) === gend_society_static_default_selection( $items ) );
check( 'parse selection keeps eligible keys', array( 'home' => 1, 'p4' => 1 ) === gend_society_static_parse_selection( 'home, p4', array( 'home', 'p2', 'p4' ) ) );
check( 'parse selection drops ineligible/excluded keys', array() === gend_society_static_parse_selection( 'p3,p99', array( 'home', 'p2', 'p4' ) ) );
check( 'parse selection drops junk', array() === gend_society_static_parse_selection( "p0,../x,p2x,<script>,p-1,'p2'", array( 'p2' ) ) );
check( 'item keys', 'home' === gend_society_static_item_key( 0 ) && 'p12' === gend_society_static_item_key( 12 ) );
check( 'selection unset before first save', false === gend_society_static_selection()['set'] && false === gend_society_static_selection()['auto_new'] );
gend_society_static_selection_save( array( 'p2' => 1 ), false );
check( 'selection saved, new pages not auto-added by default', gend_society_static_selection()['set'] && array( 'p2' => 1 ) === gend_society_static_selection()['keys'] && ! gend_society_static_selection()['auto_new'] );

/* ---- connection required (owner decision 2026-12-26) ---- */
check( 'not connected: not available, with the connect message', is_wp_error( gend_society_static_available() ) && 'Connect to gend.me to use fast pages.' === gend_society_static_available()->get_error_message() );
update_option( 'gend_society_install_token', 'tok' );
update_option( 'gend_society_install_id', 'id-1' );
check( 'connected', gend_society_static_connected() );
update_option( 'gend_society_install_token', '' );
check( 'token removed = disconnected', ! gend_society_static_connected() );

/* ---- lock ---- */
check( 'lock taken', gend_society_static_lock( true ) );
check( 'second lock refused', ! gend_society_static_lock( true ) );
update_option( 'gend_society_static_lock', (string) ( time() - 1 ) );
check( 'expired lock taken over', gend_society_static_lock( true ) );
gend_society_static_lock( false );

/* ---- kill switch (last: defines a constant) ---- */
define( 'GEND_SOCIETY_STATIC_DISABLE', true );
check( 'GEND_SOCIETY_STATIC_DISABLE stops serving', null === gend_society_static_live() );

// Tidy up.
$rm = static function ( string $d ) use ( &$rm ) {
	foreach ( (array) glob( $d . '/{,.}*', GLOB_BRACE ) as $f ) {
		if ( in_array( basename( (string) $f ), array( '.', '..' ), true ) ) {
			continue;
		}
		is_dir( (string) $f ) ? $rm( (string) $f ) : @unlink( (string) $f );
	}
	@rmdir( $d );
};
$rm( $GLOBALS['gs_test_upload'] );
$rm( $root );
@rmdir( WPMU_PLUGIN_DIR );

echo "\n" . ( $n - $fails ) . "/$n passed\n";
exit( $fails ? 1 : 0 );
