<?php
/**
 * Free build (wordpress.org): one "App" menu in the standard WordPress admin.
 *
 *   App
 *     Theme Builder        the Design Studio (inc/design-studio.php; site-editor.php lands there)
 *     Content Campaigns    the bundled Content Campaigns (content-campaigns/, loaded here)
 *     Connect              connect this site to gend.me, see the membership, move to the full plugin
 *
 * Nothing else in wp-admin is restyled, moved or hidden: the GenD admin skin, the GenD dashboard and the
 * membership screens are not part of this build (inc/bootstrap/context.php keeps the admin experience
 * 'native' here). Only the App menu entry and the Connect page carry the GenD look (assets/app-free.css,
 * every rule scoped to #toplevel_page_gend-app or .gend-app-page).
 *
 * Everything in this build is free: there is no licence key, no plan check in front of a feature and no
 * locked screen. Connecting to gend.me is optional. When the connected site's gend.me membership includes
 * dashboards, inc/app-upgrade.php replaces this plugin with the full GenD Society plugin.
 *
 * Manifest: core tier, needs standalone + wporg; never in the full build (bin/dist/full.exclude).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_APP_MENU         = 'gend-app';
const GEND_SOCIETY_APP_CONNECT_PAGE = 'gend-app-connect';

if ( ! function_exists( 'gend_society_connect_url' ) ) {
	/**
	 * The Connect screen (the connect handlers in inc/connect-flow.php and inc/portal-connect.php send
	 * their notices here). In the full build inc/pages/welcome.php defines this for the dashboard popup.
	 */
	function gend_society_connect_url(): string {
		return admin_url( 'admin.php?page=' . GEND_SOCIETY_APP_CONNECT_PAGE );
	}
}

/**
 * URL of the Connect page.
 */
function gend_society_app_connect_page_url(): string {
	return admin_url( 'admin.php?page=' . GEND_SOCIETY_APP_CONNECT_PAGE );
}

/**
 * True when this site holds a gend.me connection.
 */
function gend_society_app_connected(): bool {
	return '' !== (string) get_option( 'gend_society_install_token', '' ) && '' !== (string) get_option( 'gend_society_install_id', '' );
}

/*
 * -------------------------------------------------------------------------
 * Bundled Content Campaigns
 * ---------------------------------------------------------------------- */

add_action( 'plugins_loaded', 'gend_society_app_load_content_campaigns', 5 );
/**
 * Load the bundled Content Campaigns unless a separate copy of it is already running. The bundle registers
 * its page as a submenu of the App menu (BM_MENU_PARENT).
 */
