<?php
/**
 * Fast pages: this site builds static copies of its own public pages and hands them to guests. Everything runs on
 * the member's own WordPress server, in PHP (owner decision 2026-12-26): nothing is built, stored or served by
 * gend.me, no gend.me route is called, nothing is copied off the site, and there is no gend.me cost.
 *
 * Full build only (manifest tier `updater`, needs `standalone`): never in the wordpress.org build. Needs the site to
 * be connected to gend.me (owner decision 2026-12-26); disconnecting switches fast pages off and deletes the copies.
 *
 * The loop
 *   1. Switch on (GenD page, manage_options + nonce). A test render of the home page must pass first.
 *   2. Build, in small time-boxed batches on WP-Cron (or Action Scheduler when present), one page at a time:
 *        - build only the pages the site owner selected on the GenD page (gend_society_static_candidates(); default
 *          on first switch-on: home page + published pages, no posts; new pages join only when "Include new pages
 *          automatically" is ticked). Exclusions are filterable and shown greyed with their reasons;
 *        - render each as a logged-out guest through a loopback request to the site itself, carrying a short-lived
 *          HMAC header (key from wp_salt('auth'), 5-minute window, bound to the path, hash_equals) and a
 *          cache-busting query arg, so page caches miss and the render is fresh;
 *        - refuse pages that set cookies, say private/no-store, are noindex, are not complete 200 HTML, or contain
 *          PHP tags; desktop + mobile only when the theme's output differs (checked on each full build);
 *        - transform (inc/static-transform.php) and write uploads/gend-static/<build>/pages/{d|m}/<key>.html.
 *      A full build goes to a new folder and goes live with one option write; the previous build is kept for
 *      rollback. A path rebuild writes into the live folder (file by file, temp + rename).
 *   3. Serve: inc/static-serve.php (mu-plugin drop-in) for guests only; any miss falls back to WordPress.
 *   4. Edits mark the changed paths stale at once (served by WordPress again) and queue a rebuild of those paths;
 *      theme, menu, widget, Customizer and template-part changes stop serving everything and queue a full build.
 *
 * Build cost: every batch and every loopback render is an ordinary PHP request with this plugin loaded, so the
 * compute meter (inc/compute-meter.php) already counts its CPU seconds in the hourly report. The panel shows the
 * batch CPU time too; it is not added to the meter a second time.
 *
 * Kill switches: the panel's Pause and Turn off, the constant GEND_SOCIETY_STATIC_DISABLE, and on multisite the
 * network switch (manage_network).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/static-serve.php';
require_once __DIR__ . '/static-transform.php';

const GEND_SOCIETY_STATIC_DROPIN_MARK = 'gend-society-static-dropin v2';
const GEND_SOCIETY_STATIC_MAX_HTML    = 4 * 1024 * 1024; // one rendered page

// A build render's cache-busting arg is ours: take it out before anything else reads the query string.
if ( isset( $_SERVER[ GEND_SOCIETY_STATIC_RENDER_HEADER ] ) && isset( $_GET[ GEND_SOCIETY_STATIC_RENDER_PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- removes our own cache-busting arg, no state change.
	unset( $_GET[ GEND_SOCIETY_STATIC_RENDER_PARAM ], $_REQUEST[ GEND_SOCIETY_STATIC_RENDER_PARAM ] );
	foreach ( array( 'REQUEST_URI', 'QUERY_STRING' ) as $gend_society_static_k ) {
		if ( isset( $_SERVER[ $gend_society_static_k ] ) ) {
			$_SERVER[ $gend_society_static_k ] = (string) preg_replace( '/(^|[?&])' . GEND_SOCIETY_STATIC_RENDER_PARAM . '=[^&#]*&?/', '$1', (string) $_SERVER[ $gend_society_static_k ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only our own arg removed.
			$_SERVER[ $gend_society_static_k ] = (string) preg_replace( '/[?&]$/', '', $_SERVER[ $gend_society_static_k ] );
		}
	}
	unset( $gend_society_static_k );
}

// Without the drop-in (mu-plugins not writable) serve right here, at include time.
gend_society_static_try_serve();

/* -------------------------------------------------------------------------
 * State
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_available' ) ) {
	/**
	 * Can fast pages run here at all?
	 *
	 * @return true|WP_Error
	 */
	function gend_society_static_available() {
		if ( ! gend_society_static_connected() ) {
			return new WP_Error( 'gs_static_not_connected', __( 'Connect to gend.me to use fast pages.', 'gend-society' ) );
		}
		if ( gend_society_static_disabled() ) {
			return new WP_Error( 'gs_static_disabled', __( 'Fast pages are switched off for this site (GEND_SOCIETY_STATIC_DISABLE or the network setting).', 'gend-society' ) );
		}
		if ( '' === (string) get_option( 'permalink_structure', '' ) ) {
			return new WP_Error( 'gs_static_permalinks', __( 'Turn on pretty permalinks (Settings > Permalinks) first: plain ?p= links cannot be served as fast pages.', 'gend-society' ) );
		}
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) || empty( $up['basedir'] ) || ! wp_is_writable( (string) $up['basedir'] ) ) {
			return new WP_Error( 'gs_static_uploads', __( 'The uploads folder is not writable, so fast pages have nowhere to go.', 'gend-society' ) );
		}
		return true;
	}
}

if ( ! function_exists( 'gend_society_static_settings' ) ) {
	/** Site settings (non-autoloaded). */
	function gend_society_static_settings(): array {
		$s = get_option( 'gend_society_static_settings', array() );
		return array_merge(
			array(
				'defer_js' => 0,
			),
			is_array( $s ) ? $s : array()
		);
	}
}

if ( ! function_exists( 'gend_society_static_state' ) ) {
	/** Non-autoloaded working state: last build summary, last error, history. */
	function gend_society_static_state(): array {
		$s = get_option( 'gend_society_static_state', array() );
		return array_merge(
			array(
				'error'  => '',
				'last'   => null, // { build, created_at, pages, variants, excluded: [ {path, reason} ], failed: [...], seconds, cpu }
				'events' => array(),
			),
			is_array( $s ) ? $s : array()
		);
	}
}

if ( ! function_exists( 'gend_society_static_state_set' ) ) {
	/**
	 * Merge into the working state; optionally log one event line.
	 *
	 * @param array  $fields Fields.
	 * @param string $event  Event text ('' = none).
	 */
	function gend_society_static_state_set( array $fields, string $event = '' ): void {
		$s = array_merge( gend_society_static_state(), $fields );
		if ( '' !== $event ) {
			$s['events'][] = array(
				'at'   => time(),
				'text' => mb_substr( $event, 0, 240 ),
			);
			$s['events']   = array_slice( $s['events'], -25 );
		}
		update_option( 'gend_society_static_state', $s, false );
	}
}

if ( ! function_exists( 'gend_society_static_live_get' ) ) {
	/** The live record whatever its state (the serving check is gend_society_static_live()). */
	function gend_society_static_live_get(): array {
		$l = get_option( 'gend_society_static_live', array() );
		return is_array( $l ) ? $l : array();
	}
}

if ( ! function_exists( 'gend_society_static_live_set' ) ) {
	/**
	 * Merge into the live record (autoloaded: the drop-in reads it on every guest view, keep it small). This single
	 * option write is the atomic switch between builds.
	 *
	 * @param array $fields Fields.
	 */
	function gend_society_static_live_set( array $fields ): void {
		update_option( 'gend_society_static_live', array_merge( gend_society_static_live_get(), $fields ), true );
	}
}

if ( ! function_exists( 'gend_society_static_base_dir' ) ) {
	/** uploads/gend-static (created with a deny .htaccess and an empty index.html). '' when not writable. */
	function gend_society_static_base_dir(): string {
		$up = wp_upload_dir( null, false );
		if ( ! empty( $up['error'] ) || empty( $up['basedir'] ) ) {
			return '';
		}
		$dir = trailingslashit( (string) $up['basedir'] ) . 'gend-static';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			// Apache: no listings, no PHP, and the page files are only ever handed out by the drop-in (by key).
			@file_put_contents( $dir . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|php\\d|html|json|log)$\">\nRequire all denied\n</FilesMatch>\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small fixed file.
		}
		if ( ! file_exists( $dir . '/index.html' ) ) {
			@file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- empty index.
		}
		return is_writable( $dir ) ? $dir : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- direct check before writing.
	}
}

if ( ! function_exists( 'gend_society_static_base_url' ) ) {
	/** URL of uploads/gend-static. */
	function gend_society_static_base_url(): string {
		$up = wp_upload_dir( null, false );
		return empty( $up['baseurl'] ) ? '' : trailingslashit( set_url_scheme( (string) $up['baseurl'] ) ) . 'gend-static';
	}
}

if ( ! function_exists( 'gend_society_static_new_build_id' ) ) {
	/** A build folder name: b<UTC time>-<random>. Only names of this shape are ever deleted or served. */
	function gend_society_static_new_build_id(): string {
		return 'b' . gmdate( 'YmdHis' ) . '-' . strtolower( wp_generate_password( 6, false ) );
	}
}

if ( ! function_exists( 'gend_society_static_valid_build_id' ) ) {
	/**
	 * Is this a build folder name we make?
	 *
	 * @param string $id Name.
	 */
	function gend_society_static_valid_build_id( string $id ): bool {
		return (bool) preg_match( '/^b\d{14}-[a-z0-9]{6}$/', $id );
	}
}

