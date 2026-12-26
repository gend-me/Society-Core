<?php
/**
 * Fast pages (Plan D): gend.me builds static copies of this site's public pages, this plugin serves them here.
 *
 * Full build, standalone, connected installs only (manifest tier `updater`, needs `standalone`): never in the
 * wordpress.org build. Nothing moves: no DNS change, the site stays on its own hosting.
 *
 * The loop
 *   1. Switch on (GenD page, manage_options + nonce): a random site secret is made here and registered with gend.me
 *      over the install-token channel (POST install/{id}/static/enable). gend.me refuses when the plan does not
 *      include fast pages.
 *   2. Build: this site asks (POST install/{id}/static/build, full or the changed paths). gend.me's builder then
 *        - reads GET /wp-json/gs/v1/static/manifest here, signed with a per-job key (inc/static-serve.php explains
 *          the X-GenD-Static header: HMAC, timestamp, hash_equals; the builder never holds the site secret);
 *        - renders every path as a guest from the PUBLIC address, desktop + mobile, with the same signed header
 *          (this site then skips its own static copy and the page cache, and switches the blog-manager speed fixes on);
 *        - bundles and trims the CSS, runs Astro, packs a zip, and gend.me signs it with its Ed25519 key (the key this
 *          site stored when it connected, gend_society_gend_pubkey).
 *   3. Pull: WP-Cron asks GET install/{id}/static/latest, downloads the zip from gend.me with the install token and
 *      installs it only when the SHA-256, the Ed25519 signature (message bound to THIS install id), the age and every
 *      zip entry pass. Unpacked to uploads/gend-static/<build>/ and switched live by one option write (atomic swap).
 *   4. Serve: inc/static-serve.php (mu-plugin drop-in) for guests only; any miss falls back to WordPress.
 *   5. Edits mark the changed path stale at once (served by WordPress again) and ask for an incremental rebuild.
 *
 * Kill switches: the panel's Pause and Turn off, the constant GEND_SOCIETY_STATIC_DISABLE, and gend.me's own switch
 * (latest answers kill: true and this site stops serving until it is lifted).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/static-serve.php';

const GEND_SOCIETY_STATIC_DROPIN_MARK = 'gend-society-static-dropin v1';
const GEND_SOCIETY_STATIC_MAX_ZIP     = 200 * 1024 * 1024;   // compressed bundle
const GEND_SOCIETY_STATIC_MAX_TOTAL   = 400 * 1024 * 1024;   // unpacked bundle
const GEND_SOCIETY_STATIC_MAX_ENTRY   = 4 * 1024 * 1024;     // one file
const GEND_SOCIETY_STATIC_MAX_ENTRIES = 12000;
const GEND_SOCIETY_STATIC_MAX_PAGES   = 2000;
const GEND_SOCIETY_STATIC_ASSET_MARK  = '__GEND_STATIC_ASSETS__/';

// Without the drop-in (mu-plugins not writable) serve right here, at include time.
gend_society_static_try_serve();

/* -------------------------------------------------------------------------
 * State
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_available' ) ) {
	/**
	 * Can fast pages run here at all? Connected standalone single site with sodium and ZipArchive.
	 *
	 * @return true|WP_Error
	 */
	function gend_society_static_available() {
		if ( is_multisite() ) {
			return new WP_Error( 'gs_static_multisite', __( 'Fast pages are not available on a multisite network yet.', 'gend-society' ) );
		}
		if ( '' === (string) get_option( 'gend_society_install_token', '' ) || '' === (string) get_option( 'gend_society_install_id', '' ) ) {
			return new WP_Error( 'gs_static_not_connected', __( 'Connect this site to gend.me first.', 'gend-society' ) );
		}
		if ( '' === (string) get_option( 'gend_society_gend_pubkey', '' ) || ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return new WP_Error( 'gs_static_no_key', __( 'This site cannot check gend.me signatures (reconnect, or ask your host for the PHP sodium extension).', 'gend-society' ) );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'gs_static_no_zip', __( 'Your host has no PHP zip extension, which fast pages need.', 'gend-society' ) );
		}
		if ( '' === (string) get_option( 'permalink_structure', '' ) ) {
			return new WP_Error( 'gs_static_permalinks', __( 'Turn on pretty permalinks (Settings > Permalinks) first: plain ?p= links cannot be served as fast pages.', 'gend-society' ) );
		}
		return true;
	}
}