function gend_society_app_load_content_campaigns(): void {
	$main = GEND_SOCIETY_DIR . 'content-campaigns/blog-manager.php';
	if ( defined( 'BM_ADMIN_SLUG' ) || defined( 'BM_BUNDLED' ) || ! is_readable( $main ) ) {
		return;
	}
	if ( gend_society_plugin_basename_active( array( 'blog-manager/blog-manager.php' ) ) ) {
		return;
	}
	// The two switches the bundled Content Campaigns library reads; the names are its own (BM_ = its prefix).
	define( 'BM_BUNDLED', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- constant of the bundled library.
	define( 'BM_MENU_PARENT', GEND_SOCIETY_APP_MENU ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- constant of the bundled library.
	require_once $main;
}

/*
 * -------------------------------------------------------------------------
 * The App menu
 * ---------------------------------------------------------------------- */

add_filter( 'gend_society_studio_parent_slug', 'gend_society_app_studio_parent' );
/**
 * The Design Studio page sits under the App menu.
 *
 * @return string
 */
function gend_society_app_studio_parent() {
	return GEND_SOCIETY_APP_MENU;
}

add_filter( 'gend_society_studio_menu_title', 'gend_society_app_studio_title' );
/**
 * Its menu label, the same as in the full plugin.
 *
 * @return string
 */
function gend_society_app_studio_title() {
	return __( 'Theme Builder', 'gend-society' );
}

add_action( 'admin_menu', 'gend_society_app_register_menu', 9 );
/**
 * The App top-level menu and its Connect page. Theme Builder registers at 20 (inc/design-studio.php) and
 * Content Campaigns at 1100 (the bundle); gend_society_app_order_menu() puts the three in order.
 */
function gend_society_app_register_menu(): void {
	add_menu_page(
		__( 'App', 'gend-society' ),
		__( 'App', 'gend-society' ),
		'edit_posts',
		GEND_SOCIETY_APP_MENU,
		'__return_null',
		'dashicons-edit',
		3
	);
	add_submenu_page(
		GEND_SOCIETY_APP_MENU,
		__( 'Connect to gend.me', 'gend-society' ),
		__( 'Connect', 'gend-society' ),
		'manage_options',
		GEND_SOCIETY_APP_CONNECT_PAGE,
		'gend_society_app_render_connect_page'
	);
}

add_action( 'admin_menu', 'gend_society_app_order_menu', 9999 );
/**
 * Order: Theme Builder, Content Campaigns, Connect. The menu's own placeholder entry goes, so the App
 * link opens the first page the user may see.
 */
function gend_society_app_order_menu(): void {
	global $menu, $submenu;

	// This plugin's top-level entries (App, and Store / Social from inc/app-free-hubs.php) carry one class for
	// the look in assets/app-free.css.
	$styled = (array) apply_filters( 'gend_society_app_menu_slugs', array( GEND_SOCIETY_APP_MENU ) );
	if ( is_array( $menu ) ) {
		foreach ( $menu as $index => $entry ) {
			if ( is_array( $entry ) && isset( $entry[2], $entry[4] ) && in_array( $entry[2], $styled, true ) && false === strpos( (string) $entry[4], 'gend-app-menu' ) ) {
				$menu[ $index ][4] = trim( (string) $entry[4] . ' gend-app-menu' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- adds a class to this plugin's own menu entries.
			}
		}
	}

	if ( empty( $submenu[ GEND_SOCIETY_APP_MENU ] ) || ! is_array( $submenu[ GEND_SOCIETY_APP_MENU ] ) ) {
		remove_menu_page( GEND_SOCIETY_APP_MENU );
		return;
	}
	$order = array(
		defined( 'GEND_SOCIETY_STUDIO_PAGE' ) ? GEND_SOCIETY_STUDIO_PAGE : 'gs-design-studio' => 0,
		defined( 'BM_ADMIN_SLUG' ) ? BM_ADMIN_SLUG : 'content-campaigns' => 1,
		GEND_SOCIETY_APP_CONNECT_PAGE => 2,
	);
	$items = array();
	foreach ( $submenu[ GEND_SOCIETY_APP_MENU ] as $item ) {
		if ( ! is_array( $item ) || ! isset( $item[1], $item[2] ) || GEND_SOCIETY_APP_MENU === $item[2] ) {
			continue;
		}
		// Pages this user may not open are left out, so the App link never opens an empty page.
		if ( ! current_user_can( (string) $item[1] ) ) {
			continue;
		}
		$items[] = $item;
	}
	if ( ! $items ) {
		unset( $submenu[ GEND_SOCIETY_APP_MENU ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- this plugin's own submenu.
		remove_menu_page( GEND_SOCIETY_APP_MENU );
		return;
	}
	usort(
		$items,
		static function ( $a, $b ) use ( $order ) {
			$pa = $order[ $a[2] ] ?? 50;
			$pb = $order[ $b[2] ] ?? 50;
			return $pa <=> $pb;
		}
	);
	$submenu[ GEND_SOCIETY_APP_MENU ] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- orders this plugin's own submenu.
}

add_filter( 'parent_file', 'gend_society_app_parent_file' );
/**
 * Keep the App menu open on the Site Editor (the Theme Builder's editor screens).
 *
 * @param string $parent_file Current parent file.
 * @return string
 */
function gend_society_app_parent_file( $parent_file ) {
	global $pagenow, $submenu_file;
	if ( 'site-editor.php' === $pagenow ) {
		$submenu_file = defined( 'GEND_SOCIETY_STUDIO_PAGE' ) ? GEND_SOCIETY_STUDIO_PAGE : 'gs-design-studio'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- highlights this plugin's own submenu item.
		return GEND_SOCIETY_APP_MENU;
	}
	return $parent_file;
}

add_action( 'admin_enqueue_scripts', 'gend_society_app_enqueue' );
/**
 * The App menu look (every admin screen, one small scoped file) and the Connect page assets.
 *
 * @param string $hook Admin page hook.
 */
function gend_society_app_enqueue( $hook ): void {
	$css = 'assets/app-free.css';
	if ( file_exists( GEND_SOCIETY_DIR . $css ) ) {
		wp_enqueue_style( 'gend-society-app-free', GEND_SOCIETY_URL . $css, array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $css ) );
	}
	if ( false === strpos( (string) $hook, GEND_SOCIETY_APP_CONNECT_PAGE ) ) {
		return;
	}
	$js = 'assets/app-free.js';
	if ( file_exists( GEND_SOCIETY_DIR . $js ) ) {
		wp_enqueue_script( 'gend-society-app-free', GEND_SOCIETY_URL . $js, array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $js ), true );
		wp_localize_script(
			'gend-society-app-free',
			'gendSocietyApp',
			array(
				'ajax'      => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'gend_society_app_upgrade' ),
				'connected' => gend_society_app_connected(),
				'auto'      => function_exists( 'gend_society_app_upgrade_auto' ) && gend_society_app_upgrade_auto(),
				'i18n'      => array(
					'checking'   => __( 'Checking your membership on gend.me…', 'gend-society' ),
					'waiting'    => __( 'Waiting for a membership with dashboards. This page checks again by itself.', 'gend-society' ),
					'ready'      => __( 'Your membership includes dashboards. Click "Install the full plugin" when you are ready.', 'gend-society' ),
					'installing' => __( 'Membership found. Installing the full GenD Society plugin…', 'gend-society' ),
					'done'       => __( 'Done. Opening your dashboard…', 'gend-society' ),
					'failed'     => __( 'The switch did not finish:', 'gend-society' ),
				),
			)
		);
	}
}

add_filter( 'admin_body_class', 'gend_society_app_body_class' );
/**
 * Body class for the Connect page.
 *
 * @param string $classes Space-separated classes.
 * @return string
 */
function gend_society_app_body_class( $classes ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page routing.
	if ( isset( $_GET['page'] ) && GEND_SOCIETY_APP_CONNECT_PAGE === $_GET['page'] ) {
		$classes .= ' gend-app-connect-screen';
	}
	return $classes . ' gend-app-free';
}

add_action( 'admin_init', 'gend_society_app_admin_init' );
/**
 * This build has no dashboard popup: the Connect page replaces it.
 */
function gend_society_app_admin_init(): void {
	remove_action( 'admin_footer', 'gend_society_portal_connect_modal_footer' );
	remove_action( 'admin_enqueue_scripts', 'gend_society_portal_connect_enqueue' );
}

add_filter( 'gend_society_data_sharing_items', '__return_empty_array' );

add_filter( 'plugin_action_links_' . plugin_basename( GEND_SOCIETY_FILE ), 'gend_society_app_action_links' );
/**
 * Plugins screen: a link to the Connect page.
 *
 * @param array $links Action links.
 * @return array
 */
function gend_society_app_action_links( $links ) {
	if ( current_user_can( 'manage_options' ) ) {
		array_unshift( $links, '<a href="' . esc_url( gend_society_app_connect_page_url() ) . '">' . esc_html__( 'Connect', 'gend-society' ) . '</a>' );
	}
	return $links;
}

/*
 * -------------------------------------------------------------------------
 * The Connect page
 * ---------------------------------------------------------------------- */

/**
 * The dashboards each gend.me membership adds, for the "What a membership adds" list. Names only: prices
 * and the current plan come from gend.me once the site is connected.
 *
 * @return array<int,array{name:string,items:string[]}>
 */
function gend_society_app_membership_outline(): array {
	return array(
		array(
			'name'  => __( 'Content Builder', 'gend-society' ),
			'items' => array( __( 'Theme Builder', 'gend-society' ), __( 'Content Campaigns', 'gend-society' ), __( 'Talk Flows: email, forms and chat', 'gend-society' ) ),
		),
		array(
			'name'  => __( 'Store Owner', 'gend-society' ),
			'items' => array( __( 'Store Management', 'gend-society' ), __( 'Sales Team', 'gend-society' ), __( 'Contracts & Payments', 'gend-society' ) ),
		),
		array(
			'name'  => __( 'Social Connector', 'gend-society' ),
			'items' => array( __( 'Member Management', 'gend-society' ), __( 'Point Bank', 'gend-society' ), __( 'Project Services', 'gend-society' ) ),
		),
	);
}

/**
 * Where the owner picks or changes the membership on gend.me: the business group's Membership page when the
 * group is known, else gend.me's Change Plan page for this membership, else the plugin page on gend.me.
 */
function gend_society_app_membership_url(): string {
	$connection = function_exists( 'gend_society_portal_connect_connection' ) ? (array) gend_society_portal_connect_connection() : array();
	$group_url  = isset( $connection['group']['url'] ) ? (string) $connection['group']['url'] : '';
	if ( '' !== $group_url && function_exists( 'gend_society_plan_is_hub_url' ) && gend_society_plan_is_hub_url( $group_url ) ) {
		return trailingslashit( $group_url ) . 'hosting/';
	}
	if ( function_exists( 'gend_society_plan_view_model' ) ) {
		$vm = gend_society_plan_view_model();
		if ( ! empty( $vm['change_plan_url'] ) ) {
			return remove_query_arg( 'ui', (string) $vm['change_plan_url'] );
		}
	}
	$hub = function_exists( 'gend_society_connect_hub' ) ? gend_society_connect_hub() : 'https://gend.me';
	return trailingslashit( $hub ) . 'grow/downloads/digital-society-plugin/';
}

/**
 * Render the Connect page.
 */
function gend_society_app_render_connect_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to manage this connection.', 'gend-society' ) );
	}
	$connected  = gend_society_app_connected();
	$connection = ( $connected && function_exists( 'gend_society_portal_connect_connection' ) ) ? (array) gend_society_portal_connect_connection() : array();
	$group_name = isset( $connection['group']['name'] ) ? (string) $connection['group']['name'] : '';
	$ready      = function_exists( 'gend_society_portal_connect_standalone_ready' ) && gend_society_portal_connect_standalone_ready();
	$status     = function_exists( 'gend_society_app_upgrade_status' ) ? gend_society_app_upgrade_status() : array();
	?>
	<div class="wrap gend-app-wrap">
	<hr class="wp-header-end" />
	<div class="gend-app-page gend-app-connect">
		<header class="gend-app-hero">
			<p class="gend-app-eyebrow"><?php esc_html_e( 'gend.me', 'gend-society' ); ?></p>
			<h1 class="gend-app-title">
				<?php
				if ( $connected && '' !== $group_name ) {
					/* translators: %s: business group name on gend.me. */
					echo esc_html( sprintf( __( 'Connected to %s', 'gend-society' ), $group_name ) );
				} elseif ( $connected ) {
					esc_html_e( 'Connected to gend.me', 'gend-society' );
				} else {
					esc_html_e( 'Connect this site to gend.me', 'gend-society' );
				}
				?>
			</h1>
			<p class="gend-app-lead">
				<?php
				if ( $connected ) {
					esc_html_e( 'The Theme Builder and Content Campaigns stay free on this site. A gend.me membership adds the dashboards below and turns this admin into the full GenD dashboard.', 'gend-society' );
				} else {
					esc_html_e( 'Connecting is free and optional. It links this site to your business group on gend.me, so you can add a membership later without reinstalling anything.', 'gend-society' );
				}
				?>
			</p>
			<ol class="gend-app-steps" aria-label="<?php esc_attr_e( 'How it works', 'gend-society' ); ?>">
				<li class="<?php echo $connected ? 'is-done' : 'is-current'; ?>"><span>1</span><?php esc_html_e( 'Connect', 'gend-society' ); ?></li>
				<li class="<?php echo $connected ? 'is-current' : ''; ?>"><span>2</span><?php esc_html_e( 'Choose a membership on gend.me', 'gend-society' ); ?></li>
				<li><span>3</span><?php esc_html_e( 'This site switches to the full dashboard', 'gend-society' ); ?></li>
			</ol>
		</header>

		<div class="gend-app-grid">
			<section class="gend-app-card gend-app-card--connect gend-society-connect" aria-label="<?php esc_attr_e( 'Connection', 'gend-society' ); ?>">
				<?php
				if ( ! $ready ) {
					echo '<p>' . esc_html__( 'The connection screen could not load. Reinstall the plugin, or reach us at gend.me.', 'gend-society' ) . '</p>';
				} else {
					gend_society_portal_connect_render_notice();
					if ( $connected ) {
						gend_society_portal_connect_render_connected();
					} else {
						gend_society_portal_connect_render_connect();
					}
				}
				?>
			</section>

			<aside class="gend-app-card gend-app-card--plan" aria-label="<?php esc_attr_e( 'Membership', 'gend-society' ); ?>">
				<?php
				if ( $connected && function_exists( 'gend_society_app_upgrade_panel' ) ) {
					gend_society_app_upgrade_panel( $status );
				}
				?>
				<h2 class="gend-app-h2"><?php esc_html_e( 'What a membership adds', 'gend-society' ); ?></h2>
				<ul class="gend-app-tiers">
					<?php foreach ( gend_society_app_membership_outline() as $tier ) : ?>
						<li class="gend-app-tier">
							<strong><?php echo esc_html( $tier['name'] ); ?></strong>
							<span><?php echo esc_html( implode( ' · ', $tier['items'] ) ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="gend-app-note"><?php esc_html_e( 'Free on this site, with or without a membership: the Theme Builder and Content Campaigns (analytics, media, pages, blogging and speed).', 'gend-society' ); ?></p>
				<?php if ( ! $connected ) : ?>
					<p class="gend-app-note"><a href="<?php echo esc_url( gend_society_app_membership_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See memberships on gend.me', 'gend-society' ); ?></a></p>
				<?php endif; ?>
			</aside>
		</div>
	</div>
	</div>
	<?php
}
