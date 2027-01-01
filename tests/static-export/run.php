<?php
/**
 * Astro export (inc/static-export-transform.php, inc/static-export.php): unit checks without WordPress.
 *
 *   php tests/static-export/run.php      (PHP 8.1+; exit 1 on any failure)
 *
 * Covers the pure parts (route mapping incl. collisions and unsafe names, the head/body split, same-origin link
 * rewriting incl. srcset and form actions, asset collection, the project file renderers, README contents, caps) and
 * the file side with stubs (export folder deny file, the writer's allow-list, copying with caps, folder removal, the
 * zip, assembling a page from fixture HTML). Never touches a database or the network.
 *
 * @package gend-society
 */

// phpcs:ignoreFile -- test harness with minimal WordPress stubs.

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPINC', 'wp-includes' );
define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/gs-export-test-content-' . bin2hex( random_bytes( 3 ) ) );
define( 'WPMU_PLUGIN_DIR', sys_get_temp_dir() . '/gs-export-test-mu-' . bin2hex( random_bytes( 3 ) ) );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'GEND_SOCIETY_FILE', dirname( __DIR__, 2 ) . '/gend-society.php' ); // the plugin's main file (the free build names it gend-app.php)
define( 'GEND_SOCIETY_VERSION', '0.0.0-test' );

