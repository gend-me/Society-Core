<?php
/**
 * Export as an Astro project: the pages selected for fast pages, rendered once as a guest and written as an Astro 7
 * project (src/pages, src/content, src/layouts, public/) with the images and files they use, zipped for download.
 *
 * Full build only (manifest tier `updater`, needs `standalone`): never in the wordpress.org build. Needs the site to
 * be connected to gend.me, like fast pages (owner decision 2026-12-28: a real Astro export first; fast pages need not
 * be on). Disconnecting, deactivating or uninstalling deletes the export.
 *
 * The job runs in small time-boxed batches on WP-Cron (or Action Scheduler) and shares the fast-pages lock, so the
 * two never render at the same time:
 *   plan      the page list (fast-pages selection, or its default when the selection was never saved), the project's
 *             fixed files (astro.config.mjs, package.json, tsconfig.json, .gitignore, src/layouts/Base.astro)
 *   render    each page through gend_society_static_render() (same refusals as fast pages: cookies, noindex, errors),
 *             the fast-pages CSS transform, the raw page stored, the files it uses copied under public/ (caps below)
 *   assemble  with the final page set known, links are rewritten (exported page or copied file -> root-relative,
 *             anything else on the site -> absolute), and each page becomes head.html + body.html + a .astro file
 *   zip       README.md, export.json, one zip (ZipArchive, PclZip fallback), the folder removed, older zips removed
 *
 * Everything is written under uploads/gend-static/export/<16 hex>/ by one writer with an allow-list of the project's
 * own shape (never .php, .phtml, .htaccess, .phar; copied files only of allowed types); the export folder carries a
 * deny-all .htaccess, and the zip is only ever handed out by the admin-post download (manage_options + nonce), never
 * by URL. Caps: 25 MB a file, 300 MB an export, 2000 pages. No REST or AJAX routes.
 *
 * Build cost: batches and loopback renders are ordinary PHP requests with this plugin loaded, so the compute meter
 * already counts them; the panel shows the CPU seconds, nothing is added a second time.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'gend_society_static_render' ) ) {
	return; // fast pages (inc/static-pages.php) did not load: nothing to export with.
}

require_once __DIR__ . '/static-export-transform.php';

/* -------------------------------------------------------------------------
 * State
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_export_available' ) ) {
	/**
	 * Can an export run here? Same conditions as fast pages (connected, not disabled, pretty permalinks, writable
	 * uploads), plus a zip writer.
	 *
	 * @return true|WP_Error
	 */
	function gend_society_static_export_available() {
		if ( ! gend_society_static_connected() ) {
			return new WP_Error( 'gs_export_not_connected', __( 'Connect to gend.me to export your pages as an Astro project.', 'gend-society' ) );
		}
		$a = gend_society_static_available();
		if ( is_wp_error( $a ) ) {
			return $a;
		}
		if ( ! class_exists( 'ZipArchive' ) && ! is_file( ABSPATH . 'wp-admin/includes/class-pclzip.php' ) ) {
			return new WP_Error( 'gs_export_zip', __( 'This server cannot make zip files (PHP zip extension missing).', 'gend-society' ) );
		}
		return true;
	}
}

if ( ! function_exists( 'gend_society_static_export_state' ) ) {
	/** Non-autoloaded working state: the last export, the last error, the media option, events. */
	function gend_society_static_export_state(): array {
		$s = get_option( 'gend_society_static_export_state', array() );
		return array_merge(
			array(
				'error'  => '',
				'last'   => null, // { id, bytes, created_at, pages, assets, dynamic: [{path,reason}], failed: [...], capped, skipped, pages_capped, seconds, cpu, media }
				'media'  => 1,
				'events' => array(),
			),
			is_array( $s ) ? $s : array()
		);
	}
}

if ( ! function_exists( 'gend_society_static_export_state_set' ) ) {
	/**
	 * Merge into the state; optionally log one event line.
	 *
	 * @param array  $fields Fields.
	 * @param string $event  Event text ('' = none).
	 */
	function gend_society_static_export_state_set( array $fields, string $event = '' ): void {
		$s = array_merge( gend_society_static_export_state(), $fields );
		if ( '' !== $event ) {
			$s['events'][] = array(
				'at'   => time(),
				'text' => mb_substr( $event, 0, 240 ),
			);
			$s['events']   = array_slice( $s['events'], -25 );
		}
		update_option( 'gend_society_static_export_state', $s, false );
	}
}

/* -------------------------------------------------------------------------
 * Files: uploads/gend-static/export, one writer, one remover
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_export_dir' ) ) {
	/**
	 * uploads/gend-static/export, created with a deny-all .htaccess and an empty index.html (the parent's .htaccess is
	 * re-created by gend_society_static_base_dir() whenever it is missing). '' when not writable.
	 */
	function gend_society_static_export_dir(): string {
		$base = gend_society_static_base_dir();
		if ( '' === $base ) {
			return '';
		}
		$dir = $base . '/export';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			// Apache: nothing in here is ever served by URL; the zip goes out through the admin-post download only.
			@file_put_contents( $dir . '/.htaccess', "Options -Indexes\nRequire all denied\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- small fixed file.
		}
		if ( ! file_exists( $dir . '/index.html' ) ) {
			@file_put_contents( $dir . '/index.html', '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- empty index.
		}
		return is_writable( $dir ) ? $dir : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- direct check before writing.
	}
}

if ( ! function_exists( 'gend_society_static_export_new_id' ) ) {
	/** An export id: 16 hex characters. Only names of this shape are ever written, zipped, deleted or downloaded. */
	function gend_society_static_export_new_id(): string {
		return bin2hex( random_bytes( 8 ) );
	}
}

if ( ! function_exists( 'gend_society_static_export_valid_id' ) ) {
	/**
	 * Is this an export id we make?
	 *
	 * @param string $id Id.
	 */
	function gend_society_static_export_valid_id( string $id ): bool {
		return (bool) preg_match( '/^[0-9a-f]{16}$/', $id );
	}
}

if ( ! function_exists( 'gend_society_static_export_job_dir' ) ) {
	/**
	 * The project folder of an export id ('' when the id or the export folder is not usable).
	 *
	 * @param string $id Export id.
	 */
	function gend_society_static_export_job_dir( string $id ): string {
		$dir = gend_society_static_export_dir();
		return ( '' === $dir || ! gend_society_static_export_valid_id( $id ) ) ? '' : $dir . '/' . $id;
	}
}

