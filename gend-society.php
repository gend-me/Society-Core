<?php
/**
 * Plugin Name: GenD Society
 * Plugin URI:  https://gend.me/grow/downloads/digital-society-plugin/
 * Description: Connect a WordPress site to a gend.me business group, see if it is ready to move, and use the GenD dashboard or the standard WordPress admin.
 * Version:     1.9.50
 * Update URI:  https://updates.gend.me/gend-society/
 * Author:      GenD
 * Author URI:  https://gend.me
 * Network:     true
 * Text Domain: gend-society
 * Requires at least: 6.7
 * Requires PHP: 8.1
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

// @build-only-begin wporg
// Free build: stand down while the full GenD Society plugin is active, or is being activated in this request.
// The two builds share their code, so they must never load together; the full plugin then removes this one
// (inc/app-takeover.php). Nothing is defined or hooked before this check.
if ( ( static function () {
	// Under its own name this file is the full plugin (a source checkout, the gend.me hub): it never stands down
	// for itself. The free build's main file is gend-app.php.
	if ( 'gend-society.php' === basename( __FILE__ ) ) {
		return false;
	}
	$gend_society_full = 'gend-society/gend-society.php';
	if ( ! file_exists( WP_PLUGIN_DIR . '/' . $gend_society_full ) ) {
		return false;
	}
	if ( in_array( $gend_society_full, (array) get_option( 'active_plugins', array() ), true ) ) {
		return true;
	}
	if ( is_multisite() && isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $gend_society_full ] ) ) {
		return true;
	}
	// phpcs:disable WordPress.Security.NonceVerification -- read-only routing check; core verifies the nonce before it activates anything.
	$gend_society_action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
	if ( is_admin() && 'activate' === $gend_society_action && isset( $_REQUEST['plugin'] ) && is_string( $_REQUEST['plugin'] ) ) {
		return sanitize_text_field( wp_unslash( $_REQUEST['plugin'] ) ) === $gend_society_full;
	}
	if ( is_admin() && 'activate-selected' === $gend_society_action && isset( $_POST['checked'] ) && is_array( $_POST['checked'] ) ) {
		return in_array( $gend_society_full, array_map( 'sanitize_text_field', wp_unslash( $_POST['checked'] ) ), true );
	}
	// phpcs:enable WordPress.Security.NonceVerification
	return false;
} )() ) {
	return;
}
// @build-only-end wporg

define('GEND_SOCIETY_VERSION', '1.9.50');
define('GEND_SOCIETY_DIR', plugin_dir_path(__FILE__));
define('GEND_SOCIETY_URL', plugin_dir_url(__FILE__));
define('GEND_SOCIETY_FILE', __FILE__);

// GenD Match v12.0 Phase 86 — Tier B counsel gate (default false, DOM-absent +
// route-404 when off). Market auto-creation + subsidy funding are gated on this;
// the engine METHODS and the outcome recorder run flag-independent. Guarded so an
// operator can pre-define it truthy in wp-config without being clobbered, and so a
// re-define never fires. Defined BEFORE the collab requires so every collab class
// sees it.
// Honour a wp-config pre-defined GS_COLLAB_MARKET_PUBLIC (pre-1.2.0 name). gend-society-rename: keep
if ( defined( 'GS_COLLAB_MARKET_PUBLIC' ) && ! defined( 'GEND_SOCIETY_COLLAB_MARKET_PUBLIC' ) ) { // gend-society-rename: keep
    define( 'GEND_SOCIETY_COLLAB_MARKET_PUBLIC', (bool) constant( 'GS_COLLAB_MARKET_PUBLIC' ) ); // gend-society-rename: keep
} // gend-society-rename: keep
if ( ! defined( 'GEND_SOCIETY_COLLAB_MARKET_PUBLIC' ) ) {
    define( 'GEND_SOCIETY_COLLAB_MARKET_PUBLIC', false );
}

// Modules load through the manifest (inc/bootstrap/manifest.php): one ordered
// table of every inc/ file with its tier (core|customer|container|hub|updater)
// and needs. The loader requires the entries allowed in the current runtime
// mode (inc/bootstrap/context.php: hub|container|standalone), in order, each
// file_exists-guarded. Add new modules to the manifest, not here. These three
// bootstrap requires are deliberately unguarded: a missing loader must fail
// loudly rather than silently load nothing.
require_once GEND_SOCIETY_DIR . 'inc/bootstrap/context.php';
// One-time copy-not-move migration of stored gs_/gdc_ keys to gend_society_ (and,
// in container mode, the old-key compat bridges). Before the loader so every module
// reads migrated keys on the first 1.2.0 request.
require_once GEND_SOCIETY_DIR . 'inc/bootstrap/key-migration.php';
require_once GEND_SOCIETY_DIR . 'inc/bootstrap/loader.php';
gend_society_load_modules();
