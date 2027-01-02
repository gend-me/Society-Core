<?php
/**
 * GenD Society: updates for the dashboards a plan installed.
 *
 * Full build, standalone installs only (manifest tier `updater`: never in the wordpress.org build, never on the hub or a
 * container, which receive their plugins from the image). inc/feature-installer.php puts a dashboard plugin on the site
 * once; without this file it would stay at that version for good. Here a newer signed package published on gend.me
 * reaches the site through WordPress's own update system:
 *
 *   1. when WordPress checks for plugin updates, gend.me is asked for the current manifest of each dashboard this
 *      installer put here and the plan still includes (cached 12 h, 1 h back-off after a failure);
 *   2. a newer version is listed on Dashboard > Updates and the Plugins screen like any other update;
 *   3. before WordPress unpacks it, the package is downloaded from gend.me with the install token and its SHA-256 and
 *      Ed25519 signature are verified against the keys pinned in inc/self-update.php (the installer's own routine);
 *   4. automatic updates are switched on for these plugins when they are first seen (the owner can switch them off on
 *      the Plugins screen, and that choice is kept).
 *
 * Only dashboards the installer put here are touched: a copy placed by hand is left alone. A version is never replaced
 * by an older or equal one. While a dashboard is managed here, an update offer from anywhere else for the same folder
 * name is dropped, so a different plugin that shares the name on wordpress.org can never replace it.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_FEATURE_UPDATE_CACHE_OPTION = 'gend_society_feature_update_cache';

// The "package" WordPress sees for a dashboard update. It is never fetched: gend_society_feature_update_pre_download()
// answers for it with the verified file. It only has to be a recognisable, non-empty address.
const GEND_SOCIETY_FEATURE_UPDATE_PREFIX = 'https://gend.me/#dashboard-package-';

if ( ! function_exists( 'gend_society_feature_update_targets' ) ) {
	/**
	 * The dashboards this site updates from gend.me: put here by the installer and still on disk.
	 *
	 * @return array<string,string> Feature slug => plugin file (folder/file.php).
	 */
	function gend_society_feature_update_targets(): array {
		$out = array();
		if ( ! function_exists( 'gend_society_feature_installer_enabled' ) || ! gend_society_feature_installer_enabled() || ! function_exists( 'gend_society_get_feature_definitions' ) ) {
			return $out;
		}
		$defs = gend_society_get_feature_definitions();
		foreach ( gend_society_feature_install_records() as $slug => $rec ) {
			if ( empty( $rec['by_installer'] ) || 'wireframe' === $slug || ! isset( $defs[ $slug ]['plugin'] ) ) {
				continue;
			}
			$plugin = (string) $defs[ $slug ]['plugin'];
			if ( 1 === preg_match( '#^[a-z0-9-]+/[a-z0-9-]+\.php$#', $plugin ) && file_exists( WP_PLUGIN_DIR . '/' . $plugin ) ) {
				$out[ (string) $slug ] = $plugin;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'gend_society_feature_installed_version' ) ) {
	/**
	 * The Version header of a plugin file on disk ('' when it cannot be read). Read once per request.
	 *
	 * @param string $plugin Plugin file (folder/file.php).
	 * @param bool   $fresh  Read the file again (after an update in this request).
	 */
	function gend_society_feature_installed_version( string $plugin, bool $fresh = false ): string {
		static $seen = array();
		if ( $fresh || ! isset( $seen[ $plugin ] ) ) {
			$file            = WP_PLUGIN_DIR . '/' . $plugin;
			$data            = is_readable( $file ) ? get_file_data( $file, array( 'Version' => 'Version' ) ) : array();
			$seen[ $plugin ] = isset( $data['Version'] ) && 1 === preg_match( '/^\d+(\.\d+){1,3}$/', (string) $data['Version'] ) ? (string) $data['Version'] : '';
		}
		return $seen[ $plugin ];
	}
}

if ( ! function_exists( 'gend_society_feature_update_cache' ) ) {
	/**
	 * What gend.me last answered. "stuck" lists a version that was installed but did not raise the plugin's own version
	 * number (a package whose header disagrees with its manifest): it is not offered again, so it cannot reinstall itself
	 * on every check.
	 *
	 * @return array{checked_at:int,failed_at:int,offers:array<string,array{plugin:string,version:string}>,stuck:array<string,string>}
	 */
	function gend_society_feature_update_cache(): array {
		$c = get_option( GEND_SOCIETY_FEATURE_UPDATE_CACHE_OPTION, array() );
		$c = is_array( $c ) ? $c : array();
		return array(
			'checked_at' => (int) ( $c['checked_at'] ?? 0 ),
			'failed_at'  => (int) ( $c['failed_at'] ?? 0 ),
			'offers'     => isset( $c['offers'] ) && is_array( $c['offers'] ) ? $c['offers'] : array(),
			'stuck'      => isset( $c['stuck'] ) && is_array( $c['stuck'] ) ? $c['stuck'] : array(),
		);
	}
}

if ( ! function_exists( 'gend_society_feature_auto_update_enrol' ) ) {
	/**
	 * Switch automatic updates on for a dashboard the first time it is seen here, once. Afterwards the owner's choice on
	 * the Plugins screen (Enable / Disable auto-updates) is what counts and is never changed again.
	 *
	 * @param array<string,string> $targets Slug => plugin file.
	 */
	function gend_society_feature_auto_update_enrol( array $targets ): void {
		/**
		 * Filters whether dashboards installed by the plan get automatic updates switched on by default.
		 *
		 * @param bool $on Default true.
		 */
		if ( ! $targets || ! apply_filters( 'gend_society_feature_auto_update_default', true ) ) {
			return;
		}
		$records = gend_society_feature_install_records();
		$add     = array();
		foreach ( $targets as $slug => $plugin ) {
			if ( empty( $records[ $slug ]['auto_update_set'] ) ) {
				$add[ $slug ] = $plugin;
			}
		}
		if ( ! $add ) {
			return;
		}
		$auto = get_site_option( 'auto_update_plugins', array() );
		$auto = is_array( $auto ) ? $auto : array();
		update_site_option( 'auto_update_plugins', array_values( array_unique( array_merge( $auto, array_values( $add ) ) ) ) );
		$all = gend_society_feature_install_records();
		foreach ( $add as $slug => $plugin ) {
			if ( isset( $all[ $slug ] ) && is_array( $all[ $slug ] ) ) {
				$all[ $slug ]['auto_update_set'] = true; // Not through gend_society_feature_install_record(): "at" is the time of the last install step.
			}
		}
		update_option( GEND_SOCIETY_FEATURE_INSTALLS_OPTION, $all, false );
	}
}

if ( ! function_exists( 'gend_society_feature_update_refresh' ) ) {
	/**
	 * Ask gend.me which version of each managed dashboard is current, and keep the answers. Runs when WordPress itself
	 * checks for plugin updates (twice a day by WP-Cron, and on Dashboard > Updates), never on an ordinary page load.
	 *
	 * @param bool $fresh Skip the 12 h cache and the back-off.
	 * @return array<string,array{plugin:string,version:string}> Offers by feature slug (every managed dashboard gend.me answered for).
	 */
	function gend_society_feature_update_refresh( bool $fresh = false ): array {
		$targets = gend_society_feature_update_targets();
		$cache   = gend_society_feature_update_cache();
		if ( ! $targets ) {
			if ( $cache['offers'] ) {
				update_option( GEND_SOCIETY_FEATURE_UPDATE_CACHE_OPTION, array( 'checked_at' => 0, 'failed_at' => 0, 'offers' => array(), 'stuck' => array() ), false );
			}
			return array();
		}
		gend_society_feature_auto_update_enrol( $targets );
		$now = time();
		if ( ! $fresh ) {
			$covered = ! array_diff_key( $targets, $cache['offers'] );
			if ( ( $covered && $now - $cache['checked_at'] < 12 * HOUR_IN_SECONDS ) || ( $cache['failed_at'] > 0 && $now - $cache['failed_at'] < HOUR_IN_SECONDS ) ) {
				return array_intersect_key( $cache['offers'], $targets );
			}
		}
		$offers = array();
		$failed = false;
		foreach ( $targets as $slug => $plugin ) {
			// A lapsed plan gets no updates (gend.me refuses the package with 402 as well). "unknown" still asks: the hub decides.
			if ( function_exists( 'gend_society_feature_plan_status' ) && 'upgrade' === gend_society_feature_plan_status( $slug )['state'] ) {
				continue;
			}
			$m = gend_society_remote_membership_call( 'features/' . rawurlencode( $slug ) . '/package', array(), 'GET' );
			if ( is_wp_error( $m ) || ! is_array( $m ) ) {
				$failed = true;
				if ( isset( $cache['offers'][ $slug ] ) ) {
					$offers[ $slug ] = $cache['offers'][ $slug ]; // keep what was known
				}
				continue;
			}
			if ( ( $m['slug'] ?? '' ) !== $slug || ( $m['plugin'] ?? '' ) !== $plugin || ! is_string( $m['version'] ?? null ) || 1 !== preg_match( '/^\d+\.\d+\.\d+$/', $m['version'] ) ) {
				continue; // not a manifest for this dashboard: no offer
			}
			$offers[ $slug ] = array( 'plugin' => $plugin, 'version' => $m['version'] );
		}
		update_option(
			GEND_SOCIETY_FEATURE_UPDATE_CACHE_OPTION,
			array(
				'checked_at' => $failed ? $cache['checked_at'] : $now,
				'failed_at'  => $failed ? $now : 0,
				'offers'     => $offers,
				'stuck'      => array_intersect_key( $cache['stuck'], $targets ),
			),
			false
		);
		return $offers;
	}
}

if ( ! function_exists( 'gend_society_feature_update_on_check' ) ) {
	/**
	 * Filter `pre_set_site_transient_update_plugins`: WordPress has just checked for plugin updates, so check ours too.
	 * "Check again" on Dashboard > Updates skips the cache.
	 *
	 * @param mixed $value The update list WordPress is about to store (returned untouched).
	 * @return mixed
	 */
	function gend_society_feature_update_on_check( $value ) {
		static $done = false;
		if ( ! $done ) {
			$done  = true;
			$fresh = is_admin() && isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: only decides whether a cache is skipped.
			gend_society_feature_update_refresh( $fresh );
		}
		return $value;
	}
}
add_filter( 'pre_set_site_transient_update_plugins', 'gend_society_feature_update_on_check' );

if ( ! function_exists( 'gend_society_feature_update_list' ) ) {
	/**
	 * Filter `site_transient_update_plugins`: put the managed dashboards in WordPress's update list from the kept
	 * answers (no request is made here), and drop any other offer for the same plugin file.
	 *
	 * @param mixed $value The stored update list.
	 * @return mixed
	 */
	function gend_society_feature_update_list( $value ) {
		if ( ! is_object( $value ) ) {
			return $value;
		}
		$targets = gend_society_feature_update_targets();
		if ( ! $targets ) {
			return $value;
		}
		$cache  = gend_society_feature_update_cache();
		$offers = $cache['offers'];
		foreach ( $targets as $slug => $plugin ) {
			// Whatever another source says about this file does not apply to the copy gend.me delivered.
			if ( isset( $value->response ) && is_array( $value->response ) ) {
				unset( $value->response[ $plugin ] );
			}
			if ( isset( $value->no_update ) && is_array( $value->no_update ) ) {
				unset( $value->no_update[ $plugin ] );
			}
			$have = gend_society_feature_installed_version( $plugin );
			$new  = isset( $offers[ $slug ]['version'], $offers[ $slug ]['plugin'] ) && $offers[ $slug ]['plugin'] === $plugin ? (string) $offers[ $slug ]['version'] : '';
			if ( '' === $have || '' === $new ) {
				continue;
			}
			if ( ( $cache['stuck'][ $slug ] ?? '' ) === $new ) {
				$new = $have; // installed once already without raising the version: not offered again
			}
			$item = (object) array(
				'id'          => 'gend.me/dashboards/' . $slug,
				'slug'        => dirname( $plugin ),
				'plugin'      => $plugin,
				'new_version' => $new,
				'url'         => 'https://gend.me/',
				'package'     => GEND_SOCIETY_FEATURE_UPDATE_PREFIX . $slug,
			);
			if ( version_compare( $new, $have, '>' ) ) {
				if ( ! isset( $value->response ) || ! is_array( $value->response ) ) {
					$value->response = array();
				}
				$value->response[ $plugin ] = $item;
			} else {
				if ( ! isset( $value->no_update ) || ! is_array( $value->no_update ) ) {
					$value->no_update = array();
				}
				$item->new_version           = $have;
				$value->no_update[ $plugin ] = $item; // lets the Plugins screen show the auto-update switch
			}
		}
		return $value;
	}
}
add_filter( 'site_transient_update_plugins', 'gend_society_feature_update_list' );

if ( ! function_exists( 'gend_society_feature_update_pre_download' ) ) {
	/**
	 * Filter `upgrader_pre_download`: for an update of a managed dashboard, fetch and verify the package ourselves and
	 * hand WordPress the verified local file. An installed version is never replaced by an older or equal one.
	 *
	 * @param false|string|WP_Error $reply      Result so far.
	 * @param string                $package    Package address.
	 * @param object                $upgrader   WP_Upgrader instance.
	 * @param array                 $hook_extra Extra arguments.
	 * @return false|string|WP_Error
	 */
	function gend_society_feature_update_pre_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		$by_address = is_string( $package ) && 0 === strpos( $package, GEND_SOCIETY_FEATURE_UPDATE_PREFIX );
		if ( false !== $reply && ! $by_address ) {
			return $reply;
		}
		$targets = gend_society_feature_update_targets();
		$slug    = '';
		if ( is_array( $hook_extra ) && ! empty( $hook_extra['plugin'] ) && is_string( $hook_extra['plugin'] ) ) {
			$slug = (string) array_search( $hook_extra['plugin'], $targets, true );
		}
		if ( '' === $slug && $by_address ) {
			$slug = sanitize_key( substr( $package, strlen( GEND_SOCIETY_FEATURE_UPDATE_PREFIX ) ) );
		}
		if ( '' === $slug ) {
			return $reply; // not one of ours
		}
		// From here on the update is ours: only a verified gend.me package may be used, whatever $package says.
		if ( ! isset( $targets[ $slug ] ) || ! $by_address ) {
			return new WP_Error( 'gs_feature_update_refused', __( 'The update was refused: this dashboard is updated from gend.me only.', 'gend-society' ) );
		}
		$plugin = $targets[ $slug ];
		$got    = gend_society_feature_fetch_package( $slug, $plugin );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$have = gend_society_feature_installed_version( $plugin, true );
		if ( '' === $have || ! version_compare( (string) $got['manifest']['version'], $have, '>' ) ) {
			wp_delete_file( $got['file'] );
			return new WP_Error( 'gs_feature_update_not_newer', __( 'The update was refused: the package is not newer than the installed version.', 'gend-society' ) );
		}
		return $got['file'];
	}
}
add_filter( 'upgrader_pre_download', 'gend_society_feature_update_pre_download', 10, 4 );

