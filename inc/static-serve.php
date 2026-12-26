<?php
/**
 * Fast pages, serving half: hand a guest the static copy this site built for itself, before WordPress renders anything.
 *
 * Everything runs on the member's own server: inc/static-pages.php renders the pages here (loopback, as a guest) and
 * writes them to wp-content/uploads/gend-static/<build>/. Nothing is built, stored or served by gend.me.
 *
 * Loaded two ways, never by the module loader (manifest 'partials'):
 *   1. the drop-in wp-content/mu-plugins/gend-society-static.php that inc/static-pages.php writes when fast pages are
 *      switched on. mu-plugins load before every plugin, so a static hit answers before the blog-manager page cache
 *      (BM_Speed_Cache::serve() runs when blog-manager.php is included) and the two never cache the same view twice;
 *   2. inc/static-pages.php itself, at include time, when the drop-in could not be written.
 *
 * Only plain PHP and the WordPress functions that exist before plugins load (get_option, get_site_option, is_admin).
 *
 * A view is served from the build only when ALL of these hold, otherwise WordPress answers as usual:
 *   - fast pages are on, not paused, the constant GEND_SOCIETY_STATIC_DISABLE is not set and (multisite) the network
 *     has not switched fast pages off;
 *   - the build is younger than GEND_SOCIETY_STATIC_MAX_AGE (8 days; the hourly job refreshes it daily);
 *   - GET or HEAD, not admin / AJAX / cron / CLI / REST / XML-RPC, no wp-* or .php path, no feed;
 *   - no cookie that can make a page personal (log-in, cart, session, comment author, password-protected post);
 *   - the query string is empty or only utm_* and ad click ids;
 *   - not a build render (any X-GenD-Static-Render header: those must reach WordPress), not an AI crawler;
 *   - the path is in the build and was not marked stale by an edit since (falls back until the rebuild lands);
 *   - a page that carries a guest nonce is younger than GEND_SOCIETY_STATIC_NONCE_MAX_AGE (10 h; nonces last 12-24 h).
 * The file to read is looked up by sha256(path): nothing from the request ever becomes part of a file path.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'GEND_SOCIETY_STATIC_MAX_AGE' ) ) {
	define( 'GEND_SOCIETY_STATIC_MAX_AGE', 8 * 86400 );
}

if ( ! defined( 'GEND_SOCIETY_STATIC_NONCE_MAX_AGE' ) ) {
	/** Pages that carry a guest nonce: a nonce made at the end of a 12 h tick is only good for 12 h more. */
	define( 'GEND_SOCIETY_STATIC_NONCE_MAX_AGE', 10 * 3600 );
}

if ( ! defined( 'GEND_SOCIETY_STATIC_RENDER_HEADER' ) ) {
	/** $_SERVER key of the X-GenD-Static-Render request header the on-site builder sends to its own loopback. */
	define( 'GEND_SOCIETY_STATIC_RENDER_HEADER', 'HTTP_X_GEND_STATIC_RENDER' );
}

if ( ! defined( 'GEND_SOCIETY_STATIC_RENDER_PARAM' ) ) {
	/** Cache-busting query arg on build renders (makes host and CDN page caches miss); stripped before WordPress parses. */
	define( 'GEND_SOCIETY_STATIC_RENDER_PARAM', 'gs_static_render' );
}

if ( ! function_exists( 'gend_society_static_bypass_cookies' ) ) {
	/**
	 * Cookie name prefixes that mean "this visitor may see something personal" (prefix match). The blog-manager page
	 * cache list plus common session and shop cookies of other plugins.
	 *
	 * @return string[]
	 */
	function gend_society_static_bypass_cookies(): array {
		$list = array(
			'wordpress_logged_in_', 'wordpress_sec_', 'wordpress_no_cache', 'wp-postpass_', 'comment_author_', 'wp-settings-',
			'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'wp_woocommerce_session_', 'woocommerce_recently_viewed',
			'edd_items_in_cart', 'edd_session', 'PHPSESSID', 'bm_internal', 'gs_member_post', 'gend_gl_', 'gdc_launch_',
		);
		return (array) apply_filters( 'gend_society_static_bypass_cookies', $list );
	}
}