if ( ! function_exists( 'gend_society_static_export_text_ext' ) ) {
	/**
	 * File types whose bytes are text we scan for PHP tags before writing (some hosts run anything through PHP).
	 *
	 * @param string $rel Relative file.
	 */
	function gend_society_static_export_text_ext( string $rel ): bool {
		$ext = strtolower( (string) pathinfo( $rel, PATHINFO_EXTENSION ) );
		return in_array( $ext, array( 'astro', 'html', 'css', 'js', 'mjs', 'json', 'md', 'svg', 'xml', 'txt', 'webmanifest', 'map', 'vtt', 'csv', 'ics', 'gitignore' ), true ) || '.gitignore' === $rel;
	}
}

if ( ! function_exists( 'gend_society_static_export_write' ) ) {
	/**
	 * Write one file of the project (temp + rename). The relative name must pass the project allow-list
	 * (gend_society_static_export_file_ok): nothing outside the project folder, nothing a server would run.
	 *
	 * @param string $job_dir Project folder (export/<16 hex>).
	 * @param string $rel     Relative file, forward slashes.
	 * @param string $content Bytes.
	 */
	function gend_society_static_export_write( string $job_dir, string $rel, string $content ): bool {
		if ( ! gend_society_static_export_file_ok( $rel ) || ! gend_society_static_export_valid_id( basename( $job_dir ) ) ) {
			return false;
		}
		if ( gend_society_static_export_text_ext( $rel ) && preg_match( '/<\?(php|=)/i', $content ) ) {
			return false;
		}
		$file = rtrim( $job_dir, '/\\' ) . '/' . $rel;
		if ( ! is_dir( dirname( $file ) ) && ! wp_mkdir_p( dirname( $file ) ) ) {
			return false;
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

if ( ! function_exists( 'gend_society_static_export_read' ) ) {
	/**
	 * Read one file of the project (allow-listed names only).
	 *
	 * @param string $job_dir Project folder.
	 * @param string $rel     Relative file.
	 */
	function gend_society_static_export_read( string $job_dir, string $rel ): string {
		if ( ! gend_society_static_export_file_ok( $rel ) || ! gend_society_static_export_valid_id( basename( $job_dir ) ) ) {
			return '';
		}
		$file = rtrim( $job_dir, '/\\' ) . '/' . $rel;
		return is_file( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own file.
	}
}

if ( ! function_exists( 'gend_society_static_export_rmdir' ) ) {
	/**
	 * Remove a project folder under uploads/gend-static/export (refuses anything else; links never followed).
	 *
	 * @param string $dir Folder.
	 */
	function gend_society_static_export_rmdir( string $dir ): void {
		$base = gend_society_static_export_dir();
		$real = realpath( $dir );
		$rb   = '' !== $base ? realpath( $base ) : false;
		if ( false === $real || false === $rb || is_link( $dir ) || ! gend_society_static_export_valid_id( basename( $real ) )
			|| trailingslashit( wp_normalize_path( $rb ) ) !== trailingslashit( wp_normalize_path( dirname( $real ) ) ) || ! is_dir( $real ) ) {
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

if ( ! function_exists( 'gend_society_static_export_cleanup' ) ) {
	/**
	 * Delete every project folder, zip and temp file in the export folder except the ids to keep.
	 *
	 * @param string[] $keep Export ids to keep ([] = everything goes).
	 */
	function gend_society_static_export_cleanup( array $keep ): void {
		$dir = gend_society_static_export_dir();
		if ( '' === $dir ) {
			return;
		}
		foreach ( (array) scandir( $dir ) as $name ) {
			$name = (string) $name;
			$path = $dir . '/' . $name;
			if ( preg_match( '/^([0-9a-f]{16})$/', $name, $m ) && is_dir( $path ) && ! in_array( $m[1], $keep, true ) ) {
				gend_society_static_export_rmdir( $path );
			} elseif ( preg_match( '/^([0-9a-f]{16})\.zip(\.[a-z0-9]{8}\.tmp)?$/', $name, $m ) && is_file( $path ) && ( ! in_array( $m[1], $keep, true ) || ! empty( $m[2] ) ) ) {
				wp_delete_file( $path );
			}
		}
	}
}

if ( ! function_exists( 'gend_society_static_export_delete_all' ) ) {
	/** Remove every export, the job, the options and the cron events; the export folder itself when empty. */
	function gend_society_static_export_delete_all(): void {
		gend_society_static_export_cleanup( array() );
		foreach ( array( 'gend_society_static_export_job', 'gend_society_static_export_state' ) as $o ) {
			delete_option( $o );
		}
		wp_clear_scheduled_hook( 'gend_society_static_export_run' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'gend_society_static_export_run', array(), 'gend-society' );
		}
		$dir = gend_society_static_export_dir();
		foreach ( array( '.htaccess', 'index.html' ) as $f ) {
			if ( '' !== $dir && is_file( $dir . '/' . $f ) ) {
				wp_delete_file( $dir . '/' . $f );
			}
		}
		if ( '' !== $dir ) {
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our empty folder.
		}
		// With fast pages off the parent is now empty too: leave uploads as it was.
		$live = gend_society_static_live_get();
		$base = gend_society_static_base_dir();
		if ( empty( $live['on'] ) && '' !== $base && ! (array) glob( $base . '/b*' ) ) {
			foreach ( array( '.htaccess', 'index.html' ) as $f ) {
				if ( is_file( $base . '/' . $f ) ) {
					wp_delete_file( $base . '/' . $f );
				}
			}
			@rmdir( $base ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our empty folder.
		}
	}
}

/* -------------------------------------------------------------------------
 * What to export, and the files the pages use
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_export_pages' ) ) {
	/**
	 * The pages to export: the fast-pages selection; when it was never saved (fast pages never switched on), the same
	 * default fast pages would start with (home page + published pages, no posts).
	 *
	 * @return array{pages: string[], excluded: array<int, array{path:string,reason:string}>, default: bool}
	 */
	function gend_society_static_export_pages(): array {
		$sel = gend_society_static_selection();
		if ( $sel['set'] ) {
			$c = gend_society_static_candidates();
			return array(
				'pages'    => $c['pages'],
				'excluded' => $c['excluded'],
				'default'  => false,
			);
		}
		$items    = gend_society_static_items();
		$keys     = gend_society_static_default_selection( $items );
		$pages    = array();
		$excluded = array();
		foreach ( $items as $it ) {
			if ( '' !== $it['reason'] ) {
				$excluded[] = array(
					'path'   => $it['path'],
					'reason' => $it['reason'],
				);
			} elseif ( isset( $keys[ $it['key'] ] ) && ! in_array( $it['path'], $pages, true ) ) {
				$pages[] = $it['path'];
			}
		}
		return array(
			'pages'    => $pages,
			'excluded' => $excluded,
			'default'  => true,
		);
	}
}

if ( ! function_exists( 'gend_society_static_export_roots' ) ) {
	/** URL path prefix => directory for files we copy: wp-content and wp-includes only (never the WordPress root). */
	function gend_society_static_export_roots(): array {
		$roots = array();
		$cp    = (string) wp_parse_url( content_url( '/' ), PHP_URL_PATH );
		$ip    = (string) wp_parse_url( includes_url( '/' ), PHP_URL_PATH );
		if ( '' !== $cp ) {
			$roots[ trailingslashit( $cp ) ] = WP_CONTENT_DIR;
		}
		if ( '' !== $ip ) {
			$roots[ trailingslashit( $ip ) ] = ABSPATH . WPINC;
		}
		return $roots;
	}
}

if ( ! function_exists( 'gend_society_static_export_local_file' ) ) {
	/**
	 * The file on disk behind a same-origin URL path when we may copy it: an allowed type, a real file inside one of
	 * the roots (symlinks resolved), not over the per-file cap. '' otherwise. Pure given its arguments.
	 *
	 * @param string $path  URL path.
	 * @param array  $roots URL prefix => directory.
	 */
	function gend_society_static_export_local_file( string $path, array $roots ): string {
		if ( '' === gend_society_static_export_asset_ext( $path ) ) {
			return '';
		}
		$path = rawurldecode( $path );
		foreach ( $roots as $prefix => $dir ) {
			$prefix = (string) $prefix;
			if ( '' === $prefix || 0 !== strpos( $path, $prefix ) ) {
				continue;
			}
			$real_root = realpath( (string) $dir );
			$real      = realpath( rtrim( (string) $dir, '/\\' ) . '/' . substr( $path, strlen( $prefix ) ) );
			if ( false === $real || false === $real_root || ! is_file( $real ) || filesize( $real ) > GEND_SOCIETY_STATIC_EXPORT_MAX_FILE ) {
				return '';
			}
			$nr = str_replace( '\\', '/', $real );
			$nb = rtrim( str_replace( '\\', '/', $real_root ), '/' ) . '/';
			return 0 === strpos( $nr, $nb ) && '' !== gend_society_static_export_asset_ext( '/' . basename( $nr ) ) ? $real : '';
		}
		return '';
	}
}

if ( ! function_exists( 'gend_society_static_export_copy' ) ) {
	/**
	 * Copy one same-origin file into public/<path> if allowed and within the caps; records it in the job.
	 *
	 * @param array  $job  Job (by reference: assets, bytes, capped, skipped).
	 * @param string $path URL path.
	 */
	function gend_society_static_export_copy( array &$job, string $path ): void {
		$path = rawurldecode( $path );
		if ( isset( $job['assets'][ $path ] ) || isset( $job['seen'][ $path ] ) ) {
			return;
		}
		$job['seen'][ $path ] = 1;
		$src                  = gend_society_static_export_local_file( $path, gend_society_static_export_roots() );
		if ( '' === $src ) {
			return;
		}
		$size = (int) filesize( $src );
		if ( ! empty( $job['capped'] ) || (int) $job['bytes'] + $size > GEND_SOCIETY_STATIC_EXPORT_MAX_TOTAL ) {
			$job['capped'] = true;
			++$job['skipped'];
			return;
		}
		$rel = 'public' . $path;
		if ( ! gend_society_static_export_file_ok( $rel ) ) {
			return;
		}
		$dir  = gend_society_static_export_job_dir( (string) $job['id'] );
		$dest = $dir . '/' . $rel;
		if ( '' === $dir || ( ! is_dir( dirname( $dest ) ) && ! wp_mkdir_p( dirname( $dest ) ) ) ) {
			return;
		}
		if ( gend_society_static_export_text_ext( $rel ) ) {
			$bytes = (string) file_get_contents( $src ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			if ( ! gend_society_static_export_write( $dir, $rel, $bytes ) ) {
				return;
			}
			// A copied stylesheet (one the transform left alone) brings the files it refers to, one level deep.
			if ( 'css' === strtolower( (string) pathinfo( $rel, PATHINFO_EXTENSION ) ) ) {
				$host                       = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
				$job['css_copied'][ $path ] = 1;
				foreach ( gend_society_static_export_css_paths( gend_society_static_css_urls( $bytes, $path ), $host ) as $p ) {
					if ( 'css' !== gend_society_static_export_asset_ext( $p ) ) {
						gend_society_static_export_copy( $job, $p );
					}
				}
			}
		} elseif ( ! @copy( $src, $dest ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- failure is recorded by not listing the file.
			return;
		}
		$job['assets'][ $path ] = 1;
		$job['bytes']          += $size;
	}
}

/* -------------------------------------------------------------------------
 * The job: batches on WP-Cron / Action Scheduler, sharing the fast-pages lock
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_static_export_schedule' ) ) {
	/**
	 * Queue the next batch (one pending at a time).
	 *
	 * @param int $delay Seconds.
	 */
	function gend_society_static_export_schedule( int $delay = 0 ): void {
		if ( function_exists( 'as_schedule_single_action' ) && function_exists( 'as_has_scheduled_action' ) && (bool) apply_filters( 'gend_society_static_use_action_scheduler', true ) ) {
			if ( ! as_has_scheduled_action( 'gend_society_static_export_run', array(), 'gend-society' ) ) {
				as_schedule_single_action( time() + $delay, 'gend_society_static_export_run', array(), 'gend-society' );
			}
			return;
		}
		if ( ! wp_next_scheduled( 'gend_society_static_export_run' ) ) {
			wp_schedule_single_event( time() + $delay, 'gend_society_static_export_run' );
		}
	}
}

if ( ! function_exists( 'gend_society_static_export_start' ) ) {
	/**
	 * Start an export (one at a time).
	 *
	 * @param bool $media Copy the images and files the pages use.
	 * @return true|WP_Error
	 */
	function gend_society_static_export_start( bool $media ) {
		$a = gend_society_static_export_available();
		if ( is_wp_error( $a ) ) {
			return $a;
		}
		if ( is_array( get_option( 'gend_society_static_export_job', null ) ) ) {
			return new WP_Error( 'gs_export_busy', __( 'An export is already running.', 'gend-society' ) );
		}
		$job = array(
			'id'           => gend_society_static_export_new_id(),
			'phase'        => 'plan',
			'started'      => time(),
			'media'        => $media,
			'queue'        => array(),
			'total'        => 0,
			'done'         => array(), // path => content key (32 hex)
			'failed'       => array(), // [ {path, reason} ]
			'excluded'     => array(), // [ {path, reason} ]
			'pages_capped' => 0,
			'assets'       => array(), // copied URL path => 1
			'seen'         => array(), // URL path considered => 1
			'css'          => array(), // combined stylesheet hash => 1
			'css_copied'   => array(), // copied stylesheet URL path => 1 (url() rewritten at assemble)
			'bytes'        => 0,
			'capped'       => false,
			'skipped'      => 0,
			'cpu'          => 0.0,
			'seconds'      => 0.0,
		);
		update_option( 'gend_society_static_export_job', $job, false );
		gend_society_static_export_state_set( array( 'error' => '', 'media' => $media ? 1 : 0 ), __( 'Export started.', 'gend-society' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact.
		gend_society_static_export_schedule( 0 );
		return true;
	}
}

if ( ! function_exists( 'gend_society_static_export_cancel' ) ) {
	/** Stop a running export and remove its folder. */
	function gend_society_static_export_cancel(): void {
		$job = get_option( 'gend_society_static_export_job', null );
		delete_option( 'gend_society_static_export_job' );
		wp_clear_scheduled_hook( 'gend_society_static_export_run' );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'gend_society_static_export_run', array(), 'gend-society' );
		}
		if ( is_array( $job ) && ! empty( $job['id'] ) ) {
			$dir = gend_society_static_export_job_dir( (string) $job['id'] );
			if ( '' !== $dir && is_dir( $dir ) ) {
				gend_society_static_export_rmdir( $dir );
			}
		}
		$state = gend_society_static_export_state();
		gend_society_static_export_cleanup( array_filter( array( (string) ( $state['last']['id'] ?? '' ) ) ) );
	}
}

if ( ! function_exists( 'gend_society_static_export_transform_ctx' ) ) {
	/** Transform context: combined CSS goes to public/_gend/css, nothing inlined, scripts untouched. */
	function gend_society_static_export_transform_ctx(): array {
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
		$roots[ '' === $sp ? '/' : trailingslashit( $sp ) ] = ABSPATH; // stylesheets only (gend_society_static_local_css_file).
		return array(
			'host'       => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
			'roots'      => $roots,
			'assets_url' => '/_gend/css',
			'inline_max' => 0,
			'defer_js'   => false,
			'defer_skip' => array(),
		);
	}
}

if ( ! function_exists( 'gend_society_static_export_host' ) ) {
	/** The site's host and origin. */
	function gend_society_static_export_host(): array {
		$home = wp_parse_url( home_url( '/' ) );
		$host = (string) ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . (int) $home['port'] : '' );
		return array(
			'host'   => (string) ( $home['host'] ?? '' ),
			'origin' => (string) ( $home['scheme'] ?? 'https' ) . '://' . $host,
		);
	}
}

if ( ! function_exists( 'gend_society_static_export_render_page' ) ) {
	/**
	 * Render one page, transform it, store the raw result and copy the files it uses.
	 *
	 * @param array  $job  Job (by reference).
	 * @param string $path Path.
	 * @return string '' on success, else the reason the page stays on WordPress.
	 */
	function gend_society_static_export_render_page( array &$job, string $path ): string {
		$dir = gend_society_static_export_job_dir( (string) $job['id'] );
		$key = gend_society_static_path_key( $path );
		if ( '' === $dir || '' === $key ) {
			return __( 'cannot be stored', 'gend-society' );
		}
		$r = gend_society_static_render( $path, false );
		if ( is_wp_error( $r ) ) {
			return $r->get_error_message();
		}
		$t = gend_society_static_transform( $r['html'], gend_society_static_export_transform_ctx() );
		if ( null === gend_society_static_export_split( $t['html'] ) ) {
			return __( 'not a complete HTML page', 'gend-society' );
		}
		$h = gend_society_static_export_host();
		foreach ( $t['assets'] as $name => $css ) {
			$hash = substr( (string) $name, 0, 16 );
			if ( ! isset( $job['css'][ $hash ] ) ) {
				$job['bytes'] += strlen( $css );
				if ( ! gend_society_static_export_write( $dir, 'public/_gend/css/' . $hash . '.css', $css ) ) {
					return __( 'could not write the stylesheet', 'gend-society' );
				}
				$job['css'][ $hash ] = 1;
			}
			if ( ! empty( $job['media'] ) ) {
				foreach ( gend_society_static_export_css_paths( $css, $h['host'] ) as $p ) {
					gend_society_static_export_copy( $job, $p );
				}
			}
		}
		$job['bytes'] += strlen( $t['html'] );
		if ( ! gend_society_static_export_write( $dir, 'src/content/' . $key . '/raw.html', $t['html'] ) ) {
			return __( 'could not write the page', 'gend-society' );
		}
		if ( ! empty( $job['media'] ) ) {
			foreach ( gend_society_static_export_collect( $t['html'], $h['host'] ) as $p ) {
				gend_society_static_export_copy( $job, $p );
			}
		}
		$job['done'][ $path ] = $key;
		return '';
	}
}

if ( ! function_exists( 'gend_society_static_export_assemble_page' ) ) {
	/**
	 * Turn one stored raw page into head.html + body.html + its .astro file, links rewritten for the final page set.
	 *
	 * @param array  $job    Job.
	 * @param string $path   Path.
	 * @param array  $routes path => src/pages/... file.
	 * @param array  $pages  Exported path => 1.
	 * @return string '' on success, else the reason.
	 */
	function gend_society_static_export_assemble_page( array $job, string $path, array $routes, array $pages ): string {
		$dir = gend_society_static_export_job_dir( (string) $job['id'] );
		$key = (string) ( $job['done'][ $path ] ?? '' );
		$raw = '' !== $dir && '' !== $key ? gend_society_static_export_read( $dir, 'src/content/' . $key . '/raw.html' ) : '';
		if ( '' === $raw ) {
			return __( 'the rendered page went missing', 'gend-society' );
		}
		$h      = gend_society_static_export_host();
		$assets = (array) $job['assets'];
		foreach ( array_keys( (array) $job['css'] ) as $hash ) {
			$assets[ '/_gend/css/' . $hash . '.css' ] = 1; // the combined stylesheets are part of the project.
		}
		$html   = gend_society_static_export_rewrite_html( $raw, $h['host'], $h['origin'], $pages, $assets );
		$s      = gend_society_static_export_split( $html );
		if ( null === $s ) {
			return __( 'not a complete HTML page', 'gend-society' );
		}
		$canon = '' !== $s['canonical'] ? gend_society_static_export_url_parts( $s['canonical'], $h['host'] ) : null;
		$meta  = array(
			'title'       => $s['title'],
			'description' => $s['description'],
			'path'        => $canon ? $canon['path'] : $path,
			'lang'        => $s['lang'],
			'dir'         => $s['dir'],
			'html_class'  => $s['html_class'],
			'body_class'  => $s['body_class'],
			'viewport'    => $s['viewport'],
		);
		$file  = (string) ( $routes[ $path ] ?? '' );
		if ( '' === $file
			|| ! gend_society_static_export_write( $dir, 'src/content/' . $key . '/head.html', $s['head'] . "\n" )
			|| ! gend_society_static_export_write( $dir, 'src/content/' . $key . '/body.html', trim( $s['body'] ) . "\n" )
			|| ! gend_society_static_export_write( $dir, $file, gend_society_static_export_page_astro( $file, $key, $meta ) ) ) {
			return __( 'could not write the page files', 'gend-society' );
		}
		wp_delete_file( $dir . '/src/content/' . $key . '/raw.html' );
		return '';
	}
}

if ( ! function_exists( 'gend_society_static_export_zip' ) ) {
	/**
	 * Zip the project folder as <id>.zip beside it (root folder <host>-astro/), ZipArchive first, PclZip as fallback.
	 *
	 * @param string $dir  Project folder.
	 * @param string $root Root folder name inside the zip.
	 * @return string '' on success, else the reason.
	 */
	function gend_society_static_export_zip( string $dir, string $root ): string {
		$id = basename( $dir );
		if ( ! gend_society_static_export_valid_id( $id ) || ! is_dir( $dir ) ) {
			return __( 'nothing to zip', 'gend-society' );
		}
		$zip = dirname( $dir ) . '/' . $id . '.zip';
		$tmp = $zip . '.' . strtolower( wp_generate_password( 8, false ) ) . '.tmp';
		$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		if ( class_exists( 'ZipArchive' ) ) {
			$z = new ZipArchive();
			if ( true !== $z->open( $tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
				return __( 'could not create the zip file', 'gend-society' );
			}
			foreach ( $it as $f ) {
				$rel = str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) + 1 ) );
				if ( $f->isLink() ) {
					continue;
				}
				if ( $f->isDir() ) {
					$z->addEmptyDir( $root . '/' . $rel );
					continue;
				}
				$z->addFile( $f->getPathname(), $root . '/' . $rel );
				if ( gend_society_static_export_stored_ext( strtolower( (string) pathinfo( $rel, PATHINFO_EXTENSION ) ) ) ) {
					$z->setCompressionName( $root . '/' . $rel, ZipArchive::CM_STORE );
				}
			}
			if ( ! $z->close() ) {
				wp_delete_file( $tmp );
				return __( 'could not finish the zip file', 'gend-society' );
			}
		} else {
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
			$z = new PclZip( $tmp );
			$r = $z->create( $dir, PCLZIP_OPT_REMOVE_PATH, $dir, PCLZIP_OPT_ADD_PATH, $root );
			if ( 0 === $r ) {
				wp_delete_file( $tmp );
				return __( 'could not create the zip file', 'gend-society' ) . ' (' . $z->errorInfo( true ) . ')';
			}
		}
		if ( ! @rename( $tmp, $zip ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- atomic swap.
			wp_delete_file( $tmp );
			return __( 'could not place the zip file', 'gend-society' );
		}
		return '';
	}
}

if ( ! function_exists( 'gend_society_static_export_fail' ) ) {
	/**
	 * End the job with an error: folder removed, error shown in the panel.
	 *
	 * @param array  $job Job.
	 * @param string $why Reason.
	 */
	function gend_society_static_export_fail( array $job, string $why ): void {
		delete_option( 'gend_society_static_export_job' );
		$dir = gend_society_static_export_job_dir( (string) ( $job['id'] ?? '' ) );
		if ( '' !== $dir && is_dir( $dir ) ) {
			gend_society_static_export_rmdir( $dir );
		}
		gend_society_static_export_state_set( array( 'error' => $why ), __( 'Export failed: ', 'gend-society' ) . $why );
	}
}

if ( ! function_exists( 'gend_society_static_export_run' ) ) {
	/** One batch: at most N pages and T seconds (filters gend_society_static_export_batch_size / _batch_seconds). */
	function gend_society_static_export_run(): void {
		if ( ! gend_society_static_lock( true ) ) {
			gend_society_static_export_schedule( 60 ); // fast pages are rendering: wait for them.
			return;
		}
		$t0  = microtime( true );
		$ru0 = function_exists( 'getrusage' ) ? getrusage() : array();
		try {
			$job = get_option( 'gend_society_static_export_job', null );
			if ( ! is_array( $job ) || empty( $job['id'] ) ) {
				return;
			}
			if ( ! gend_society_static_connected() ) {
				gend_society_static_lock( false );
				gend_society_static_export_delete_all();
				return;
			}
			$batch  = max( 1, min( 50, (int) apply_filters( 'gend_society_static_export_batch_size', 8 ) ) );
			$budget = max( 5, min( 120, (int) apply_filters( 'gend_society_static_export_batch_seconds', 20 ) ) );
			$dir    = gend_society_static_export_job_dir( (string) $job['id'] );
			if ( '' === $dir ) {
				gend_society_static_export_fail( $job, __( 'Could not create the export folder in uploads.', 'gend-society' ) );
				return;
			}
			$h = gend_society_static_export_host();
			if ( 'plan' === $job['phase'] ) {
				$c               = gend_society_static_export_pages();
				$pages           = $c['pages'];
				$job['excluded'] = $c['excluded'];
				if ( count( $pages ) > GEND_SOCIETY_STATIC_EXPORT_MAX_PAGES ) {
					$job['pages_capped'] = count( $pages ) - GEND_SOCIETY_STATIC_EXPORT_MAX_PAGES;
					$pages               = array_slice( $pages, 0, GEND_SOCIETY_STATIC_EXPORT_MAX_PAGES );
				}
				if ( ! $pages ) {
					gend_society_static_export_fail( $job, __( 'No pages are selected, so there is nothing to export.', 'gend-society' ) );
					return;
				}
				$job['queue'] = $pages;
				$job['total'] = count( $pages );
				$fixed        = array(
					'astro.config.mjs'       => gend_society_static_export_config( $h['origin'] ),
					'package.json'           => gend_society_static_export_package( $h['host'] . '-astro' ),
					'tsconfig.json'          => gend_society_static_export_tsconfig(),
					'.gitignore'             => gend_society_static_export_gitignore(),
					'src/layouts/Base.astro' => gend_society_static_export_layout(),
				);
				foreach ( $fixed as $rel => $content ) {
					$job['bytes'] += strlen( $content );
					if ( ! gend_society_static_export_write( $dir, (string) $rel, $content ) ) {
						gend_society_static_export_fail( $job, __( 'Could not write the project files in uploads.', 'gend-society' ) );
						return;
					}
				}
				$job['phase'] = 'render';
			}
			$n = 0;
			if ( 'render' === $job['phase'] ) {
				while ( ! empty( $job['queue'] ) && $n < $batch && microtime( true ) - $t0 < $budget ) {
					$path = (string) array_shift( $job['queue'] );
					++$n;
					$why = gend_society_static_export_render_page( $job, $path );
					if ( '' !== $why ) {
						$job['failed'][] = array(
							'path'   => $path,
							'reason' => $why,
						);
					}
				}
				if ( empty( $job['queue'] ) ) {
					$job['phase'] = 'assemble';
					$job['queue'] = array_keys( (array) $job['done'] );
					// Copied stylesheets the transform left alone: point their url() at copied files or back at the site.
					foreach ( array_keys( (array) $job['css_copied'] ) as $p ) {
						$rel = 'public' . $p;
						$css = gend_society_static_export_read( $dir, $rel );
						if ( '' !== $css ) {
							gend_society_static_export_write( $dir, $rel, gend_society_static_export_rewrite_css( gend_society_static_css_urls( $css, (string) $p ), $h['host'], $h['origin'], (array) $job['assets'] ) );
						}
					}
					foreach ( array_keys( (array) $job['css'] ) as $hash ) {
						$rel = 'public/_gend/css/' . $hash . '.css';
						$css = gend_society_static_export_read( $dir, $rel );
						if ( '' !== $css ) {
							gend_society_static_export_write( $dir, $rel, gend_society_static_export_rewrite_css( $css, $h['host'], $h['origin'], (array) $job['assets'] ) );
						}
					}
				}
			}
			if ( 'assemble' === $job['phase'] ) {
				$routes = gend_society_static_export_routes( array_keys( (array) $job['done'] ) );
				$pages  = array_fill_keys( array_keys( (array) $job['done'] ), 1 );
				while ( ! empty( $job['queue'] ) && $n < 4 * $batch && microtime( true ) - $t0 < $budget ) {
					$path = (string) array_shift( $job['queue'] );
					++$n;
					$why = gend_society_static_export_assemble_page( $job, $path, $routes, $pages );
					if ( '' !== $why ) {
						unset( $job['done'][ $path ] );
						$job['failed'][] = array(
							'path'   => $path,
							'reason' => $why,
						);
					}
				}
				if ( empty( $job['queue'] ) ) {
					$job['phase'] = 'zip';
				}
			}
			$ru1             = function_exists( 'getrusage' ) ? getrusage() : array();
			$job['cpu']     += ( $ru0 && $ru1 && function_exists( 'gend_society_compute_rusage_seconds' ) ) ? max( 0.0, gend_society_compute_rusage_seconds( $ru1 ) - gend_society_compute_rusage_seconds( $ru0 ) ) : 0.0;
			$job['seconds'] += microtime( true ) - $t0;
			if ( 'zip' === $job['phase'] ) {
				gend_society_static_export_finish( $job );
				return;
			}
			update_option( 'gend_society_static_export_job', $job, false );
			gend_society_static_export_schedule( max( 0, (int) apply_filters( 'gend_society_static_export_batch_pause', 10 ) ) );
		} finally {
			gend_society_static_lock( false );
		}
	}
}
add_action( 'gend_society_static_export_run', 'gend_society_static_export_run' );

if ( ! function_exists( 'gend_society_static_export_finish' ) ) {
	/**
	 * Write README.md and export.json, zip, remove the folder and older zips, record the result.
	 *
	 * @param array $job Job.
	 */
	function gend_society_static_export_finish( array $job ): void {
		$dir = gend_society_static_export_job_dir( (string) $job['id'] );
		$h   = gend_society_static_export_host();
		if ( '' === $dir || ! is_dir( $dir ) ) {
			gend_society_static_export_fail( $job, __( 'The export folder went missing.', 'gend-society' ) );
			return;
		}
		if ( ! $job['done'] ) {
			gend_society_static_export_fail( $job, __( 'No page could be exported. See the pages that stay dynamic, and why.', 'gend-society' ) );
			return;
		}
		$routes = gend_society_static_export_routes( array_keys( (array) $job['done'] ) );
		$info   = array(
			'site_name'      => (string) get_bloginfo( 'name' ),
			'home'           => $h['origin'] . '/',
			'date'           => gmdate( 'Y-m-d H:i' ) . ' UTC',
			'plugin_version' => defined( 'GEND_SOCIETY_VERSION' ) ? (string) GEND_SOCIETY_VERSION : '',
			'pages'          => $routes,
			'dynamic'        => (array) $job['excluded'],
			'failed'         => (array) $job['failed'],
			'assets'         => count( (array) $job['assets'] ),
			'bytes'          => (int) $job['bytes'],
			'capped'         => ! empty( $job['capped'] ),
			'skipped'        => (int) $job['skipped'],
			'media'          => ! empty( $job['media'] ),
			'pages_capped'   => (int) $job['pages_capped'],
		);
		$meta   = array(
			'exported_at'    => gmdate( 'c' ),
			'home'           => $info['home'],
			'plugin_version' => $info['plugin_version'],
			'astro'          => GEND_SOCIETY_STATIC_EXPORT_ASTRO,
			'pages'          => $routes,
			'dynamic'        => $info['dynamic'],
			'failed'         => $info['failed'],
			'assets'         => $info['assets'],
			'bytes'          => $info['bytes'],
			'capped'         => $info['capped'],
			'skipped'        => $info['skipped'],
			'pages_capped'   => $info['pages_capped'],
		);
		if ( ! gend_society_static_export_write( $dir, 'README.md', gend_society_static_export_readme( $info ) )
			|| ! gend_society_static_export_write( $dir, 'export.json', (string) wp_json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" ) ) {
			gend_society_static_export_fail( $job, __( 'Could not write the README.', 'gend-society' ) );
			return;
		}
		$root = (string) preg_replace( '/[^a-z0-9.-]+/', '-', strtolower( $h['host'] ) );
		$root = ( '' === trim( $root, '-.' ) ? 'site' : trim( $root, '-.' ) ) . '-astro';
		$why  = gend_society_static_export_zip( $dir, $root );
		if ( '' !== $why ) {
			gend_society_static_export_fail( $job, $why );
			return;
		}
		gend_society_static_export_rmdir( $dir );
		gend_society_static_export_cleanup( array( (string) $job['id'] ) );
		delete_option( 'gend_society_static_export_job' );
		$zip  = dirname( $dir ) . '/' . $job['id'] . '.zip';
		$last = array(
			'id'           => (string) $job['id'],
			'root'         => $root,
			'bytes'        => (int) ( is_file( $zip ) ? filesize( $zip ) : 0 ),
			'created_at'   => time(),
			'pages'        => count( $routes ),
			'assets'       => $info['assets'],
			'dynamic'      => array_slice( $info['dynamic'], 0, 200 ),
			'failed'       => array_slice( $info['failed'], 0, 200 ),
			'capped'       => $info['capped'],
			'skipped'      => $info['skipped'],
			'pages_capped' => $info['pages_capped'],
			'seconds'      => round( (float) $job['seconds'], 1 ),
			'cpu'          => round( (float) $job['cpu'], 1 ),
			'media'        => $info['media'],
		);
		/* translators: 1: page count, 2: file count. */
		gend_society_static_export_state_set( array( 'last' => $last, 'error' => '' ), sprintf( __( 'Export finished: %1$d pages, %2$d files.', 'gend-society' ), $last['pages'], $last['assets'] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact.
	}
}

if ( ! function_exists( 'gend_society_static_export_zip_path' ) ) {
	/** The last export's zip on disk ('' when there is none). */
	function gend_society_static_export_zip_path(): string {
		$state = gend_society_static_export_state();
		$id    = (string) ( $state['last']['id'] ?? '' );
		$dir   = gend_society_static_export_dir();
		if ( '' === $dir || ! gend_society_static_export_valid_id( $id ) ) {
			return '';
		}
		$zip = $dir . '/' . $id . '.zip';
		return is_file( $zip ) && ! is_link( $zip ) ? $zip : '';
	}
}

if ( ! function_exists( 'gend_society_static_export_download' ) ) {
	/** Stream the last export's zip to the administrator (called from the admin-post handler after the checks). */
	function gend_society_static_export_download(): void {
		$zip = gend_society_static_export_zip_path();
		if ( '' === $zip ) {
			wp_die( esc_html__( 'There is no export to download.', 'gend-society' ), '', array( 'response' => 404 ) );
		}
		$state = gend_society_static_export_state();
		$name  = (string) ( $state['last']['root'] ?? 'site-astro' ) . '-export-' . gmdate( 'Ymd', (int) ( $state['last']['created_at'] ?? time() ) ) . '.zip';
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . (string) filesize( $zip ) );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		readfile( $zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming our own zip.
		exit;
	}
}

/* -------------------------------------------------------------------------
 * Disconnect and deactivation remove the export (uninstall removes uploads/gend-static whole)
 * ---------------------------------------------------------------------- */

foreach ( array( 'delete_option_gend_society_install_token', 'update_option_gend_society_install_token', 'delete_option_gend_society_install_id' ) as $gend_society_static_export_hook ) {
	add_action(
		$gend_society_static_export_hook,
		static function () {
			if ( ! gend_society_static_connected() && ( null !== gend_society_static_export_state()['last'] || is_array( get_option( 'gend_society_static_export_job', null ) ) ) ) {
				gend_society_static_export_delete_all();
			}
		},
		101,
		0
	);
}
unset( $gend_society_static_export_hook );

if ( ! function_exists( 'gend_society_static_export_deactivate' ) ) {
	/**
	 * Plugin deactivated: the export, the job, the options and the cron events go (every site when network-deactivated).
	 *
	 * @param bool $network_wide Network deactivation.
	 */
	function gend_society_static_export_deactivate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 1000 ) ) as $site_id ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact query.
				switch_to_blog( (int) $site_id );
				gend_society_static_export_delete_all();
				restore_current_blog();
			}
			return;
		}
		gend_society_static_export_delete_all();
	}
}
register_deactivation_hook( dirname( __DIR__ ) . '/gend-society.php', 'gend_society_static_export_deactivate' );

/* -------------------------------------------------------------------------
 * Admin: actions (nonce + manage_options, no REST or AJAX) and the panel
 * ---------------------------------------------------------------------- */

add_action(
	'admin_post_gend_society_static_export',
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'gend-society' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'gend_society_static_export' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( (string) $_POST['do'] ) ) : '';
		$msg = '';
		switch ( $do ) {
			case 'build':
				$r   = gend_society_static_export_start( ! empty( $_POST['media'] ) );
				$msg = is_wp_error( $r ) ? $r->get_error_message() : __( 'Export started. It runs in the background in small batches; the Download button appears here when it is ready.', 'gend-society' );
				break;
			case 'cancel':
				gend_society_static_export_cancel();
				$msg = __( 'Export cancelled.', 'gend-society' );
				break;
			case 'delete':
				gend_society_static_export_cleanup( array() );
				gend_society_static_export_state_set( array( 'last' => null, 'error' => '' ), __( 'Export deleted by an administrator.', 'gend-society' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact.
				$msg = __( 'The export is deleted.', 'gend-society' );
				break;
			case 'download':
				gend_society_static_export_download(); // exits.
				break;
		}
		set_transient( 'gend_society_static_export_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . ( function_exists( 'gend_society_welcome_page_slug' ) ? gend_society_welcome_page_slug() : 'gend-society' ) . '#gs-astro-export' ) );
		exit;
	}
);

if ( ! function_exists( 'gend_society_static_export_panel' ) ) {
	/** The "Export as an Astro project" card of the GenD page, under Fast pages. */
	function gend_society_static_export_panel(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state  = gend_society_static_export_state();
		$avail  = gend_society_static_export_available();
		$job    = get_option( 'gend_society_static_export_job', null );
		$last   = is_array( $state['last'] ) && '' !== gend_society_static_export_zip_path() ? $state['last'] : null;
		$notice = (string) get_transient( 'gend_society_static_export_notice_' . get_current_user_id() );
		delete_transient( 'gend_society_static_export_notice_' . get_current_user_id() );
		$live   = gend_society_static_live_get();
		$sel    = is_wp_error( $avail ) ? array( 'pages' => array(), 'excluded' => array(), 'default' => false ) : gend_society_static_export_pages(); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- compact.
		$count  = count( $sel['pages'] );
		$button = static function ( string $do, string $label, string $class = 'button', string $extra = '' ) {
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:6px">
				<input type="hidden" name="action" value="gend_society_static_export">
				<input type="hidden" name="do" value="<?php echo esc_attr( $do ); ?>">
				<?php wp_nonce_field( 'gend_society_static_export' ); ?>
				<?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built below from escaped pieces. ?>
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
		<div class="gend-society-card" id="gs-astro-export">
			<h2><?php esc_html_e( 'Export as an Astro project', 'gend-society' ); ?></h2>
			<p><?php esc_html_e( 'Export the pages you selected above as an Astro project: the same pages as files you can run with npm run dev, deploy anywhere and keep editing in WordPress. Images and files the pages use are included. Pages that stay dynamic are listed in the README.', 'gend-society' ); ?></p>
			<?php if ( '' !== $notice ) : ?>
				<div class="notice notice-info inline"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>
			<?php if ( is_wp_error( $avail ) ) : ?>
				<p><strong><?php echo esc_html( $avail->get_error_message() ); ?></strong></p>
			<?php else : ?>
				<p>
					<?php
					if ( 0 === $count ) {
						echo '<strong>' . esc_html__( 'No pages are selected above, so there is nothing to export.', 'gend-society' ) . '</strong>';
					} elseif ( $sel['default'] ) {
						/* translators: %d: number of pages. */
						echo esc_html( sprintf( _n( 'Fast pages are off and no selection is saved, so the export takes the default: the home page and every published page (%d page). Switch on fast pages above to pick pages.', 'Fast pages are off and no selection is saved, so the export takes the default: the home page and every published page (%d pages). Switch on fast pages above to pick pages.', $count, 'gend-society' ), $count ) );
					} else {
						/* translators: %d: number of pages. */
						echo esc_html( sprintf( _n( '%d page is selected above for export.', '%d pages are selected above for export.', $count, 'gend-society' ), $count ) );
						if ( empty( $live['on'] ) ) {
							echo ' ' . esc_html__( '(Fast pages are off; the saved selection is used.)', 'gend-society' );
						}
					}
					if ( $count > GEND_SOCIETY_STATIC_EXPORT_MAX_PAGES ) {
						/* translators: %d: page limit. */
						echo ' ' . esc_html( sprintf( __( 'An export holds at most %d pages; the rest are left out.', 'gend-society' ), GEND_SOCIETY_STATIC_EXPORT_MAX_PAGES ) );
					}
					?>
				</p>
				<?php if ( is_array( $job ) ) : ?>
					<p>
						<?php
						$phase = (string) $job['phase'];
						if ( 'render' === $phase || 'plan' === $phase ) {
							/* translators: 1: pages done, 2: pages in the job. */
							echo esc_html( sprintf( __( 'Building: %1$d of %2$d pages rendered.', 'gend-society' ), count( (array) $job['done'] ) + count( (array) $job['failed'] ), (int) $job['total'] ) );
						} elseif ( 'assemble' === $phase ) {
							/* translators: 1: pages left, 2: pages in the job. */
							echo esc_html( sprintf( __( 'Building: writing the project files, %1$d of %2$d pages left.', 'gend-society' ), count( (array) $job['queue'] ), count( (array) $job['done'] ) ) );
						} else {
							esc_html_e( 'Building: zipping.', 'gend-society' );
						}
						echo ' ' . esc_html( sprintf( /* translators: %s: size. */ __( '%s so far.', 'gend-society' ), size_format( (int) $job['bytes'] ) ) );
						if ( ! empty( $job['capped'] ) ) {
							echo ' ' . esc_html( sprintf( /* translators: %s: size limit. */ __( 'The %s limit is reached: further files are not copied and keep their WordPress address.', 'gend-society' ), size_format( GEND_SOCIETY_STATIC_EXPORT_MAX_TOTAL ) ) );
						}
						?>
					</p>
					<p><?php $button( 'cancel', __( 'Cancel', 'gend-society' ) ); ?></p>
				<?php else : ?>
					<?php if ( $count > 0 ) : ?>
						<p>
							<?php
							$media = '<label style="margin-right:12px"><input type="checkbox" name="media" value="1"' . checked( ! empty( $state['media'] ), true, false ) . '> ' . esc_html__( 'Include images and files the pages use', 'gend-society' ) . '</label>';
							$button( 'build', null === $last ? __( 'Build export', 'gend-society' ) : __( 'Build export again', 'gend-society' ), 'button button-primary', $media );
							?>
						</p>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( '' !== (string) $state['error'] ) : ?>
					<div class="notice notice-error inline"><p><?php echo esc_html( (string) $state['error'] ); ?></p></div>
				<?php endif; ?>
				<?php if ( $last ) : ?>
					<table class="widefat striped" style="max-width:760px">
						<tbody>
							<tr><th><?php esc_html_e( 'Last export', 'gend-society' ); ?></th><td>
								<?php
								/* translators: 1: date, 2: page count, 3: file count, 4: size, 5: seconds, 6: CPU seconds. */
								echo esc_html( sprintf( __( '%1$s: %2$d pages, %3$d files, %4$s zip, %5$s s (%6$s CPU s, counted in this site\'s compute report)', 'gend-society' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['created_at'] ), (int) $last['pages'], (int) $last['assets'], size_format( (int) $last['bytes'] ), number_format_i18n( (float) $last['seconds'], 1 ), number_format_i18n( (float) $last['cpu'], 1 ) ) );
								?>
							</td></tr>
							<?php if ( ! empty( $last['capped'] ) || ! empty( $last['pages_capped'] ) ) : ?>
								<tr><th><?php esc_html_e( 'Limits', 'gend-society' ); ?></th><td>
									<?php
									if ( ! empty( $last['capped'] ) ) {
										/* translators: 1: size limit, 2: files left out. */
										echo esc_html( sprintf( __( 'The export reached its %1$s limit: %2$d files were not copied and keep their WordPress address (the README lists this).', 'gend-society' ), size_format( GEND_SOCIETY_STATIC_EXPORT_MAX_TOTAL ), (int) $last['skipped'] ) ) . ' ';
									}
									if ( ! empty( $last['pages_capped'] ) ) {
										/* translators: 1: page limit, 2: pages left out. */
										echo esc_html( sprintf( __( 'An export holds at most %1$d pages: %2$d selected pages were left out.', 'gend-society' ), GEND_SOCIETY_STATIC_EXPORT_MAX_PAGES, (int) $last['pages_capped'] ) );
									}
									?>
								</td></tr>
							<?php endif; ?>
							<tr><th><?php esc_html_e( 'Files', 'gend-society' ); ?></th><td><?php echo esc_html( ! empty( $last['media'] ) ? __( 'Images and files the pages use are included.', 'gend-society' ) : __( 'Images and files were not copied; the pages load them from this site.', 'gend-society' ) ); ?></td></tr>
						</tbody>
					</table>
					<p>
						<?php
						/* translators: 1: size, 2: date. */
						$button( 'download', sprintf( __( 'Download (%1$s zip, %2$s)', 'gend-society' ), size_format( (int) $last['bytes'] ), wp_date( get_option( 'date_format' ), (int) $last['created_at'] ) ), 'button button-primary' );
						$button( 'delete', __( 'Delete export', 'gend-society' ), 'button button-link-delete' );
						?>
					</p>
					<?php if ( ! empty( $last['dynamic'] ) || ! empty( $last['failed'] ) ) : ?>
						<details><summary><?php /* translators: %d: number of pages. */ echo esc_html( sprintf( __( 'Pages that stay on WordPress, and why (%d)', 'gend-society' ), count( (array) $last['dynamic'] ) + count( (array) $last['failed'] ) ) ); ?></summary>
							<ul>
								<?php $rows( (array) $last['dynamic'] ); ?>
								<?php $rows( (array) $last['failed'] ); ?>
							</ul>
						</details>
					<?php endif; ?>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'The export is built on this server from desktop renders of your pages and kept in uploads until you delete it or disconnect; it is handed out only to administrators, from this page. Unzip it, run npm install, then npm run dev. Limits: 25 MB a file, 300 MB an export, 2000 pages.', 'gend-society' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}
}
add_action( 'gend_society_welcome_sections', 'gend_society_static_export_panel', 11 );