if ( ! function_exists( 'gend_society_feature_update_source_selection' ) ) {
	/**
	 * Filter `upgrader_source_selection`: the unpacked package must carry the dashboard's own folder and plugin file, so an
	 * update can only ever replace that dashboard.
	 *
	 * @param string|WP_Error $source        Unpacked source folder.
	 * @param string          $remote_source Working folder.
	 * @param object          $upgrader      WP_Upgrader instance.
	 * @param array           $hook_extra    Extra arguments.
	 * @return string|WP_Error
	 */
	function gend_society_feature_update_source_selection( $source, $remote_source, $upgrader = null, $hook_extra = array() ) {
		if ( is_wp_error( $source ) || ! is_array( $hook_extra ) || empty( $hook_extra['plugin'] ) || ! is_string( $hook_extra['plugin'] ) ) {
			return $source;
		}
		$plugin = $hook_extra['plugin'];
		if ( ! in_array( $plugin, gend_society_feature_update_targets(), true ) ) {
			return $source;
		}
		global $wp_filesystem;
		if ( basename( untrailingslashit( (string) $source ) ) !== dirname( $plugin ) || ! $wp_filesystem || ! $wp_filesystem->exists( trailingslashit( (string) $source ) . basename( $plugin ) ) ) {
			return new WP_Error( 'gs_feature_update_folder', __( 'The update was refused: the package is not this dashboard.', 'gend-society' ) );
		}
		return $source;
	}
}
add_filter( 'upgrader_source_selection', 'gend_society_feature_update_source_selection', 10, 4 );