if ( ! function_exists( 'gend_society_static_state' ) ) {
	/** Non-autoloaded working state: pending job, last error, history. */
	function gend_society_static_state(): array {
		$s = get_option( 'gend_society_static_state', array() );
		return array_merge(
			array(
				'pending'   => null,  // { job, at, mode }
				'error'     => '',
				'checked'   => 0,
				'requested' => 0,
				'last'      => null,  // { build, created_at, pages, failed: [ {path, error} ] }
				'events'    => array(),
				'limits'    => array(),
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
	 * Merge into the live record (autoloaded: the drop-in reads it on every guest view, keep it small).
	 *
	 * @param array $fields Fields.
	 */
	function gend_society_static_live_set( array $fields ): void {
		update_option( 'gend_society_static_live', array_merge( gend_society_static_live_get(), $fields ), true );
	}
}

if ( ! function_exists( 'gend_society_static_base_dir' ) ) {
	/** uploads/gend-static (created with a deny-listing .htaccess and an empty index.html). '' when not writable. */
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
			// Apache: no listings, and nothing in here ever runs as PHP (bundles never contain PHP; belt and braces).
			@file_put_contents( $dir . '/.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|php\\d)$\">\nRequire all denied\n</FilesMatch>\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small fixed file.
		}
		if ( ! file_exists( $dir . '/index.html' ) ) {
			@file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- empty index.
		}
		return is_writable( $dir ) ? $dir : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- direct check before unpacking.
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
	/** The drop-in: requires inc/static-serve.php while this plugin is active; inert otherwise. */
	function gend_society_static_dropin_source(): string {
		$basename = plugin_basename( dirname( __DIR__ ) . '/gend-society.php' );
		$serve    = wp_normalize_path( __DIR__ . '/static-serve.php' );
		return "<?php\n/**\n * Plugin Name: GenD Society fast pages (drop-in)\n * Description: Written by GenD Society to serve gend.me-built static copies to guests before plugins load. Safe to delete: GenD Society writes it again while fast pages are on.\n * " . GEND_SOCIETY_STATIC_DROPIN_MARK . "\n */\n"
			. "defined( 'ABSPATH' ) || exit;\n"
			. '$gend_society_static_serve = ' . var_export( $serve, true ) . ";\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- writes a PHP string literal.
			. 'if ( in_array( ' . var_export( $basename, true ) . ", (array) get_option( 'active_plugins', array() ), true ) && is_file( \$gend_society_static_serve ) ) {\n" // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- writes a PHP string literal.
			. "\trequire_once \$gend_society_static_serve;\n\tgend_society_static_try_serve();\n}\nunset( \$gend_society_static_serve );\n";
	}
}

if ( ! function_exists( 'gend_society_static_dropin_sync' ) ) {
	/**
	 * Write (on) or remove (off) the drop-in. Only ever removes a file carrying our mark.
	 *
	 * @param bool $on Wanted state.
	 * @return bool Whether the drop-in is now in place (on) or gone (off).
	 */
	function gend_society_static_dropin_sync( bool $on ): bool {
		$file = gend_society_static_dropin_path();
		$have = is_file( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( ! $on ) {
			if ( '' !== $have && false !== strpos( $have, GEND_SOCIETY_STATIC_DROPIN_MARK ) ) {
				wp_delete_file( $file );
			}
			return ! is_file( $file );
		}
		$want = gend_society_static_dropin_source();
		if ( $have === $want ) {
			return true;
		}
		if ( '' !== $have && false === strpos( $have, GEND_SOCIETY_STATIC_DROPIN_MARK ) ) {
			return false; // somebody else's file with our name: leave it alone.
		}
		if ( ! is_dir( WPMU_PLUGIN_DIR ) && ! wp_mkdir_p( WPMU_PLUGIN_DIR ) ) {
			return false;
		}
		$tmp = $file . '.' . wp_generate_password( 8, false ) . '.tmp';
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

/* -------------------------------------------------------------------------
 * Talking to gend.me (install-token channel)
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_hub' ) ) {
	/**
	 * One call to install/{id}/static/<path> on gend.me.
	 *
	 * @param string $path   static/... leaf.
	 * @param array  $body   Body / query.
	 * @param string $method POST or GET.
	 * @return array|WP_Error
	 */
	function gend_society_static_hub( string $path, array $body = array(), string $method = 'POST' ) {
		if ( ! function_exists( 'gend_society_remote_membership_call' ) ) {
			return new WP_Error( 'gs_static_unavailable', __( 'The gend.me connection code is not loaded.', 'gend-society' ) );
		}
		return gend_society_remote_membership_call( 'static/' . $path, $body, $method );
	}
}

if ( ! function_exists( 'gend_society_static_register_secret' ) ) {
	/**
	 * Make (once) and register the site secret with gend.me.
	 *
	 * @return array|WP_Error Hub answer (limits).
	 */
	function gend_society_static_register_secret() {
		$secret = (string) get_option( 'gend_society_static_secret', '' );
		if ( strlen( $secret ) < 43 ) {
			$secret = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- random key material.
			update_option( 'gend_society_static_secret', $secret, false );
		}
		return gend_society_static_hub(
			'enable',
			array(
				'secret' => $secret,
				'home'   => home_url( '/' ),
			)
		);
	}
}

if ( ! function_exists( 'gend_society_static_turn_on' ) ) {
	/** @return true|WP_Error */
	function gend_society_static_turn_on() {
		$ok = gend_society_static_available();
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( '' === gend_society_static_base_dir() ) {
			return new WP_Error( 'gs_static_uploads', __( 'The uploads folder is not writable.', 'gend-society' ) );
		}
		$r = gend_society_static_register_secret();
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		gend_society_static_live_set(
			array(
				'on'     => true,
				'paused' => false,
				'killed' => false,
			)
		);
		$dropin = gend_society_static_dropin_sync( true );
		gend_society_static_state_set(
			array(
				'limits' => isset( $r['limits'] ) && is_array( $r['limits'] ) ? $r['limits'] : array(),
				'error'  => '',
			),
			$dropin ? __( 'Fast pages switched on.', 'gend-society' ) : __( 'Fast pages switched on (the early drop-in could not be written: pages are served a little later in the load).', 'gend-society' )
		);
		return gend_society_static_request_build( 'enable', array() );
	}
}

if ( ! function_exists( 'gend_society_static_turn_off' ) ) {
	/**
	 * Stop serving at once, tell gend.me, remove the drop-in and every build.
	 *
	 * @param bool $tell_hub Also switch it off on gend.me.
	 */
	function gend_society_static_turn_off( bool $tell_hub = true ): void {
		gend_society_static_live_set(
			array(
				'on'    => false,
				'build' => '',
				'dir'   => '',
			)
		);
		gend_society_static_dropin_sync( false );
		if ( $tell_hub ) {
			gend_society_static_hub( 'disable' );
		}
		delete_option( 'gend_society_static_secret' );
		gend_society_static_cleanup( '' );
		wp_clear_scheduled_hook( 'gend_society_static_poll' );
		wp_clear_scheduled_hook( 'gend_society_static_flush' );
		gend_society_static_state_set( array( 'pending' => null ), __( 'Fast pages switched off; static copies removed.', 'gend-society' ) );
	}
}

if ( ! function_exists( 'gend_society_static_request_build' ) ) {
	/**
	 * Ask gend.me for a build.
	 *
	 * @param string   $reason  Short reason (enable, manual, content, refresh).
	 * @param string[] $changed Changed paths ([] = full build).
	 * @return true|WP_Error
	 */
	function gend_society_static_request_build( string $reason, array $changed ) {
		$changed = array_values( array_unique( array_filter( array_map( 'strval', $changed ), static fn( $p ) => '' !== gend_society_static_path_key( $p ) ) ) );
		$r       = gend_society_static_hub(
			'build',
			array(
				'reason'  => sanitize_key( $reason ),
				'changed' => array_slice( $changed, 0, 200 ),
			)
		);
		if ( is_wp_error( $r ) && 409 === (int) ( $r->get_error_data()['status'] ?? 0 ) && 'remote_409' === $r->get_error_code() ) {
			// gend.me lost the site secret (it cannot decrypt it any more): register it again and retry once.
			$re = gend_society_static_register_secret();
			$r  = is_wp_error( $re ) ? $re : gend_society_static_hub( 'build', array( 'reason' => sanitize_key( $reason ), 'changed' => array_slice( $changed, 0, 200 ) ) );
		}
		if ( is_wp_error( $r ) ) {
			gend_society_static_state_set( array( 'error' => $r->get_error_message() ), __( 'Build request refused: ', 'gend-society' ) . $r->get_error_message() );
			return $r;
		}
		gend_society_static_state_set(
			array(
				'pending'   => array(
					'job'  => sanitize_key( (string) ( $r['job'] ?? '' ) ),
					'at'   => time(),
					'mode' => $changed ? 'incremental' : 'full',
				),
				'requested' => time(),
				'error'     => '',
			),
			/* translators: %s: full or incremental. */
			sprintf( __( 'Build requested (%s).', 'gend-society' ), $changed ? 'incremental' : 'full' )
		);
		wp_clear_scheduled_hook( 'gend_society_static_poll' );
		wp_schedule_single_event( time() + 90, 'gend_society_static_poll' );
		return true;
	}
}

/* -------------------------------------------------------------------------
 * Verify + install a bundle
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_signed_message' ) ) {
	/**
	 * The exact message gend.me signs for a bundle (bound to this install, the build, the bytes and the time).
	 *
	 * @param string $install_id Install id.
	 * @param array  $m          Manifest.
	 */
	function gend_society_static_signed_message( string $install_id, array $m ): string {
		return 'gend-static-bundle|v1|' . $install_id . '|' . $m['build'] . '|' . strtolower( (string) $m['sha256'] ) . '|' . (int) $m['size'] . '|' . (int) $m['created_at'];
	}
}

if ( ! function_exists( 'gend_society_static_verify_manifest' ) ) {
	/**
	 * Check a bundle manifest and file: shape, age, not older than what is live, size, SHA-256, Ed25519 signature.
	 *
	 * @param string $file       Downloaded zip.
	 * @param array  $m          {build, sha256, size, created_at, signature}.
	 * @param string $pubkey_b64 gend.me signing key (base64).
	 * @param string $install_id This install.
	 * @param int    $live_created created_at of the live build (0 = none).
	 * @param int    $now        Clock.
	 * @return true|WP_Error
	 */
	function gend_society_static_verify_manifest( string $file, array $m, string $pubkey_b64, string $install_id, int $live_created, int $now ) {
		$bad = static fn( string $why ) => new WP_Error( 'gs_static_' . $why, __( 'The static build was refused', 'gend-society' ) . ' (' . $why . ').' );
		if ( ! isset( $m['build'], $m['sha256'], $m['size'], $m['created_at'], $m['signature'] )
			|| ! is_string( $m['build'] ) || 1 !== preg_match( '/^[0-9]{8}T[0-9]{6}-[a-z0-9]{4,12}$/', $m['build'] )
			|| ! is_string( $m['sha256'] ) || 1 !== preg_match( '/^[0-9a-f]{64}$/', $m['sha256'] ) ) {
			return $bad( 'manifest' );
		}
		$created = (int) $m['created_at'];
		if ( $created > $now + 300 || $created < $now - GEND_SOCIETY_STATIC_MAX_AGE ) {
			return $bad( 'age' );
		}
		if ( $live_created > 0 && $created <= $live_created ) {
			return $bad( 'older' ); // never roll back to an older (possibly replayed) build
		}
		$size = (int) $m['size'];
		if ( $size <= 0 || $size > GEND_SOCIETY_STATIC_MAX_ZIP || ! is_readable( $file ) || filesize( $file ) !== $size ) {
			return $bad( 'size' );
		}
		$actual = hash_file( 'sha256', $file );
		if ( ! is_string( $actual ) || ! hash_equals( strtolower( $m['sha256'] ), $actual ) ) {
			return $bad( 'sha256' );
		}
		$pk  = base64_decode( $pubkey_b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- stored public key.
		$sig = is_string( $m['signature'] ) ? base64_decode( $m['signature'], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- detached signature.
		if ( ! is_string( $pk ) || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $pk ) || ! is_string( $sig ) || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $sig ) ) {
			return $bad( 'signature' );
		}
		try {
			$ok = sodium_crypto_sign_verify_detached( $sig, gend_society_static_signed_message( $install_id, $m ), $pk );
		} catch ( \Throwable $e ) {
			$ok = false;
		}
		return $ok ? true : $bad( 'signature' );
	}
}

if ( ! function_exists( 'gend_society_static_entry_ok' ) ) {
	/**
	 * The zip entry allow-list. Anything else (another folder, "..", a backslash, PHP, any other type) rejects the bundle.
	 *
	 * @param string $name Entry name.
	 */
	function gend_society_static_entry_ok( string $name ): bool {
		return 1 === preg_match( '#^(build\.json|pages/[dm]/[0-9a-f]{32}\.html|assets/[0-9a-f]{16}\.css)$#D', $name );
	}
}

if ( ! function_exists( 'gend_society_static_read_entry' ) ) {
	/**
	 * Read one entry with a hard byte cap (the size in the zip header is not trusted).
	 *
	 * @param ZipArchive $zip Archive.
	 * @param int        $i   Index.
	 * @param int        $cap Max bytes.
	 * @return string|null Null when bigger than the cap or unreadable.
	 */
	function gend_society_static_read_entry( ZipArchive $zip, int $i, int $cap ): ?string {
		$fp = $zip->getStream( (string) $zip->getNameIndex( $i ) );
		if ( ! $fp ) {
			return null;
		}
		$out = '';
		while ( ! feof( $fp ) ) {
			$chunk = fread( $fp, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- zip stream.
			if ( false === $chunk ) {
				break;
			}
			$out .= $chunk;
			if ( strlen( $out ) > $cap ) {
				fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- zip stream.
				return null;
			}
		}
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- zip stream.
		return $out;
	}
}

if ( ! function_exists( 'gend_society_static_unpack' ) ) {
	/**
	 * Unpack a VERIFIED bundle into <base>/<build>/ through a temporary folder. Never uses extractTo(): each allowed
	 * entry is read with a byte cap and written to a path built only from the matched pattern.
	 *
	 * @param string $zip_file   Zip.
	 * @param string $base       uploads/gend-static.
	 * @param string $build      Build id (already pattern-checked).
	 * @param string $assets_url Public URL of <base>/<build>/assets/ (with trailing slash).
	 * @return array{dir:string,pages:int,paths:array}|WP_Error
	 */
	function gend_society_static_unpack( string $zip_file, string $base, string $build, string $assets_url ) {
		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_file, ZipArchive::RDONLY ) ) {
			return new WP_Error( 'gs_static_zip', __( 'The static build could not be opened.', 'gend-society' ) );
		}
		$fail = static function ( string $why ) use ( $zip ) {
			$zip->close();
			return new WP_Error( 'gs_static_entry', __( 'The static build was refused', 'gend-society' ) . ' (' . $why . ').' );
		};
		if ( $zip->numFiles < 2 || $zip->numFiles > GEND_SOCIETY_STATIC_MAX_ENTRIES ) {
			return $fail( 'count' );
		}
		// First pass: names only. One bad name rejects the whole bundle before anything is written.
		$names = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = (string) $zip->getNameIndex( $i );
			if ( ! gend_society_static_entry_ok( $name ) || isset( $names[ $name ] ) ) {
				return $fail( 'name' );
			}
			$names[ $name ] = $i;
		}
		if ( ! isset( $names['build.json'] ) ) {
			return $fail( 'build.json' );
		}
		$meta = json_decode( (string) gend_society_static_read_entry( $zip, $names['build.json'], 2 * 1024 * 1024 ), true );
		if ( ! is_array( $meta ) || ( $meta['build'] ?? '' ) !== $build || ! isset( $meta['pages'] ) || ! is_array( $meta['pages'] ) || count( $meta['pages'] ) > GEND_SOCIETY_STATIC_MAX_PAGES ) {
			return $fail( 'build.json' );
		}
		// Every page row: a clean path whose key matches the files it names.
		$paths = array();
		foreach ( $meta['pages'] as $p ) {
			$path = is_array( $p ) && isset( $p['path'] ) ? (string) $p['path'] : '';
			$key  = gend_society_static_path_key( $path );
			if ( '' === $key || ( $p['key'] ?? '' ) !== $key || ! isset( $names[ 'pages/d/' . $key . '.html' ] ) ) {
				return $fail( 'page row' );
			}
			$paths[ $key ] = $path;
		}
		$tmp = $base . '/.' . $build . '-' . wp_generate_password( 6, false, false ) . '.tmp';
		if ( ! wp_mkdir_p( $tmp . '/pages/d' ) || ! wp_mkdir_p( $tmp . '/pages/m' ) || ! wp_mkdir_p( $tmp . '/assets' ) ) {
			return $fail( 'mkdir' );
		}
		$total = 0;
		foreach ( $names as $name => $i ) {
			$data = gend_society_static_read_entry( $zip, $i, GEND_SOCIETY_STATIC_MAX_ENTRY );
			if ( null === $data ) {
				gend_society_static_rmdir( $tmp );
				return $fail( 'entry size' );
			}
			$total += strlen( $data );
			if ( $total > GEND_SOCIETY_STATIC_MAX_TOTAL ) {
				gend_society_static_rmdir( $tmp );
				return $fail( 'total size' );
			}
			if ( '.html' === substr( $name, -5 ) ) {
				if ( false !== stripos( $data, '<?php' ) || false !== strpos( $data, '<?=' ) ) {
					gend_society_static_rmdir( $tmp );
					return $fail( 'php in page' );
				}
				$data = str_replace( GEND_SOCIETY_STATIC_ASSET_MARK, $assets_url, $data );
			}
			if ( false === file_put_contents( $tmp . '/' . $name, $data ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- name matched the allow-list.
				gend_society_static_rmdir( $tmp );
				return $fail( 'write' );
			}
		}
		$zip->close();
		$dir = $base . '/' . $build;
		if ( is_dir( $dir ) ) {
			gend_society_static_rmdir( $dir );
		}
		if ( ! @rename( $tmp, $dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- folder swap.
			gend_society_static_rmdir( $tmp );
			return new WP_Error( 'gs_static_swap', __( 'The static build could not be moved into place.', 'gend-society' ) );
		}
		return array(
			'dir'    => $dir,
			'pages'  => count( $paths ),
			'paths'  => $paths,
			'failed' => isset( $meta['failed'] ) && is_array( $meta['failed'] ) ? array_slice( $meta['failed'], 0, 50 ) : array(),
		);
	}
}

if ( ! function_exists( 'gend_society_static_rmdir' ) ) {
	/**
	 * Remove a folder we made under uploads/gend-static (refuses anything else).
	 *
	 * @param string $dir Folder.
	 */
	function gend_society_static_rmdir( string $dir ): void {
		$base = gend_society_static_base_dir();
		$real = realpath( $dir );
		$rb   = '' !== $base ? realpath( $base ) : false;
		if ( false === $real || false === $rb || 0 !== strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $rb ) ) ) ) {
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
	 * Delete every build folder but $keep (and the one before it, so a view in flight finishes), and old hit logs.
	 *
	 * @param string $keep Build to keep ('' = delete all builds).
	 */
	function gend_society_static_cleanup( string $keep ): void {
		$base = gend_society_static_base_dir();
		if ( '' === $base ) {
			return;
		}
		$builds = array();
		foreach ( (array) glob( $base . '/*', GLOB_ONLYDIR ) as $d ) {
			$builds[] = basename( (string) $d );
		}
		foreach ( (array) glob( $base . '/.*.tmp', GLOB_ONLYDIR ) as $d ) {
			if ( filemtime( (string) $d ) < time() - HOUR_IN_SECONDS ) {
				gend_society_static_rmdir( (string) $d );
			}
		}
		sort( $builds );
		$prev = '';
		foreach ( $builds as $b ) {
			if ( $b !== $keep && strcmp( $b, $keep ) < 0 ) {
				$prev = $b;
			}
		}
		foreach ( $builds as $b ) {
			if ( '' === $keep || ( $b !== $keep && $b !== $prev ) ) {
				gend_society_static_rmdir( $base . '/' . $b );
			}
		}
		foreach ( (array) glob( $base . '/hits-*.log' ) as $h ) {
			if ( filemtime( (string) $h ) < time() - 8 * DAY_IN_SECONDS ) {
				wp_delete_file( (string) $h );
			}
		}
	}
}

if ( ! function_exists( 'gend_society_static_install' ) ) {
	/**
	 * Download, verify, unpack and switch live one build described by the hub.
	 *
	 * @param array $m Hub manifest {build, sha256, size, created_at, signature, package_url}.
	 * @return true|WP_Error
	 */
	function gend_society_static_install( array $m ) {
		if ( empty( $m['package_url'] ) || ! is_string( $m['package_url'] ) || ! function_exists( 'gend_society_plan_is_hub_url' ) || ! gend_society_plan_is_hub_url( $m['package_url'] ) ) {
			return new WP_Error( 'gs_static_url', __( 'The static build was refused: it is not hosted on gend.me.', 'gend-society' ) );
		}
		$base = gend_society_static_base_dir();
		if ( '' === $base ) {
			return new WP_Error( 'gs_static_uploads', __( 'The uploads folder is not writable.', 'gend-society' ) );
		}
		if ( get_transient( 'gend_society_static_install_lock' ) ) {
			return new WP_Error( 'gs_static_busy', __( 'A static build is being installed already.', 'gend-society' ) );
		}
		set_transient( 'gend_society_static_install_lock', 1, 15 * MINUTE_IN_SECONDS );
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp    = wp_tempnam( 'gs-static' );
		$result = ( static function () use ( $m, $tmp, $base ) {
			$resp = wp_remote_get(
				$m['package_url'],
				array(
					'timeout'             => 300,
					'stream'              => true,
					'filename'            => $tmp,
					'limit_response_size' => GEND_SOCIETY_STATIC_MAX_ZIP + 1,
					'redirection'         => 0,
					'headers'             => array( 'Authorization' => 'Bearer ' . (string) get_option( 'gend_society_install_token', '' ) ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			if ( 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
				return new WP_Error( 'gs_static_download', __( 'gend.me could not deliver the static build right now.', 'gend-society' ) );
			}
			clearstatcache( true, $tmp );
			$live = gend_society_static_live_get();
			$ok   = gend_society_static_verify_manifest( $tmp, $m, (string) get_option( 'gend_society_gend_pubkey', '' ), (string) get_option( 'gend_society_install_id', '' ), (int) ( $live['created_at'] ?? 0 ), time() );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$up         = wp_upload_dir( null, false );
			$assets_url = trailingslashit( set_url_scheme( (string) $up['baseurl'] ) ) . 'gend-static/' . $m['build'] . '/assets/';
			return gend_society_static_unpack( $tmp, $base, $m['build'], $assets_url );
		} )();
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		delete_transient( 'gend_society_static_install_lock' );
		if ( is_wp_error( $result ) ) {
			gend_society_static_state_set( array( 'error' => $result->get_error_message() ), $result->get_error_message() );
			return $result;
		}
		// The swap: one autoloaded option write points every following view at the new folder. Edits made after the
		// build started stay stale (the hub reports the manifest time; anything changed later is kept in the stale map).
		$live    = gend_society_static_live_get();
		$started = (int) ( $m['manifest_at'] ?? $m['created_at'] );
		$stale   = array();
		foreach ( (array) ( $live['stale_at'] ?? array() ) as $key => $at ) {
			if ( (int) $at >= $started ) {
				$stale[ $key ] = true;
			}
		}
		$stale_at = array_intersect_key( (array) ( $live['stale_at'] ?? array() ), $stale );
		gend_society_static_live_set(
			array(
				'build'      => $m['build'],
				'dir'        => $result['dir'],
				'created_at' => (int) $m['created_at'],
				'pages'      => $result['pages'],
				'stale'      => $stale,
				'stale_at'   => $stale_at,
				'stale_all'  => ! empty( $live['stale_all_at'] ) && (int) $live['stale_all_at'] >= $started,
			)
		);
		gend_society_static_cleanup( $m['build'] );
		gend_society_static_state_set(
			array(
				'pending' => null,
				'error'   => '',
				'last'    => array(
					'build'      => $m['build'],
					'created_at' => (int) $m['created_at'],
					'pages'      => $result['pages'],
					'failed'     => $result['failed'],
				),
			),
			/* translators: 1: number of pages, 2: build id. */
			sprintf( __( 'Static build %2$s is live: %1$d pages.', 'gend-society' ), $result['pages'], $m['build'] )
		);
		return true;
	}
}

/* -------------------------------------------------------------------------
 * Polling (WP-Cron)
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_poll' ) ) {
	/** Ask gend.me for the latest build; install it when newer; keep polling while a job is pending. */
	function gend_society_static_poll(): void {
		$live = gend_society_static_live_get();
		if ( empty( $live['on'] ) || is_wp_error( gend_society_static_available() ) ) {
			return;
		}
		$r = gend_society_static_hub( 'latest', array(), 'GET' );
		gend_society_static_state_set( array( 'checked' => time() ) );
		if ( is_wp_error( $r ) ) {
			gend_society_static_state_set( array( 'error' => $r->get_error_message() ) );
		} else {
			$killed = ! empty( $r['kill'] );
			if ( $killed !== ! empty( $live['killed'] ) ) {
				gend_society_static_live_set( array( 'killed' => $killed ) );
				gend_society_static_state_set( array(), $killed ? __( 'gend.me paused fast pages for this site.', 'gend-society' ) : __( 'gend.me lifted its pause.', 'gend-society' ) );
			}
			if ( ! empty( $r['build'] ) && is_array( $r['build'] ) && (string) ( $r['build']['build'] ?? '' ) !== (string) ( $live['build'] ?? '' ) ) {
				gend_society_static_install( $r['build'] ); // clears pending on success
			}
			$job_state = is_array( $r['job'] ?? null ) ? (string) ( $r['job']['state'] ?? '' ) : '';
			if ( 'failed' === $job_state ) {
				$why = mb_substr( (string) ( $r['job']['error'] ?? '' ), 0, 200 );
				gend_society_static_state_set(
					array(
						'pending' => null,
						'error'   => $why,
					),
					__( 'The build failed on gend.me: ', 'gend-society' ) . $why
				);
			} elseif ( '' === $job_state || 'done' === $job_state ) {
				gend_society_static_state_set( array( 'pending' => null ) );
			}
		}
		$state = gend_society_static_state();
		if ( ! empty( $state['pending'] ) ) {
			if ( time() - (int) $state['pending']['at'] > 2 * HOUR_IN_SECONDS ) {
				gend_society_static_state_set( array( 'pending' => null ), __( 'Gave up waiting for the build; the next change or the hourly check asks again.', 'gend-society' ) );
			} elseif ( ! wp_next_scheduled( 'gend_society_static_poll' ) ) {
				wp_schedule_single_event( time() + 120, 'gend_society_static_poll' );
			}
		}
	}
}
add_action( 'gend_society_static_poll', 'gend_society_static_poll' );

if ( ! function_exists( 'gend_society_static_hourly' ) ) {
	/** Hourly: poll, ask for a fresh full build before guest nonces age out (12 h), tidy up. */
	function gend_society_static_hourly(): void {
		$live = gend_society_static_live_get();
		if ( empty( $live['on'] ) ) {
			return;
		}
		gend_society_static_dropin_sync( true );
		gend_society_static_poll();
		$live  = gend_society_static_live_get();
		$state = gend_society_static_state();
		if ( empty( $state['pending'] ) && time() - (int) ( $live['created_at'] ?? 0 ) > 12 * HOUR_IN_SECONDS && time() - (int) $state['requested'] > HOUR_IN_SECONDS ) {
			gend_society_static_request_build( 'refresh', array() );
		}
		gend_society_static_cleanup( (string) ( $live['build'] ?? '' ) );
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

/* -------------------------------------------------------------------------
 * Edits: mark stale at once, ask for an incremental rebuild (debounced)
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_mark_stale' ) ) {
	/**
	 * Stop serving these paths (or everything) until the next build lands, and queue them for the rebuild.
	 *
	 * @param string[] $paths Paths ([] with $all).
	 * @param bool     $all   Everything (menus, theme, site title...).
	 */
	function gend_society_static_mark_stale( array $paths, bool $all = false ): void {
		$live = gend_society_static_live_get();
		if ( empty( $live['on'] ) ) {
			return;
		}
		$now   = time();
		$stale = (array) ( $live['stale'] ?? array() );
		$at    = (array) ( $live['stale_at'] ?? array() );
		$queue = get_option( 'gend_society_static_dirty', array() );
		$queue = is_array( $queue ) ? $queue : array();
		foreach ( $paths as $p ) {
			$key = gend_society_static_path_key( (string) $p );
			if ( '' === $key ) {
				continue;
			}
			$stale[ $key ]           = true;
			$at[ $key ]              = $now;
			$queue['paths'][ $p ]    = true;
		}
		$fields = array(
			'stale'    => $stale,
			'stale_at' => $at,
		);
		// A long list would bloat the autoloaded option: past 300 paths, treat it as "everything".
		if ( $all || count( $stale ) > 300 ) {
			$fields        = array(
				'stale'        => array(),
				'stale_at'     => array(),
				'stale_all'    => true,
				'stale_all_at' => $now,
			);
			$queue['all'] = true;
		}
		gend_society_static_live_set( $fields );
		update_option( 'gend_society_static_dirty', $queue, false );
		if ( ! wp_next_scheduled( 'gend_society_static_flush' ) ) {
			wp_schedule_single_event( $now + 60, 'gend_society_static_flush' );
		}
	}
}

if ( ! function_exists( 'gend_society_static_flush' ) ) {
	/** Debounced: one build request for everything edited in the last minute. */
	function gend_society_static_flush(): void {
		$q = get_option( 'gend_society_static_dirty', array() );
		delete_option( 'gend_society_static_dirty' );
		if ( ! is_array( $q ) || ( empty( $q['all'] ) && empty( $q['paths'] ) ) ) {
			return;
		}
		$paths = empty( $q['all'] ) ? array_keys( (array) $q['paths'] ) : array();
		if ( count( $paths ) > 200 ) {
			$paths = array();
		}
		gend_society_static_request_build( 'content', $paths );
	}
}
add_action( 'gend_society_static_flush', 'gend_society_static_flush' );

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
		$url = (int) get_option( 'page_on_front' ) === (int) $post->ID ? home_url( '/' ) : get_permalink( $post );
		return is_string( $url ) ? (string) wp_parse_url( $url, PHP_URL_PATH ) : '';
	}
}

add_action(
	'transition_post_status',
	static function ( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return; // drafts never reach a guest
		}
		$path = gend_society_static_post_path( $post );
		if ( '' !== $path ) {
			// The post itself, plus the home and posts pages that list it.
			$extra = array( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
			$pfp   = (int) get_option( 'page_for_posts' );
			if ( $pfp > 0 ) {
				$extra[] = (string) wp_parse_url( (string) get_permalink( $pfp ), PHP_URL_PATH );
			}
			gend_society_static_mark_stale( array_merge( array( $path ), $extra ) );
		}
	},
	100,
	3
);
add_action(
	'post_updated',
	static function ( $post_id, $after, $before ) {
		// A published post whose slug changed: the old path must stop answering too.
		if ( 'publish' === $before->post_status && $before->post_name !== $after->post_name ) {
			$old = (string) wp_parse_url( (string) get_permalink( $before ), PHP_URL_PATH );
			gend_society_static_mark_stale( array( $old ) );
		}
	},
	100,
	3
);
add_action(
	'wp_trash_post',
	static function ( $post_id ) {
		$path = gend_society_static_post_path( (int) $post_id );
		if ( '' !== $path ) {
			gend_society_static_mark_stale( array( $path ) );
		}
	},
	100
);
foreach ( array( 'wp_update_nav_menu', 'switch_theme', 'customize_save_after', 'update_option_blogname', 'update_option_blogdescription',
	'update_option_site_icon', 'update_option_site_logo', 'update_option_page_on_front', 'update_option_show_on_front', 'update_option_permalink_structure',
	'update_option_gend_society_style_tokens', 'update_option_gend_society_site_css', 'update_option_gend_society_brand_kit', 'bm_speed_fixes_changed',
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

/* -------------------------------------------------------------------------
 * Builder side of this site: signed manifest + build-render mode
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_excluded_prefixes' ) ) {
	/** Paths that are never static (same idea as the page cache excludes), relative to the home path. */
	function gend_society_static_excluded_prefixes(): array {
		$ex = array( '/cart', '/checkout', '/my-account', '/account', '/login', '/register', '/wp-', '/members/', '/groups/', '/activity/', '/forums/', '/order-pay', '/sso' );
		foreach ( array( 'cart', 'checkout', 'myaccount', 'shop' ) as $k ) {
			$id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $k ) : 0;
			if ( $id > 0 ) {
				$ex[] = (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH );
			}
		}
		$f = get_option( 'bm_speed_fixes' );
		if ( is_array( $f ) && ! empty( $f['cache_exclude'] ) ) {
			$ex = array_merge( $ex, array_map( 'strval', (array) $f['cache_exclude'] ) );
		}
		return array_values( array_unique( array_filter( (array) apply_filters( 'gend_society_static_excludes', $ex ) ) ) );
	}
}

if ( ! function_exists( 'gend_society_static_noindex' ) ) {
	/**
	 * Is a post marked noindex by blog-manager, Yoast or Rank Math? Those stay dynamic.
	 *
	 * @param int $id Post id.
	 */
	function gend_society_static_noindex( int $id ): bool {
		if ( get_post_meta( $id, '_bm_noindex', true ) || '1' === (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		$rm = get_post_meta( $id, 'rank_math_robots', true );
		return is_array( $rm ) && in_array( 'noindex', $rm, true );
	}
}

if ( ! function_exists( 'gend_society_static_manifest_pages' ) ) {
	/**
	 * Public paths to build, newest first, front page and posts page first.
	 *
	 * @param int $limit Max pages (the hub passes the plan limit).
	 * @return array<int, array{path:string,id:int,modified:int}>
	 */
	function gend_society_static_manifest_pages( int $limit ): array {
		$limit = max( 1, min( GEND_SOCIETY_STATIC_MAX_PAGES, $limit ) );
		$home  = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
		$ex    = gend_society_static_excluded_prefixes();
		$out   = array();
		$seen  = array();
		$add   = static function ( string $path, int $id, int $modified ) use ( &$out, &$seen, $ex, $home ) {
			$rel = ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) ? substr( $path, strlen( $home ) ) : $path;
			if ( '' === gend_society_static_path_key( $path ) || isset( $seen[ $path ] ) ) {
				return;
			}
			foreach ( $ex as $e ) {
				if ( '' !== $e && '/' !== $e && ( 0 === stripos( $rel, $e ) || 0 === stripos( $path, $e ) ) ) {
					return;
				}
			}
			$seen[ $path ] = true;
			$out[]         = array(
				'path'     => $path,
				'id'       => $id,
				'modified' => $modified,
			);
		};
		$front = (int) get_option( 'page_on_front' );
		$fp    = $front > 0 ? get_post( $front ) : null;
		$add( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), $front, $fp ? (int) get_post_modified_time( 'U', true, $fp ) : time() );
		$pfp = (int) get_option( 'page_for_posts' );
		if ( $pfp > 0 && 'publish' === get_post_status( $pfp ) ) {
			$add( (string) wp_parse_url( (string) get_permalink( $pfp ), PHP_URL_PATH ), $pfp, (int) get_post_modified_time( 'U', true, $pfp ) );
		}
		$types = (array) apply_filters( 'gend_society_static_post_types', array( 'page', 'post' ) );
		$ids   = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'has_password'     => false,
				'numberposts'      => $limit + 50,
				'orderby'          => 'modified',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'suppress_filters' => true,
			)
		);
		foreach ( $ids as $id ) {
			if ( count( $out ) >= $limit ) {
				break;
			}
			$id = (int) $id;
			if ( $id === $front || $id === $pfp || gend_society_static_noindex( $id ) ) {
				continue;
			}
			$add( (string) wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH ), $id, (int) get_post_modified_time( 'U', true, $id ) );
		}
		return array_slice( $out, 0, $limit );
	}
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gs/v1',
			'/static/manifest',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( WP_REST_Request $request ) {
					$live = gend_society_static_live_get();
					if ( empty( $live['on'] ) ) {
						return new WP_Error( 'gs_static_off', __( 'Fast pages are off on this site.', 'gend-society' ), array( 'status' => 409 ) );
					}
					$limit = max( 1, min( GEND_SOCIETY_STATIC_MAX_PAGES, (int) $request->get_param( 'limit' ) ) );
					return rest_ensure_response(
						array(
							'v'          => 1,
							'install_id' => (string) get_option( 'gend_society_install_id', '' ),
							'home'       => home_url( '/' ),
							'generated'  => time(),
							'pages'      => gend_society_static_manifest_pages( $limit ),
						)
					);
				},
				// Public route, authorised by the signed X-GenD-Static header (HMAC with a per-job key, 5-minute
				// timestamp, hash_equals): only gend.me's builder, for a job gend.me started, can read the list.
				'permission_callback' => static function () {
					$v = isset( $_SERVER[ GEND_SOCIETY_STATIC_HEADER ] ) ? (string) $_SERVER[ GEND_SOCIETY_STATIC_HEADER ] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified by HMAC.
					return gend_society_static_verify_header( $v, 'manifest' ) ? true : new WP_Error( 'gs_static_forbidden', __( 'Forbidden.', 'gend-society' ), array( 'status' => 403 ) );
				},
			)
		);
	}
);

