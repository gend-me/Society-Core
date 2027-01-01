<?php
/**
 * Full build: finish the hand-over from the free GenD App plugin (the wordpress.org build).
 *
 * The free plugin installs this one when the site's gend.me membership includes dashboards, swaps the active
 * plugin entry and leaves a note (option gend_society_app_handover). The two builds share their code, so they
 * never run in the same request: this file runs on the first request after the swap, or after an owner
 * uploaded and activated the full plugin by hand while the free one was still installed.
 *
 * What it does, once:
 *   - takes the free plugin out of the active plugin lists if it is still there;
 *   - removes the free plugin's folder. Its uninstall.php is NOT run: both builds use the same options and
 *     tables, so the connection, the Theme Builder work and the Content Campaigns data stay;
 *   - drops the free plugin's scheduled check;
 *   - shows one welcome notice.
 *
 * The folder is only removed when it is a direct child of the plugins folder, is not this plugin's own folder
 * and its main file carries the wordpress.org build stamp this codebase writes.
 *
 * Manifest: updater tier, needs standalone (full build only).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_TAKEOVER_FREE_DIRS = array( 'gend-app' );

/**
 * The free plugin folders found next to this plugin: dir name => main file basename.
 *
 * @return array<string,string>
 */
function gend_society_takeover_free_copies(): array {
	$note  = get_option( 'gend_society_app_handover', array() );
	$names = GEND_SOCIETY_TAKEOVER_FREE_DIRS;
	if ( is_array( $note ) && ! empty( $note['from_dir'] ) && is_string( $note['from_dir'] ) ) {
		$names[] = sanitize_file_name( $note['from_dir'] );
	}
	$own   = basename( dirname( GEND_SOCIETY_FILE ) );
	$found = array();
	foreach ( array_unique( $names ) as $name ) {
		if ( '' === $name || $name === $own || false !== strpos( $name, '/' ) || false !== strpos( $name, '\\' ) || '.' === $name[0] ) {
			continue;
		}
		$dir = WP_PLUGIN_DIR . '/' . $name;
		if ( ! is_dir( $dir ) ) {
			continue;
		}
		foreach ( (array) glob( $dir . '/*.php' ) as $file ) {
			$head = (string) file_get_contents( $file, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads the head of a local plugin file.
			if ( false !== strpos( $head, "define( 'GEND_SOCIETY_BUILD', 'wporg' )" ) ) {
				$found[ $name ] = $name . '/' . basename( $file );
				break;
			}
		}
	}
	return $found;
}

add_action( 'admin_init', 'gend_society_takeover_run', 1 );
/**
 * Finish the hand-over on the first admin request where a free copy is still installed.
 */
function gend_society_takeover_run(): void {
	if ( wp_doing_ajax() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$note = get_option( 'gend_society_app_handover', array() );
	$note = is_array( $note ) ? $note : array();
	if ( ! empty( $note['done'] ) && ! get_transient( 'gend_society_takeover_recheck' ) ) {
		return;
	}
	$copies = gend_society_takeover_free_copies();
	if ( ! $copies && ! $note ) {
		return;
	}

	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';

	$removed = array();
	foreach ( $copies as $dir => $basename ) {
		// Out of the active lists first (it stood down for this request: both builds share their code).
		$active = (array) get_option( 'active_plugins', array() );
		if ( in_array( $basename, $active, true ) ) {
			update_option( 'active_plugins', array_values( array_diff( $active, array( $basename ) ) ) );
		}
		if ( is_multisite() ) {
			$network = (array) get_site_option( 'active_sitewide_plugins', array() );
			if ( isset( $network[ $basename ] ) ) {
				unset( $network[ $basename ] );
				update_site_option( 'active_sitewide_plugins', $network );
			}
		}
		global $wp_filesystem;
		if ( WP_Filesystem() && $wp_filesystem && $wp_filesystem->delete( WP_PLUGIN_DIR . '/' . $dir, true ) ) {
			$removed[] = $dir;
		}
	}
	wp_clear_scheduled_hook( 'gend_society_app_upgrade_check' );
	delete_option( 'gend_society_app_upgrade_state' );
	delete_transient( 'gend_society_app_upgrade_lock' );
	wp_clean_plugins_cache( true );

	$left = gend_society_takeover_free_copies();
	update_option(
		'gend_society_app_handover',
		array_merge(
			$note,
			array(
				'done'       => $left ? 0 : time(),
				'removed'    => $removed,
				'left'       => array_keys( $left ),
				'to_version' => GEND_SOCIETY_VERSION,
			)
		),
		false
	);
	if ( ! $left ) {
		set_transient( 'gend_society_takeover_welcome', 1, DAY_IN_SECONDS );
	}
}

add_action( 'admin_notices', 'gend_society_takeover_notice' );
add_action( 'all_admin_notices', 'gend_society_takeover_notice' );
/**
 * One welcome notice after the switch; a plain notice if the old folder could not be removed.
 */
function gend_society_takeover_notice(): void {
	static $shown = false;
	if ( $shown || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$note = get_option( 'gend_society_app_handover', array() );
	if ( ! is_array( $note ) || ! $note ) {
		return;
	}
	if ( ! empty( $note['left'] ) ) {
		$shown = true;
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__( 'GenD Society is active. The free GenD App plugin could not be removed automatically: delete it on the Plugins screen. Nothing else is needed.', 'gend-society' )
		);
		return;
	}
	if ( ! get_transient( 'gend_society_takeover_welcome' ) ) {
		return;
	}
	$shown = true;
	delete_transient( 'gend_society_takeover_welcome' );
	$plan = isset( $note['plan'] ) ? (string) $note['plan'] : '';
	printf(
		'<div class="notice notice-success is-dismissible gend-society-takeover-notice"><p><strong>%1$s</strong> %2$s</p></div>',
		esc_html__( 'Welcome to the full GenD dashboard.', 'gend-society' ),
		esc_html(
			'' !== $plan
				/* translators: %s: gend.me membership plan name. */
				? sprintf( __( 'Your %s membership is active on this site. The free GenD App plugin was replaced and removed; your connection, theme work and content are unchanged. The dashboards in your plan install by themselves over the next minutes.', 'gend-society' ), $plan )
				: __( 'The free GenD App plugin was replaced and removed; your connection, theme work and content are unchanged. The dashboards in your plan install by themselves over the next minutes.', 'gend-society' )
		)
	);
}
