<?php
/**
 * Uninstall cleanup for GenD Society.
 *
 * Runs when an administrator deletes the plugin from the Plugins screen. On a
 * standalone (self-hosted) install it removes the plugin's own data:
 *   - options named gend_society_* and the legacy gs_* names in the key map
 *     (this includes the Ed25519 keypair and the install token),
 *   - its transients,
 *   - its user meta (key map names, old and new, plus gend_society_* keys),
 *   - its scheduled cron hooks,
 *   - on multisite: the same on every site, then its network options.
 *
 * It never deletes posts, pages, comments, terms, media, post meta, menus,
 * theme files, theme mods or the active-theme options, and never touches keys
 * owned by other plugins (the key map lists gend-society-owned keys only).
 *
 * On the gend.me hub and on gend.me containers this file does nothing: their
 * pairing (install id, token, keypair) is provisioned by the platform, and
 * removing it here would cut the site off from gend.me.
 *
 * @package gend-society
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/*
 * Two builds of this plugin exist: the free GenD App (wordpress.org) and the full GenD Society. They share their
 * option names and tables, so a site that moved from the free plugin to the full one must keep its data when the
 * free plugin's folder is deleted. While another build of this plugin is installed, this file removes nothing.
 */
foreach ( array( 'gend-society/gend-society.php', 'gend-app/gend-app.php' ) as $gend_society_other_build ) {
	if ( basename( __DIR__ ) !== dirname( $gend_society_other_build ) && file_exists( WP_PLUGIN_DIR . '/' . $gend_society_other_build ) ) {
		return;
	}
}
unset( $gend_society_other_build );

// Dependency-free (WordPress core only), so it is safe without the plugin loaded.
require_once __DIR__ . '/inc/bootstrap/context.php';

if ( 'standalone' !== gend_society_runtime_mode() ) {
	return;
}

if ( ! function_exists( 'gend_society_uninstall_key_map' ) ) {
	/**
	 * The generated key map (legacy gs_* => gend_society_* names).
	 *
	 * @return array<string,mixed>
	 */
	function gend_society_uninstall_key_map(): array {
		static $gend_society_map = null;
		if ( null === $gend_society_map ) {
			$gend_society_file = __DIR__ . '/inc/bootstrap/key-map.php';
			$gend_society_map  = is_readable( $gend_society_file ) ? require $gend_society_file : array();
			if ( ! is_array( $gend_society_map ) ) {
				$gend_society_map = array();
			}
		}
		return $gend_society_map;
	}
}

if ( ! function_exists( 'gend_society_uninstall_names' ) ) {
	/**
	 * Old and new names from one key-map section.
	 *
	 * @param string $section Key-map section (option, user_meta, cron, ...).
	 * @return string[]
	 */
	function gend_society_uninstall_names( string $section ): array {
		$gend_society_map = gend_society_uninstall_key_map();
		if ( empty( $gend_society_map[ $section ] ) || ! is_array( $gend_society_map[ $section ] ) ) {
			return array();
		}
		$gend_society_names = array();
		foreach ( $gend_society_map[ $section ] as $gend_society_old => $gend_society_new ) {
			$gend_society_names[] = (string) $gend_society_old;
			$gend_society_names[] = (string) $gend_society_new;
		}
		return array_values( array_unique( array_filter( $gend_society_names, 'strlen' ) ) );
	}
}

if ( ! function_exists( 'gend_society_uninstall_like' ) ) {
	/**
	 * Names in one table column that start with a prefix.
	 *
	 * @param string $table  Table name (a $wpdb property value).
	 * @param string $column Column holding the name.
	 * @param string $prefix Literal prefix.
	 * @return string[]
	 */
	function gend_society_uninstall_like( string $table, string $column, string $prefix ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- uninstall: enumerate this plugin's prefixed keys; table/column are fixed $wpdb names, the prefix is prepared.
		$gend_society_rows = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT {$column} FROM {$table} WHERE {$column} LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
		return is_array( $gend_society_rows ) ? array_map( 'strval', $gend_society_rows ) : array();
	}
}