if ( ! function_exists( 'gend_society_feature_update_done' ) ) {
	/**
	 * Action `upgrader_process_complete`: note the new version of a dashboard that was just updated.
	 *
	 * @param object $upgrader   WP_Upgrader instance.
	 * @param array  $hook_extra type, action, plugins / plugin.
	 */
	function gend_society_feature_update_done( $upgrader, $hook_extra = array() ): void {
		if ( ! is_array( $hook_extra ) || 'plugin' !== ( $hook_extra['type'] ?? '' ) || 'update' !== ( $hook_extra['action'] ?? '' ) ) {
			return;
		}
		$files = isset( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) ? $hook_extra['plugins'] : array();
		if ( ! empty( $hook_extra['plugin'] ) && is_string( $hook_extra['plugin'] ) ) {
			$files[] = $hook_extra['plugin'];
		}
		foreach ( gend_society_feature_update_targets() as $slug => $plugin ) {
			if ( ! in_array( $plugin, $files, true ) ) {
				continue;
			}
			$now = gend_society_feature_installed_version( $plugin, true );
			$rec = gend_society_feature_install_records()[ $slug ] ?? array();
			if ( '' !== $now && ( $rec['version'] ?? '' ) !== $now ) {
				gend_society_feature_install_record( $slug, array( 'version' => $now ) );
			}
			$cache = gend_society_feature_update_cache();
			$offer = (string) ( $cache['offers'][ $slug ]['version'] ?? '' );
			if ( '' !== $now && '' !== $offer && version_compare( $offer, $now, '>' ) ) {
				$cache['stuck'][ $slug ] = $offer;
				update_option( GEND_SOCIETY_FEATURE_UPDATE_CACHE_OPTION, $cache, false );
			}
		}
	}
}
add_action( 'upgrader_process_complete', 'gend_society_feature_update_done', 10, 2 );

