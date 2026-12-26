<?php
/**
 * Fast pages (Plan D), serving half: hand a guest the static copy gend.me built, before WordPress renders anything.
 *
 * Loaded two ways, never by the module loader (manifest 'partials'):
 *   1. the drop-in wp-content/mu-plugins/gend-society-static.php that inc/static-pages.php writes when fast pages are
 *      switched on. mu-plugins load before every plugin, so a static hit answers before the blog-manager page cache
 *      (BM_Speed_Cache::serve() runs when blog-manager.php is included) and the two never cache the same view twice;
 *   2. inc/static-pages.php itself, at include time, when the drop-in could not be written (then the page cache, which
 *      loads earlier, may answer first: both are fast, nothing is served twice).
 *
 * Only plain PHP and the WordPress functions that exist before plugins load (get_option, apply_filters, is_admin).
 *
 * A view is served from the build only when ALL of these hold, otherwise WordPress answers as usual:
 *   - fast pages are on, not paused, not killed (option gend_society_static_live, constant GEND_SOCIETY_STATIC_DISABLE);
 *   - the build is younger than GEND_SOCIETY_STATIC_MAX_AGE (guest nonces inside the pages last 12-24 h);
 *   - GET or HEAD, not admin / AJAX / cron / CLI / REST / XML-RPC, no wp-* or .php path, no feed;
 *   - no cookie that can make a page personal (log-in, cart, session, comment author, password-protected post);
 *   - the query string is empty or only utm_* and ad click ids;
 *   - the request is not a verified build render from gend.me (that one must reach WordPress);
 *   - the path is in the build and was not marked stale by an edit since (falls back until the rebuild lands).
 * The file to read is looked up by sha256(path): nothing from the request ever becomes part of a file path.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'GEND_SOCIETY_STATIC_MAX_AGE' ) ) {
	define( 'GEND_SOCIETY_STATIC_MAX_AGE', 20 * 3600 );
}

if ( ! defined( 'GEND_SOCIETY_STATIC_HEADER' ) ) {
	/** $_SERVER key of the X-GenD-Static request header the builder sends. */
	define( 'GEND_SOCIETY_STATIC_HEADER', 'HTTP_X_GEND_STATIC' );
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
	/** Desktop or mobile copy: the same test as the blog-manager page cache (wp_is_mobile() is not loaded yet). */
	function gend_society_static_is_mobile(): bool {
		if ( isset( $_SERVER['HTTP_SEC_CH_UA_MOBILE'] ) ) {
			return '?1' === $_SERVER['HTTP_SEC_CH_UA_MOBILE'];
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only searched for fixed substrings.
		foreach ( array( 'Mobile', 'Android', 'Silk/', 'Kindle', 'BlackBerry', 'Opera Mini', 'Opera Mobi' ) as $n ) {
			if ( false !== strpos( $ua, $n ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'gend_society_static_job_key' ) ) {
	/**
	 * Per-job HMAC key the hub hands the builder: HMAC(site secret, "gend-static-job|v1|install|job|exp"). The builder
	 * never holds the site secret, and a job key stops working at exp.
	 *
	 * @param string $secret     Site secret (raw option value).
	 * @param string $install_id This install's id.
	 * @param string $job        Job id.
	 * @param int    $exp        Expiry (unix).
	 */
	function gend_society_static_job_key( string $secret, string $install_id, string $job, int $exp ): string {
		return hash_hmac( 'sha256', 'gend-static-job|v1|' . $install_id . '|' . $job . '|' . $exp, $secret );
	}
}

if ( ! function_exists( 'gend_society_static_verify_header' ) ) {
	/**
	 * Verify an X-GenD-Static header: "v1.<job>.<exp>.<t>.<hex hmac(job key, purpose|t)>".
	 *
	 * @param string      $value      Header value.
	 * @param string      $purpose    'manifest' or 'render'.
	 * @param string|null $secret     Site secret (null = read the option).
	 * @param string|null $install_id Install id (null = read the option).
	 * @param int|null    $now        Clock (tests).
	 */
	function gend_society_static_verify_header( string $value, string $purpose, ?string $secret = null, ?string $install_id = null, ?int $now = null ): bool {
		$now = null === $now ? time() : $now;
		if ( strlen( $value ) > 200 || ! preg_match( '/^v1\.([a-z0-9]{8,40})\.(\d{10})\.(\d{10})\.([0-9a-f]{64})$/', $value, $m ) ) {
			return false;
		}
		$exp = (int) $m[2];
		$t   = (int) $m[3];
		// Job keys live at most 3 hours; one signed header at most 5 minutes.
		if ( $exp < $now || $exp > $now + 3 * 3600 || abs( $now - $t ) > 300 ) {
			return false;
		}
		$secret     = null === $secret ? (string) get_option( 'gend_society_static_secret', '' ) : $secret;
		$install_id = null === $install_id ? (string) get_option( 'gend_society_install_id', '' ) : $install_id;
		if ( strlen( $secret ) < 32 || '' === $install_id ) {
			return false;
		}
		$key  = gend_society_static_job_key( $secret, $install_id, $m[1], $exp );
		$want = hash_hmac( 'sha256', $purpose . '|' . $t, $key );
		return hash_equals( $want, $m[4] );
	}
}

if ( ! function_exists( 'gend_society_static_is_build_render' ) ) {
	/** Is this request gend.me's builder rendering a page (verified)? Cached per request. */
	function gend_society_static_is_build_render(): bool {
		static $is = null;
		if ( null === $is ) {
			$v  = isset( $_SERVER[ GEND_SOCIETY_STATIC_HEADER ] ) ? (string) $_SERVER[ GEND_SOCIETY_STATIC_HEADER ] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified by HMAC.
			$is = '' !== $v && gend_society_static_verify_header( $v, 'render' );
		}
		return $is;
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

if ( ! function_exists( 'gend_society_static_live' ) ) {
	/** The live build record (autoloaded option), or null when nothing may be served. */
	function gend_society_static_live(): ?array {
		if ( defined( 'GEND_SOCIETY_STATIC_DISABLE' ) && GEND_SOCIETY_STATIC_DISABLE ) {
			return null;
		}
		$live = get_option( 'gend_society_static_live', array() );
		if ( ! is_array( $live ) || empty( $live['on'] ) || ! empty( $live['paused'] ) || ! empty( $live['killed'] )
			|| empty( $live['build'] ) || empty( $live['dir'] ) ) {
			return null;
		}
		if ( time() - (int) ( $live['created_at'] ?? 0 ) > GEND_SOCIETY_STATIC_MAX_AGE ) {
			return null; // too old: guest nonces may have expired. The hourly check asks for a rebuild.
		}
		return $live;
	}
}

if ( ! function_exists( 'gend_society_static_file_for' ) ) {
	/**
	 * The file that answers a path from a live build, or '' (not built, or stale since an edit).
	 *
	 * @param array  $live   Live record.
	 * @param string $path   Request path.
	 * @param bool   $mobile Mobile copy.
	 */
	function gend_society_static_file_for( array $live, string $path, bool $mobile ): string {
		$key = gend_society_static_path_key( $path );
		if ( '' === $key || ! empty( $live['stale_all'] ) || isset( $live['stale'][ $key ] ) ) {
			return '';
		}
		$file = rtrim( (string) $live['dir'], '/\\' ) . '/pages/' . ( $mobile ? 'm' : 'd' ) . '/' . $key . '.html';
		return is_file( $file ) ? $file : '';
	}
}

if ( ! function_exists( 'gend_society_static_count_hit' ) ) {
	/** One byte appended to today's counter file (no database write per view). */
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
			|| defined( 'REST_REQUEST' ) || defined( 'XMLRPC_REQUEST' ) || is_admin() || ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
			return;
		}
		$live = gend_society_static_live();
		if ( null === $live ) {
			return;
		}
		$path = gend_society_static_request_eligible( $_SERVER, $_GET, $_COOKIE ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing decision, no state change.
		if ( '' === $path || gend_society_static_is_build_render() ) {
			return;
		}
		$mobile = gend_society_static_is_mobile();
		$file   = gend_society_static_file_for( $live, $path, $mobile );
		if ( '' === $file ) {
			return;
		}
		$etag = '"gs-' . substr( hash( 'sha256', $live['build'] . '|' . $file ), 0, 20 ) . '"';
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
			readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming a verified static page.
		}
		exit;
	}
}