// A site-wide "REST needs login" rule (security plugins) must not block the signed manifest route; every other route
// keeps its answer. Same pattern as inc/migration-serve.php.
add_filter(
	'rest_authentication_errors',
	static function ( $result ) {
		if ( ! is_wp_error( $result ) ) {
			return $result;
		}
		$v = isset( $_SERVER[ GEND_SOCIETY_STATIC_HEADER ] ) ? (string) $_SERVER[ GEND_SOCIETY_STATIC_HEADER ] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified by HMAC.
		return ( '' !== $v && gend_society_static_verify_header( $v, 'manifest' ) ) ? null : $result;
	},
	999
);

// Build render: a verified builder request sees exactly what a fast guest view should be: no admin bar, the
// blog-manager speed fixes on, its page cache off (blog-manager already skips its cache for any X-BM-Static header,
// which the builder also sends), and nothing stored.
if ( gend_society_static_is_build_render() ) {
	add_filter(
		'bm_speed_fixes',
		static function ( $f ) {
			$f = is_array( $f ) ? $f : array();
			foreach ( array( 'scripts', 'media_guest', 'leo_click', 'tags_later', 'video_swap', 'media_swap' ) as $k ) {
				$f[ $k ] = 1;
			}
			$f['cache'] = 0;
			return $f;
		},
		99
	);
	add_filter( 'show_admin_bar', '__return_false' );
	add_action(
		'send_headers',
		static function () {
			header( 'X-GenD-Static-Render: 1' );
			header( 'Cache-Control: no-store' );
		}
	);
}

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
			$f = $base . '/hits-' . gmdate( 'Ymd', time() - $i * DAY_IN_SECONDS ) . '.log';
			$n += is_file( $f ) ? (int) filesize( $f ) : 0;
		}
		return $n;
	}
}