if ( ! function_exists( 'gend_society_feature_update_plugins_api' ) ) {
	/**
	 * Filter `plugins_api`: "View details" for a managed dashboard. Without this WordPress would look the folder name up on
	 * wordpress.org and could show a different plugin that happens to share it.
	 *
	 * @param false|object|array $result Result so far.
	 * @param string             $action API action.
	 * @param object             $args   Request arguments.
	 * @return false|object|array
	 */
	function gend_society_feature_update_plugins_api( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) || ! is_string( $args->slug ) ) {
			return $result;
		}
		$defs   = function_exists( 'gend_society_get_feature_definitions' ) ? gend_society_get_feature_definitions() : array();
		$offers = gend_society_feature_update_cache()['offers'];
		foreach ( gend_society_feature_update_targets() as $slug => $plugin ) {
			if ( dirname( $plugin ) !== $args->slug ) {
				continue;
			}
			$have = gend_society_feature_installed_version( $plugin );
			$name = (string) ( $defs[ $slug ]['name'] ?? $slug );
			return (object) array(
				'name'          => $name,
				'slug'          => $args->slug,
				'version'       => (string) ( $offers[ $slug ]['version'] ?? $have ),
				'author'        => '<a href="https://gend.me/">GenD</a>',
				'homepage'      => 'https://gend.me/',
				'download_link' => GEND_SOCIETY_FEATURE_UPDATE_PREFIX . $slug,
				'sections'      => array(
					/* translators: %s: dashboard name. */
					'description' => '<p>' . esc_html( sprintf( __( '%s is a dashboard included in your gend.me plan. It is delivered and updated by gend.me as a signed package, and every package is verified on this site before it is installed.', 'gend-society' ), $name ) ) . '</p>',
				),
			);
		}
		return $result;
	}
}
add_filter( 'plugins_api', 'gend_society_feature_update_plugins_api', 10, 3 );
