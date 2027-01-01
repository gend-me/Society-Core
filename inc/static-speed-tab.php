<?php
/**
 * Fast pages and the Astro export on the Content Campaigns Speed tab.
 *
 * Content Campaigns' Speed tab has a sub-tab "Astro pages" that shows whatever this file prints: the fast-pages
 * panel (choose the pages, switch static copies on, pause, rebuild) and the "Export as an Astro project" panel
 * (inc/static-pages.php, inc/static-export.php). Their forms post to admin-post.php and come back to the sub-tab.
 *
 * Both builds: in the free wordpress.org build this is the only place the panels appear (no connection needed
 * there); in the full build they also stay on the GenD page.
 *
 * Manifest: customer tier, needs standalone.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Speed tab's Astro sub-tab address.
 *
 * @param string $anchor Panel id to scroll to.
 */
function gend_society_static_speed_tab_url( string $anchor = '' ): string {
	$slug = defined( 'BM_ADMIN_SLUG' ) ? BM_ADMIN_SLUG : 'content-campaigns';
	return admin_url( 'admin.php?page=' . $slug . '&tab=speed&subtab=astro' ) . ( '' !== $anchor ? '#' . $anchor : '' );
}

add_filter( 'bm_speed_astro_available', 'gend_society_static_speed_tab_available' );
/**
 * Show the sub-tab to administrators when the fast-pages module is loaded.
 *
 * @param bool $available Whether another provider already offers it.
 * @return bool
 */
function gend_society_static_speed_tab_available( $available ) {
	return $available || ( function_exists( 'gend_society_static_panel' ) && current_user_can( 'manage_options' ) );
}

add_action( 'bm_speed_astro_panel', 'gend_society_static_speed_tab_panel' );
/**
 * Print the two panels.
 */
function gend_society_static_speed_tab_panel(): void {
	if ( ! function_exists( 'gend_society_static_panel' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$css = 'assets/static-speed-tab.css';
	if ( file_exists( GEND_SOCIETY_DIR . $css ) ) {
		wp_enqueue_style( 'gend-society-static-speed-tab', GEND_SOCIETY_URL . $css, array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $css ) );
	}
	echo '<div class="gend-society-astro-panels">';
	echo '<p class="gend-society-astro-intro">' . esc_html__( 'Turn the pages you choose into static Astro-ready pages: serve fast copies from this site, or export them as an Astro project you can deploy anywhere. WordPress stays the place you edit.', 'gend-society' ) . '</p>';
	gend_society_static_panel();
	if ( function_exists( 'gend_society_static_export_panel' ) ) {
		gend_society_static_export_panel();
	}
	echo '</div>';
}

add_filter( 'gend_society_static_return_url', 'gend_society_static_speed_tab_return', 10, 2 );
/**
 * A form posted from the Speed tab returns there. So does every form in a build without the GenD page.
 *
 * @param string $url    Default return address (the GenD page).
 * @param string $anchor Panel id.
 * @return string
 */
function gend_society_static_speed_tab_return( $url, $anchor ) {
	$referer  = (string) wp_get_referer();
	$from_tab = false !== strpos( $referer, 'page=' . ( defined( 'BM_ADMIN_SLUG' ) ? BM_ADMIN_SLUG : 'content-campaigns' ) );
	$no_page  = ! function_exists( 'gend_society_welcome_page_slug' );
	if ( ( $from_tab || $no_page ) && ( defined( 'BM_ADMIN_SLUG' ) || function_exists( 'bm_render_page' ) ) ) {
		return gend_society_static_speed_tab_url( (string) $anchor );
	}
	return $url;
}