add_action(
	'admin_post_gend_society_static',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'gend-society' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'gend_society_static' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( (string) $_POST['do'] ) ) : '';
		$msg = '';
		switch ( $do ) {
			case 'on':
				$r   = gend_society_static_turn_on();
				$msg = is_wp_error( $r ) ? $r->get_error_message() : __( 'Fast pages are on. The first build takes a few minutes.', 'gend-society' );
				break;
			case 'off':
				gend_society_static_turn_off();
				$msg = __( 'Fast pages are off.', 'gend-society' );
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
				$r   = gend_society_static_request_build( 'manual', array() );
				$msg = is_wp_error( $r ) ? $r->get_error_message() : __( 'Rebuild requested.', 'gend-society' );
				break;
		}
		set_transient( 'gend_society_static_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . ( function_exists( 'gend_society_welcome_page_slug' ) ? gend_society_welcome_page_slug() : 'gend-society' ) . '#gs-fast-pages' ) );
		exit;
	}
);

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
		?>
		<div class="gend-society-card" id="gs-fast-pages">
			<h2><?php esc_html_e( 'Fast pages', 'gend-society' ); ?></h2>
			<p><?php esc_html_e( 'gend.me builds static copies of your public pages and posts (desktop and mobile, CSS bundled and trimmed). This site hands them to visitors who are not logged in and have nothing in a cart. Everyone else, and every page that is not built, gets WordPress as usual. Your site stays on your hosting.', 'gend-society' ); ?></p>
			<?php if ( '' !== $notice ) : ?>
				<div class="notice notice-info inline"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>
			<?php if ( is_wp_error( $avail ) ) : ?>
				<p><strong><?php echo esc_html( $avail->get_error_message() ); ?></strong></p>
			<?php elseif ( ! $on ) : ?>
				<?php $button( 'on', __( 'Switch on fast pages', 'gend-society' ), 'button button-primary' ); ?>
			<?php else : ?>
				<?php
				$last = is_array( $state['last'] ) ? $state['last'] : null;
				if ( defined( 'GEND_SOCIETY_STATIC_DISABLE' ) && GEND_SOCIETY_STATIC_DISABLE ) {
					$status = __( 'Off by GEND_SOCIETY_STATIC_DISABLE in wp-config.php', 'gend-society' );
				} elseif ( ! empty( $live['killed'] ) ) {
					$status = __( 'Paused by gend.me', 'gend-society' );
				} elseif ( ! empty( $live['paused'] ) ) {
					$status = __( 'Paused', 'gend-society' );
				} elseif ( null === gend_society_static_live() ) {
					$status = __( 'Waiting for a build', 'gend-society' );
				} else {
					$status = __( 'Serving', 'gend-society' );
				}
				?>
				<table class="widefat striped" style="max-width:760px">
					<tbody>
						<tr><th><?php esc_html_e( 'Status', 'gend-society' ); ?></th><td><?php echo esc_html( $status ); ?><?php echo ! empty( $state['pending'] ) ? ' &middot; ' . esc_html__( 'a build is running', 'gend-society' ) : ''; ?></td></tr>
						<tr><th><?php esc_html_e( 'Last build', 'gend-society' ); ?></th><td>
							<?php
							if ( $last ) {
								/* translators: 1: date, 2: page count. */
								echo esc_html( sprintf( __( '%1$s, %2$d pages', 'gend-society' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['created_at'] ), (int) $last['pages'] ) );
								if ( ! empty( $last['failed'] ) ) {
									/* translators: %d: number of pages. */
									echo ' &middot; ' . esc_html( sprintf( _n( '%d page stays dynamic', '%d pages stay dynamic', count( $last['failed'] ), 'gend-society' ), count( $last['failed'] ) ) );
								}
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
					<?php $button( 'off', __( 'Turn off and delete copies', 'gend-society' ), 'button button-link-delete' ); ?>
				</p>
				<?php if ( $last && ! empty( $last['failed'] ) ) : ?>
					<details><summary><?php esc_html_e( 'Pages that stay dynamic, and why', 'gend-society' ); ?></summary><ul>
						<?php foreach ( array_slice( (array) $last['failed'], 0, 20 ) as $f ) : ?>
							<li><code><?php echo esc_html( (string) ( $f['path'] ?? '' ) ); ?></code> <?php echo esc_html( (string) ( $f['error'] ?? '' ) ); ?></li>
						<?php endforeach; ?>
					</ul></details>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}
add_action( 'gend_society_welcome_sections', 'gend_society_static_panel' );