$GLOBALS['gs_test_options'] = array();
$GLOBALS['gs_test_site']    = array();
$GLOBALS['gs_test_upload']  = sys_get_temp_dir() . '/gs-export-test-up-' . bin2hex( random_bytes( 4 ) );
@mkdir( $GLOBALS['gs_test_upload'], 0777, true );
@mkdir( WP_CONTENT_DIR . '/uploads/2026/12', 0777, true );
@mkdir( WP_CONTENT_DIR . '/themes/t/fonts', 0777, true );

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
function site_url( $p = '' ) { return 'https://example.test' . $p; }
function content_url( $p = '' ) { return 'https://example.test/wp-content' . $p; }
function includes_url( $p = '' ) { return 'https://example.test/wp-includes/' . ltrim( $p, '/' ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_salt( $s ) { return 'test-auth-key-and-salt-' . $s . '-0123456789abcdef0123456789abcdef'; }
function wp_is_writable( $p ) { return is_writable( $p ); }
function set_url_scheme( $u ) { return $u; }
function get_bloginfo( $k ) { return 'Example Site'; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wp_clear_scheduled_hook() {}
function wp_next_scheduled() { return false; }
function wp_schedule_single_event() {}

$_SERVER['REQUEST_URI'] = '/';
require dirname( __DIR__, 2 ) . '/inc/static-pages.php';
require dirname( __DIR__, 2 ) . '/inc/static-export.php';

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

$HOST   = 'example.test';
$ORIGIN = 'https://example.test';

/* ---- caps ---- */
check( 'per-file cap is 25 MB', 25 * 1024 * 1024 === GEND_SOCIETY_STATIC_EXPORT_MAX_FILE );
check( 'export cap is 300 MB', 300 * 1024 * 1024 === GEND_SOCIETY_STATIC_EXPORT_MAX_TOTAL );
check( 'page cap is 2000', 2000 === GEND_SOCIETY_STATIC_EXPORT_MAX_PAGES );
check( 'Astro 7.5 range', '^7.5.0' === GEND_SOCIETY_STATIC_EXPORT_ASTRO );

/* ---- route mapping ---- */
check( '/ -> index.astro', 'src/pages/index.astro' === gend_society_static_export_route( '/' ) );
check( '/about/ -> about.astro', 'src/pages/about.astro' === gend_society_static_export_route( '/about/' ) );
check( '/about (no slash) -> about.astro', 'src/pages/about.astro' === gend_society_static_export_route( '/about' ) );
check( '/blog/a-post/ -> blog/a-post.astro', 'src/pages/blog/a-post.astro' === gend_society_static_export_route( '/blog/a-post/' ) );
check( 'last segment "index" is renamed', 'src/pages/docs/index-page.astro' === gend_society_static_export_route( '/docs/index/' ) );
$u = gend_society_static_export_route( '/caf%C3%A9/' );
check( 'non-ASCII segment is hashed', 1 === preg_match( '#^src/pages/u-[0-9a-f]{10}\.astro$#', $u ) );
check( 'hashed segment is deterministic', $u === gend_society_static_export_route( '/caf%C3%A9/' ) );
check( 'different unsafe segments differ', $u !== gend_society_static_export_route( '/caf%C3%A8/' ) );
check( 'dot segment is hashed', 1 === preg_match( '#^src/pages/u-[0-9a-f]{10}\.astro$#', gend_society_static_export_route( '/.hidden/' ) ) );
check( 'traversal segment is hashed', false === strpos( gend_society_static_export_route( '/a/..%2F..%2Fb/' ), '..' ) );
check( 'spaces are hashed', 1 === preg_match( '#^src/pages/u-[0-9a-f]{10}\.astro$#', gend_society_static_export_route( '/a%20b/' ) ) );
$routes = gend_society_static_export_routes( array( '/', '/about/', '/about', '/blog/a-post/', '/About/' ) );
check( 'routes: 5 paths, 5 distinct files', 5 === count( array_unique( $routes ) ) );
check( 'routes: first keeps the plain name', 'src/pages/about.astro' === $routes['/about/'] );
check( 'routes: collision gets a deterministic suffix', 1 === preg_match( '#^src/pages/about-[0-9a-f]{6}\.astro$#', $routes['/about'] ) && $routes === gend_society_static_export_routes( array( '/', '/about/', '/about', '/blog/a-post/', '/About/' ) ) );
check( 'routes: every file passes the writer allow-list', array() === array_filter( $routes, static fn( $f ) => ! gend_society_static_export_file_ok( $f ) ) );

/* ---- allow-lists ---- */
foreach ( array( 'png', 'jpg', 'webp', 'svg', 'css', 'js', 'woff2', 'mp4', 'pdf', 'ico' ) as $ext ) {
	check( "asset type $ext allowed", $ext === gend_society_static_export_asset_ext( "/wp-content/uploads/x.$ext" ) );
}
foreach ( array( '/x.php', '/x.phtml', '/x.phar', '/x.php5', '/.htaccess', '/x.html', '/x.sh', '/x.exe', '/dir/', 'relative.png', '/a/../b.png', "/a\0.png", '/x.PHP' ) as $bad ) {
	check( 'asset type refused ' . json_encode( $bad ), '' === gend_society_static_export_asset_ext( $bad ) );
}
foreach ( array( 'astro.config.mjs', 'package.json', 'tsconfig.json', '.gitignore', 'README.md', 'export.json', 'src/layouts/Base.astro', 'src/pages/index.astro', 'src/pages/blog/a-post.astro', 'src/content/' . str_repeat( 'a', 32 ) . '/body.html', 'src/content/' . str_repeat( '0', 32 ) . '/raw.html', 'public/_gend/css/' . str_repeat( 'f', 16 ) . '.css', 'public/wp-content/uploads/2026/12/x.webp', 'public/wp-includes/js/jquery/jquery.min.js', 'public/wp-content/themes/t/fonts/a.woff2' ) as $ok ) {
	check( "writer allows $ok", gend_society_static_export_file_ok( $ok ) );
}
foreach ( array( '', '/abs', '../x', 'src/pages/../../x.astro', 'public/x.php', 'public/.htaccess', 'public/wp-content/x.phtml', 'public/_gend/x.php', 'public/_gend/css/x.css', 'src/pages/.hidden.astro', 'src/pages/x.php', 'src/content/short/body.html', 'src/content/' . str_repeat( 'a', 32 ) . '/x.php', 'index.php', 'wp-config.php', '.env', 'public/wp-content/uploads/x.html', 'src/pages/a b.astro', "public/x\0.png", 'public\\x.png', 'public/' ) as $bad ) {
	check( 'writer refuses ' . json_encode( $bad ), ! gend_society_static_export_file_ok( $bad ) );
}

/* ---- head/body split ---- */
$fixture = '<!DOCTYPE html>
<html lang="en-US" class="no-js">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>About &amp; Us &#8211; Example</title>
<meta name="description" content="All about &quot;us&quot;">
<link rel="canonical" href="https://example.test/about/" />
<meta name="generator" content="WordPress 7.1" />
<meta property="og:url" content="https://example.test/about/" />
<meta property="og:image" content="https://example.test/wp-content/uploads/2026/12/hero.webp" />
<script type="application/ld+json">{"@context":"https://schema.org","url":"https://example.test/about/"}</script>
<link rel="stylesheet" id="gs-static-abcdef12" href="/_gend/css/abcdef1234567890.css" media="all">
<link rel="icon" href="https://example.test/wp-content/uploads/2026/12/icon.png">
<link rel="preload" as="font" href="/wp-content/themes/t/fonts/a.woff2" crossorigin>
<style>.hero{background:url(/wp-content/uploads/2026/12/hero.webp)}</style>
<!-- a comment with <a href="https://example.test/cart/">link</a> -->
<noscript><link rel="stylesheet" href="https://example.test/wp-content/themes/t/noscript.css"></noscript>
</head>
<body class="page page-id-2 wp-embed-responsive">
<a href="https://example.test/">Home</a>
<a href="https://example.test/about/#team">Team</a>
<a href="//example.test/blog/a-post/?utm_source=x">Post</a>
<a href="https://example.test/cart/">Cart</a>
<a href="https://example.test/?s=hello">Search</a>
<a href="/not-exported/">Other</a>
<a href="https://other.test/x/">External</a>
<a href="#top">Top</a>
<a href="mailto:a@example.test">Mail</a>
<a href="https://example.test/wp-content/uploads/2026/12/brochure.pdf">PDF</a>
<img src="https://example.test/wp-content/uploads/2026/12/hero.webp" srcset="https://example.test/wp-content/uploads/2026/12/hero-300.webp 300w, /wp-content/uploads/2026/12/hero.webp 1024w" alt="a &gt; b">
<img data-src="/wp-content/uploads/2026/12/lazy.jpg" data-srcset="/wp-content/uploads/2026/12/lazy-2x.jpg 2x" src="data:image/gif;base64,R0lGOD">
<video poster="/wp-content/uploads/2026/12/poster.jpg" src="/wp-content/uploads/2026/12/clip.mp4"></video>
<div style="background-image:url(&quot;/wp-content/uploads/2026/12/bg.png&quot;)"></div>
<form role="search" method="get" action="https://example.test/"><input name="s"></form>
<form method="post" action="/wp-comments-post.php"><textarea name="c">https://example.test/wp-content/uploads/2026/12/inside-textarea.png</textarea></form>
<script src="/wp-includes/js/jquery/jquery.min.js?ver=abc" id="jquery-core-js"></script>
<script>var gs = {"url":"https://example.test/wp-admin/admin-ajax.php","img":"https://example.test/wp-content/uploads/2026/12/in-script.png"};</script>
<!-- <img src="https://example.test/wp-content/uploads/2026/12/in-comment.png"> -->
<img src="https://example.test/wp-content/uploads/2026/12/evil.php">
</body>
</html>';
$s = gend_society_static_export_split( $fixture );
check( 'split: parses', is_array( $s ) );
check( 'split: title decoded', 'About & Us – Example' === $s['title'] );
check( 'split: description decoded', 'All about "us"' === $s['description'] );
check( 'split: canonical', 'https://example.test/about/' === $s['canonical'] );
check( 'split: lang + html class', 'en-US' === $s['lang'] && 'no-js' === $s['html_class'] );
check( 'split: body class', 'page page-id-2 wp-embed-responsive' === $s['body_class'] );
check( 'split: viewport', 'width=device-width, initial-scale=1' === $s['viewport'] );
check( 'split: charset, viewport, title, description, canonical, generator removed from head', false === stripos( $s['head'], 'charset' ) && false === stripos( $s['head'], '<title' ) && false === stripos( $s['head'], 'name="description"' ) && false === stripos( $s['head'], 'canonical' ) && false === stripos( $s['head'], 'generator' ) && false === stripos( $s['head'], 'viewport' ) );
check( 'split: og, JSON-LD, stylesheet link, icon, style, comment, noscript stay', false !== strpos( $s['head'], 'og:url' ) && false !== strpos( $s['head'], 'ld+json' ) && false !== strpos( $s['head'], 'gs-static-abcdef12' ) && false !== strpos( $s['head'], 'rel="icon"' ) && false !== strpos( $s['head'], '<style>' ) && false !== strpos( $s['head'], '<!-- a comment' ) && false !== strpos( $s['head'], '<noscript>' ) );
check( 'split: body is the inner HTML', 0 === strpos( trim( $s['body'] ), '<a href="https://example.test/">Home</a>' ) && false !== strpos( $s['body'], 'evil.php' ) && false === strpos( $s['body'], '</body>' ) );
check( 'split: no head or body -> null', null === gend_society_static_export_split( '<p>fragment</p>' ) );

/* ---- same-origin parsing and the URL map ---- */
$pages  = array( '/' => 1, '/about/' => 1, '/blog/a-post/' => 1 );
$assets = array( '/wp-content/uploads/2026/12/hero.webp' => 1, '/wp-content/uploads/2026/12/hero-300.webp' => 1, '/wp-includes/js/jquery/jquery.min.js' => 1, '/_gend/css/abcdef1234567890.css' => 1, '/wp-content/uploads/2026/12/bg.png' => 1 );
$map    = static fn( $u ) => gend_society_static_export_map_url( $u, $HOST, $ORIGIN, $pages, $assets );
check( 'url parts: absolute same-origin', array( 'path' => '/a/', 'query' => '?x=1', 'fragment' => '#f' ) === gend_society_static_export_url_parts( 'https://example.test/a/?x=1#f', $HOST ) );
check( 'url parts: protocol-relative', '/a/' === ( gend_society_static_export_url_parts( '//example.test/a/', $HOST )['path'] ?? '' ) );
check( 'url parts: root-relative', '/a/' === ( gend_society_static_export_url_parts( '/a/', $HOST )['path'] ?? '' ) );
check( 'url parts: HOST case-insensitive', null !== gend_society_static_export_url_parts( 'https://EXAMPLE.test/a/', $HOST ) );
check( 'url parts: cross-origin null', null === gend_society_static_export_url_parts( 'https://other.test/a/', $HOST ) );
check( 'url parts: look-alike host null', null === gend_society_static_export_url_parts( 'https://example.test.evil.com/a/', $HOST ) && null === gend_society_static_export_url_parts( 'https://evil.com/example.test/a/', $HOST ) );
check( 'url parts: relative/fragment/mailto/data null', null === gend_society_static_export_url_parts( 'page2/', $HOST ) && null === gend_society_static_export_url_parts( '#top', $HOST ) && null === gend_society_static_export_url_parts( 'mailto:a@example.test', $HOST ) && null === gend_society_static_export_url_parts( 'data:image/gif;base64,R0', $HOST ) && null === gend_society_static_export_url_parts( 'javascript:alert(1)', $HOST ) );
check( 'map: exported page -> root-relative', '/about/' === $map( 'https://example.test/about/' ) );
check( 'map: home -> /', '/' === $map( 'https://example.test/' ) );
check( 'map: fragment kept', '/about/#team' === $map( 'https://example.test/about/#team' ) );
check( 'map: utm query kept on a page link', '/blog/a-post/?utm_source=x' === $map( '//example.test/blog/a-post/?utm_source=x' ) );
check( 'map: page link without slash', '/about/' === $map( '/about' ) );
check( 'map: search query -> absolute', 'https://example.test/?s=hello' === $map( 'https://example.test/?s=hello' ) );
check( 'map: not exported -> absolute', 'https://example.test/not-exported/' === $map( '/not-exported/' ) && 'https://example.test/cart/' === $map( 'https://example.test/cart/' ) );
check( 'map: copied asset -> root-relative', '/wp-content/uploads/2026/12/hero.webp' === $map( 'https://example.test/wp-content/uploads/2026/12/hero.webp' ) );
check( 'map: copied script keeps ?ver', '/wp-includes/js/jquery/jquery.min.js?ver=abc' === $map( '/wp-includes/js/jquery/jquery.min.js?ver=abc' ) );
check( 'map: uncopied asset -> absolute', 'https://example.test/wp-content/uploads/2026/12/brochure.pdf' === $map( 'https://example.test/wp-content/uploads/2026/12/brochure.pdf' ) );
check( 'map: php file -> absolute, never a file', 'https://example.test/wp-content/uploads/2026/12/evil.php' === $map( 'https://example.test/wp-content/uploads/2026/12/evil.php' ) );
check( 'map: cross-origin unchanged', 'https://other.test/x/' === $map( 'https://other.test/x/' ) );
check( 'map: fragment-only and mailto unchanged', '#top' === $map( '#top' ) && 'mailto:a@example.test' === $map( 'mailto:a@example.test' ) );
check( 'srcset: every candidate mapped, descriptors kept', '/wp-content/uploads/2026/12/hero-300.webp 300w, /wp-content/uploads/2026/12/hero.webp 1024w' === gend_society_static_export_srcset( 'https://example.test/wp-content/uploads/2026/12/hero-300.webp 300w, /wp-content/uploads/2026/12/hero.webp 1024w', $map ) );
check( 'srcset: data: left alone', 'data:image/gif;base64,R0 1x' === gend_society_static_export_srcset( 'data:image/gif;base64,R0 1x', $map ) );

/* ---- rewriting the whole page ---- */
$rw = gend_society_static_export_rewrite_html( $fixture, $HOST, $ORIGIN, $pages, $assets );
check( 'rewrite: page links root-relative', false !== strpos( $rw, '<a href="/">Home</a>' ) && false !== strpos( $rw, '<a href="/about/#team">Team</a>' ) && false !== strpos( $rw, '<a href="/blog/a-post/?utm_source=x">Post</a>' ) );
check( 'rewrite: cart, search, other pages absolute', false !== strpos( $rw, '<a href="https://example.test/cart/">Cart</a>' ) && false !== strpos( $rw, '<a href="https://example.test/?s=hello">Search</a>' ) && false !== strpos( $rw, '<a href="https://example.test/not-exported/">Other</a>' ) );
check( 'rewrite: external, fragment, mailto untouched', false !== strpos( $rw, '<a href="https://other.test/x/">External</a>' ) && false !== strpos( $rw, '<a href="#top">Top</a>' ) && false !== strpos( $rw, '<a href="mailto:a@example.test">Mail</a>' ) );
check( 'rewrite: img src + srcset', false !== strpos( $rw, '<img src="/wp-content/uploads/2026/12/hero.webp" srcset="/wp-content/uploads/2026/12/hero-300.webp 300w, /wp-content/uploads/2026/12/hero.webp 1024w" alt="a &gt; b">' ) );
check( 'rewrite: uncopied lazy images -> absolute, data: src kept', false !== strpos( $rw, 'data-src="https://example.test/wp-content/uploads/2026/12/lazy.jpg"' ) && false !== strpos( $rw, 'data-srcset="https://example.test/wp-content/uploads/2026/12/lazy-2x.jpg 2x"' ) && false !== strpos( $rw, 'src="data:image/gif;base64,R0lGOD"' ) );
check( 'rewrite: poster/video uncopied -> absolute', false !== strpos( $rw, 'poster="https://example.test/wp-content/uploads/2026/12/poster.jpg"' ) && false !== strpos( $rw, 'src="https://example.test/wp-content/uploads/2026/12/clip.mp4"' ) );
check( 'rewrite: style attribute url() (copied) stays root-relative, entities re-encoded', false !== strpos( $rw, 'style="background-image:url(&quot;/wp-content/uploads/2026/12/bg.png&quot;)"' ) );
check( 'rewrite: <style> url() to a copied file root-relative', false !== strpos( $rw, '<style>.hero{background:url(/wp-content/uploads/2026/12/hero.webp)}</style>' ) );
check( 'rewrite: form actions absolute to WordPress', false !== strpos( $rw, 'action="https://example.test/"' ) && false !== strpos( $rw, 'action="https://example.test/wp-comments-post.php"' ) );
check( 'rewrite: stylesheet link to /_gend/css stays root-relative', false !== strpos( $rw, 'href="/_gend/css/abcdef1234567890.css"' ) );
check( 'rewrite: uncopied icon/preload/noscript css -> absolute', false !== strpos( $rw, 'href="https://example.test/wp-content/uploads/2026/12/icon.png"' ) && false !== strpos( $rw, 'href="https://example.test/wp-content/themes/t/fonts/a.woff2"' ) && false !== strpos( $rw, 'href="https://example.test/wp-content/themes/t/noscript.css"' ) );
check( 'rewrite: meta content untouched', false !== strpos( $rw, 'content="https://example.test/about/"' ) && false !== strpos( $rw, 'content="https://example.test/wp-content/uploads/2026/12/hero.webp"' ) );
check( 'rewrite: scripts, JSON-LD, comments, textarea untouched', false !== strpos( $rw, '"img":"https://example.test/wp-content/uploads/2026/12/in-script.png"' ) && false !== strpos( $rw, '"url":"https://example.test/about/"}' ) && false !== strpos( $rw, '<!-- <img src="https://example.test/wp-content/uploads/2026/12/in-comment.png"> -->' ) && false !== strpos( $rw, '<!-- a comment with <a href="https://example.test/cart/">link</a> -->' ) && false !== strpos( $rw, '<textarea name="c">https://example.test/wp-content/uploads/2026/12/inside-textarea.png</textarea>' ) );
check( 'rewrite: script src copied -> root-relative with ?ver', false !== strpos( $rw, '<script src="/wp-includes/js/jquery/jquery.min.js?ver=abc" id="jquery-core-js">' ) );
check( 'rewrite: php link absolute', false !== strpos( $rw, '<img src="https://example.test/wp-content/uploads/2026/12/evil.php">' ) );
$other = gend_society_static_export_rewrite_html( $fixture, 'other.host', 'https://other.host', array(), array() );
check( 'rewrite: another site\'s URLs are never touched', substr_count( $fixture, 'https://example.test/' ) === substr_count( $other, 'https://example.test/' ) && false === strpos( $other, 'https://other.host/wp-content/uploads/2026/12/in-script.png' ) );
check( 'rewrite: root-relative links are the site\'s own (absolute when not exported)', false !== strpos( $other, '<a href="https://other.host/not-exported/">Other</a>' ) );
check( 'rewrite: single-quoted and unquoted attributes', "<a href='/about/'>x</a><img src=\"/wp-content/uploads/2026/12/hero.webp\">" === gend_society_static_export_rewrite_html( "<a href='https://example.test/about/'>x</a><img src=https://example.test/wp-content/uploads/2026/12/hero.webp>", $HOST, $ORIGIN, $pages, $assets ) );
check( 'rewrite: external script src mapped, inline script text untouched', '<script src="/wp-includes/js/jquery/jquery.min.js"></script><script>var u="https://example.test/about/";</script>' === gend_society_static_export_rewrite_html( '<script src="https://example.test/wp-includes/js/jquery/jquery.min.js"></script><script>var u="https://example.test/about/";</script>', $HOST, $ORIGIN, $pages, $assets ) );

/* ---- collecting the files a page uses ---- */
$found = gend_society_static_export_collect( $fixture, $HOST );
sort( $found );
foreach ( array( '/wp-content/uploads/2026/12/hero.webp', '/wp-content/uploads/2026/12/hero-300.webp', '/wp-content/uploads/2026/12/lazy.jpg', '/wp-content/uploads/2026/12/lazy-2x.jpg', '/wp-content/uploads/2026/12/poster.jpg', '/wp-content/uploads/2026/12/clip.mp4', '/wp-content/uploads/2026/12/bg.png', '/wp-content/uploads/2026/12/brochure.pdf', '/wp-content/uploads/2026/12/icon.png', '/wp-content/themes/t/fonts/a.woff2', '/wp-content/themes/t/noscript.css', '/_gend/css/abcdef1234567890.css', '/wp-includes/js/jquery/jquery.min.js' ) as $want ) {
	check( "collect: finds $want", in_array( $want, $found, true ) );
}
foreach ( array( '/wp-content/uploads/2026/12/evil.php', '/wp-content/uploads/2026/12/in-script.png', '/wp-content/uploads/2026/12/in-comment.png', '/wp-content/uploads/2026/12/inside-textarea.png', '/wp-comments-post.php', '/', '/about/', '/cart/' ) as $no ) {
	check( "collect: skips $no", ! in_array( $no, $found, true ) );
}
check( 'collect: nothing cross-origin', array() === array_filter( $found, static fn( $p ) => '/' !== $p[0] ) );
$css = 'a{background:url("/wp-content/uploads/2026/12/bg.png")} b{background:url(https://example.test/wp-content/themes/t/fonts/a.woff2)} c{background:url(https://other.test/x.png)} d{background:url(data:image/png;base64,AAA)} e{background:url(/wp-content/x.php)}';
$cp  = gend_society_static_export_css_paths( $css, $HOST );
sort( $cp );
check( 'css paths: same-origin files only', array( '/wp-content/themes/t/fonts/a.woff2', '/wp-content/uploads/2026/12/bg.png' ) === $cp );
check( 'css rewrite: copied stays, uncopied absolute, others untouched', 'a{background:url("/wp-content/uploads/2026/12/bg.png")} b{background:url(https://example.test/wp-content/themes/t/fonts/a.woff2)} c{background:url(https://other.test/x.png)} d{background:url(data:image/png;base64,AAA)} e{background:url(https://example.test/wp-content/x.php)}' === gend_society_static_export_rewrite_css( $css, $HOST, $ORIGIN, $assets ) );

/* ---- project files ---- */
$key  = str_repeat( 'ab', 16 );
$page = gend_society_static_export_page_astro( 'src/pages/blog/a-post.astro', $key, array( 'title' => "A --- </script> title", 'description' => 'd', 'path' => '/blog/a-post/', 'lang' => 'en-US', 'body_class' => 'page' ) );
check( 'page: imports climb to src/ from a nested route', false !== strpos( $page, "import Base from '../../layouts/Base.astro';" ) && false !== strpos( $page, "import head from '../../content/$key/head.html?raw';" ) && false !== strpos( $page, "import body from '../../content/$key/body.html?raw';" ) );
check( 'page: top-level route climbs one level', false !== strpos( gend_society_static_export_page_astro( 'src/pages/index.astro', $key, array() ), "import Base from '../layouts/Base.astro';" ) );
check( 'page: meta is one ASCII JSON line, no raw < > &', 1 === preg_match( '/^const meta = \{.*\};$/m', $page, $pm ) && false === strpos( $pm[0], '<' ) && false === strpos( $pm[0], '>' ) && false === strpos( $pm[0], '&' ) && ! preg_match( '/[^\x20-\x7e]/', $pm[0] ) );
check( 'page: frontmatter fence not broken by a title with ---', 2 === substr_count( $page, "\n---\n" ) + ( 0 === strpos( $page, "---\n" ) ? 1 : 0 ) );
check( 'page: renders Base with head and body fragments', false !== strpos( $page, '<Base {...meta}>' ) && false !== strpos( $page, '<Fragment slot="head" set:html={head} />' ) && false !== strpos( $page, '<Fragment set:html={body} />' ) );
$layout = gend_society_static_export_layout();
check( 'layout: doctype, lang, charset, viewport, title, description, canonical, slots', false !== strpos( $layout, '<!doctype html>' ) && false !== strpos( $layout, '<html lang={lang || undefined}' ) && false !== strpos( $layout, '<meta charset="utf-8" />' ) && false !== strpos( $layout, 'name="viewport"' ) && false !== strpos( $layout, '<title>{title}</title>' ) && false !== strpos( $layout, 'name="description"' ) && false !== strpos( $layout, 'rel="canonical"' ) && false !== strpos( $layout, '<slot name="head" />' ) && false !== strpos( $layout, '<body class={bodyClass || undefined}>' ) && false !== strpos( $layout, "<slot />" ) );
$cfg = gend_society_static_export_config( 'https://example.test' );
check( 'config: site, trailingSlash always, directory format', false !== strpos( $cfg, "site: \"https://example.test/\"" ) && false !== strpos( $cfg, "trailingSlash: 'always'" ) && false !== strpos( $cfg, "build: { format: 'directory' }" ) && false !== strpos( $cfg, "from 'astro/config'" ) );
$pkg = json_decode( gend_society_static_export_package( 'Example.Test-astro' ), true );
check( 'package: astro ^7.5.0, module, scripts, safe name', '^7.5.0' === ( $pkg['dependencies']['astro'] ?? '' ) && 'module' === $pkg['type'] && 'astro dev' === $pkg['scripts']['dev'] && 'astro build' === $pkg['scripts']['build'] && 'astro preview' === $pkg['scripts']['preview'] && 'example-test-astro' === $pkg['name'] && true === $pkg['private'] );
check( 'package: empty name falls back', 'wordpress-astro-export' === json_decode( gend_society_static_export_package( '***' ), true )['name'] );
check( 'tsconfig extends astro base', 'astro/tsconfigs/base' === ( json_decode( gend_society_static_export_tsconfig(), true )['extends'] ?? '' ) );
check( 'gitignore covers dist, node_modules, .astro', false !== strpos( gend_society_static_export_gitignore(), "dist/\n" ) && false !== strpos( gend_society_static_export_gitignore(), "node_modules/\n" ) && false !== strpos( gend_society_static_export_gitignore(), ".astro/\n" ) );

/* ---- README ---- */
$readme = gend_society_static_export_readme( array( 'site_name' => 'Example | Site', 'home' => 'https://example.test/', 'date' => '2026-12-28 10:00 UTC', 'plugin_version' => '1.9.46', 'pages' => array( '/' => 'src/pages/index.astro', '/about/' => 'src/pages/about.astro' ), 'dynamic' => array( array( 'path' => '/cart/', 'reason' => 'cart, checkout and account pages are never static' ), array( 'path' => '/secret/', 'reason' => 'password protected' ) ), 'failed' => array( array( 'path' => '/broken/', 'reason' => 'sets a cookie' ) ), 'assets' => 12, 'bytes' => 314572800, 'capped' => true, 'skipped' => 3, 'media' => true, 'pages_capped' => 5 ) );
check( 'readme: what it is + run commands', false !== strpos( $readme, '# Example | Site: Astro export' ) && false !== strpos( $readme, 'npm install' ) && false !== strpos( $readme, 'npm run dev' ) && false !== strpos( $readme, 'npm run build' ) && false !== strpos( $readme, 'npm run preview' ) );
check( 'readme: exported pages table', false !== strpos( $readme, '## Exported pages (2)' ) && false !== strpos( $readme, '| `/about/` | `src/pages/about.astro` |' ) );
check( 'readme: dynamic pages with reasons', false !== strpos( $readme, '## Pages that stay on WordPress (3)' ) && false !== strpos( $readme, '| `/cart/` | cart, checkout and account pages are never static |' ) && false !== strpos( $readme, '| `/secret/` | password protected |' ) && false !== strpos( $readme, '| `/broken/` | sets a cookie |' ) );
check( 'readme: forms/search/comments/WooCommerce advice + deploy', false !== strpos( $readme, '**Forms**' ) && false !== strpos( $readme, '**Search**' ) && false !== strpos( $readme, '**Comments**' ) && false !== strpos( $readme, 'WooCommerce' ) && false !== strpos( $readme, '## Deploy' ) );
check( 'readme: caps reported', false !== strpos( $readme, '300.0 MB limit' ) && false !== strpos( $readme, '3 files were not copied' ) && false !== strpos( $readme, '5 selected pages were left out' ) && false !== strpos( $readme, 'Files over 25.0 MB are never copied' ) );
check( 'readme: desktop renders noted', false !== stripos( $readme, 'Desktop renders only' ) );
check( 'readme: credit + link', false !== strpos( $readme, 'Exported by the gend.me plugin' ) && false !== strpos( $readme, 'https://gend.me/' ) );
$readme2 = gend_society_static_export_readme( array( 'pages' => array( '/' => 'src/pages/index.astro' ), 'media' => false ) );
check( 'readme: media off explained, none dynamic', false !== strpos( $readme2, 'Files were not copied (the option was off)' ) && false !== strpos( $readme2, 'None: every selected page was exported.' ) );
check( 'readme: never a PHP tag (writer would refuse it)', ! preg_match( '/<\?(php|=)/i', $readme . $readme2 . $layout . $cfg . $page ) );

/* ---- the export folder and the writer ---- */
$dir = gend_society_static_export_dir();
check( 'export dir is uploads/gend-static/export', '' !== $dir && str_replace( '\\', '/', $GLOBALS['gs_test_upload'] ) . '/gend-static/export' === str_replace( '\\', '/', $dir ) );
check( 'export dir denies everything (.htaccess) and has index.html', is_file( $dir . '/.htaccess' ) && false !== strpos( (string) file_get_contents( $dir . '/.htaccess' ), "Require all denied" ) && is_file( $dir . '/index.html' ) );
check( 'parent gend-static keeps its own .htaccess', is_file( dirname( $dir ) . '/.htaccess' ) );
$id = gend_society_static_export_new_id();
check( 'export id is 16 hex', gend_society_static_export_valid_id( $id ) && ! gend_society_static_export_valid_id( 'b20261228000000-abcdef' ) && ! gend_society_static_export_valid_id( '../x' ) );
$jd = gend_society_static_export_job_dir( $id );
check( 'job dir under export/', $dir . '/' . $id === $jd && '' === gend_society_static_export_job_dir( 'nope' ) );
check( 'write: allowed file', gend_society_static_export_write( $jd, 'src/pages/index.astro', "---\n---\n<p>x</p>\n" ) && is_file( $jd . '/src/pages/index.astro' ) );
check( 'write: README', gend_society_static_export_write( $jd, 'README.md', '# x' ) );
check( 'write: refuses traversal', ! gend_society_static_export_write( $jd, '../' . $id . '-x/index.astro', 'x' ) && ! is_dir( $dir . '/' . $id . '-x' ) );
check( 'write: refuses php under public', ! gend_society_static_export_write( $jd, 'public/wp-content/uploads/x.php', 'x' ) && ! is_file( $jd . '/public/wp-content/uploads/x.php' ) );
check( 'write: refuses .htaccess under public', ! gend_society_static_export_write( $jd, 'public/.htaccess', 'x' ) );
check( 'write: refuses PHP tags in text files', ! gend_society_static_export_write( $jd, 'src/content/' . str_repeat( 'a', 32 ) . '/body.html', '<p><?php echo 1; ?></p>' ) && ! gend_society_static_export_write( $jd, 'public/wp-content/themes/t/x.svg', '<svg><?= 1 ?></svg>' ) && ! gend_society_static_export_write( $jd, 'public/wp-content/themes/t/x.js', 'var a = "<?php";' ) );
check( 'write: refuses a bad job dir', ! gend_society_static_export_write( $dir . '/not-an-id', 'README.md', 'x' ) && ! is_file( $dir . '/not-an-id/README.md' ) );
check( 'read: allow-listed only', "# x" === gend_society_static_export_read( $jd, 'README.md' ) && '' === gend_society_static_export_read( $jd, '../.htaccess' ) );

/* ---- copying files with caps ---- */
file_put_contents( WP_CONTENT_DIR . '/uploads/2026/12/hero.webp', str_repeat( 'W', 2048 ) );
file_put_contents( WP_CONTENT_DIR . '/uploads/2026/12/evil.php', '<?php echo 1;' );
file_put_contents( WP_CONTENT_DIR . '/uploads/2026/12/big.jpg', str_repeat( 'J', 4096 ) );
file_put_contents( WP_CONTENT_DIR . '/themes/t/fonts/a.woff2', 'FONT' );
file_put_contents( WP_CONTENT_DIR . '/themes/t/print.css', '@font-face{src:url(fonts/a.woff2)} body{background:url(../../uploads/2026/12/hero.webp)} a{background:url(/wp-content/x.php)}' );
file_put_contents( WP_CONTENT_DIR . '/themes/t/tag.svg', '<svg><?php echo 1; ?></svg>' );
$roots = gend_society_static_export_roots();
check( 'roots: wp-content and wp-includes only', array( '/wp-content/', '/wp-includes/' ) === array_keys( $roots ) );
check( 'local file: allowed file inside the root', str_replace( '\\', '/', realpath( WP_CONTENT_DIR . '/uploads/2026/12/hero.webp' ) ) === str_replace( '\\', '/', gend_society_static_export_local_file( '/wp-content/uploads/2026/12/hero.webp', $roots ) ) );
check( 'local file: url-encoded path decoded', '' !== gend_society_static_export_local_file( '/wp-content/uploads/2026/12/hero%2Ewebp', $roots ) );
check( 'local file: php refused', '' === gend_society_static_export_local_file( '/wp-content/uploads/2026/12/evil.php', $roots ) );
check( 'local file: traversal refused', '' === gend_society_static_export_local_file( '/wp-content/../wp-config.php', $roots ) && '' === gend_society_static_export_local_file( '/wp-content/uploads/..%2F..%2Fwp-config.php', $roots ) );
check( 'local file: outside the roots refused', '' === gend_society_static_export_local_file( '/wp-admin/x.png', $roots ) && '' === gend_society_static_export_local_file( '/favicon.ico', $roots ) );
check( 'local file: missing refused', '' === gend_society_static_export_local_file( '/wp-content/uploads/none.png', $roots ) );
$job = array( 'id' => $id, 'media' => true, 'assets' => array(), 'seen' => array(), 'css' => array(), 'css_copied' => array(), 'bytes' => 0, 'capped' => false, 'skipped' => 0 );
gend_society_static_export_copy( $job, '/wp-content/uploads/2026/12/hero.webp' );
check( 'copy: file lands under public/ at its path', is_file( $jd . '/public/wp-content/uploads/2026/12/hero.webp' ) && 2048 === filesize( $jd . '/public/wp-content/uploads/2026/12/hero.webp' ) && isset( $job['assets']['/wp-content/uploads/2026/12/hero.webp'] ) && 2048 === $job['bytes'] );
gend_society_static_export_copy( $job, '/wp-content/uploads/2026/12/hero.webp' );
check( 'copy: same file once', 2048 === $job['bytes'] );
gend_society_static_export_copy( $job, '/wp-content/uploads/2026/12/evil.php' );
check( 'copy: php never copied', ! is_file( $jd . '/public/wp-content/uploads/2026/12/evil.php' ) && ! isset( $job['assets']['/wp-content/uploads/2026/12/evil.php'] ) );
gend_society_static_export_copy( $job, '/wp-content/themes/t/tag.svg' );
check( 'copy: svg with a PHP tag refused', ! is_file( $jd . '/public/wp-content/themes/t/tag.svg' ) );
gend_society_static_export_copy( $job, '/wp-content/themes/t/print.css' );
check( 'copy: stylesheet copied and its files brought along (not the php)', is_file( $jd . '/public/wp-content/themes/t/print.css' ) && is_file( $jd . '/public/wp-content/themes/t/fonts/a.woff2' ) && isset( $job['css_copied']['/wp-content/themes/t/print.css'] ) && ! is_file( $jd . '/public/wp-content/x.php' ) );
$job['bytes'] = GEND_SOCIETY_STATIC_EXPORT_MAX_TOTAL - 100;
gend_society_static_export_copy( $job, '/wp-content/uploads/2026/12/big.jpg' );
check( 'copy: total cap stops copying and counts the skip', ! is_file( $jd . '/public/wp-content/uploads/2026/12/big.jpg' ) && true === $job['capped'] && 1 === $job['skipped'] && ! isset( $job['assets']['/wp-content/uploads/2026/12/big.jpg'] ) );

/* ---- assembling a page from fixture HTML ---- */
$pkey = gend_society_static_path_key( '/about/' );
$job2 = array( 'id' => $id, 'done' => array( '/about/' => $pkey, '/' => gend_society_static_path_key( '/' ), '/blog/a-post/' => gend_society_static_path_key( '/blog/a-post/' ) ), 'assets' => $assets, 'css' => array( 'abcdef1234567890' => 1 ) );
check( 'assemble: raw stored', gend_society_static_export_write( $jd, 'src/content/' . $pkey . '/raw.html', $fixture ) );
$routes2 = gend_society_static_export_routes( array_keys( $job2['done'] ) );
$why     = gend_society_static_export_assemble_page( $job2, '/about/', $routes2, array_fill_keys( array_keys( $job2['done'] ), 1 ) );
check( 'assemble: ok', '' === $why );
check( 'assemble: raw removed, head/body/page written', ! is_file( $jd . '/src/content/' . $pkey . '/raw.html' ) && is_file( $jd . '/src/content/' . $pkey . '/head.html' ) && is_file( $jd . '/src/content/' . $pkey . '/body.html' ) && is_file( $jd . '/src/pages/about.astro' ) );
$astro = (string) file_get_contents( $jd . '/src/pages/about.astro' );
$body  = (string) file_get_contents( $jd . '/src/content/' . $pkey . '/body.html' );
$head  = (string) file_get_contents( $jd . '/src/content/' . $pkey . '/head.html' );
check( 'assemble: page carries title, description, canonical path, lang, body class', false !== strpos( $astro, '"title":"About \u0026 Us \u2013 Example"' ) && false !== strpos( $astro, '"description":"All about \"us\""' ) && false !== strpos( $astro, '"path":"/about/"' ) && false !== strpos( $astro, '"lang":"en-US"' ) && false !== strpos( $astro, '"bodyClass":"page page-id-2 wp-embed-responsive"' ) );
check( 'assemble: body links rewritten', false !== strpos( $body, '<a href="/">Home</a>' ) && false !== strpos( $body, '<a href="https://example.test/cart/">Cart</a>' ) && false !== strpos( $body, 'srcset="/wp-content/uploads/2026/12/hero-300.webp 300w, /wp-content/uploads/2026/12/hero.webp 1024w"' ) );
check( 'assemble: head keeps og/JSON-LD/stylesheet, loses title/canonical', false !== strpos( $head, 'og:url' ) && false !== strpos( $head, 'href="/_gend/css/abcdef1234567890.css"' ) && false === strpos( $head, '<title' ) && false === strpos( $head, 'canonical' ) );
check( 'assemble: missing raw is reported', '' !== gend_society_static_export_assemble_page( $job2, '/', $routes2, array() ) );

/* ---- zip, removal, cleanup ---- */
gend_society_static_export_write( $jd, 'astro.config.mjs', gend_society_static_export_config( 'https://example.test' ) );
gend_society_static_export_write( $jd, 'package.json', gend_society_static_export_package( 'example-test-astro' ) );
$zwhy = gend_society_static_export_zip( $jd, 'example-test-astro' );
check( 'zip: made', '' === $zwhy && is_file( $dir . '/' . $id . '.zip' ) );
if ( class_exists( 'ZipArchive' ) ) {
	$z = new ZipArchive();
	$z->open( $dir . '/' . $id . '.zip' );
	$names = array();
	for ( $i = 0; $i < $z->numFiles; $i++ ) {
		$names[] = $z->getNameIndex( $i );
	}
	check( 'zip: entries under the root folder', in_array( 'example-test-astro/package.json', $names, true ) && in_array( 'example-test-astro/src/pages/about.astro', $names, true ) && in_array( 'example-test-astro/public/wp-content/uploads/2026/12/hero.webp', $names, true ) );
	check( 'zip: no entry outside the root, no php', array() === array_filter( $names, static fn( $x ) => 0 !== strpos( $x, 'example-test-astro/' ) || preg_match( '/\.php$/i', $x ) ) );
	$st = $z->statName( 'example-test-astro/public/wp-content/uploads/2026/12/hero.webp' );
	check( 'zip: images stored, not deflated', is_array( $st ) && ZipArchive::CM_STORE === (int) $st['comp_method'] );
	$z->close();
}
check( 'zip: refuses a non-id folder', '' !== gend_society_static_export_zip( $dir, 'x' ) );
$outside = $GLOBALS['gs_test_upload'] . '/keep-me';
@mkdir( $outside );
file_put_contents( $outside . '/f.txt', 'x' );
gend_society_static_export_rmdir( $outside );
check( 'rmdir: refuses a folder outside export/', is_file( $outside . '/f.txt' ) );
gend_society_static_export_rmdir( $dir );
check( 'rmdir: refuses the export folder itself', is_dir( $dir ) && is_file( $dir . '/.htaccess' ) );
gend_society_static_export_rmdir( $jd );
check( 'rmdir: removes the project folder', ! is_dir( $jd ) );
$old = gend_society_static_export_new_id();
@mkdir( $dir . '/' . $old );
file_put_contents( $dir . '/' . $old . '.zip', 'old' );
file_put_contents( $dir . '/' . $id . '.zip.abcdefgh.tmp', 'tmp' );
gend_society_static_export_cleanup( array( $id ) );
check( 'cleanup: keeps the latest zip, drops older folders, zips and temp files', is_file( $dir . '/' . $id . '.zip' ) && ! is_dir( $dir . '/' . $old ) && ! is_file( $dir . '/' . $old . '.zip' ) && ! is_file( $dir . '/' . $id . '.zip.abcdefgh.tmp' ) && is_file( $dir . '/.htaccess' ) );
update_option( 'gend_society_static_export_state', array( 'last' => array( 'id' => $id, 'root' => 'example-test-astro', 'created_at' => time() ) ) );
check( 'zip path: the last export', $dir . '/' . $id . '.zip' === gend_society_static_export_zip_path() );
update_option( 'gend_society_static_export_state', array( 'last' => array( 'id' => '../../wp-config' ) ) );
check( 'zip path: refuses a bad id', '' === gend_society_static_export_zip_path() );
update_option( 'gend_society_static_export_state', array( 'last' => array( 'id' => $id, 'root' => 'example-test-astro', 'created_at' => time() ) ) );

/* ---- availability and the start gate ---- */
check( 'not connected -> error', is_wp_error( gend_society_static_export_available() ) && 'gs_export_not_connected' === gend_society_static_export_available()->get_error_code() );
update_option( 'gend_society_install_token', 't' );
update_option( 'gend_society_install_id', 'i' );
check( 'connected but plain permalinks -> error', is_wp_error( gend_society_static_export_available() ) && 'gs_static_permalinks' === gend_society_static_export_available()->get_error_code() );
update_option( 'permalink_structure', '/%postname%/' );
check( 'connected + permalinks -> available', true === gend_society_static_export_available() );
update_option( 'gend_society_static_export_job', array( 'id' => $id, 'phase' => 'render' ) );
check( 'start refuses while a job runs', is_wp_error( gend_society_static_export_start( true ) ) );
delete_option( 'gend_society_static_export_job' );
check( 'start creates a job with the media flag and an id', true === gend_society_static_export_start( false ) && is_array( get_option( 'gend_society_static_export_job' ) ) && false === get_option( 'gend_society_static_export_job' )['media'] && gend_society_static_export_valid_id( get_option( 'gend_society_static_export_job' )['id'] ) && 'plan' === get_option( 'gend_society_static_export_job' )['phase'] );
gend_society_static_export_cancel();
check( 'cancel removes the job and keeps the last zip', null === get_option( 'gend_society_static_export_job', null ) && is_file( $dir . '/' . $id . '.zip' ) );
gend_society_static_export_delete_all();
check( 'delete all: zips, options and the export folder gone; uploads tidy', ! is_file( $dir . '/' . $id . '.zip' ) && ! is_dir( $dir ) && null === get_option( 'gend_society_static_export_state', null ) && ! is_dir( dirname( $dir ) ) );

/* ---- tidy ---- */
foreach ( array( $GLOBALS['gs_test_upload'], WP_CONTENT_DIR, WPMU_PLUGIN_DIR ) as $tmpdir ) {
	if ( is_dir( $tmpdir ) ) {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $tmpdir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $f ) {
			$f->isDir() ? @rmdir( $f->getPathname() ) : @unlink( $f->getPathname() );
		}
		@rmdir( $tmpdir );
	}
}

echo "\n" . ( $n - $fails ) . "/$n passed\n";
exit( $fails > 0 ? 1 : 0 );