if ( ! function_exists( 'gend_society_static_ignored_params' ) ) {
	/** Query parameters a static view may ignore (read in the browser). utm_* is always ignored. */
	function gend_society_static_ignored_params(): array {
		return array( 'fbclid', 'gclid', 'gbraid', 'wbraid', 'dclid', 'msclkid', 'ttclid', 'twclid', 'li_fat_id', 'rdt_cid', 'epik', 'igshid', 'mc_cid', 'mc_eid', '_ga', '_gl' );
	}
}

if ( ! function_exists( 'gend_society_static_path_key' ) ) {
	/**
	 * The file key of a site path: the first 32 hex characters of sha256(path). '' for a path that can never be built.
	 * Every file name is a hash, so slugs (ASCII or not) never reach the file system.
	 *
	 * @param string $path URL path as the browser sent it ("/about/").
	 */
	function gend_society_static_path_key( string $path ): string {
		if ( '' === $path || '/' !== $path[0] || strlen( $path ) > 1024 || false !== strpos( $path, '..' ) || false !== strpos( $path, '//' )
			|| preg_match( '/[\x00-\x20\x7f\\\\]/', $path ) ) {
			return '';
		}
		return substr( hash( 'sha256', $path ), 0, 32 );
	}
}

if ( ! function_exists( 'gend_society_static_is_mobile' ) ) {
	/**
	 * Desktop or mobile copy: the same test as the blog-manager page cache (wp_is_mobile() is not loaded yet).
	 *
	 * @param array|null $server $_SERVER (tests pass their own).
	 */
	function gend_society_static_is_mobile( ?array $server = null ): bool {
		$server = null === $server ? $_SERVER : $server;
		if ( isset( $server['HTTP_SEC_CH_UA_MOBILE'] ) ) {
			return '?1' === $server['HTTP_SEC_CH_UA_MOBILE'];
		}
		$ua = isset( $server['HTTP_USER_AGENT'] ) ? (string) $server['HTTP_USER_AGENT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only searched for fixed substrings.
		foreach ( array( 'Mobile', 'Android', 'Silk/', 'Kindle', 'BlackBerry', 'Opera Mini', 'Opera Mobi' ) as $n ) {
			if ( false !== strpos( $ua, $n ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'gend_society_static_render_sig' ) ) {
	/**
	 * Signature of one build render: HMAC-SHA256(key, "render|v1|<t>|<path>").
	 *
	 * @param string $key  Render key (gend_society_static_render_key(): derived from wp_salt('auth')).
	 * @param int    $t    Unix time the render was asked for.
	 * @param string $path Request path being rendered.
	 */
	function gend_society_static_render_sig( string $key, int $t, string $path ): string {
		return hash_hmac( 'sha256', 'render|v1|' . $t . '|' . $path, $key );
	}
}

if ( ! function_exists( 'gend_society_static_verify_render' ) ) {
	/**
	 * Verify an X-GenD-Static-Render header value "v1.<t>.<hex hmac>" for this path: HMAC-SHA256 only, 5-minute
	 * window, hash_equals. Pure (the key is passed in).
	 *
	 * @param string $value Header value.
	 * @param string $path  Request path.
	 * @param string $key   Render key ('' = never verifies).
	 * @param int    $now   Clock.
	 */
	function gend_society_static_verify_render( string $value, string $path, string $key, int $now ): bool {
		if ( strlen( $key ) < 32 || strlen( $value ) > 100 || ! preg_match( '/^v1\.(\d{10})\.([0-9a-f]{64})$/', $value, $m ) ) {
			return false;
		}
		$t = (int) $m[1];
		if ( abs( $now - $t ) > 300 ) {
			return false;
		}
		return hash_equals( gend_society_static_render_sig( $key, $t, $path ), $m[2] );
	}
}

if ( ! function_exists( 'gend_society_static_request_eligible' ) ) {
	/**
	 * Request-level checks (pure: reads only the arrays passed in).
	 *
	 * @param array $server  $_SERVER.
	 * @param array $get     $_GET.
	 * @param array $cookies $_COOKIE.
	 * @return string The request path when eligible, '' otherwise.
	 */
	function gend_society_static_request_eligible( array $server, array $get, array $cookies ): string {
		$method = isset( $server['REQUEST_METHOD'] ) ? (string) $server['REQUEST_METHOD'] : 'GET';
		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return '';
		}
		// A build render (verified later, in the plugin) always reaches WordPress.
		if ( isset( $server[ GEND_SOCIETY_STATIC_RENDER_HEADER ] ) || isset( $server['HTTP_X_BM_STATIC'] ) || isset( $server['HTTP_X_BM_SPEED_SCAN'] ) ) {
			return '';
		}
		$ua = isset( $server['HTTP_USER_AGENT'] ) ? (string) $server['HTTP_USER_AGENT'] : '';
		// Same AI crawler list as the blog-manager page cache: those may be answered differently by WordPress.
		if ( '' === $ua || preg_match( '~gptbot|chatgpt-user|oai-searchbot|claudebot|claude-user|claude-searchbot|anthropic-ai|perplexitybot|perplexity-user|google-extended|googleother|bytespider|ccbot|amazonbot|applebot-extended|meta-externalagent|meta-externalfetcher|cohere-ai|diffbot|youbot|duckassistbot|mistralai-user|ai2bot|timpibot|omgili~i', $ua ) ) {
			return '';
		}
		foreach ( array_keys( $get ) as $k ) {
			$k = strtolower( (string) $k );
			if ( 0 !== strpos( $k, 'utm_' ) && ! in_array( $k, gend_society_static_ignored_params(), true ) ) {
				return '';
			}
		}
		foreach ( array_keys( $cookies ) as $c ) {
			$c = (string) $c;
			foreach ( gend_society_static_bypass_cookies() as $p ) {
				if ( '' !== $p && 0 === strpos( $c, $p ) ) {
					return '';
				}
			}
		}
		// Marketing consent but no campaign click id yet: let Content Campaign set its cookie (blog-manager rule).
		$consent = isset( $cookies['gm_consent'] ) ? (string) $cookies['gm_consent'] : '';
		if ( preg_match( '/^a[01]m1$/', $consent ) && ( empty( $cookies['_cc_cid'] ) || ( ! empty( $get['fbclid'] ) && empty( $cookies['_fbc'] ) ) ) ) {
			return '';
		}
		$uri  = isset( $server['REQUEST_URI'] ) ? (string) $server['REQUEST_URI'] : '/';
		$path = (string) parse_url( $uri, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- runs before wp_parse_url is guaranteed.
		if ( '' === $path ) {
			$path = '/';
		}
		$lower = strtolower( $path );
		if ( preg_match( '#(^|/)(wp-admin|wp-login|wp-json|wp-content|wp-includes|wp-cron|xmlrpc)#', $lower )
			|| preg_match( '#\.(php|xml|txt|json)$#', $lower ) || false !== strpos( $lower, '/feed' ) ) {
			return '';
		}
		return $path;
	}
}

if ( ! function_exists( 'gend_society_static_disabled' ) ) {
	/** The kill switches: wp-config constant, and on multisite the network setting (manage_network). */
	function gend_society_static_disabled(): bool {
		if ( defined( 'GEND_SOCIETY_STATIC_DISABLE' ) && GEND_SOCIETY_STATIC_DISABLE ) {
			return true;
		}
		return function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) && '1' === (string) get_site_option( 'gend_society_static_network_off', '0' );
	}
}

if ( ! function_exists( 'gend_society_static_live' ) ) {
	/**
	 * The live build record (autoloaded option), or null when nothing may be served.
	 *
	 * @param int|null $now Clock (tests).
	 */
	function gend_society_static_live( ?int $now = null ): ?array {
		if ( gend_society_static_disabled() ) {
			return null;
		}
		$live = get_option( 'gend_society_static_live', array() );
		if ( ! is_array( $live ) || empty( $live['on'] ) || ! empty( $live['paused'] ) || ! empty( $live['stale_all'] )
			|| empty( $live['build'] ) || empty( $live['dir'] ) ) {
			return null;
		}
		if ( ( null === $now ? time() : $now ) - (int) ( $live['created_at'] ?? 0 ) > GEND_SOCIETY_STATIC_MAX_AGE ) {
			return null;
		}
		return $live;
	}
}

if ( ! function_exists( 'gend_society_static_file_for' ) ) {
	/**
	 * The file that answers a path from a live build, or '' (not built, stale since an edit, or a nonce page too old).
	 * Pages carrying a guest nonce are stored as <key>.n.html and age out by their own mtime.
	 *
	 * @param array    $live   Live record.
	 * @param string   $path   Request path.
	 * @param bool     $mobile Mobile copy (used only when the build has two variants).
	 * @param int|null $now    Clock (tests).
	 */
	function gend_society_static_file_for( array $live, string $path, bool $mobile, ?int $now = null ): string {
		$key = gend_society_static_path_key( $path );
		if ( '' === $key || ! empty( $live['stale_all'] ) || isset( $live['stale'][ $key ] ) ) {
			return '';
		}
		$v    = ( $mobile && 2 === (int) ( $live['variants'] ?? 1 ) ) ? 'm' : 'd';
		$base = rtrim( (string) $live['dir'], '/\\' ) . '/pages/' . $v . '/' . $key;
		if ( is_file( $base . '.html' ) ) {
			return $base . '.html';
		}
		if ( is_file( $base . '.n.html' ) ) {
			$age = ( null === $now ? time() : $now ) - (int) @filemtime( $base . '.n.html' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- stat of a file checked above.
			return $age <= GEND_SOCIETY_STATIC_NONCE_MAX_AGE ? $base . '.n.html' : '';
		}
		return '';
	}
}

if ( ! function_exists( 'gend_society_static_count_hit' ) ) {
	/**
	 * One byte appended to today's counter file (no database write per view).
	 *
	 * @param array $live Live record.
	 */
	function gend_society_static_count_hit( array $live ): void {
		$base = dirname( rtrim( (string) $live['dir'], '/\\' ) );
		@file_put_contents( $base . '/hits-' . gmdate( 'Ymd' ) . '.log', '.', FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- best-effort counter; runs before WP_Filesystem exists.
	}
}

if ( ! function_exists( 'gend_society_static_try_serve' ) ) {
	/** Serve the static copy and exit, or return and let WordPress answer. */
	function gend_society_static_try_serve(): void {
		if ( defined( 'GEND_SOCIETY_STATIC_TRIED' ) ) {
			return;
		}
		define( 'GEND_SOCIETY_STATIC_TRIED', true );
		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX )
			|| defined( 'REST_REQUEST' ) || defined( 'XMLRPC_REQUEST' ) || is_admin() ) {
			return;
		}
		$live = gend_society_static_live();
		if ( null === $live ) {
			return;
		}
		$path = gend_society_static_request_eligible( $_SERVER, $_GET, $_COOKIE ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing decision, no state change.
		if ( '' === $path ) {
			return;
		}
		$file = gend_society_static_file_for( $live, $path, gend_society_static_is_mobile() );
		if ( '' === $file ) {
			return;
		}
		$etag = '"gs-' . substr( hash( 'sha256', $live['build'] . '|' . $file . '|' . (int) @filemtime( $file ) ), 0, 20 ) . '"'; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- file checked above.
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-GenD-Static: HIT' );
		header( 'Cache-Control: no-cache, must-revalidate, max-age=0' );
		header( 'Vary: Cookie, User-Agent' );
		header( 'ETag: ' . $etag );
		gend_society_static_count_hit( $live );
		if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && trim( (string) $_SERVER['HTTP_IF_NONE_MATCH'] ) === $etag ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to a fixed string.
			http_response_code( 304 );
			exit;
		}
		$size = (int) @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- checked below.
		if ( $size > 0 ) {
			header( 'Content-Length: ' . $size );
		}
		if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a page this site built.
		}
		exit;
	}
}