/* -------------------------------------------------------------------------
 * Files: the only writer and the only remover
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_write' ) ) {
	/**
	 * Write one file of a build (temp + rename). The relative name must match the allow-list, so nothing outside the
	 * build folder and nothing executable can ever be written.
	 *
	 * @param string $build_dir Build folder (inside uploads/gend-static).
	 * @param string $rel       pages/{d|m}/<32 hex>[.n].html, assets/<16 hex>.css or build.json.
	 * @param string $content   Bytes.
	 * @return bool
	 */
	function gend_society_static_write( string $build_dir, string $rel, string $content ): bool {
		if ( ! preg_match( '#^(pages/[dm]/[0-9a-f]{32}(\.n)?\.html|assets/[0-9a-f]{16}\.css|build\.json)$#', $rel )
			|| ! gend_society_static_valid_build_id( basename( $build_dir ) ) ) {
			return false;
		}
		if ( preg_match( '/<\?(php|=)/i', $content ) ) {
			return false; // some hosts run .html through PHP: never write anything PHP would execute.
		}
		$file = rtrim( $build_dir, '/\\' ) . '/' . $rel;
		if ( ! is_dir( dirname( $file ) ) && ! wp_mkdir_p( dirname( $file ) ) ) {
			return false;
		}
		if ( 0 === strpos( $rel, 'assets/' ) && is_file( $file ) ) {
			return true; // content-addressed: same name, same bytes.
		}
		$tmp = $file . '.' . strtolower( wp_generate_password( 8, false ) ) . '.tmp';
		if ( false === @file_put_contents( $tmp, $content ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- written then renamed atomically.
			return false;
		}
		if ( ! @rename( $tmp, $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap.
			wp_delete_file( $tmp );
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'gend_society_static_rmdir' ) ) {
	/**
	 * Remove a build folder under uploads/gend-static (refuses anything else; links never followed).
	 *
	 * @param string $dir Folder.
	 */
	function gend_society_static_rmdir( string $dir ): void {
		$base = gend_society_static_base_dir();
		$real = realpath( $dir );
		$rb   = '' !== $base ? realpath( $base ) : false;
		if ( false === $real || false === $rb || is_link( $dir ) || ! gend_society_static_valid_build_id( basename( $real ) )
			|| trailingslashit( wp_normalize_path( $rb ) ) !== trailingslashit( wp_normalize_path( dirname( $real ) ) ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $real, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $f ) {
			if ( $f->isDir() && ! $f->isLink() ) {
				@rmdir( $f->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- inside our folder.
			} else {
				wp_delete_file( $f->getPathname() );
			}
		}
		@rmdir( $real ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- inside our folder.
	}
}

if ( ! function_exists( 'gend_society_static_cleanup' ) ) {
	/**
	 * Delete every build folder except the live one, the previous one (rollback) and a build in progress; old hit logs.
	 *
	 * @param string[] $keep Build ids to keep ([] = delete all builds).
	 */
	function gend_society_static_cleanup( array $keep ): void {
		$base = gend_society_static_base_dir();
		if ( '' === $base ) {
			return;
		}
		foreach ( (array) glob( $base . '/b*', GLOB_ONLYDIR ) as $d ) {
			$b = basename( (string) $d );
			if ( gend_society_static_valid_build_id( $b ) && ! in_array( $b, $keep, true ) ) {
				gend_society_static_rmdir( (string) $d );
			}
		}
		foreach ( (array) glob( $base . '/hits-*.log' ) as $h ) {
			if ( empty( $keep ) || filemtime( (string) $h ) < time() - 8 * DAY_IN_SECONDS ) {
				wp_delete_file( (string) $h );
			}
		}
	}
}

/* -------------------------------------------------------------------------
 * Drop-in (mu-plugin) so static hits answer before any plugin loads
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_dropin_path' ) ) {
	/** wp-content/mu-plugins/gend-society-static.php */
	function gend_society_static_dropin_path(): string {
		return WPMU_PLUGIN_DIR . '/gend-society-static.php';
	}
}

if ( ! function_exists( 'gend_society_static_dropin_source' ) ) {
	/** The drop-in: requires inc/static-serve.php while this plugin is active (site or network); inert otherwise. */
	function gend_society_static_dropin_source(): string {
		$basename = plugin_basename( GEND_SOCIETY_FILE );
		$serve    = wp_normalize_path( __DIR__ . '/static-serve.php' );
		return "<?php\n/**\n * Plugin Name: GenD Society fast pages (drop-in)\n * Description: Written by GenD Society to serve this site's own static copies to guests before plugins load. Safe to delete: GenD Society writes it again while fast pages are on.\n * " . GEND_SOCIETY_STATIC_DROPIN_MARK . "\n */\n"
			. "defined( 'ABSPATH' ) || exit;\n"
			. '$gend_society_static_serve = ' . var_export( $serve, true ) . ";\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- writes a PHP string literal.
			. '$gend_society_static_base  = ' . var_export( $basename, true ) . ";\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- writes a PHP string literal.
			. "if ( is_file( \$gend_society_static_serve ) && ( in_array( \$gend_society_static_base, (array) get_option( 'active_plugins', array() ), true )\n"
			. "\t|| ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ \$gend_society_static_base ] ) ) ) ) {\n"
			. "\trequire_once \$gend_society_static_serve;\n\tgend_society_static_try_serve();\n}\nunset( \$gend_society_static_serve, \$gend_society_static_base );\n";
	}
}

if ( ! function_exists( 'gend_society_static_dropin_sync' ) ) {
	/**
	 * Write (on) or remove (off) the drop-in. Only ever removes or replaces a file carrying our mark.
	 *
	 * @param bool $on Wanted state.
	 * @return bool Whether the drop-in is now in place (on) or gone (off).
	 */
	function gend_society_static_dropin_sync( bool $on ): bool {
		$file = gend_society_static_dropin_path();
		$have = is_file( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		$ours = '' !== $have && false !== strpos( $have, 'gend-society-static-dropin' );
		if ( ! $on ) {
			if ( $ours ) {
				wp_delete_file( $file );
			}
			return ! is_file( $file );
		}
		$want = gend_society_static_dropin_source();
		if ( $have === $want ) {
			return true;
		}
		if ( '' !== $have && ! $ours ) {
			return false; // somebody else's file with our name: leave it alone.
		}
		if ( ! is_dir( WPMU_PLUGIN_DIR ) && ! wp_mkdir_p( WPMU_PLUGIN_DIR ) ) {
			return false;
		}
		$tmp = $file . '.' . strtolower( wp_generate_password( 8, false ) ) . '.tmp';
		if ( false === @file_put_contents( $tmp, $want ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- written then renamed atomically.
			return false;
		}
		if ( ! @rename( $tmp, $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap.
			wp_delete_file( $tmp );
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'gend_society_static_dropin_wanted' ) ) {
	/** Single site: while fast pages are on. Multisite: the file serves every site, so it stays while any site may use it. */
	function gend_society_static_dropin_wanted(): bool {
		if ( is_multisite() ) {
			return ! gend_society_static_disabled();
		}
		$live = gend_society_static_live_get();
		return ! empty( $live['on'] );
	}
}

/* -------------------------------------------------------------------------
 * Render key + loopback render
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_render_key' ) ) {
	/** The render HMAC key: derived from wp_salt('auth') and this site's home URL. Never stored, never sent. */
	function gend_society_static_render_key(): string {
		if ( ! function_exists( 'wp_salt' ) ) {
			return '';
		}
		return hash_hmac( 'sha256', 'gend-society-static-render|v1|' . home_url( '/' ), wp_salt( 'auth' ) );
	}
}

if ( ! function_exists( 'gend_society_static_is_build_render' ) ) {
	/** Is this request a verified build render of this site? (Needs wp_salt: false before pluggable.php loads.) */
	function gend_society_static_is_build_render(): bool {
		static $is = null;
		if ( null !== $is ) {
			return $is;
		}
		$v = isset( $_SERVER[ GEND_SOCIETY_STATIC_RENDER_HEADER ] ) ? (string) $_SERVER[ GEND_SOCIETY_STATIC_RENDER_HEADER ] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified by HMAC.
		if ( '' === $v || ! function_exists( 'wp_salt' ) ) {
			return false; // not cached: wp_salt may not be loaded yet.
		}
		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared inside an HMAC only.
		$is   = gend_society_static_verify_render( $v, '' === $path ? '/' : $path, gend_society_static_render_key(), time() );
		return $is;
	}
}

if ( ! function_exists( 'gend_society_static_user_agent' ) ) {
	/**
	 * The user agent of a desktop or mobile render.
	 *
	 * @param bool $mobile Mobile.
	 */
	function gend_society_static_user_agent( bool $mobile ): string {
		return $mobile
			? 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Mobile Safari/537.36 GenDSocietyStatic/1'
			: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36 GenDSocietyStatic/1';
	}
}

if ( ! function_exists( 'gend_society_static_check_response' ) ) {
	/**
	 * Is a render usable as a static page? Pure.
	 *
	 * @param int    $code    HTTP status.
	 * @param array  $headers Lower-case header name => string|string[].
	 * @param string $body    Body.
	 * @return string '' when usable, otherwise the reason the page stays dynamic.
	 */
	function gend_society_static_check_response( int $code, array $headers, string $body ): string {
		$h = static function ( string $n ) use ( $headers ): string {
			$v = $headers[ $n ] ?? '';
			return is_array( $v ) ? implode( ', ', $v ) : (string) $v;
		};
		if ( 200 !== $code ) {
			return ( $code >= 300 && $code < 400 ) ? __( 'redirects elsewhere', 'gend-society' ) : sprintf( /* translators: %d: HTTP status. */ __( 'answered HTTP %d', 'gend-society' ), $code );
		}
		if ( 'ok' !== $h( 'x-gend-static-render' ) ) {
			return __( 'the render was not answered by WordPress (a cache in front of the site answered)', 'gend-society' );
		}
		if ( false === stripos( $h( 'content-type' ), 'text/html' ) ) {
			return __( 'not an HTML page', 'gend-society' );
		}
		if ( '' !== $h( 'set-cookie' ) ) {
			return __( 'sets a cookie for guests', 'gend-society' );
		}
		if ( preg_match( '/\b(private|no-store)\b/i', $h( 'cache-control' ) ) ) {
			return __( 'the site marks it private (no-store)', 'gend-society' );
		}
		if ( strlen( $body ) >= GEND_SOCIETY_STATIC_MAX_HTML ) {
			return __( 'too large (over 4 MB)', 'gend-society' );
		}
		if ( false === stripos( $body, '</html>' ) ) {
			return __( 'the page was incomplete', 'gend-society' );
		}
		if ( preg_match( '/<\?(php|=)/i', $body ) ) {
			return __( 'contains PHP tags', 'gend-society' );
		}
		if ( gend_society_static_is_noindex( $body ) ) {
			return __( 'noindex', 'gend-society' );
		}
		return '';
	}
}

if ( ! function_exists( 'gend_society_static_render' ) ) {
	/**
	 * Render one path as a logged-out guest through a loopback request.
	 *
	 * @param string $path   Path.
	 * @param bool   $mobile Mobile user agent.
	 * @return array{html:string}|WP_Error WP_Error message = the reason the page stays dynamic.
	 */
	function gend_society_static_render( string $path, bool $mobile ) {
		$key = gend_society_static_render_key();
		if ( '' === $key || '' === gend_society_static_path_key( $path ) ) {
			return new WP_Error( 'gs_static_render', __( 'cannot be rendered', 'gend-society' ) );
		}
		$t    = time();
		$home = wp_parse_url( home_url( '/' ) );
		$url  = ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . (int) $home['port'] : '' ) . $path;
		$url  = add_query_arg( GEND_SOCIETY_STATIC_RENDER_PARAM, $t . wp_rand( 100, 999 ), $url );
		$res  = wp_remote_get(
			$url,
			array(
				'timeout'             => (int) apply_filters( 'gend_society_static_render_timeout', 15 ),
				'redirection'         => 0,
				'sslverify'           => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's loopback filter, as in wp-cron.php.
				'limit_response_size' => GEND_SOCIETY_STATIC_MAX_HTML,
				'cookies'             => array(),
				'user-agent'          => gend_society_static_user_agent( $mobile ),
				'headers'             => array(
					'X-GenD-Static-Render' => 'v1.' . $t . '.' . gend_society_static_render_sig( $key, $t, $path ),
					'X-BM-Static'          => 'gend-society-render', // blog-manager page cache: skip for this request.
					'Cache-Control'        => 'no-cache',
					'Pragma'               => 'no-cache',
					'Accept'               => 'text/html',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'gs_static_render', __( 'the site did not answer its own request', 'gend-society' ) . ' (' . mb_substr( $res->get_error_message(), 0, 120 ) . ')' );
		}
		$headers = array();
		foreach ( array( 'content-type', 'set-cookie', 'cache-control', 'x-gend-static-render' ) as $n ) {
			$v = wp_remote_retrieve_header( $res, $n );
			if ( '' !== $v && array() !== $v ) {
				$headers[ $n ] = $v;
			}
		}
		$body   = (string) wp_remote_retrieve_body( $res );
		$reason = gend_society_static_check_response( (int) wp_remote_retrieve_response_code( $res ), $headers, $body );
		return '' === $reason ? array( 'html' => $body ) : new WP_Error( 'gs_static_refused', $reason );
	}
}

/* -------------------------------------------------------------------------
 * What to build: candidates and visible exclusions
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_excluded_prefixes' ) ) {
	/** Path prefixes that are never static (relative to the home path); filter gend_society_static_excludes. */
	function gend_society_static_excluded_prefixes(): array {
		$ex = array( '/cart', '/checkout', '/my-account', '/account', '/login', '/log-in', '/register', '/sign-up', '/signup', '/lost-password', '/reset-password', '/wp-', '/members/', '/groups/', '/activity/', '/forums/', '/order-pay', '/order-received', '/sso' );
		$f  = get_option( 'bm_speed_fixes' );
		if ( is_array( $f ) && ! empty( $f['cache_exclude'] ) ) {
			$ex = array_merge( $ex, array_map( 'strval', (array) $f['cache_exclude'] ) );
		}
		return array_values( array_unique( array_filter( array_map( 'strval', (array) apply_filters( 'gend_society_static_excludes', $ex ) ) ) ) );
	}
}

if ( ! function_exists( 'gend_society_static_personal_shortcodes' ) ) {
	/** Shortcodes and blocks whose output depends on the visitor (cart, checkout, account, log-in forms). Filterable. */
	function gend_society_static_personal_shortcodes(): array {
		return array_values(
			(array) apply_filters(
				'gend_society_static_personal_shortcodes',
				array(
					'woocommerce_cart', 'woocommerce_checkout', 'woocommerce_my_account', 'woocommerce_order_tracking',
					'edd_checkout', 'purchase_history', 'download_history', 'edd_profile_editor', 'edd_login', 'edd_register',
					'pmpro_account', 'pmpro_checkout', 'pmpro_login', 'mepr-account-form', 'mepr-login-form', 'rcp_login', 'rcp_register',
					'bbp-login', 'bbp-register', 'bbp-lost-pass', 'ultimatemember', 'wpmem_form', 'gend_login', 'gend_account',
					'wp:woocommerce/cart', 'wp:woocommerce/checkout', 'wp:woocommerce/mini-cart', 'wp:woocommerce/customer-account', 'wp:loginout',
				)
			)
		);
	}
}

if ( ! function_exists( 'gend_society_static_exclusion_reason' ) ) {
	/**
	 * Why a page must stay dynamic before it is even rendered ('' = build it). Pure apart from the filters.
	 *
	 * @param string $rel        Path relative to the home path.
	 * @param string $content    Post content.
	 * @param bool   $noindex    Marked noindex by an SEO plugin.
	 * @param bool   $shop_page  A WooCommerce / EDD cart, checkout or account page.
	 * @param array  $prefixes   Excluded path prefixes.
	 * @param array  $shortcodes Personal shortcodes/blocks.
	 */
	function gend_society_static_exclusion_reason( string $rel, string $content, bool $noindex, bool $shop_page, array $prefixes, array $shortcodes ): string {
		if ( $shop_page ) {
			return __( 'cart, checkout or account page', 'gend-society' );
		}
		foreach ( $prefixes as $e ) {
			// Whole path segments only ("/account" matches /account and /account/x, not /account-area); a prefix that
			// ends in "/" or "-" ("/wp-") matches anything that starts with it.
			$tail = substr( $rel, strlen( $e ) );
			if ( '' !== $e && '/' !== $e && 0 === stripos( $rel, $e ) && ( '' === $tail || '/' === $tail[0] || in_array( substr( $e, -1 ), array( '/', '-' ), true ) ) ) {
				/* translators: %s: path prefix. */
				return sprintf( __( 'excluded path (%s)', 'gend-society' ), $e );
			}
		}
		if ( $noindex ) {
			return __( 'noindex', 'gend-society' );
		}
		foreach ( $shortcodes as $sc ) {
			$sc = (string) $sc;
			if ( 0 === strpos( $sc, 'wp:' ) ? false !== strpos( $content, '<!-- ' . $sc ) : (bool) preg_match( '/\[' . preg_quote( $sc, '/' ) . '[\s\]\/]/', $content ) ) {
				/* translators: %s: shortcode or block name. */
				return sprintf( __( 'shows something personal (%s)', 'gend-society' ), $sc );
			}
		}
		return '';
	}
}

if ( ! function_exists( 'gend_society_static_seo_noindex' ) ) {
	/**
	 * Is a post marked noindex by blog-manager, Yoast or Rank Math?
	 *
	 * @param int $id Post id.
	 */
	function gend_society_static_seo_noindex( int $id ): bool {
		if ( get_post_meta( $id, '_bm_noindex', true ) || '1' === (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		$rm = get_post_meta( $id, 'rank_math_robots', true );
		return is_array( $rm ) && in_array( 'noindex', $rm, true );
	}
}

if ( ! function_exists( 'gend_society_static_path_of_url' ) ) {
	/**
	 * Path of a URL on this site ('' when not on this host).
	 *
	 * @param string $url URL.
	 */
	function gend_society_static_path_of_url( string $url ): string {
		$h = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		return '' === $url ? '' : gend_society_static_same_origin_path( $url, $h );
	}
}

if ( ! function_exists( 'gend_society_static_item_key' ) ) {
	/**
	 * Selection key of a page: "home" for a latest-posts home page, "p<id>" for a post.
	 *
	 * @param int $id Post id (0 = the latest-posts home page).
	 */
	function gend_society_static_item_key( int $id ): string {
		return $id > 0 ? 'p' . $id : 'home';
	}
}

if ( ! function_exists( 'gend_society_static_default_selection' ) ) {
	/**
	 * The selection made when fast pages are first switched on: the home page and every published page that can be
	 * copied; posts are not selected. Pure.
	 *
	 * @param array $items Items (key, type, reason).
	 * @return array<string,int> key => 1
	 */
	function gend_society_static_default_selection( array $items ): array {
		$out = array();
		foreach ( $items as $it ) {
			if ( '' === (string) $it['reason'] && in_array( (string) $it['type'], array( 'home', 'page' ), true ) ) {
				$out[ (string) $it['key'] ] = 1;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'gend_society_static_parse_selection' ) ) {
	/**
	 * Keys from the panel's comma list, kept only when they are eligible (shown and not excluded). Pure.
	 *
	 * @param string $raw   "home,p12,p40".
	 * @param array  $valid Eligible keys.
	 * @return array<string,int> key => 1
	 */
	function gend_society_static_parse_selection( string $raw, array $valid ): array {
		$out   = array();
		$valid = array_flip( array_map( 'strval', $valid ) );
		foreach ( explode( ',', substr( $raw, 0, 200000 ) ) as $k ) {
			$k = trim( $k );
			if ( preg_match( '/^(home|p[1-9]\d{0,19})$/', $k ) && isset( $valid[ $k ] ) ) {
				$out[ $k ] = 1;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'gend_society_static_selection' ) ) {
	/**
	 * The site's own page selection (non-autoloaded): keys => 1, auto_new (add new pages automatically, default off),
	 * set (false until first saved).
	 */
	function gend_society_static_selection(): array {
		$s = get_option( 'gend_society_static_selection', array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'keys'     => isset( $s['keys'] ) && is_array( $s['keys'] ) ? $s['keys'] : array(),
			'auto_new' => ! empty( $s['auto_new'] ),
			'set'      => isset( $s['keys'] ),
		);
	}
}

if ( ! function_exists( 'gend_society_static_selection_save' ) ) {
	/**
	 * Save the selection.
	 *
	 * @param array $keys     key => 1.
	 * @param bool  $auto_new Add new pages automatically.
	 */
	function gend_society_static_selection_save( array $keys, bool $auto_new ): void {
		update_option(
			'gend_society_static_selection',
			array(
				'keys'     => $keys,
				'auto_new' => $auto_new ? 1 : 0,
			),
			false
		);
	}
}

if ( ! function_exists( 'gend_society_static_item' ) ) {
	/**
	 * One page as the panel and the builder see it.
	 *
	 * @param int $id Post id (0 = the latest-posts home page).
	 * @return array{key:string,id:int,path:string,title:string,type:string,reason:string}|null
	 */
	function gend_society_static_item( int $id ): ?array {
		static $ctx = null;
		if ( null === $ctx ) {
			$shop = array();
			if ( function_exists( 'wc_get_page_id' ) ) {
				foreach ( array( 'cart', 'checkout', 'myaccount' ) as $k ) {
					$shop[] = (int) wc_get_page_id( $k );
				}
			}
			if ( function_exists( 'edd_get_option' ) ) {
				foreach ( array( 'purchase_page', 'success_page', 'failure_page', 'purchase_history_page', 'login_redirect_page' ) as $k ) {
					$shop[] = (int) edd_get_option( $k, 0 );
				}
			}
			$hp  = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			$ctx = array(
				'home'     => untrailingslashit( $hp ),
				'home_p'   => '' === $hp ? '/' : $hp,
				'front'    => 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0,
				'prefixes' => gend_society_static_excluded_prefixes(),
				'codes'    => gend_society_static_personal_shortcodes(),
				'shop'     => array_filter( $shop ),
			);
		}
		if ( 0 === $id ) {
			if ( $ctx['front'] > 0 ) {
				return null; // the home page is a page: it is listed as that page.
			}
			$item = array( 'key' => 'home', 'id' => 0, 'path' => $ctx['home_p'], 'title' => __( 'Home page (latest posts)', 'gend-society' ), 'type' => 'home', 'reason' => '' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact row.
		} else {
			$post = get_post( $id );
			if ( ! $post || ! gend_society_static_copied_type( $post ) ) {
				return null;
			}
			$path = $id === $ctx['front'] ? $ctx['home_p'] : gend_society_static_path_of_url( (string) get_permalink( $post ) );
			$item = array( 'key' => 'p' . $id, 'id' => $id, 'path' => $path, 'title' => '' !== $post->post_title ? $post->post_title : __( '(no title)', 'gend-society' ), 'type' => (string) $post->post_type, 'reason' => '' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact row.
			if ( 'publish' !== $post->post_status ) {
				$item['reason'] = __( 'not published', 'gend-society' );
			} elseif ( '' !== (string) $post->post_password ) {
				$item['reason'] = __( 'password protected', 'gend-society' );
			}
		}
		if ( '' === $item['reason'] && '' === gend_society_static_path_key( $item['path'] ) ) {
			$item['reason'] = __( 'address cannot be stored', 'gend-society' );
		}
		if ( '' === $item['reason'] ) {
			$rel            = ( '' !== $ctx['home'] && 0 === strpos( $item['path'], $ctx['home'] . '/' ) ) ? substr( $item['path'], strlen( $ctx['home'] ) ) : $item['path'];
			$item['reason'] = $id > 0 ? gend_society_static_exclusion_reason( $rel, (string) get_post_field( 'post_content', $id ), gend_society_static_seo_noindex( $id ), in_array( $id, $ctx['shop'], true ), $ctx['prefixes'], $ctx['codes'] ) : '';
		}
		$item['reason'] = (string) apply_filters( 'gend_society_static_exclude_reason', $item['reason'], $item['path'], $id );
		return $item;
	}
}

if ( ! function_exists( 'gend_society_static_items' ) ) {
	/**
	 * Every page the panel lists: the home page, then each published page and post of the copied types (filter
	 * gend_society_static_post_types), pages first. Excluded ones carry their reason.
	 *
	 * @return array<int, array>
	 */
	function gend_society_static_items(): array {
		$out  = array();
		$home = gend_society_static_item( 0 );
		if ( $home ) {
			$out[] = $home;
		}
		$types = array_values( array_filter( (array) apply_filters( 'gend_society_static_post_types', array( 'page', 'post' ) ), 'is_post_type_viewable' ) );
		$posts = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'posts_per_page'   => -1,
				'orderby'          => array( 'type' => 'ASC', 'title' => 'ASC' ),
			)
		);
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		foreach ( $posts as $p ) {
			$it = gend_society_static_item( (int) $p->ID );
			if ( $it ) {
				if ( (int) $p->ID === $front ) {
					array_unshift( $out, $it );
				} else {
					$out[] = $it;
				}
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'gend_society_static_candidates' ) ) {
	/**
	 * What a build makes: the selected pages that are not excluded. There is no page-count limit; the selection is
	 * the site owner's. Excluded pages are listed with their reason.
	 *
	 * @param int|null $only_id Just this page (a path rebuild); 0 = the latest-posts home page.
	 * @return array{pages: string[], excluded: array<int, array{path:string,reason:string}>}
	 */
	function gend_society_static_candidates( ?int $only_id = null ): array {
		$sel      = gend_society_static_selection();
		$pages    = array();
		$excluded = array();
		$items    = null === $only_id ? gend_society_static_items() : array_filter( array( gend_society_static_item( $only_id ) ) );
		foreach ( $items as $it ) {
			if ( '' !== $it['reason'] ) {
				$excluded[] = array(
					'path'   => $it['path'],
					'reason' => $it['reason'],
				);
			} elseif ( isset( $sel['keys'][ $it['key'] ] ) && ! in_array( $it['path'], $pages, true ) ) {
				$pages[] = $it['path'];
			}
		}
		return array(
			'pages'    => $pages,
			'excluded' => $excluded,
		);
	}
}

if ( ! function_exists( 'gend_society_static_id_for_path' ) ) {
	/**
	 * The page behind a built path: post id, 0 for a latest-posts home page, null when unknown.
	 *
	 * @param string $path Path.
	 */
	function gend_society_static_id_for_path( string $path ): ?int {
		$hp = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( $path === ( '' === $hp ? '/' : $hp ) ) {
			return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) > 0 ? (int) get_option( 'page_on_front' ) : 0;
		}
		$id = url_to_postid( home_url( $path ) );
		return $id > 0 ? $id : null;
	}
}

if ( ! function_exists( 'gend_society_static_connected' ) ) {
	/**
	 * Fast pages need this site to be connected to gend.me (owner decision 2026-12-26) in the full build. The free
	 * wordpress.org build has nothing behind the connection (owner decision 2026-12-31): there they work without it.
	 */
	function gend_society_static_connected(): bool {
		if ( function_exists( 'gend_society_build_variant' ) && 'wporg' === gend_society_build_variant() ) {
			return true;
		}
		return '' !== (string) get_option( 'gend_society_install_token', '' ) && '' !== (string) get_option( 'gend_society_install_id', '' );
	}
}

if ( ! function_exists( 'gend_society_static_return_url' ) ) {
	/**
	 * Where a fast-pages or Astro-export form returns to: the GenD page, or the Content Campaigns Speed tab when the
	 * panels are shown there (inc/static-speed-tab.php filters this).
	 *
	 * @param string $anchor Panel id (gs-fast-pages | gs-astro-export).
	 */
	function gend_society_static_return_url( string $anchor ): string {
		$url = admin_url( 'admin.php?page=' . ( function_exists( 'gend_society_welcome_page_slug' ) ? gend_society_welcome_page_slug() : 'gend-society' ) . '#' . $anchor );
		return (string) apply_filters( 'gend_society_static_return_url', $url, $anchor );
	}
}

/* -------------------------------------------------------------------------
 * The build job: small, time-boxed batches on WP-Cron / Action Scheduler
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_schedule' ) ) {
	/**
	 * Queue the next batch (one pending at a time).
	 *
	 * @param int $delay Seconds.
	 */
	function gend_society_static_schedule( int $delay = 0 ): void {
		if ( function_exists( 'as_schedule_single_action' ) && function_exists( 'as_has_scheduled_action' ) && (bool) apply_filters( 'gend_society_static_use_action_scheduler', true ) ) {
			if ( ! as_has_scheduled_action( 'gend_society_static_run', array(), 'gend-society' ) ) {
				as_schedule_single_action( time() + $delay, 'gend_society_static_run', array(), 'gend-society' );
			}
			return;
		}
		if ( ! wp_next_scheduled( 'gend_society_static_run' ) ) {
			wp_schedule_single_event( time() + $delay, 'gend_society_static_run' );
		}
	}
}

if ( ! function_exists( 'gend_society_static_lock' ) ) {
	/**
	 * Take (true) or release (false) the one-batch-at-a-time lock. add_option is an atomic insert; a lock older than
	 * its expiry (a batch that died) is taken over.
	 *
	 * @param bool $take Take or release.
	 */
	function gend_society_static_lock( bool $take ): bool {
		if ( ! $take ) {
			delete_option( 'gend_society_static_lock' );
			return true;
		}
		if ( add_option( 'gend_society_static_lock', (string) ( time() + 180 ), '', 'no' ) ) {
			return true;
		}
		if ( (int) get_option( 'gend_society_static_lock', 0 ) < time() ) {
			delete_option( 'gend_society_static_lock' );
			return add_option( 'gend_society_static_lock', (string) ( time() + 180 ), '', 'no' );
		}
		return false;
	}
}

if ( ! function_exists( 'gend_society_static_queue' ) ) {
	/**
	 * Ask for a build: everything (full) or some paths. Merged into one pending request.
	 *
	 * @param string[] $paths Paths ([] with $full).
	 * @param bool     $full  Full build.
	 * @param int      $delay Seconds before the batch (debounce edits).
	 */
	function gend_society_static_queue( array $paths, bool $full, int $delay = 30 ): void {
		$live = gend_society_static_live_get();
		if ( empty( $live['on'] ) ) {
			return;
		}
		$q = get_option( 'gend_society_static_dirty', array() );
		$q = is_array( $q ) ? $q : array();
		if ( $full ) {
			$q['all'] = true;
		}
		foreach ( $paths as $p ) {
			if ( '' !== gend_society_static_path_key( (string) $p ) ) {
				$q['paths'][ (string) $p ] = true;
			}
		}
		if ( ! empty( $q['paths'] ) && count( $q['paths'] ) > 200 ) {
			$q = array( 'all' => true );
		}
		update_option( 'gend_society_static_dirty', $q, false );
		gend_society_static_schedule( $delay );
	}
}

if ( ! function_exists( 'gend_society_static_job_start' ) ) {
	/** Turn the pending request into a job (or null when there is nothing to do). */
	function gend_society_static_job_start(): ?array {
		$q = get_option( 'gend_society_static_dirty', array() );
		delete_option( 'gend_society_static_dirty' );
		$live = gend_society_static_live_get();
		if ( ! is_array( $q ) || ( empty( $q['all'] ) && empty( $q['paths'] ) ) || empty( $live['on'] ) ) {
			return null;
		}
		// A path rebuild needs a live build to write into; otherwise do a full one.
		$full = ! empty( $q['all'] ) || empty( $live['build'] ) || ! is_dir( (string) ( $live['dir'] ?? '' ) );
		$job  = array(
			'mode'     => $full ? 'full' : 'paths',
			'phase'    => $full ? 'plan' : 'render',
			'started'  => time(),
			'queue'    => $full ? array() : array_keys( (array) $q['paths'] ),
			'total'    => $full ? 0 : count( (array) $q['paths'] ),
			'done'     => array(),  // path => 1 (nonce) | 0
			'failed'   => array(),  // [ {path, reason} ]
			'excluded' => array(),
			'variants' => $full ? 1 : (int) ( $live['variants'] ?? 1 ),
			'build'    => $full ? gend_society_static_new_build_id() : (string) $live['build'],
			'cpu'      => 0.0,
			'seconds'  => 0.0,
		);
		update_option( 'gend_society_static_job', $job, false );
		return $job;
	}
}

if ( ! function_exists( 'gend_society_static_build_dir' ) ) {
	/**
	 * Folder of a build.
	 *
	 * @param string $build Build id.
	 */
	function gend_society_static_build_dir( string $build ): string {
		$base = gend_society_static_base_dir();
		return ( '' === $base || ! gend_society_static_valid_build_id( $build ) ) ? '' : $base . '/' . $build;
	}
}

if ( ! function_exists( 'gend_society_static_transform_ctx' ) ) {
	/**
	 * Transform context for a build.
	 *
	 * @param string $build Build id.
	 */
	function gend_society_static_transform_ctx( string $build ): array {
		$roots = array();
		$cp    = (string) wp_parse_url( content_url( '/' ), PHP_URL_PATH );
		$ip    = (string) wp_parse_url( includes_url( '/' ), PHP_URL_PATH );
		$sp    = (string) wp_parse_url( site_url( '/' ), PHP_URL_PATH );
		if ( '' !== $cp ) {
			$roots[ trailingslashit( $cp ) ] = WP_CONTENT_DIR;
		}
		if ( '' !== $ip ) {
			$roots[ trailingslashit( $ip ) ] = ABSPATH . WPINC;
		}
		$roots[ '' === $sp ? '/' : trailingslashit( $sp ) ] = ABSPATH;
		$s = gend_society_static_settings();
		return array(
			'host'       => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
			'roots'      => $roots,
			'assets_url' => gend_society_static_base_url() . '/' . $build . '/assets',
			'inline_max' => (int) apply_filters( 'gend_society_static_inline_css_max', 8192 ),
			'defer_js'   => ! empty( $s['defer_js'] ),
			'defer_skip' => (array) apply_filters( 'gend_society_static_defer_skip', array() ),
		);
	}
}

if ( ! function_exists( 'gend_society_static_build_path' ) ) {
	/**
	 * Render, transform and write one path into a build (every variant). On refusal the path's old files are removed.
	 *
	 * @param array  $job  Job (variants, build).
	 * @param string $path Path.
	 * @return array{ok:bool,nonce:bool,reason:string}
	 */
	function gend_society_static_build_path( array $job, string $path ): array {
		$dir = gend_society_static_build_dir( (string) $job['build'] );
		$key = gend_society_static_path_key( $path );
		if ( '' === $dir || '' === $key ) {
			return array( 'ok' => false, 'nonce' => false, 'reason' => __( 'cannot be stored', 'gend-society' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact result.
		}
		$ctx   = gend_society_static_transform_ctx( (string) $job['build'] );
		$out   = array();
		$nonce = false;
		foreach ( 2 === (int) $job['variants'] ? array( 'd', 'm' ) : array( 'd' ) as $v ) {
			$r = gend_society_static_render( $path, 'm' === $v );
			if ( is_wp_error( $r ) ) {
				gend_society_static_remove_path( $dir, $key );
				return array( 'ok' => false, 'nonce' => false, 'reason' => $r->get_error_message() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact result.
			}
			$t          = gend_society_static_transform( $r['html'], $ctx );
			$nonce      = $nonce || gend_society_static_has_nonce( $t['html'] );
			$out[ $v ]  = $t;
		}
		foreach ( $out as $v => $t ) {
			foreach ( $t['assets'] as $name => $css ) {
				if ( ! gend_society_static_write( $dir, 'assets/' . $name, $css ) ) {
					return array( 'ok' => false, 'nonce' => false, 'reason' => __( 'could not write the stylesheet', 'gend-society' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact result.
				}
			}
		}
		gend_society_static_remove_path( $dir, $key );
		foreach ( $out as $v => $t ) {
			$html = $t['html'] . "\n<!-- gend-society fast page " . $job['build'] . ' ' . gmdate( 'c' ) . " -->\n";
			if ( ! gend_society_static_write( $dir, 'pages/' . $v . '/' . $key . ( $nonce ? '.n' : '' ) . '.html', $html ) ) {
				gend_society_static_remove_path( $dir, $key );
				return array( 'ok' => false, 'nonce' => false, 'reason' => __( 'could not write the page', 'gend-society' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact result.
			}
		}
		return array( 'ok' => true, 'nonce' => $nonce, 'reason' => '' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact result.
	}
}

if ( ! function_exists( 'gend_society_static_remove_path' ) ) {
	/**
	 * Delete every file of one path key in a build.
	 *
	 * @param string $dir Build folder.
	 * @param string $key Path key (32 hex).
	 */
	function gend_society_static_remove_path( string $dir, string $key ): void {
		if ( ! preg_match( '/^[0-9a-f]{32}$/', $key ) || ! gend_society_static_valid_build_id( basename( $dir ) ) ) {
			return;
		}
		foreach ( array( 'd', 'm' ) as $v ) {
			foreach ( array( '.html', '.n.html' ) as $ext ) {
				$f = $dir . '/pages/' . $v . '/' . $key . $ext;
				if ( is_file( $f ) ) {
					wp_delete_file( $f );
				}
			}
		}
	}
}

if ( ! function_exists( 'gend_society_static_detect_variants' ) ) {
	/** 2 when the theme answers phones with different HTML (front page compared), else 1. */
	function gend_society_static_detect_variants(): int {
		if ( ! (bool) apply_filters( 'gend_society_static_check_mobile', true ) ) {
			return 1;
		}
		$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = '' === $path ? '/' : $path;
		$d    = gend_society_static_render( $path, false );
		$m    = gend_society_static_render( $path, true );
		if ( is_wp_error( $d ) || is_wp_error( $m ) ) {
			return 1;
		}
		return gend_society_static_normalize_for_compare( $d['html'] ) === gend_society_static_normalize_for_compare( $m['html'] ) ? 1 : 2;
	}
}

if ( ! function_exists( 'gend_society_static_run' ) ) {
	/** One batch: at most N pages and T seconds (filters gend_society_static_batch_size / _batch_seconds). */
	function gend_society_static_run(): void {
		if ( ! gend_society_static_lock( true ) ) {
			gend_society_static_schedule( 60 );
			return;
		}
		$t0  = microtime( true );
		$ru0 = function_exists( 'getrusage' ) ? getrusage() : array();
		try {
			$live = gend_society_static_live_get();
			if ( empty( $live['on'] ) || gend_society_static_disabled() ) {
				delete_option( 'gend_society_static_job' );
				return;
			}
			if ( ! gend_society_static_connected() ) {
				gend_society_static_lock( false );
				gend_society_static_turn_off();
				return;
			}
			$job = get_option( 'gend_society_static_job', null );
			if ( ! is_array( $job ) ) {
				$job = gend_society_static_job_start();
				if ( null === $job ) {
					return;
				}
			}
			$batch  = max( 1, min( 50, (int) apply_filters( 'gend_society_static_batch_size', 8 ) ) );
			$budget = max( 5, min( 120, (int) apply_filters( 'gend_society_static_batch_seconds', 20 ) ) );
			if ( 'plan' === $job['phase'] ) {
				$c               = gend_society_static_candidates();
				$job['queue']    = $c['pages'];
				$job['excluded'] = $c['excluded'];
				$job['total']    = count( $c['pages'] );
				$job['variants'] = gend_society_static_detect_variants();
				$job['phase']    = 'render';
				if ( '' === gend_society_static_build_dir( (string) $job['build'] ) || ! wp_mkdir_p( gend_society_static_build_dir( (string) $job['build'] ) . '/pages/d' ) ) {
					gend_society_static_state_set( array( 'error' => __( 'Could not create the build folder in uploads.', 'gend-society' ) ) );
					delete_option( 'gend_society_static_job' );
					return;
				}
			}
			$n = 0;
			while ( ! empty( $job['queue'] ) && $n < $batch && microtime( true ) - $t0 < $budget ) {
				$path = (string) array_shift( $job['queue'] );
				++$n;
				if ( 'paths' === $job['mode'] ) {
					// A path rebuild re-checks that one page: still selected, not excluded (private, noindex...)?
					$id = gend_society_static_id_for_path( $path );
					$c  = null === $id ? array( 'pages' => array(), 'excluded' => array() ) : gend_society_static_candidates( $id ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact.
					if ( ! in_array( $path, $c['pages'], true ) ) {
						// Not selected (or gone): its copy is deleted and WordPress answers; excluded ones are listed.
						gend_society_static_remove_path( gend_society_static_build_dir( (string) $job['build'] ), gend_society_static_path_key( $path ) );
						if ( ! empty( $c['excluded'] ) ) {
							$job['excluded'][] = $c['excluded'][0];
						} else {
							$job['dropped'][ $path ] = 1;
						}
						gend_society_static_unstale( $path, time() );
						continue;
					}
				}
				$rendered_at = time();
				$r           = gend_society_static_build_path( $job, $path );
				if ( $r['ok'] ) {
					$job['done'][ $path ] = $r['nonce'] ? 1 : 0;
				} else {
					$job['failed'][] = array(
						'path'   => $path,
						'reason' => $r['reason'],
					);
				}
				if ( 'paths' === $job['mode'] ) {
					gend_society_static_unstale( $path, $rendered_at );
				}
			}
			$ru1             = function_exists( 'getrusage' ) ? getrusage() : array();
			$job['cpu']     += ( $ru0 && $ru1 && function_exists( 'gend_society_compute_rusage_seconds' ) ) ? max( 0.0, gend_society_compute_rusage_seconds( $ru1 ) - gend_society_compute_rusage_seconds( $ru0 ) ) : 0.0;
			$job['seconds'] += microtime( true ) - $t0;
			if ( empty( $job['queue'] ) ) {
				gend_society_static_finish( $job );
				delete_option( 'gend_society_static_job' );
			} else {
				update_option( 'gend_society_static_job', $job, false );
			}
			$q = get_option( 'gend_society_static_dirty', array() );
			if ( ! empty( $job['queue'] ) || ! empty( $q ) ) {
				gend_society_static_schedule( max( 0, (int) apply_filters( 'gend_society_static_batch_pause', 10 ) ) );
			}
		} finally {
			gend_society_static_lock( false );
		}
	}
}
add_action( 'gend_society_static_run', 'gend_society_static_run' );

if ( ! function_exists( 'gend_society_static_unstale' ) ) {
	/**
	 * Serve a path again if it was not edited after $since.
	 *
	 * @param string $path  Path.
	 * @param int    $since When it was rendered.
	 */
	function gend_society_static_unstale( string $path, int $since ): void {
		$key  = gend_society_static_path_key( $path );
		$live = gend_society_static_live_get();
		if ( '' === $key || ! isset( $live['stale'][ $key ] ) || (int) ( $live['stale_at'][ $key ] ?? 0 ) > $since ) {
			return;
		}
		unset( $live['stale'][ $key ], $live['stale_at'][ $key ] );
		gend_society_static_live_set(
			array(
				'stale'    => $live['stale'],
				'stale_at' => $live['stale_at'],
			)
		);
	}
}

if ( ! function_exists( 'gend_society_static_finish' ) ) {
	/**
	 * Close a job. A full build goes live with one option write; edits made while it ran stay stale and are queued.
	 *
	 * @param array $job Job.
	 */
	function gend_society_static_finish( array $job ): void {
		$live  = gend_society_static_live_get();
		if ( empty( $live['on'] ) ) {
			return; // switched off or cleared while this batch ran.
		}
		$index = get_option( 'gend_society_static_index', array() );
		$index = is_array( $index ) ? $index : array();
		if ( 'full' === $job['mode'] ) {
			$dir = gend_society_static_build_dir( (string) $job['build'] );
			if ( empty( $job['done'] ) ) {
				gend_society_static_rmdir( $dir );
				gend_society_static_state_set(
					array(
						'error' => __( 'The build made no pages; the previous build (if any) stays live.', 'gend-society' ),
						'last'  => array_merge( gend_society_static_summary( $job ), array( 'pages' => 0 ) ),
					),
					__( 'Build made no pages.', 'gend-society' )
				);
				return;
			}
			$index = array();
			foreach ( $job['done'] as $p => $nonce ) {
				$index[ $p ] = array(
					'n' => (int) $nonce,
					't' => (int) $job['started'],
				);
			}
			gend_society_static_write( $dir, 'build.json', (string) wp_json_encode( array( 'build' => $job['build'], 'created_at' => $job['started'], 'variants' => $job['variants'], 'pages' => array_keys( $job['done'] ) ) ) );
			// Keep stale marks made after this build started (their edit is newer than its render).
			$stale    = array();
			$stale_at = array();
			$again    = array();
			foreach ( (array) ( $live['stale_at'] ?? array() ) as $k => $at ) {
				if ( (int) $at >= (int) $job['started'] ) {
					$stale[ $k ]    = true;
					$stale_at[ $k ] = (int) $at;
				}
			}
			$stale_all = ! empty( $live['stale_all'] ) && (int) ( $live['stale_all_at'] ?? 0 ) >= (int) $job['started'];
			$previous  = (string) ( $live['build'] ?? '' );
			gend_society_static_live_set(
				array(
					'build'        => (string) $job['build'],
					'dir'          => $dir,
					'created_at'   => (int) $job['started'],
					'variants'     => (int) $job['variants'],
					'previous'     => $previous,
					'stale'        => $stale,
					'stale_at'     => $stale_at,
					'stale_all'    => $stale_all,
					'stale_all_at' => $stale_all ? (int) $live['stale_all_at'] : 0,
				)
			);
			update_option( 'gend_society_static_index', $index, false );
			gend_society_static_cleanup( array_filter( array( (string) $job['build'], $previous ) ) );
			gend_society_static_state_set(
				array(
					'error' => '',
					'last'  => gend_society_static_summary( $job ),
				),
				/* translators: %d: number of pages. */
				sprintf( __( 'Full build live: %d pages.', 'gend-society' ), count( $job['done'] ) )
			);
			if ( $stale_all ) {
				gend_society_static_queue( array(), true, 10 );
			} elseif ( $stale ) {
				// The paths behind the stale keys are in the pending request already (mark_stale queued them).
				gend_society_static_schedule( 10 );
			}
			return;
		}
		foreach ( $job['done'] as $p => $nonce ) {
			$index[ $p ] = array(
				'n' => (int) $nonce,
				't' => time(),
			);
		}
		foreach ( array_merge( $job['failed'], $job['excluded'] ) as $f ) {
			unset( $index[ $f['path'] ] );
		}
		foreach ( array_keys( (array) ( $job['dropped'] ?? array() ) ) as $p ) {
			unset( $index[ $p ] );
		}
		update_option( 'gend_society_static_index', $index, false );
		$state = gend_society_static_state();
		$last  = is_array( $state['last'] ) ? $state['last'] : array();
		if ( $last ) {
			$keep           = static function ( array $rows ) use ( $job ): array {
				return array_values(
					array_filter(
						$rows,
						static function ( $r ) use ( $job ) {
							return ! isset( $job['done'][ $r['path'] ] );
						}
					)
				);
			};
			$last['failed']   = array_slice( array_merge( $keep( (array) ( $last['failed'] ?? array() ) ), $job['failed'] ), 0, 300 );
			$last['excluded'] = array_slice( array_merge( $keep( (array) ( $last['excluded'] ?? array() ) ), $job['excluded'] ), 0, 300 );
			$last['pages']    = count( $index );
			$last['cpu']      = round( (float) ( $last['cpu'] ?? 0 ) + (float) $job['cpu'], 2 );
		}
		gend_society_static_state_set(
			array( 'last' => $last ?: null ),
			/* translators: 1: pages rebuilt, 2: pages that stay dynamic. */
			sprintf( __( 'Rebuilt %1$d changed pages (%2$d stay dynamic).', 'gend-society' ), count( $job['done'] ), count( $job['failed'] ) + count( $job['excluded'] ) )
		);
	}
}

if ( ! function_exists( 'gend_society_static_summary' ) ) {
	/**
	 * Last-build summary for the panel.
	 *
	 * @param array $job Job.
	 */
	function gend_society_static_summary( array $job ): array {
		return array(
			'build'      => (string) $job['build'],
			'created_at' => (int) $job['started'],
			'finished'   => time(),
			'pages'      => count( $job['done'] ),
			'nonce'      => count( array_filter( $job['done'] ) ),
			'variants'   => (int) $job['variants'],
			'failed'     => array_slice( $job['failed'], 0, 300 ),
			'excluded'   => array_slice( $job['excluded'], 0, 300 ),
			'seconds'    => round( (float) $job['seconds'], 1 ),
			'cpu'        => round( (float) $job['cpu'], 2 ),
		);
	}
}

/* -------------------------------------------------------------------------
 * Switching on and off, hourly upkeep, deactivation
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_turn_on' ) ) {
	/** Test-render the home page, write the drop-in and queue the first full build. @return true|WP_Error */
	function gend_society_static_turn_on() {
		$ok = gend_society_static_available();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$r    = gend_society_static_render( '' === $path ? '/' : $path, false );
		if ( is_wp_error( $r ) ) {
			/* translators: %s: reason. */
			return new WP_Error( 'gs_static_test', sprintf( __( 'The test render of your home page failed: %s.', 'gend-society' ), $r->get_error_message() ) );
		}
		if ( ! gend_society_static_selection()['set'] ) {
			// First switch-on: the home page and every published page; posts are left for the owner to pick.
			gend_society_static_selection_save( gend_society_static_default_selection( gend_society_static_items() ), false );
		}
		gend_society_static_live_set(
			array(
				'on'     => true,
				'paused' => false,
			)
		);
		gend_society_static_dropin_sync( true );
		gend_society_static_state_set( array( 'error' => '' ), __( 'Fast pages switched on.', 'gend-society' ) );
		gend_society_static_queue( array(), true, 0 );
		return true;
	}
}

if ( ! function_exists( 'gend_society_static_clear' ) ) {
	/** Delete every copy and stop serving (fast pages stay on until switched off; Rebuild makes new copies). */
	function gend_society_static_clear(): void {
		delete_option( 'gend_society_static_job' );
		delete_option( 'gend_society_static_dirty' );
		delete_option( 'gend_society_static_index' );
		$live = gend_society_static_live_get();
		if ( $live ) {
			update_option( 'gend_society_static_live', array( 'on' => ! empty( $live['on'] ), 'paused' => ! empty( $live['paused'] ) ), true ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact record.
		}
		gend_society_static_cleanup( array() );
	}
}

if ( ! function_exists( 'gend_society_static_turn_off' ) ) {
	/** Stop, delete every copy, the options and (single site) the drop-in. */
	function gend_society_static_turn_off(): void {
		gend_society_static_clear();
		foreach ( array( 'gend_society_static_live', 'gend_society_static_state', 'gend_society_static_lock', 'gend_society_static_selection', 'gend_society_static_settings' ) as $o ) {
			delete_option( $o );
		}
		wp_clear_scheduled_hook( 'gend_society_static_run' );
		wp_clear_scheduled_hook( 'gend_society_static_hourly' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'gend_society_static_run', array(), 'gend-society' );
		}
		$base = gend_society_static_base_dir();
		foreach ( array( '.htaccess', 'index.html' ) as $f ) {
			if ( '' !== $base && is_file( $base . '/' . $f ) ) {
				wp_delete_file( $base . '/' . $f );
			}
		}
		if ( '' !== $base ) {
			@rmdir( $base ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our empty folder.
		}
		if ( ! is_multisite() ) {
			gend_society_static_dropin_sync( false );
		}
	}
}

if ( ! function_exists( 'gend_society_static_hourly' ) ) {
	/** Hourly: keep the drop-in, refresh daily, re-render nonce pages before their nonces age out, tidy up. */
	function gend_society_static_hourly(): void {
		$live = gend_society_static_live_get();
		if ( empty( $live['on'] ) ) {
			return;
		}
		if ( ! gend_society_static_connected() ) {
			gend_society_static_turn_off();
			return;
		}
		gend_society_static_dropin_sync( gend_society_static_dropin_wanted() );
		$job = get_option( 'gend_society_static_job', null );
		if ( ! is_array( $job ) ) {
			if ( ! empty( $live['build'] ) && time() - (int) ( $live['created_at'] ?? 0 ) > (int) apply_filters( 'gend_society_static_refresh_after', DAY_IN_SECONDS ) ) {
				gend_society_static_queue( array(), true, 0 );
			} else {
				$old = array();
				foreach ( (array) get_option( 'gend_society_static_index', array() ) as $p => $row ) {
					if ( ! empty( $row['n'] ) && time() - (int) ( $row['t'] ?? 0 ) > 6 * HOUR_IN_SECONDS ) {
						$old[] = (string) $p;
					}
				}
				if ( $old ) {
					gend_society_static_queue( $old, false, 0 );
				}
			}
		}
		gend_society_static_cleanup( array_filter( array( (string) ( $live['build'] ?? '' ), (string) ( $live['previous'] ?? '' ), is_array( $job ) ? (string) $job['build'] : '' ) ) );
	}
}
add_action( 'gend_society_static_hourly', 'gend_society_static_hourly' );
add_action(
	'init',
	static function () {
		$live = gend_society_static_live_get();
		if ( ! empty( $live['on'] ) && ! wp_next_scheduled( 'gend_society_static_hourly' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'gend_society_static_hourly' );
		} elseif ( empty( $live['on'] ) && wp_next_scheduled( 'gend_society_static_hourly' ) ) {
			wp_clear_scheduled_hook( 'gend_society_static_hourly' );
		}
	}
);

if ( ! function_exists( 'gend_society_static_deactivate' ) ) {
	/**
	 * Plugin deactivated: remove the drop-in, every copy, the options and the cron events (every site when
	 * network-deactivated).
	 *
	 * @param bool $network_wide Network deactivation.
	 */
	function gend_society_static_deactivate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 1000 ) ) as $site_id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact query.
				switch_to_blog( (int) $site_id );
				gend_society_static_turn_off();
				restore_current_blog();
			}
			gend_society_static_dropin_sync( false );
			return;
		}
		gend_society_static_turn_off();
		if ( is_multisite() && function_exists( 'is_plugin_active_for_network' ) && ! is_plugin_active_for_network( plugin_basename( GEND_SOCIETY_FILE ) ) ) {
			// Site-level deactivation on a network: the drop-in stays for the other sites (it is inert for this one).
			return;
		}
		gend_society_static_dropin_sync( false );
	}
}
register_deactivation_hook( GEND_SOCIETY_FILE, 'gend_society_static_deactivate' );

/* -------------------------------------------------------------------------
 * Edits: mark stale at once, queue the rebuild
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_mark_stale' ) ) {
	/**
	 * Stop serving these paths (or everything) until they are rebuilt, and queue the rebuild.
	 *
	 * @param string[] $paths Paths ([] with $all).
	 * @param bool     $all   Everything (menus, theme, widgets, Customizer...).
	 */
	function gend_society_static_mark_stale( array $paths, bool $all = false ): void {
		$live = gend_society_static_live_get();
		if ( empty( $live['on'] ) ) {
			return;
		}
		$now   = time();
		$stale = (array) ( $live['stale'] ?? array() );
		$at    = (array) ( $live['stale_at'] ?? array() );
		foreach ( $paths as $p ) {
			$key = gend_society_static_path_key( (string) $p );
			if ( '' !== $key ) {
				$stale[ $key ] = true;
				$at[ $key ]    = $now;
			}
		}
		// A long list would bloat the autoloaded option: past 200 paths, treat it as "everything".
		if ( $all || count( $stale ) > 200 ) {
			gend_society_static_live_set(
				array(
					'stale'        => array(),
					'stale_at'     => array(),
					'stale_all'    => true,
					'stale_all_at' => $now,
				)
			);
			gend_society_static_queue( array(), true, 30 );
			return;
		}
		gend_society_static_live_set(
			array(
				'stale'    => $stale,
				'stale_at' => $at,
			)
		);
		gend_society_static_queue( $paths, false, 30 );
	}
}

if ( ! function_exists( 'gend_society_static_post_path' ) ) {
	/**
	 * The public path of a post ('' for revisions, autosaves, non-viewable types).
	 *
	 * @param WP_Post|int $post Post.
	 */
	function gend_society_static_post_path( $post ): string {
		$post = get_post( $post );
		if ( ! $post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) || ! is_post_type_viewable( $post->post_type ) ) {
			return '';
		}
		if ( (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			$p = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			return '' === $p ? '/' : $p;
		}
		return gend_society_static_path_of_url( (string) get_permalink( $post ) );
	}
}

if ( ! function_exists( 'gend_society_static_copied_type' ) ) {
	/**
	 * Is this a post type fast pages copies (filter gend_society_static_post_types)?
	 *
	 * @param WP_Post|int $post Post.
	 */
	function gend_society_static_copied_type( $post ): bool {
		$post = get_post( $post );
		return $post && in_array( $post->post_type, (array) apply_filters( 'gend_society_static_post_types', array( 'page', 'post' ) ), true );
	}
}

if ( ! function_exists( 'gend_society_static_listing_paths' ) ) {
	/** The home page and the posts page: they list posts, so a post change touches them too. */
	function gend_society_static_listing_paths(): array {
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$out  = array( '' === $home ? '/' : $home );
		$pfp  = (int) get_option( 'page_for_posts' );
		if ( $pfp > 0 ) {
			$out[] = gend_society_static_path_of_url( (string) get_permalink( $pfp ) );
		}
		return array_filter( $out );
	}
}

add_action(
	'transition_post_status',
	static function ( $new_status, $old_status, $post ) {
		if ( ( 'publish' !== $new_status && 'publish' !== $old_status ) || ! gend_society_static_copied_type( $post ) ) {
			return; // drafts never reach a guest; other post types are not copied
		}
		// "Include new pages automatically" (default off): a first publish joins the selection.
		$sel = gend_society_static_selection();
		if ( 'publish' === $new_status && 'publish' !== $old_status && 'private' !== $old_status && $sel['auto_new'] ) {
			$sel['keys'][ gend_society_static_item_key( (int) $post->ID ) ] = 1;
			gend_society_static_selection_save( $sel['keys'], true );
		}
		$path = gend_society_static_post_path( $post );
		if ( '' !== $path ) {
			// The post itself (rebuilt only when selected) and the listing pages that show it.
			gend_society_static_mark_stale( array_merge( array( $path ), gend_society_static_listing_paths() ) );
		}
	},
	100,
	3
);
// Disconnected from gend.me: fast pages switch off (copies, drop-in and options removed).
foreach ( array( 'delete_option_gend_society_install_token', 'update_option_gend_society_install_token', 'delete_option_gend_society_install_id' ) as $gend_society_static_hook ) {
	add_action(
		$gend_society_static_hook,
		static function () {
			$live = gend_society_static_live_get();
			if ( ! empty( $live['on'] ) && ! gend_society_static_connected() ) {
				gend_society_static_turn_off();
			}
		},
		100,
		0
	);
}
unset( $gend_society_static_hook );
add_action(
	'post_updated',
	static function ( $post_id, $after, $before ) {
		// A published post whose slug changed: the old path must stop answering too.
		if ( 'publish' === $before->post_status && $before->post_name !== $after->post_name && gend_society_static_copied_type( $before ) ) {
			gend_society_static_mark_stale( array( gend_society_static_path_of_url( (string) get_permalink( $before ) ) ) );
		}
	},
	100,
	3
);
add_action(
	'wp_trash_post',
	static function ( $post_id ) {
		$path = gend_society_static_copied_type( (int) $post_id ) ? gend_society_static_post_path( (int) $post_id ) : '';
		if ( '' !== $path ) {
			gend_society_static_mark_stale( array_merge( array( $path ), gend_society_static_listing_paths() ) );
		}
	},
	100
);
add_action(
	'wp_insert_post',
	static function ( $post_id, $post ) {
		// Block themes: template parts, templates, global styles and navigation change every page.
		if ( in_array( $post->post_type, array( 'wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'wp_block' ), true ) ) {
			gend_society_static_mark_stale( array(), true );
		}
	},
	100,
	2
);
foreach ( array( 'wp_update_nav_menu', 'switch_theme', 'customize_save_after', 'update_option_sidebars_widgets', 'update_option_blogname', 'update_option_blogdescription',
	'update_option_site_icon', 'update_option_site_logo', 'update_option_page_on_front', 'update_option_page_for_posts', 'update_option_show_on_front', 'update_option_permalink_structure',
	'update_option_gend_society_style_tokens', 'update_option_gend_society_site_css', 'update_option_gend_society_brand_kit', 'update_option_gend_society_static_settings', 'bm_speed_fixes_changed',
	'upgrader_process_complete', 'activated_plugin', 'deactivated_plugin' ) as $gend_society_static_hook ) {
	add_action(
		$gend_society_static_hook,
		static function () {
			gend_society_static_mark_stale( array(), true );
		},
		100,
		0
	);
}
unset( $gend_society_static_hook );
// Widget instance options (widget_<id_base>) change what every page shows.
add_action(
	'updated_option',
	static function ( $option ) {
		if ( 0 === strpos( (string) $option, 'widget_' ) || 0 === strpos( (string) $option, 'theme_mods_' ) ) {
			gend_society_static_mark_stale( array(), true );
		}
	},
	100
);

/* -------------------------------------------------------------------------
 * Build render mode (the loopback's own request)
 * ---------------------------------------------------------------------- */

add_action(
	'plugins_loaded',
	static function () {
		if ( ! gend_society_static_is_build_render() ) {
			return;
		}
		// Page cache plugins must not store this unique URL; nothing personal is shown (no cookies are sent).
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the page-cache plugins' shared constant.
		}
		add_filter( 'show_admin_bar', '__return_false' );
		add_filter(
			'bm_speed_fixes',
			static function ( $f ) {
				$f          = is_array( $f ) ? $f : array();
				$f['cache'] = 0;
				return $f;
			},
			99
		);
		add_action(
			'send_headers',
			static function () {
				header( 'X-GenD-Static-Render: ok' );
				header( 'X-LiteSpeed-Cache-Control: no-cache' );
			}
		);
	},
	0
);

/* -------------------------------------------------------------------------
 * Admin: panel on the GenD page + admin-post actions
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_hits' ) ) {
	/**
	 * Static views counted in the last $days days (today included).
	 *
	 * @param int $days Days.
	 */
	function gend_society_static_hits( int $days ): int {
		$base = gend_society_static_base_dir();
		$n    = 0;
		for ( $i = 0; $i < $days && '' !== $base; $i++ ) {
			$f  = $base . '/hits-' . gmdate( 'Ymd', time() - $i * DAY_IN_SECONDS ) . '.log';
			$n += is_file( $f ) ? (int) filesize( $f ) : 0;
		}
		return $n;
	}
}

add_action(
	'admin_post_gend_society_static',
	static function () {
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( (string) $_POST['do'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below before any action.
		// The network switch is network-level: manage_network only (sub-site admins have manage_options).
		$cap = in_array( $do, array( 'network_on', 'network_off' ), true ) ? 'manage_network' : 'manage_options';
		if ( ! current_user_can( $cap ) || ( 'manage_network' === $cap && ! is_multisite() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'gend-society' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'gend_society_static' );
		$msg = '';
		switch ( $do ) {
			case 'on':
				$r   = gend_society_static_turn_on();
				$msg = is_wp_error( $r ) ? $r->get_error_message() : __( 'Fast pages are on. The first build runs in the background in small batches.', 'gend-society' );
				break;
			case 'off':
				gend_society_static_turn_off();
				$msg = __( 'Fast pages are off and every copy is deleted.', 'gend-society' );
				break;
			case 'pause':
				gend_society_static_live_set( array( 'paused' => true ) );
				gend_society_static_state_set( array(), __( 'Serving paused by an administrator.', 'gend-society' ) );
				$msg = __( 'Paused: every visitor gets WordPress again.', 'gend-society' );
				break;
			case 'resume':
				gend_society_static_live_set( array( 'paused' => false ) );
				gend_society_static_state_set( array(), __( 'Serving resumed.', 'gend-society' ) );
				$msg = __( 'Serving fast pages again.', 'gend-society' );
				break;
			case 'rebuild':
				gend_society_static_queue( array(), true, 0 );
				$msg = __( 'Full rebuild queued. Pages keep being served from the current build until the new one is ready.', 'gend-society' );
				break;
			case 'clear':
				gend_society_static_clear();
				$msg = __( 'Every copy is deleted. Visitors get WordPress until you rebuild.', 'gend-society' );
				break;
			case 'rollback':
				$live = gend_society_static_live_get();
				$prev = (string) ( $live['previous'] ?? '' );
				$dir  = gend_society_static_build_dir( $prev );
				if ( '' !== $dir && is_dir( $dir ) ) {
					$meta = json_decode( (string) @file_get_contents( $dir . '/build.json' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own build file.
					gend_society_static_live_set( array( 'build' => $prev, 'dir' => $dir, 'previous' => '', 'created_at' => (int) ( $meta['created_at'] ?? time() ), 'variants' => (int) ( $meta['variants'] ?? 1 ), 'stale' => array(), 'stale_at' => array(), 'stale_all' => false ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact record.
					gend_society_static_state_set( array(), __( 'Rolled back to the previous build.', 'gend-society' ) );
					$msg = __( 'Rolled back to the previous build.', 'gend-society' );
				} else {
					$msg = __( 'There is no previous build to roll back to.', 'gend-society' );
				}
				break;
			case 'select':
				$n   = gend_society_static_save_selection( isset( $_POST['selected'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['selected'] ) ) : '', ! empty( $_POST['auto_new'] ) );
				/* translators: %d: number of pages. */
				$msg = sprintf( _n( 'Selection saved: %d page. Changes are built in the background.', 'Selection saved: %d pages. Changes are built in the background.', $n, 'gend-society' ), $n );
				break;
			case 'settings':
				$s             = gend_society_static_settings();
				$s['defer_js'] = empty( $_POST['defer_js'] ) ? 0 : 1;
				update_option( 'gend_society_static_settings', $s, false );
				$msg = __( 'Settings saved. Pages are rebuilt with them.', 'gend-society' );
				break;
			case 'network_on':
			case 'network_off':
				update_site_option( 'gend_society_static_network_off', 'network_off' === $do ? '1' : '0' );
				gend_society_static_dropin_sync( 'network_on' === $do );
				$msg = 'network_off' === $do ? __( 'Fast pages are off on every site of this network.', 'gend-society' ) : __( 'Sites of this network may use fast pages.', 'gend-society' );
				break;
		}
		set_transient( 'gend_society_static_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( gend_society_static_return_url( 'gs-fast-pages' ) );
		exit;
	}
);

if ( ! function_exists( 'gend_society_static_selection_panel' ) ) {
	/** The page picker: every page with a checkbox; excluded ones greyed with their reason. */
	function gend_society_static_selection_panel(): void {
		$items = gend_society_static_items();
		$sel   = gend_society_static_selection();
		$types = array();
		foreach ( $items as $it ) {
			$types[ $it['type'] ] = true;
		}
		$count = count( array_intersect_key( $sel['keys'], array_flip( array_column( $items, 'key' ) ) ) );
		?>
		<h3 id="gs-fast-pages-select"><?php esc_html_e( 'Pages to make fast', 'gend-society' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Only the pages you select are copied and served fast. When fast pages are first switched on, the home page and your published pages are selected and posts are not.', 'gend-society' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="gs-static-select-form">
			<input type="hidden" name="action" value="gend_society_static">
			<input type="hidden" name="do" value="select">
			<input type="hidden" name="selected" id="gs-static-selected" value="">
			<?php wp_nonce_field( 'gend_society_static' ); ?>
			<p>
				<input type="search" id="gs-static-search" placeholder="<?php esc_attr_e( 'Search pages', 'gend-society' ); ?>" style="min-width:220px">
				<select id="gs-static-type">
					<option value=""><?php esc_html_e( 'All types', 'gend-society' ); ?></option>
					<?php foreach ( array_keys( $types ) as $t ) : ?>
						<option value="<?php echo esc_attr( $t ); ?>"><?php echo esc_html( 'home' === $t ? __( 'Home page', 'gend-society' ) : ( get_post_type_object( $t ) ? get_post_type_object( $t )->labels->name : $t ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="button" class="button" data-gs-static-all="1"><?php esc_html_e( 'Select all shown', 'gend-society' ); ?></button>
				<button type="button" class="button" data-gs-static-all="0"><?php esc_html_e( 'Select none shown', 'gend-society' ); ?></button>
				<span id="gs-static-count"><?php /* translators: %d: number of pages. */ echo esc_html( sprintf( _n( '%d page selected', '%d pages selected', $count, 'gend-society' ), $count ) ); ?></span>
			</p>
			<div style="max-height:360px;overflow:auto;border:1px solid #dcdcde;padding:6px 10px;max-width:760px">
				<?php foreach ( $items as $it ) : ?>
					<?php $off = '' !== $it['reason']; ?>
					<label class="gs-static-row" data-type="<?php echo esc_attr( $it['type'] ); ?>" data-text="<?php echo esc_attr( strtolower( $it['title'] . ' ' . $it['path'] ) ); ?>" style="display:block;padding:2px 0<?php echo $off ? ';opacity:.55' : ''; ?>">
						<input type="checkbox" class="gs-static-pick" value="<?php echo esc_attr( $it['key'] ); ?>" <?php checked( ! $off && isset( $sel['keys'][ $it['key'] ] ) ); ?> <?php disabled( $off ); ?>>
						<?php echo esc_html( $it['title'] ); ?> <code><?php echo esc_html( $it['path'] ); ?></code>
						<?php if ( $off ) : ?>
							<em><?php /* translators: %s: reason. */ echo esc_html( sprintf( __( 'stays dynamic: %s', 'gend-society' ), $it['reason'] ) ); ?></em>
						<?php endif; ?>
					</label>
				<?php endforeach; ?>
			</div>
			<p>
				<label><input type="checkbox" name="auto_new" value="1" <?php checked( $sel['auto_new'] ); ?>> <?php esc_html_e( 'Include new pages and posts automatically when they are first published (off by default)', 'gend-society' ); ?></label>
			</p>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save selection', 'gend-society' ); ?></button></p>
		</form>
		<script>
		( function () {
			var form = document.getElementById( 'gs-static-select-form' );
			if ( ! form ) { return; }
			var rows = form.querySelectorAll( '.gs-static-row' ), q = document.getElementById( 'gs-static-search' ), ty = document.getElementById( 'gs-static-type' ), cnt = document.getElementById( 'gs-static-count' );
			function count() {
				var n = form.querySelectorAll( '.gs-static-pick:checked' ).length;
				cnt.textContent = n + ( 1 === n ? ' page selected' : ' pages selected' );
			}
			function filter() {
				var s = q.value.toLowerCase(), t = ty.value;
				rows.forEach( function ( r ) {
					r.style.display = ( ( ! s || r.dataset.text.indexOf( s ) !== -1 ) && ( ! t || r.dataset.type === t ) ) ? 'block' : 'none';
				} );
			}
			q.addEventListener( 'input', filter );
			ty.addEventListener( 'change', filter );
			form.addEventListener( 'change', count );
			form.querySelectorAll( '[data-gs-static-all]' ).forEach( function ( b ) {
				b.addEventListener( 'click', function () {
					rows.forEach( function ( r ) {
						var c = r.querySelector( '.gs-static-pick' );
						if ( 'none' !== r.style.display && ! c.disabled ) { c.checked = '1' === b.dataset.gsStaticAll; }
					} );
					count();
				} );
			} );
			form.addEventListener( 'submit', function () {
				var keys = [];
				form.querySelectorAll( '.gs-static-pick:checked' ).forEach( function ( c ) { keys.push( c.value ); } );
				document.getElementById( 'gs-static-selected' ).value = keys.join( ',' );
			} );
		} )();
		</script>
		<?php
	}
}

if ( ! function_exists( 'gend_society_static_save_selection' ) ) {
	/**
	 * Save a new selection from the panel: pages taken out stop being served at once, pages added are built.
	 *
	 * @param string $raw      Comma list of keys.
	 * @param bool   $auto_new Include new pages automatically.
	 * @return int Pages selected.
	 */
	function gend_society_static_save_selection( string $raw, bool $auto_new ): int {
		$items = gend_society_static_items();
		$valid = array();
		$paths = array();
		foreach ( $items as $it ) {
			$paths[ $it['key'] ] = $it['path'];
			if ( '' === $it['reason'] ) {
				$valid[] = $it['key'];
			}
		}
		$old  = gend_society_static_selection()['keys'];
		$keys = gend_society_static_parse_selection( $raw, $valid );
		gend_society_static_selection_save( $keys, $auto_new );
		$removed = array();
		$added   = array();
		foreach ( $paths as $k => $p ) {
			if ( isset( $old[ $k ] ) && ! isset( $keys[ $k ] ) ) {
				$removed[] = $p;
			} elseif ( ! isset( $old[ $k ] ) && isset( $keys[ $k ] ) ) {
				$added[] = $p;
			}
		}
		if ( $removed ) {
			gend_society_static_mark_stale( $removed ); // stop serving now; the rebuild deletes their copies.
		}
		if ( $added ) {
			gend_society_static_queue( $added, false, 0 );
		}
		return count( $keys );
	}
}

if ( ! function_exists( 'gend_society_static_panel' ) ) {
	/** The Fast pages section of the GenD page. */
	function gend_society_static_panel(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$live   = gend_society_static_live_get();
		$state  = gend_society_static_state();
		$avail  = gend_society_static_available();
		$on     = ! empty( $live['on'] );
		$job    = get_option( 'gend_society_static_job', null );
		$set    = gend_society_static_settings();
		$notice = (string) get_transient( 'gend_society_static_notice_' . get_current_user_id() );
		delete_transient( 'gend_society_static_notice_' . get_current_user_id() );
		$button = static function ( string $do, string $label, string $class = 'button' ) {
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:6px">
				<input type="hidden" name="action" value="gend_society_static">
				<input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>">
				<?php wp_nonce_field( 'gend_society_static' ); ?>
				<button type="submit" class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button>
			</form>
			<?php
		};
		$rows   = static function ( array $list ) {
			foreach ( array_slice( $list, 0, 100 ) as $f ) {
				echo '<li><code>' . esc_html( (string) ( $f['path'] ?? '' ) ) . '</code> ' . esc_html( (string) ( $f['reason'] ?? '' ) ) . '</li>';
			}
		};
		?>
		<div class="gend-society-card" id="gs-fast-pages">
			<h2><?php esc_html_e( 'Fast pages', 'gend-society' ); ?></h2>
			<p><?php esc_html_e( 'Your site makes static copies of the pages you select below (CSS combined and trimmed) and hands them to visitors who are not logged in and have nothing in a cart. Everyone else, and every page that is not copied, gets WordPress as usual. It all runs on your own hosting: nothing is sent to gend.me, and there is no extra charge.', 'gend-society' ); ?></p>
			<?php if ( '' !== $notice ) : ?>
				<div class="notice notice-info inline"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>
			<?php if ( is_multisite() && current_user_can( 'manage_network' ) ) : ?>
				<p><?php esc_html_e( 'Network:', 'gend-society' ); ?>
					<?php '1' === (string) get_site_option( 'gend_society_static_network_off', '0' ) ? $button( 'network_on', __( 'Allow fast pages on this network', 'gend-society' ) ) : $button( 'network_off', __( 'Switch fast pages off on every site', 'gend-society' ) ); ?>
				</p>
			<?php endif; ?>
			<?php if ( is_wp_error( $avail ) ) : ?>
				<p><strong><?php echo esc_html( $avail->get_error_message() ); ?></strong></p>
			<?php endif; ?>
			<?php if ( ! $on ) : ?>
				<?php if ( ! is_wp_error( $avail ) ) : ?>
					<?php $button( 'on', __( 'Switch on fast pages', 'gend-society' ), 'button button-primary' ); ?>
				<?php endif; ?>
			<?php else : ?>
				<?php
				$last = is_array( $state['last'] ) ? $state['last'] : null;
				if ( gend_society_static_disabled() ) {
					$status = __( 'Off by GEND_SOCIETY_STATIC_DISABLE or the network setting', 'gend-society' );
				} elseif ( ! empty( $live['paused'] ) ) {
					$status = __( 'Paused', 'gend-society' );
				} elseif ( ! empty( $live['stale_all'] ) ) {
					$status = __( 'Rebuilding after a site-wide change (WordPress answers meanwhile)', 'gend-society' );
				} elseif ( null === gend_society_static_live() ) {
					$status = __( 'Waiting for the first build', 'gend-society' );
				} else {
					$status = __( 'Serving', 'gend-society' );
				}
				if ( is_array( $job ) ) {
					/* translators: 1: pages done, 2: pages in the job. */
					$status .= ' &middot; ' . sprintf( __( 'building: %1$d of %2$d pages', 'gend-society' ), count( (array) $job['done'] ) + count( (array) $job['failed'] ), (int) $job['total'] );
				}
				?>
				<table class="widefat striped" style="max-width:760px">
					<tbody>
						<tr><th><?php esc_html_e( 'Status', 'gend-society' ); ?></th><td><?php echo wp_kses( $status, array() ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Last build', 'gend-society' ); ?></th><td>
							<?php
							if ( $last ) {
								/* translators: 1: date, 2: page count, 3: seconds, 4: CPU seconds. */
								echo esc_html( sprintf( __( '%1$s: %2$d pages, %3$s s (%4$s CPU s, counted in this site\'s compute report)', 'gend-society' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['created_at'] ), (int) $last['pages'], number_format_i18n( (float) ( $last['seconds'] ?? 0 ), 1 ), number_format_i18n( (float) ( $last['cpu'] ?? 0 ), 1 ) ) );
								echo ' &middot; ' . esc_html( 2 === (int) ( $last['variants'] ?? 1 ) ? __( 'separate desktop and mobile copies', 'gend-society' ) : __( 'one copy for desktop and mobile', 'gend-society' ) );
							} else {
								esc_html_e( 'None yet', 'gend-society' );
							}
							?>
						</td></tr>
						<tr><th><?php esc_html_e( 'Pages served', 'gend-society' ); ?></th><td>
							<?php
							/* translators: 1: views today, 2: views in 7 days. */
							echo esc_html( sprintf( __( '%1$s today, %2$s in the last 7 days', 'gend-society' ), number_format_i18n( gend_society_static_hits( 1 ) ), number_format_i18n( gend_society_static_hits( 7 ) ) ) );
							?>
						</td></tr>
						<?php if ( '' !== (string) $state['error'] ) : ?>
							<tr><th><?php esc_html_e( 'Last problem', 'gend-society' ); ?></th><td><?php echo esc_html( (string) $state['error'] ); ?></td></tr>
						<?php endif; ?>
						<?php if ( ! is_file( gend_society_static_dropin_path() ) ) : ?>
							<tr><th><?php esc_html_e( 'Note', 'gend-society' ); ?></th><td><?php esc_html_e( 'wp-content/mu-plugins is not writable, so fast pages are served a little later in the page load.', 'gend-society' ); ?></td></tr>
						<?php endif; ?>
					</tbody>
				</table>
				<p>
					<?php $button( 'rebuild', __( 'Rebuild now', 'gend-society' ), 'button button-primary' ); ?>
					<?php empty( $live['paused'] ) ? $button( 'pause', __( 'Pause serving (kill switch)', 'gend-society' ) ) : $button( 'resume', __( 'Resume serving', 'gend-society' ) ); ?>
					<?php
					if ( ! empty( $live['previous'] ) ) {
						$button( 'rollback', __( 'Roll back to the previous build', 'gend-society' ) );
					}
					?>
					<?php $button( 'clear', __( 'Clear copies', 'gend-society' ) ); ?>
					<?php $button( 'off', __( 'Turn off', 'gend-society' ), 'button button-link-delete' ); ?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="gend_society_static">
					<input type="hidden" name="do" value="settings">
					<?php wp_nonce_field( 'gend_society_static' ); ?>
					<label><input type="checkbox" name="defer_js" value="1" <?php checked( ! empty( $set['defer_js'] ) ); ?>> <?php esc_html_e( 'Defer scripts where it is safe (only scripts that no inline script follows; jQuery never). Off by default.', 'gend-society' ); ?></label>
					<button type="submit" class="button"><?php esc_html_e( 'Save', 'gend-society' ); ?></button>
				</form>
				<?php gend_society_static_selection_panel(); ?>
				<?php if ( $last && ( ! empty( $last['excluded'] ) || ! empty( $last['failed'] ) ) ) : ?>
					<details><summary><?php /* translators: %d: number of pages. */ echo esc_html( sprintf( __( 'Pages that stay dynamic, and why (%d)', 'gend-society' ), count( (array) ( $last['excluded'] ?? array() ) ) + count( (array) ( $last['failed'] ?? array() ) ) ) ); ?></summary>
						<ul>
							<?php $rows( (array) ( $last['excluded'] ?? array() ) ); ?>
							<?php $rows( (array) ( $last['failed'] ?? array() ) ); ?>
						</ul>
						<p class="description"><?php esc_html_e( 'Developers: the filters gend_society_static_excludes, gend_society_static_personal_shortcodes, gend_society_static_exclude_reason and gend_society_static_post_types change this list.', 'gend-society' ); ?></p>
					</details>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
add_action( 'gend_society_welcome_sections', 'gend_society_static_panel' );