if ( ! function_exists( 'gend_society_uninstall_migration_staging' ) ) {
	/**
	 * Delete the migration export staging folders this site made (Phase 110: the current job's and the remembered
	 * ones; the dumps hold password hashes). Only folders named gend-society-migration-<16 hex>; links never followed.
	 */
	function gend_society_uninstall_migration_staging(): void {
		$gend_society_dirs = (array) get_option( 'gend_society_migration_staging_made', array() );
		$gend_society_job  = get_option( 'gend_society_migration_job', array() );
		if ( is_array( $gend_society_job ) && ! empty( $gend_society_job['staging'] ) ) {
			$gend_society_dirs[] = (string) $gend_society_job['staging'];
		}
		foreach ( array_unique( array_map( 'strval', $gend_society_dirs ) ) as $gend_society_dir ) {
			if ( ! preg_match( '/^gend-society-migration-[0-9a-f]{16}$/', basename( $gend_society_dir ) ) || is_link( $gend_society_dir ) || ! is_dir( $gend_society_dir ) ) {
				continue;
			}
			$gend_society_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $gend_society_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $gend_society_it as $gend_society_f ) {
				$gend_society_f->isDir() && ! $gend_society_f->isLink() ? @rmdir( $gend_society_f->getPathname() ) : @unlink( $gend_society_f->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- uninstall: the plugin's own export staging.
			}
			@rmdir( $gend_society_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- uninstall: the plugin's own export staging.
		}
	}
}

if ( ! function_exists( 'gend_society_uninstall_static' ) ) {
	/**
	 * Fast pages (full build): the mu-plugin drop-in (only when it carries our mark), this site's uploads/gend-static
	 * and its cron / Action Scheduler events. Runs per site (uninstall_site switches blogs on a network).
	 */
	function gend_society_uninstall_static(): void {
		$gend_society_dropin = WPMU_PLUGIN_DIR . '/gend-society-static.php';
		if ( is_file( $gend_society_dropin ) && false !== strpos( (string) file_get_contents( $gend_society_dropin ), 'gend-society-static-dropin' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
			wp_delete_file( $gend_society_dropin );
		}
		$gend_society_up = wp_upload_dir( null, false );
		$gend_society_dir = empty( $gend_society_up['basedir'] ) ? '' : trailingslashit( (string) $gend_society_up['basedir'] ) . 'gend-static';
		if ( '' !== $gend_society_dir && is_dir( $gend_society_dir ) ) {
			$gend_society_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $gend_society_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $gend_society_it as $gend_society_f ) {
				if ( $gend_society_f->isDir() && ! $gend_society_f->isLink() ) {
					@rmdir( $gend_society_f->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- plugin-owned folder.
				} else {
					wp_delete_file( $gend_society_f->getPathname() );
				}
			}
			@rmdir( $gend_society_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- plugin-owned folder.
		}
		foreach ( array( 'gend_society_static_run', 'gend_society_static_hourly' ) as $gend_society_hook ) {
			wp_clear_scheduled_hook( $gend_society_hook );
		}
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'gend_society_static_run', array(), 'gend-society' );
		}
		// Options (gend_society_static_*) go with the gend_society_ prefix sweep in gend_society_uninstall_site().

	}
}

if ( ! function_exists( 'gend_society_uninstall_site' ) ) {
	/**
	 * Remove this plugin's options, transients and cron hooks on the current site.
	 */
	function gend_society_uninstall_site(): void {
		global $wpdb;

		// Phase 110-15: the migration export staging (read from the options before they go).
		gend_society_uninstall_migration_staging();
		gend_society_uninstall_static();

		// Option prefixes: the plugin's own prefix plus key-map option_prefix entries (old and new).
		$gend_society_prefixes = array_merge( array( 'gend_society_' ), gend_society_uninstall_names( 'option_prefix' ) );
		$gend_society_options  = gend_society_uninstall_names( 'option' );
		foreach ( $gend_society_prefixes as $gend_society_prefix ) {
			$gend_society_options = array_merge( $gend_society_options, gend_society_uninstall_like( $wpdb->options, 'option_name', $gend_society_prefix ) );
		}
		foreach ( array_unique( $gend_society_options ) as $gend_society_option ) {
			delete_option( $gend_society_option );
		}

		// Transients: gend_society_* plus key-map transient prefixes (old and new).
		$gend_society_transient_prefixes = array_merge( array( 'gend_society_' ), gend_society_uninstall_names( 'transient_read_once' ) );
		foreach ( $gend_society_transient_prefixes as $gend_society_prefix ) {
			foreach ( gend_society_uninstall_like( $wpdb->options, 'option_name', '_transient_' . $gend_society_prefix ) as $gend_society_row ) {
				delete_transient( substr( $gend_society_row, strlen( '_transient_' ) ) );
			}
			foreach ( gend_society_uninstall_like( $wpdb->options, 'option_name', '_transient_timeout_' . $gend_society_prefix ) as $gend_society_row ) {
				delete_transient( substr( $gend_society_row, strlen( '_transient_timeout_' ) ) );
			}
		}

		// Cron: every event of each hook, whatever its arguments.
		$gend_society_hooks = array_merge(
			array( 'gend_society_feature_state_daily', 'gend_society_mail_storage_report', 'gend_society_migration_export_tick', 'gend_society_migration_poll', 'gend_society_migration_report_if_stale', 'gend_society_migration_sweep' ),
			gend_society_uninstall_names( 'cron' )
		);
		foreach ( array_unique( $gend_society_hooks ) as $gend_society_hook ) {
			wp_unschedule_hook( $gend_society_hook );
		}
	}
}

if ( ! function_exists( 'gend_society_uninstall_users' ) ) {
	/**
	 * Remove this plugin's user meta (users are network-wide, so once).
	 */
	function gend_society_uninstall_users(): void {
		global $wpdb;

		$gend_society_keys = array_merge(
			gend_society_uninstall_names( 'user_meta' ),
			array( 'gend_society_theme_notice_dismissed' )
		);
		$gend_society_prefixes = array_merge(
			array( 'gend_society_', '_gend_society_' ),
			gend_society_uninstall_names( 'user_meta_prefix' )
		);
		foreach ( $gend_society_prefixes as $gend_society_prefix ) {
			$gend_society_keys = array_merge( $gend_society_keys, gend_society_uninstall_like( $wpdb->usermeta, 'meta_key', $gend_society_prefix ) );
		}
		foreach ( array_unique( $gend_society_keys ) as $gend_society_key ) {
			delete_metadata( 'user', 0, $gend_society_key, '', true );
		}
	}
}

if ( ! function_exists( 'gend_society_uninstall_network' ) ) {
	/**
	 * Remove this plugin's network (site) options and site transients.
	 */
	function gend_society_uninstall_network(): void {
		global $wpdb;

		$gend_society_names = gend_society_uninstall_names( 'site_option' );
		$gend_society_names = array_merge( $gend_society_names, gend_society_uninstall_like( $wpdb->sitemeta, 'meta_key', 'gend_society_' ) );
		foreach ( array_unique( $gend_society_names ) as $gend_society_name ) {
			delete_site_option( $gend_society_name );
		}
		foreach ( gend_society_uninstall_like( $wpdb->sitemeta, 'meta_key', '_site_transient_gend_society_' ) as $gend_society_row ) {
			delete_site_transient( substr( $gend_society_row, strlen( '_site_transient_' ) ) );
		}
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $gend_society_blog_id ) {
		switch_to_blog( (int) $gend_society_blog_id );
		gend_society_uninstall_site();
		restore_current_blog();
	}
	gend_society_uninstall_network();
} else {
	gend_society_uninstall_site();
}
gend_society_uninstall_users();
