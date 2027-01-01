<?php
/**
 * Design Studio: the GenD dashboard that replaces the Site Editor's landing screen.
 *
 * The bare site-editor.php URL (no route) opens this page instead. The sidebar
 * groups every front-end design surface (Branding, App, Content, and one
 * section per active GenD plugin). Branding panels edit the core settings and
 * the user's global styles directly (same data the Site Editor writes); every
 * template item opens the real block editor canvas inside the studio, so the
 * block editing engine stays core's. The Site Editor itself is never shown on
 * its own: every site-editor.php visit opens the studio (a deep link to one
 * template opens that template in the studio), and the embedded editor wears
 * the GenD skin (assets/design-studio-editor.css).
 *
 * Sections come from gend_society_studio_sections(); other plugins can add or
 * change them through the 'gend_society_studio_sections' filter.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_STUDIO_PAGE = 'gs-design-studio';

/**
 * True when the request is a studio embed (an admin screen shown inside the studio).
 *
 * @return bool
 */
function gend_society_studio_is_embed() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
	if ( isset( $_GET['gs_studio_embed'] ) && '1' === $_GET['gs_studio_embed'] ) {
		return true;
	}
	// Any admin screen opened inside a frame (an editor reached from an embedded
	// screen by a link or a script) stays chromeless too.
	$dest = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : '';
	return is_admin() && 'iframe' === $dest;
}

add_filter( 'block_editor_settings_all', 'gend_society_studio_embed_editor_styles', 20 );
/**
 * Editors inside the studio: no title field above the content (the studio's
 * drawer already names what is being edited), so the content starts at the top.
 *
 * @param array $settings Editor settings.
 * @return array
 */
function gend_society_studio_embed_editor_styles( $settings ) {
	if ( gend_society_studio_is_embed() ) {
		$settings['styles']   = isset( $settings['styles'] ) && is_array( $settings['styles'] ) ? $settings['styles'] : array();
		$settings['styles'][] = array( 'css' => '.editor-visual-editor__post-title-wrapper{display:none!important}' );
	}
	return $settings;
}

/**
 * Is a plugin active (single site or network)? Uses the menu helper when it is loaded.
 *
 * @param string $plugin Plugin basename.
 * @return bool
 */
function gend_society_studio_plugin_active( $plugin ) {
	if ( function_exists( 'gend_society_plugin_active' ) ) {
		return gend_society_plugin_active( $plugin );
	}
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active( $plugin ) || is_plugin_active_for_network( $plugin );
}

add_action( 'admin_menu', 'gend_society_studio_register_page', 20 );
/**
 * Registers the studio as a hidden admin page (reached through site-editor.php).
 */
function gend_society_studio_register_page() {
	add_submenu_page(
		// Hidden by default: the Theme Editor menu item (site-editor.php) redirects here. The free build lists it
		// under its App menu (inc/app-free.php).
		(string) apply_filters( 'gend_society_studio_parent_slug', '' ),
		(string) apply_filters( 'gend_society_studio_menu_title', __( 'Design Studio', 'gend-society' ) ),
		(string) apply_filters( 'gend_society_studio_menu_title', __( 'Design Studio', 'gend-society' ) ),
		'edit_theme_options',
		GEND_SOCIETY_STUDIO_PAGE,
		'gend_society_studio_render_page'
	);
}

add_filter( 'admin_title', 'gend_society_studio_admin_title', 10, 2 );
/**
 * Browser tab title for the studio. Hidden pages (no parent menu) get an empty
 * title from core, which left "‹ GEND.ME — WordPress".
 *
 * @param string $admin_title Full admin title.
 * @param string $title       Page title (empty for hidden pages).
 * @return string
 */
function gend_society_studio_admin_title( $admin_title, $title ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page routing.
	if ( '' !== trim( (string) $title ) || ! isset( $_GET['page'] ) || GEND_SOCIETY_STUDIO_PAGE !== $_GET['page'] ) {
		return $admin_title;
	}
	return __( 'Theme Builder', 'gend-society' ) . ' ' . ltrim( (string) $admin_title );
}

add_action( 'admin_menu', 'gend_society_studio_register_group_styling_page', 20 );
/**
 * Hidden page that shows the existing Group Styling builder (Social Profiles'
 * gdc_gs_render_group_styling_admin_panel(): header templates, group pages and
 * navigation) on its own, so the studio can show it.
 */
function gend_society_studio_register_group_styling_page() {
	if ( ! function_exists( 'gdc_gs_render_group_styling_admin_panel' ) ) {
		return;
	}
	add_submenu_page(
		'',
		__( 'Group Styling', 'gend-society' ),
		__( 'Group Styling', 'gend-society' ),
		'edit_theme_options',
		'gs-studio-group-styling',
		function () {
			echo '<div class="wrap gs-studio-panel">';
			gdc_gs_render_group_styling_admin_panel();
			gend_society_studio_group_layout_section();
			echo '</div>';
		}
	);
}

/**
 * Layout & Sidebars section under the Group Styling builder: the group sidebar
 * as a block layout (inc/directory-styling.php), with today's widgets as the start.
 */
function gend_society_studio_group_layout_section() {
	if ( ! function_exists( 'gend_society_ds_layout' ) ) {
		return;
	}
	$published = gend_society_ds_layout( 'group-sidebar' );
	$draft     = $published ? null : get_posts(
		array(
			'post_type'      => 'gdc_bp_layout',
			'post_status'    => 'draft',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one admin lookup.
			'meta_key'       => '_gdc_layout_slug',
			'meta_value'     => 'group-sidebar', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	if ( $published ) {
		$status = __( 'Block layout (published): every group’s sidebar uses it.', 'gend-society' );
	} elseif ( $draft ) {
		$status = __( 'Block layout (draft): groups keep the default sidebar widgets until you publish it.', 'gend-society' );
	} else {
		$status = __( 'Default sidebar widgets (Group Administrators, Group Moderators).', 'gend-society' );
	}
	echo '<section id="gs-group-layout"><h3>' . esc_html__( 'Layout & Sidebars', 'gend-society' ) . '</h3>'
		. '<p class="description">' . esc_html__( 'The sidebar beside every group page, and the group Feed tab. Design them with blocks (Group Members, Group About, the activity blocks, any other block); each starts as a copy of today’s and goes live when you publish it.', 'gend-society' ) . '</p>'
		. '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Area', 'gend-society' ) . '</th><th>' . esc_html__( 'Now showing', 'gend-society' ) . '</th><th></th></tr></thead><tbody>'
		. '<tr><td><strong>' . esc_html__( 'Group sidebar', 'gend-society' ) . '</strong></td><td>' . esc_html( $status ) . '</td>'
		. '<td style="text-align:right"><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=gs-studio-layout&layout=group-sidebar' ) ) . '">' . esc_html( $published || $draft ? __( 'Edit the sidebar', 'gend-society' ) : __( 'Design the sidebar', 'gend-society' ) ) . '</a></td></tr>'
		. gend_society_studio_group_feed_row() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		. '</tbody></table></section>';
}

/**
 * The Group feed row of the Layout & Sidebars table (the group's activity tab).
 *
 * @return string
 */
function gend_society_studio_group_feed_row() {
	if ( ! function_exists( 'gend_society_ab_wrap' ) ) {
		return '';
	}
	$published = gend_society_ds_layout( 'group-feed' );
	$draft     = $published ? null : get_posts(
		array(
			'post_type'      => 'gdc_bp_layout',
			'post_status'    => 'draft',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one admin lookup.
			'meta_key'       => '_gdc_layout_slug',
			'meta_value'     => 'group-feed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	if ( $published ) {
		$status = __( 'Block layout (published): every group’s Feed tab uses it.', 'gend-society' );
	} elseif ( $draft ) {
		$status = __( 'Block layout (draft): groups keep the default feed until you publish it.', 'gend-society' );
	} else {
		$status = __( 'Default group feed (filter, posting, posts).', 'gend-society' );
	}
	return '<tr><td><strong>' . esc_html__( 'Group feed', 'gend-society' ) . '</strong></td><td>' . esc_html( $status ) . '</td>'
		. '<td style="text-align:right"><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=gs-studio-layout&layout=group-feed' ) ) . '">' . esc_html( $published || $draft ? __( 'Edit the feed', 'gend-society' ) : __( 'Design the feed', 'gend-society' ) ) . '</a></td></tr>';
}

add_action( 'admin_menu', 'gend_society_studio_register_profile_styling_page', 20 );
/**
 * Hidden page for the Profile Styling builder (inc/profile-styling.php):
 * profile header templates, tab layouts and the profile menu.
 */
function gend_society_studio_register_profile_styling_page() {
	if ( ! function_exists( 'gend_society_ps_rest_state' ) ) {
		return;
	}
	add_submenu_page(
		'',
		__( 'Profile Styling', 'gend-society' ),
		__( 'Profile Styling', 'gend-society' ),
		'edit_theme_options',
		'gs-studio-profile-styling',
		function () {
			echo '<div class="wrap gs-studio-panel"><div id="gs-ps-root"><p class="description">' . esc_html__( 'Loading…', 'gend-society' ) . '</p></div></div>';
		}
	);
}

add_action( 'admin_menu', 'gend_society_studio_register_layout_page', 20 );
/**
 * Hidden page that opens a directory layout (inc/directory-styling.php) in the
 * block editor, creating it as a draft first if needed.
 */
function gend_society_studio_register_layout_page() {
	if ( ! function_exists( 'gend_society_ds_layout_id' ) ) {
		return;
	}
	$hook = add_submenu_page( '', __( 'Directory Layout', 'gend-society' ), __( 'Directory Layout', 'gend-society' ), 'edit_theme_options', 'gs-studio-layout', '__return_null' );
	add_action(
		'load-' . $hook,
		function () {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opens (or creates as a draft) an admin-only layout.
			$slug = isset( $_GET['layout'] ) ? sanitize_key( wp_unslash( $_GET['layout'] ) ) : '';
			$id   = gend_society_ds_layout_id( $slug );
			if ( ! $id ) {
				wp_die( esc_html__( 'Unknown layout.', 'gend-society' ) );
			}
			wp_safe_redirect( admin_url( 'post.php?post=' . $id . '&action=edit' ) );
			exit;
		}
	);
}

add_action( 'admin_enqueue_scripts', 'gend_society_studio_panel_styles' );
/**
 * Dark skin for the Group / Profile Styling builders shown inside the studio,
 * and the Profile Styling builder's script.
 */
function gend_society_studio_panel_styles() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page routing.
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( ! in_array( $page, array( 'gs-studio-group-styling', 'gs-studio-profile-styling' ), true ) ) {
		return;
	}
	$css = 'assets/design-studio-panel.css';
	wp_enqueue_style( 'gs-studio-panel', GEND_SOCIETY_URL . $css, array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $css ) );
	if ( 'gs-studio-profile-styling' === $page ) {
		$js = 'assets/profile-styling-admin.js';
		wp_enqueue_script( 'gs-profile-styling-admin', GEND_SOCIETY_URL . $js, array( 'wp-api-fetch', 'wp-i18n' ), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $js ), true );
		wp_set_script_translations( 'gs-profile-styling-admin', 'gend-society' );
	}
}

add_action( 'load-site-editor.php', 'gend_society_studio_redirect_landing' );
/**
 * Every Site Editor visit opens the studio; only the studio's own embed loads
 * core's editor. A deep link to one template or template part
 * (?p=/wp_template/<id>, or the older ?postType=&postId=) opens it in the studio.
 */
function gend_society_studio_redirect_landing() {
	if ( ! wp_is_block_theme() || ! current_user_can( 'edit_theme_options' ) || gend_society_studio_is_embed() ) {
		return;
	}
	$target = admin_url( 'admin.php?page=' . GEND_SOCIETY_STUDIO_PAGE );
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing only, nothing is changed.
	$route = isset( $_GET['p'] ) ? sanitize_text_field( wp_unslash( $_GET['p'] ) ) : '';
	if ( '' === $route && isset( $_GET['postType'], $_GET['postId'] ) ) {
		$route = '/' . sanitize_key( wp_unslash( $_GET['postType'] ) ) . '/' . sanitize_text_field( wp_unslash( $_GET['postId'] ) );
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( preg_match( '#^/(wp_template|wp_template_part)/(.+)$#', $route, $m ) ) {
		$target .= '#/edit/' . $m[1] . '/' . rawurlencode( $m[2] );
	}
	wp_safe_redirect( $target );
	exit;
}

/**
 * The studio sections: what the sidebar shows, gated on each plugin being active.
 *
 * Item kinds:
 *   panel     a studio panel ('logo', 'favicon', 'site-name', 'palettes', 'fonts')
 *   template  a block template (slug), opened in the block editor canvas
 *   part      a template part (slug)
 *   templates a list of templates filtered by 'match' (page templates ...)
 *   menus     the site's navigation menus
 *   admin     an existing admin screen shown inside the studio ('url')
 *
 * A template item may name 'fallback' (create from that template when missing).
 *
 * @return array[]
 */
function gend_society_studio_sections() {
	$has_wc      = class_exists( 'WooCommerce' ) || gend_society_studio_plugin_active( 'woocommerce/woocommerce.php' );
	$has_store   = $has_wc && gend_society_studio_plugin_active( 'online-store/online-store.php' );
	$has_sales   = gend_society_studio_plugin_active( 'sales-team/advanced-affiliate-system.php' );
	$has_proj    = gend_society_studio_plugin_active( 'projects/project-service-orders.php' );
	$has_social  = gend_society_studio_plugin_active( 'social-network/social-network.php' );
	$has_rewards = gend_society_studio_plugin_active( 'reward-programs/reward-programs.php' );
	$has_cp      = gend_society_studio_plugin_active( 'contracts-and-payments/contracts-and-payments.php' );
	$builder     = function_exists( 'gdc_gs_render_group_styling_admin_panel' ) && function_exists( 'gdc_gs_endpoints' )
		? admin_url( 'admin.php?page=gs-studio-group-styling' )
		: '';
	$header_id   = $builder && function_exists( 'gdc_gs_get_site_default_header_id' ) ? (int) gdc_gs_get_site_default_header_id() : 0;
	$profiles    = function_exists( 'gend_society_ps_rest_state' ) ? admin_url( 'admin.php?page=gs-studio-profile-styling' ) : '';
	$p_header_id = $profiles ? gend_society_ps_default_header_id() : 0;
	$layouts     = function_exists( 'gend_society_ds_layout_id' );
	$sp_ready    = function_exists( 'gend_society_sp_rest_state' ) && $layouts;
	$layout_url  = function ( $slug ) {
		return admin_url( 'admin.php?page=gs-studio-layout&layout=' . $slug );
	};

	$sections = array(
		array(
			'id'     => 'branding',
			'label'  => __( 'Branding', 'gend-society' ),
			'icon'   => 'art',
			'blurb'  => __( 'Logo, colours, type, styling, voice and cast: the brand every page and every AI request shares.', 'gend-society' ),
			'active' => true,
			'groups' => array(
				array(
					'items' => array(
						array( 'id' => 'logo', 'label' => __( 'Logo', 'gend-society' ), 'kind' => 'panel', 'panel' => 'logo' ),
						array( 'id' => 'favicon', 'label' => __( 'Favicon', 'gend-society' ), 'kind' => 'panel', 'panel' => 'favicon' ),
						array( 'id' => 'site-name', 'label' => __( 'Site Name', 'gend-society' ), 'kind' => 'panel', 'panel' => 'site-name' ),
						array( 'id' => 'palettes', 'label' => __( 'Colour Schemes', 'gend-society' ), 'kind' => 'panel', 'panel' => 'palettes' ),
						array( 'id' => 'fonts', 'label' => __( 'Font Types', 'gend-society' ), 'kind' => 'panel', 'panel' => 'fonts' ),
						array( 'id' => 'voice', 'label' => __( 'Voice & Tone', 'gend-society' ), 'kind' => 'panel', 'panel' => 'brand-voice' ),
						array( 'id' => 'app-styling', 'label' => __( 'App Styling', 'gend-society' ), 'kind' => 'panel', 'panel' => 'brand-style' ),
						array( 'id' => 'art-notes', 'label' => __( 'Art Direction Notes', 'gend-society' ), 'kind' => 'panel', 'panel' => 'brand-notes' ),
						array( 'id' => 'cast', 'label' => __( 'Cast Members', 'gend-society' ), 'kind' => 'panel', 'panel' => 'brand-cast' ),
					),
				),
			),
		),
		array(
			'id'     => 'app',
			'label'  => __( 'App', 'gend-society' ),
			'icon'   => 'layout',
			'blurb'  => __( 'The frame around every page: header, footer and sidebars.', 'gend-society' ),
			'active' => true,
			'groups' => array(
				array(
					'items' => array(
						array( 'id' => 'header', 'label' => __( 'Header', 'gend-society' ), 'kind' => 'part', 'slug' => 'header' ),
						array( 'id' => 'footer', 'label' => __( 'Footer', 'gend-society' ), 'kind' => 'part', 'slug' => 'footer' ),
						array( 'id' => 'sidebars', 'label' => __( 'Sidebars', 'gend-society' ), 'kind' => 'panel', 'panel' => 'sidebars' ),
						array( 'id' => '404', 'label' => __( 'Page 404', 'gend-society' ), 'kind' => 'template', 'slug' => '404' ),
						array( 'id' => 'coming-soon', 'label' => __( 'Coming Soon', 'gend-society' ), 'kind' => 'template', 'slug' => 'coming-soon' ),
						// Owner 2026-11-30: the Content section's items live here; blog posts and blog archives on one page.
						array( 'id' => 'page-templates', 'label' => __( 'Page Templates', 'gend-society' ), 'kind' => 'templates', 'match' => 'page' ),
						array(
							'id'    => 'blog-posts',
							'label' => __( 'Blog Posts', 'gend-society' ),
							'kind'  => 'group',
							'intro' => __( 'The layout of every blog post, and of the blog category pages (with the categories that get their own).', 'gend-society' ),
							'parts' => array(
								array( 'id' => 'single', 'label' => __( 'Blog post', 'gend-society' ), 'kind' => 'template', 'slug' => 'single' ),
								array( 'id' => 'blog-archives', 'label' => __( 'Blog archives', 'gend-society' ), 'kind' => 'taxtemplates', 'set' => 'blog' ),
							),
						),
						array( 'id' => 'archive', 'label' => __( 'All Archives', 'gend-society' ), 'kind' => 'template', 'slug' => 'archive', 'fallback' => 'index' ),
						// Owner 2026-11-30: the careers page and its Talk Flows sections.
						array( 'id' => 'careers', 'label' => __( 'Careers & Jobs', 'gend-society' ), 'kind' => 'panel', 'panel' => 'dashboard-pages', 'area' => 'careers' ),
					),
				),
			),
		),
		array(
			'id'       => 'store',
			'label'    => __( 'Store', 'gend-society' ),
			'icon'     => 'store',
			'blurb'    => __( 'Catalogue, product pages, cart and checkout.', 'gend-society' ),
			'active'   => $has_store,
			'requires' => __( 'Store Management', 'gend-society' ),
			'groups'   => array(
				array(
					'items' => array_merge(
						array(
						// Owner 2026-11-30: one page each for the shop and the order pages.
						array(
							'id'    => 'shop',
							'label' => __( 'Shop', 'gend-society' ),
							'kind'  => 'group',
							'intro' => __( 'The product catalogue, search results, and the product category and attribute pages (with the ones that get their own).', 'gend-society' ),
							'parts' => array(
								array( 'id' => 'archive-product', 'label' => __( 'Product catalogue', 'gend-society' ), 'kind' => 'template', 'slug' => 'archive-product' ),
								array( 'id' => 'product-search-results', 'label' => __( 'Product search results', 'gend-society' ), 'kind' => 'template', 'slug' => 'product-search-results' ),
								array( 'id' => 'product-taxonomies', 'label' => __( 'Product categories & attributes', 'gend-society' ), 'kind' => 'taxtemplates', 'set' => 'store' ),
							),
						),
						array( 'id' => 'product-templates', 'label' => __( 'Product Templates', 'gend-society' ), 'kind' => 'producttemplates' ),
						array(
							'id'    => 'orders',
							'label' => __( 'Orders', 'gend-society' ),
							'kind'  => 'group',
							'intro' => __( 'Every step of an order: the cart page, the mini cart that slides out, checkout, and the order confirmation.', 'gend-society' ),
							'parts' => array(
								array( 'id' => 'page-cart', 'label' => __( 'Cart', 'gend-society' ), 'kind' => 'template', 'slug' => 'page-cart' ),
								array( 'id' => 'mini-cart', 'label' => __( 'Mini cart', 'gend-society' ), 'kind' => 'part', 'slug' => 'mini-cart' ),
								array( 'id' => 'page-checkout', 'label' => __( 'Checkout', 'gend-society' ), 'kind' => 'template', 'slug' => 'page-checkout' ),
								array( 'id' => 'order-confirmation', 'label' => __( 'Order confirmation', 'gend-society' ), 'kind' => 'template', 'slug' => 'order-confirmation' ),
							),
						),
						// The WooCommerce My Account dashboard and its pages (was its own section with feature panels; those
						// features are GenD blocks in the builder now - 2026-11-30).
						array( 'id' => 'my-account', 'label' => __( 'My Account', 'gend-society' ), 'kind' => 'panel', 'panel' => 'dashboard-pages', 'area' => 'account' ),
					),
					// Owner 2026-11-30: the affiliate and project dashboards sit with the store.
					$has_sales ? array( array( 'id' => 'affiliate-pages', 'label' => __( 'Affiliate Pages', 'gend-society' ), 'kind' => 'panel', 'panel' => 'dashboard-pages', 'area' => 'sales' ) ) : array(),
					$has_proj ? array( array( 'id' => 'project-pages', 'label' => __( 'Project Pages', 'gend-society' ), 'kind' => 'panel', 'panel' => 'dashboard-pages', 'area' => 'projects' ) ) : array(),
					array(
					)
					),
				),
		),
	),
		array(
			'id'       => 'social',
			'label'    => __( 'Social', 'gend-society' ),
			'icon'     => 'groups',
			'blurb'    => __( 'Member profiles, groups, the activity feed and wallets.', 'gend-society' ),
			'active'   => $has_social,
			'requires' => __( 'Member Management', 'gend-society' ),
			'groups'   => array(
				// One page each: header, menu + pages by audience, sidebars, directory (inc/social-pages.php).
				// The separate settings screens only when that builder is missing. One page per entry, so no headings.
				array(
					'items' => array_merge(
						$sp_ready && $profiles
							? array( array( 'id' => 'profile-pages', 'label' => __( 'Profile Pages', 'gend-society' ), 'kind' => 'panel', 'panel' => 'social-pages', 'scope' => 'profiles' ) )
							: array(
								array( 'id' => 'members-directory', 'label' => __( "Member's Directory", 'gend-society' ), 'kind' => 'admin', 'url' => $layouts ? $layout_url( 'members-directory' ) : '' ),
								array( 'id' => 'profile-header', 'label' => __( 'Profile Header', 'gend-society' ), 'kind' => 'admin', 'url' => $p_header_id ? admin_url( 'post.php?post=' . $p_header_id . '&action=edit' ) : $profiles ),
								array( 'id' => 'profile-pages', 'label' => __( 'Profile Pages, Menu & Layout', 'gend-society' ), 'kind' => 'admin', 'url' => $profiles ),
							),
						$sp_ready && $builder
							? array( array( 'id' => 'group-pages', 'label' => __( 'Group Pages', 'gend-society' ), 'kind' => 'panel', 'panel' => 'social-pages', 'scope' => 'groups' ) )
							: array(
								array( 'id' => 'groups-directory', 'label' => __( 'Group Directory', 'gend-society' ), 'kind' => 'admin', 'url' => $layouts ? $layout_url( 'groups-directory' ) : '' ),
								array( 'id' => 'group-header', 'label' => __( 'Group Header', 'gend-society' ), 'kind' => 'admin', 'url' => $header_id ? admin_url( 'post.php?post=' . $header_id . '&action=edit' ) : $builder ),
								array( 'id' => 'group-pages', 'label' => __( 'Group Pages, Menu & Layout', 'gend-society' ), 'kind' => 'admin', 'url' => $builder ),
							),
						$sp_ready
							? array( array( 'id' => 'activity-feed', 'label' => __( 'Activity Feed', 'gend-society' ), 'kind' => 'panel', 'panel' => 'social-pages', 'scope' => 'activity' ) )
							: array( array( 'id' => 'activity-styling', 'label' => __( 'Activity Feed', 'gend-society' ), 'kind' => 'admin', 'url' => $layouts ? $layout_url( 'activity' ) : '' ) ),
						$has_rewards || $has_cp || $has_proj
							? array( array( 'id' => 'wallet-pages', 'label' => __( 'Wallet Pages', 'gend-society' ), 'kind' => 'panel', 'panel' => 'dashboard-pages', 'area' => 'wallet' ) )
							: array()
					),
				),
			),
		),
	);

	/**
	 * Filters the Design Studio sidebar sections.
	 *
	 * @param array[] $sections Sections (see gend_society_studio_sections()).
	 */
	$sections = apply_filters( 'gend_society_studio_sections', $sections );

	// Drop inactive or empty groups so a section only lists what its plugins provide,
	// and active sections left with nothing to show.
	foreach ( $sections as $i => &$section ) {
		// A settings screen with no URL (its builder is not installed) is left out.
		foreach ( $section['groups'] as &$group ) {
			$group['items'] = array_values(
				array_filter(
					$group['items'],
					function ( $it ) {
						return 'admin' !== $it['kind'] || ! empty( $it['url'] );
					}
				)
			);
		}
		unset( $group );
		$section['groups'] = array_values(
			array_filter(
				$section['groups'],
				function ( $group ) {
					return ( ! isset( $group['active'] ) || $group['active'] ) && ! empty( $group['items'] );
				}
			)
		);
		if ( $section['active'] && ! $section['groups'] ) {
			unset( $sections[ $i ] );
		}
	}
	unset( $section );

	return array_values( $sections );
}

/**
 * Renders the studio shell. The app itself is assets/design-studio.js.
 */
function gend_society_studio_render_page() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to customize this site.', 'gend-society' ) );
	}
	echo '<div id="gs-studio-root" class="gs-studio" aria-busy="true"><div class="gs-studio-boot"><span class="gs-studio-spinner" aria-hidden="true"></span>' . esc_html__( 'Opening the Design Studio…', 'gend-society' ) . '</div></div>';
	echo '<noscript>' . esc_html__( 'The Design Studio needs JavaScript.', 'gend-society' ) . '</noscript>';
}

/**
 * What the studio says about a shortcode (curated; plugins can add their own).
 *
 * Keys: label, description, shows (string[]), audience, template (block
 * template slug of pages that use it).
 *
 * @return array[]
 */
function gend_society_studio_shortcodes() {
	$login = __( 'Logged-in members (visitors see a log-in message).', 'gend-society' );
	return apply_filters(
		'gend_society_studio_shortcodes',
		array(
			'affiliate_sales_dashboard'  => array(
				'label'       => __( 'Affiliate Dashboard', 'gend-society' ),
				'description' => __( 'The member’s full sales dashboard: their sales, commissions, referred members, tracking links and payment history in one place.', 'gend-society' ),
				'shows'       => array(
					__( 'Monthly and lifetime orders, sales and commission', 'gend-society' ),
					__( 'Commission rates and a direct-earnings projection', 'gend-society' ),
					__( 'Referral performance pulse: sign-ups, tracking-URL visitors, conversion rate', 'gend-society' ),
					__( 'Sales Team members with search and filters', 'gend-society' ),
					__( 'Referred sales and referral payment history', 'gend-society' ),
					__( 'Tracking URLs and linked apps, with product search', 'gend-society' ),
				),
				'audience'    => $login,
				'template'    => 'page-affiliate-dashboard',
			),
			'affiliate_link'             => array(
				'label'       => __( 'Affiliate Link', 'gend-society' ),
				'description' => __( 'The member’s own referral link, ready to copy and share.', 'gend-society' ),
				'shows'       => array( __( 'Personal referral URL with a copy button', 'gend-society' ) ),
				'audience'    => $login,
			),
			'affiliate_earnings'         => array(
				'label'       => __( 'Affiliate Earnings', 'gend-society' ),
				'description' => __( 'An overview of what the member has earned from referrals.', 'gend-society' ),
				'shows'       => array( __( 'Earnings totals', 'gend-society' ) ),
				'audience'    => $login,
			),
			'referral_team'              => array(
				'label'       => __( 'Sales Team', 'gend-society' ),
				'description' => __( 'The members this member has referred (their Sales Team).', 'gend-society' ),
				'shows'       => array( __( 'Referred members list', 'gend-society' ) ),
				'audience'    => $login,
			),
			'referred_sales_commissions' => array(
				'label'       => __( 'Referred Sales', 'gend-society' ),
				'description' => __( 'Commissions from sales the member referred directly.', 'gend-society' ),
				'shows'       => array( __( 'Referred orders and their commission', 'gend-society' ) ),
				'audience'    => $login,
			),
			'team_sales_commissions'     => array(
				'label'       => __( 'Team Sales', 'gend-society' ),
				'description' => __( 'Commissions from sales made by the member’s Sales Team.', 'gend-society' ),
				'shows'       => array( __( 'Team orders and override commission', 'gend-society' ) ),
				'audience'    => $login,
			),
			'withdraw_overview'          => array(
				'label'       => __( 'Withdraw', 'gend-society' ),
				'description' => __( 'The point types the member can withdraw, each with a withdraw button.', 'gend-society' ),
				'shows'       => array( __( 'Withdrawable balances and withdraw buttons', 'gend-society' ) ),
				'audience'    => $login,
			),
			'member_order_commissions'   => array(
				'label'       => __( 'Order Commissions', 'gend-society' ),
				'description' => __( 'Commission earned on each order, for the member.', 'gend-society' ),
				'shows'       => array( __( 'Orders with their commission', 'gend-society' ) ),
				'audience'    => $login,
			),
			'member_product_commissions' => array(
				'label'       => __( 'Product Commissions', 'gend-society' ),
				'description' => __( 'What the member earns per product they promote.', 'gend-society' ),
				'shows'       => array( __( 'Products with their commission rate', 'gend-society' ) ),
				'audience'    => $login,
			),
			'woocommerce_my_account'     => array(
				'label'       => __( 'WooCommerce My Account', 'gend-society' ),
				'description' => __( 'The complete Store My Account dashboard with orders, downloads, addresses, subscriptions and account details.', 'gend-society' ),
				'shows'       => array( __( 'Account navigation, orders, downloads, addresses and profile settings', 'gend-society' ) ),
				'audience'    => $login,
				'template'    => 'page-wc-account',
			),
			'store_purchase_options'     => array(
				'label'       => __( 'Purchase Options', 'gend-society' ),
				'description' => __( 'Displays store purchase options, point redemption and payment choices for a product or checkout.', 'gend-society' ),
				'shows'       => array( __( 'Available purchase methods and options', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'gend_shop_plans'            => array(
				'label'       => __( 'Store Plans', 'gend-society' ),
				'description' => __( 'Membership and subscription plans available in the store.', 'gend-society' ),
				'shows'       => array( __( 'Plan cards, pricing and subscribe buttons', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'gend_shop_spend'            => array(
				'label'       => __( 'Spend Summary', 'gend-society' ),
				'description' => __( 'Summary of the member’s store spending and tier progress.', 'gend-society' ),
				'shows'       => array( __( 'Total spend, recent orders and tier status', 'gend-society' ) ),
				'audience'    => $login,
			),
			'gend_variation_cards'       => array(
				'label'       => __( 'Variation Cards', 'gend-society' ),
				'description' => __( 'Interactive variation selector cards for variable store products.', 'gend-society' ),
				'shows'       => array( __( 'Product variations with price and add-to-cart controls', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'gend_cc_affiliate_portal'   => array(
				'label'       => __( 'Affiliate Portal', 'gend-society' ),
				'description' => __( 'Compact affiliate portal widget for referrals, links and payouts.', 'gend-society' ),
				'shows'       => array( __( 'Affiliate stats, referral link and payout summary', 'gend-society' ) ),
				'audience'    => $login,
			),
			'gend_cc_affiliate_portal_full' => array(
				'label'       => __( 'Affiliate Portal (Full)', 'gend-society' ),
				'description' => __( 'Full-page affiliate and creator portal with analytics, assets and payouts.', 'gend-society' ),
				'shows'       => array( __( 'Complete affiliate portal workspace', 'gend-society' ) ),
				'audience'    => $login,
				'template'    => 'page-affiliate-dashboard',
			),
			'member_smart_contracts'     => array(
				'label'       => __( 'Member Smart Contracts', 'gend-society' ),
				'description' => __( 'Lists active revenue-share and affiliate smart contracts for the member.', 'gend-society' ),
				'shows'       => array( __( 'Contract terms, splits and payout status', 'gend-society' ) ),
				'audience'    => $login,
			),
			'referral_earnings_calculator' => array(
				'label'       => __( 'Referral Earnings Calculator', 'gend-society' ),
				'description' => __( 'Interactive calculator estimating potential referral commissions.', 'gend-society' ),
				'shows'       => array( __( 'Sliders for referrals, order value and projected earnings', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'gs_affiliate_register'      => array(
				'label'       => __( 'Affiliate Registration', 'gend-society' ),
				'description' => __( 'Sign-up form for members or visitors to join the affiliate program.', 'gend-society' ),
				'shows'       => array( __( 'Affiliate application form', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'gdc_affnet_offer'           => array(
				'label'       => __( 'Affiliate Network Offer', 'gend-society' ),
				'description' => __( 'Displays a single affiliate network offer card with tracking link.', 'gend-society' ),
				'shows'       => array( __( 'Offer details, commission rate and share link', 'gend-society' ) ),
				'audience'    => $login,
			),
			'gdc_affnet_offers'          => array(
				'label'       => __( 'Affiliate Network Offers', 'gend-society' ),
				'description' => __( 'Browseable catalog of affiliate network offers.', 'gend-society' ),
				'shows'       => array( __( 'Filterable list of active offers', 'gend-society' ) ),
				'audience'    => $login,
			),
			'gdc_affnet_welcome'         => array(
				'label'       => __( 'Affiliate Network Welcome', 'gend-society' ),
				'description' => __( 'Onboarding welcome banner for new affiliate network partners.', 'gend-society' ),
				'shows'       => array( __( 'Welcome steps and quick-start links', 'gend-society' ) ),
				'audience'    => $login,
			),
			'psoo_vendor_dashboard'      => array(
				'label'       => __( 'Vendor Dashboard', 'gend-society' ),
				'description' => __( 'Full vendor and service provider dashboard with orders, tasks, analytics graphs and payouts.', 'gend-society' ),
				'shows'       => array( __( 'Active orders, deliverables, revenue graphs and messages', 'gend-society' ) ),
				'audience'    => $login,
				'template'    => 'page-project-vendor',
			),
			'psoo_dashboard'             => array(
				'label'       => __( 'Project Dashboard (Full)', 'gend-society' ),
				'description' => __( 'The complete project workspace with customizable sections, task boards and analytics graphs.', 'gend-society' ),
				'shows'       => array( __( 'Projects, tasks, milestones, team activity and performance charts', 'gend-society' ) ),
				'audience'    => $login,
				'template'    => 'page-team-dashboard',
			),
			'psoo_pm_group_projects'     => array(
				'label'       => __( 'Group Projects', 'gend-society' ),
				'description' => __( 'Project list and status cards scoped to a team or social group.', 'gend-society' ),
				'shows'       => array( __( 'Group project cards and progress bars', 'gend-society' ) ),
				'audience'    => $login,
			),
			'psoo_project_manager_groups' => array(
				'label'       => __( 'Project Manager Groups', 'gend-society' ),
				'description' => __( 'Directory of project teams and workspaces the member belongs to.', 'gend-society' ),
				'shows'       => array( __( 'Team cards, member counts and quick links', 'gend-society' ) ),
				'audience'    => $login,
			),
			'psoo_proposal_showcase'     => array(
				'label'       => __( 'Proposal Showcase', 'gend-society' ),
				'description' => __( 'Displays client proposals, scopes and approval actions.', 'gend-society' ),
				'shows'       => array( __( 'Proposal cards, pricing and approve/decline actions', 'gend-society' ) ),
				'audience'    => $login,
			),
			'psoo_member_task_checkout'  => array(
				'label'       => __( 'Member Task Checkout', 'gend-society' ),
				'description' => __( 'Checkout widget for purchasing or funding project tasks.', 'gend-society' ),
				'shows'       => array( __( 'Task selection, credit balance and checkout form', 'gend-society' ) ),
				'audience'    => $login,
			),
			'psoo_group_directory'       => array(
				'label'       => __( 'Project Group Directory', 'gend-society' ),
				'description' => __( 'Searchable directory of public and member project groups.', 'gend-society' ),
				'shows'       => array( __( 'Searchable group grid with join buttons', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'task_balance_checkout'      => array(
				'label'       => __( 'Task Balance Checkout', 'gend-society' ),
				'description' => __( 'Top-up and checkout form for Service Credits.', 'gend-society' ),
				'shows'       => array( __( 'Credit packages and instant checkout', 'gend-society' ) ),
				'audience'    => $login,
			),
			'project_consultant_calculator' => array(
				'label'       => __( 'Consultant Calculator', 'gend-society' ),
				'description' => __( 'Interactive project scope and consultant rate estimator.', 'gend-society' ),
				'shows'       => array( __( 'Scope inputs and estimated cost/timeline', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'em_careers'                 => array(
				'label'       => __( 'Job Listings', 'gend-society' ),
				'description' => __( 'Open roles and career opportunities with filterable listings.', 'gend-society' ),
				'shows'       => array( __( 'Job cards, filters and apply buttons', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
				'template'    => 'page-jobs',
			),
			'em_application_status'      => array(
				'label'       => __( 'Application Status', 'gend-society' ),
				'description' => __( 'Tracks the member’s submitted job applications.', 'gend-society' ),
				'shows'       => array( __( 'Application list and current review stage', 'gend-society' ) ),
				'audience'    => $login,
			),
			'gend_bookings'              => array(
				'label'       => __( 'Bookings', 'gend-society' ),
				'description' => __( 'Calendar and booking manager for appointments and sessions.', 'gend-society' ),
				'shows'       => array( __( 'Upcoming bookings and scheduling calendar', 'gend-society' ) ),
				'audience'    => $login,
			),
			'gend_my_tickets'            => array(
				'label'       => __( 'My Support Tickets', 'gend-society' ),
				'description' => __( 'Member support ticket list and reply thread.', 'gend-society' ),
				'shows'       => array( __( 'Open/closed tickets and new ticket form', 'gend-society' ) ),
				'audience'    => $login,
			),
			'gend_retainer_page'         => array(
				'label'       => __( 'Retainer Workspace', 'gend-society' ),
				'description' => __( 'Client retainer hours, deliverables and billing overview.', 'gend-society' ),
				'shows'       => array( __( 'Retainer balance, usage log and invoices', 'gend-society' ) ),
				'audience'    => $login,
			),
			'gend_retainer_plans'        => array(
				'label'       => __( 'Retainer Plans', 'gend-society' ),
				'description' => __( 'Pricing and tier comparison for monthly retainers.', 'gend-society' ),
				'shows'       => array( __( 'Retainer tier cards and sign-up buttons', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'gend_task_credit_rate'      => array(
				'label'       => __( 'Service Credit Rate', 'gend-society' ),
				'description' => __( 'Displays current Service Credit conversion rates.', 'gend-society' ),
				'shows'       => array( __( 'Credit-to-currency rate table', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'gend_wallet'                => array(
				'label'       => __( 'Full Wallet Dashboard', 'gend-society' ),
				'description' => __( 'The member’s complete wallet dashboard with all point cards, balances, transfers and history.', 'gend-society' ),
				'shows'       => array( __( 'Point balance cards, exchange, transfers and ledger history', 'gend-society' ) ),
				'audience'    => $login,
				'template'    => 'page-wallet',
			),
			'psoo_wallet_dashboard'      => array(
				'label'       => __( 'Points Wallet Dashboard', 'gend-society' ),
				'description' => __( 'Project and service points wallet with escrow, payouts and balances.', 'gend-society' ),
				'shows'       => array( __( 'Wallet balance cards, escrow and payout actions', 'gend-society' ) ),
				'audience'    => $login,
				'template'    => 'page-wallet-points',
			),
			'mycred_my_balance'          => array(
				'label'       => __( 'My Balance Card', 'gend-society' ),
				'description' => __( 'Single point-type balance card for the logged-in member.', 'gend-society' ),
				'shows'       => array( __( 'Current point balance for a specific point type', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_my_balance_converted' => array(
				'label'       => __( 'Converted Balance Card', 'gend-society' ),
				'description' => __( 'Shows the member’s point balance converted to currency value.', 'gend-society' ),
				'shows'       => array( __( 'Converted balance figure', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_total_balance'       => array(
				'label'       => __( 'Total Balance Card', 'gend-society' ),
				'description' => __( 'Combined balance across multiple point types.', 'gend-society' ),
				'shows'       => array( __( 'Aggregated point balance', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_history'             => array(
				'label'       => __( 'Points Ledger History', 'gend-society' ),
				'description' => __( 'Chronological log of points earned, spent and transferred.', 'gend-society' ),
				'shows'       => array( __( 'Filterable points transaction table', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_transfer'            => array(
				'label'       => __( 'Transfer Points', 'gend-society' ),
				'description' => __( 'Form allowing members to send points to another user.', 'gend-society' ),
				'shows'       => array( __( 'Recipient selector, amount input and transfer button', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_send'                => array(
				'label'       => __( 'Quick Send Points', 'gend-society' ),
				'description' => __( 'One-click button to tip or send points to a recipient.', 'gend-society' ),
				'shows'       => array( __( 'Action button to send preset points', 'gend-society' ) ),
				'audience'    => $login,
			),
			'point_exchange_list'        => array(
				'label'       => __( 'Point Exchange List', 'gend-society' ),
				'description' => __( 'Interactive point-to-point exchange rates and swap controls.', 'gend-society' ),
				'shows'       => array( __( 'Exchangeable point pairs and swap form', 'gend-society' ) ),
				'audience'    => $login,
			),
			'transferable_points_list'   => array(
				'label'       => __( 'Transferable Points List', 'gend-society' ),
				'description' => __( 'Lists all point types eligible for member-to-member transfers.', 'gend-society' ),
				'shows'       => array( __( 'Point cards with transfer limits and balances', 'gend-society' ) ),
				'audience'    => $login,
			),
			'withdrawable_point_types'   => array(
				'label'       => __( 'Withdrawable Point Types', 'gend-society' ),
				'description' => __( 'Lists point types eligible for cashout or withdrawal.', 'gend-society' ),
				'shows'       => array( __( 'Withdrawable balances and payout buttons', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_buy'                 => array(
				'label'       => __( 'Buy Points Button', 'gend-society' ),
				'description' => __( 'Quick purchase button for buying a point package.', 'gend-society' ),
				'shows'       => array( __( 'Buy points CTA button', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_buy_form'            => array(
				'label'       => __( 'Buy Points Form', 'gend-society' ),
				'description' => __( 'Interactive form to purchase points with payment gateway selection.', 'gend-society' ),
				'shows'       => array( __( 'Amount selector and checkout button', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_cashcred'            => array(
				'label'       => __( 'Cashout Request', 'gend-society' ),
				'description' => __( 'Member withdrawal request form and payout history.', 'gend-society' ),
				'shows'       => array( __( 'Withdrawal form, gateway selector and status log', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_give'                => array(
				'label'       => __( 'Reward Trigger', 'gend-society' ),
				'description' => __( 'Awards points automatically when viewed or triggered.', 'gend-society' ),
				'shows'       => array( __( 'Confirmation message when points are awarded', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_load_coupon'         => array(
				'label'       => __( 'Redeem Coupon', 'gend-society' ),
				'description' => __( 'Coupon code redemption box for claiming bonus points.', 'gend-society' ),
				'shows'       => array( __( 'Coupon input field and redeem button', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_leaderboard'         => array(
				'label'       => __( 'Points Leaderboard', 'gend-society' ),
				'description' => __( 'Ranked leaderboard of top members by point balance.', 'gend-society' ),
				'shows'       => array( __( 'Ranked member list with avatars and balances', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'mycred_leaderboard_position' => array(
				'label'       => __( 'My Leaderboard Position', 'gend-society' ),
				'description' => __( 'Shows the logged-in member’s current rank on the leaderboard.', 'gend-society' ),
				'shows'       => array( __( 'Current numeric rank badge', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_my_rank'             => array(
				'label'       => __( 'My Current Rank', 'gend-society' ),
				'description' => __( 'Displays the member’s current rank title and logo.', 'gend-society' ),
				'shows'       => array( __( 'Rank badge and title', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_my_ranks'            => array(
				'label'       => __( 'All My Ranks', 'gend-society' ),
				'description' => __( 'Displays the member’s ranks across every point type.', 'gend-society' ),
				'shows'       => array( __( 'Rank cards per point type', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_list_ranks'          => array(
				'label'       => __( 'Available Ranks', 'gend-society' ),
				'description' => __( 'Lists all ranks and point thresholds in the program.', 'gend-society' ),
				'shows'       => array( __( 'Rank tiers and requirements', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'mycred_rank_plus'           => array(
				'label'       => __( 'Rank Progress Card', 'gend-society' ),
				'description' => __( 'Enhanced rank card with progress bar toward the next tier.', 'gend-society' ),
				'shows'       => array( __( 'Current rank, progress bar and next tier goal', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_my_badges'           => array(
				'label'       => __( 'My Badges', 'gend-society' ),
				'description' => __( 'Grid of achievement badges earned by the member.', 'gend-society' ),
				'shows'       => array( __( 'Earned badge icons and levels', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_badges'              => array(
				'label'       => __( 'All Badges', 'gend-society' ),
				'description' => __( 'Catalog of all available achievement badges.', 'gend-society' ),
				'shows'       => array( __( 'Badge grid with unlock requirements', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'mycred_badges_list'         => array(
				'label'       => __( 'Badges List', 'gend-society' ),
				'description' => __( 'Compact list view of achievement badges.', 'gend-society' ),
				'shows'       => array( __( 'Badge list with descriptions', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'mycred_chart_circulation'   => array(
				'label'       => __( 'Points Circulation Chart', 'gend-society' ),
				'description' => __( 'Visualizes total points in circulation over time.', 'gend-society' ),
				'shows'       => array( __( 'Circulation analytics chart', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'mycred_chart_gain_loss'     => array(
				'label'       => __( 'Gain & Loss Chart', 'gend-society' ),
				'description' => __( 'Compares points earned vs. points spent.', 'gend-society' ),
				'shows'       => array( __( 'Gain/loss bar or line chart', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_chart_top_balances'  => array(
				'label'       => __( 'Top Balances Chart', 'gend-society' ),
				'description' => __( 'Chart showing top member point balances.', 'gend-society' ),
				'shows'       => array( __( 'Top balances bar chart', 'gend-society' ) ),
				'audience'    => __( 'Visitors and logged-in members.', 'gend-society' ),
			),
			'mycred_chart_balance_history' => array(
				'label'       => __( 'Balance History Chart', 'gend-society' ),
				'description' => __( 'Line chart of the member’s point balance over time.', 'gend-society' ),
				'shows'       => array( __( 'Personal balance history graph', 'gend-society' ) ),
				'audience'    => $login,
			),
			'mycred_referral_stats'      => array(
				'label'       => __( 'Referral Points Stats', 'gend-society' ),
				'description' => __( 'Shows points earned from member referrals.', 'gend-society' ),
				'shows'       => array( __( 'Referral sign-ups and point rewards', 'gend-society' ) ),
				'audience'    => $login,
			),
			'view_member_point_types'    => array(
				'label'       => __( 'Member Point Cards', 'gend-society' ),
				'description' => __( 'Displays individual point-type cards for the member.', 'gend-society' ),
				'shows'       => array( __( 'Modular point cards per currency/token', 'gend-society' ) ),
				'audience'    => $login,
			),
		)
	);
}

/**
 * Studio items for the shortcodes that exist on this site.
 *
 * @param string[] $tags Shortcode tags, in order.
 * @return array[]
 */
function gend_society_studio_shortcode_items( array $tags ) {
	$info  = gend_society_studio_shortcodes();
	$items = array();
	foreach ( $tags as $tag ) {
		if ( ! shortcode_exists( $tag ) ) {
			continue;
		}
		// Named after its GenD block when it has one (the address bar never shows a plugin's own name).
		$block   = function_exists( 'gend_society_lb_block_for_tag' ) ? gend_society_lb_block_for_tag( $tag ) : '';
		$items[] = array(
			'id'    => $block ? preg_replace( '#^gend-society/(live-)?#', '', $block ) : 'sc-' . str_replace( '_', '-', $tag ),
			'label' => isset( $info[ $tag ]['label'] ) ? $info[ $tag ]['label'] : $tag,
			'kind'  => 'panel',
			'panel' => 'shortcode',
			'tag'   => $tag,
		);
	}
	return $items;
}

/**
 * Details read from a shortcode's code: doc comment, attributes, source.
 *
 * @param string $tag Shortcode tag.
 * @return array
 */
function gend_society_studio_shortcode_code_info( $tag ) {
	global $shortcode_tags;
	$out = array(
		'doc'        => '',
		'attributes' => array(),
		'source'     => '',
	);
	if ( empty( $shortcode_tags[ $tag ] ) ) {
		return $out;
	}
	$handler = $shortcode_tags[ $tag ];
	try {
		if ( is_array( $handler ) ) {
			$ref = new ReflectionMethod( $handler[0], $handler[1] );
		} elseif ( is_string( $handler ) && function_exists( $handler ) ) {
			$ref = new ReflectionFunction( $handler );
		} elseif ( $handler instanceof Closure ) {
			$ref = new ReflectionFunction( $handler );
		} else {
			return $out;
		}
	} catch ( ReflectionException $e ) {
		return $out;
	}
	$file = (string) $ref->getFileName();
	if ( '' === $file || ! is_readable( $file ) ) {
		return $out;
	}
	$out['source'] = ltrim( str_replace( wp_normalize_path( WP_PLUGIN_DIR ), '', wp_normalize_path( $file ) ), '/' ) . ':' . $ref->getStartLine();
	$doc           = (string) $ref->getDocComment();
	if ( '' !== $doc ) {
		$doc        = trim( preg_replace( '#^\s*(/\*\*|\*/|\*)\s?#m', '', $doc ) );
		$out['doc'] = trim( (string) preg_replace( '#\[[a-z0-9_]+\]\s*-?\s*#', '', strtok( $doc, "\n" ) ) );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local plugin file for its shortcode attributes.
	$lines = explode( "\n", (string) file_get_contents( $file ) );
	$body  = implode( "\n", array_slice( $lines, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1 ) );
	if ( preg_match( '#shortcode_atts\s*\(\s*(?:array\s*\(|\[)(.*?)(?:\)|\])\s*,#s', $body, $m ) && preg_match_all( '#[\'"]([a-z0-9_-]+)[\'"]\s*=>\s*([^,\n]+)#i', $m[1], $pairs, PREG_SET_ORDER ) ) {
		foreach ( $pairs as $pair ) {
			$out['attributes'][] = array(
				'name'    => $pair[1],
				'default' => trim( trim( $pair[2] ), '\'"' ),
			);
		}
	}
	return $out;
}

add_action( 'admin_enqueue_scripts', 'gend_society_studio_enqueue' );
/**
 * Loads the studio app on its page.
 *
 * @param string $hook Admin page hook.
 */
function gend_society_studio_enqueue( $hook ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page routing.
	if ( ! isset( $_GET['page'] ) || GEND_SOCIETY_STUDIO_PAGE !== $_GET['page'] ) {
		return;
	}
	unset( $hook );
	wp_enqueue_media();
	$css = 'assets/design-studio.css';
	$js  = 'assets/design-studio.js';
	wp_enqueue_style( 'gs-design-studio', GEND_SOCIETY_URL . $css, array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $css ) );
	$deps = array( 'wp-api-fetch', 'wp-i18n', 'wp-url' );
	if ( function_exists( 'gend_society_sp_rest_state' ) ) {
		// Social › Group / Profile Pages builder.
		wp_enqueue_style( 'gs-social-pages', GEND_SOCIETY_URL . 'assets/social-pages.css', array( 'gs-design-studio' ), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/social-pages.css' ) );
		wp_enqueue_script( 'gs-social-pages', GEND_SOCIETY_URL . 'assets/social-pages.js', array( 'wp-api-fetch', 'wp-i18n' ), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/social-pages.js' ), true );
		wp_set_script_translations( 'gs-social-pages', 'gend-society' );
		$deps[] = 'gs-social-pages';
	}
	if ( function_exists( 'gend_society_dp_areas' ) ) {
		// Wallet / Projects / My Account panels in the Group/Profile Pages style (inc/dashboard-pages.php).
		if ( ! wp_style_is( 'gs-social-pages', 'enqueued' ) ) {
			wp_enqueue_style( 'gs-social-pages', GEND_SOCIETY_URL . 'assets/social-pages.css', array( 'gs-design-studio' ), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/social-pages.css' ) );
		}
		wp_enqueue_script( 'gs-dashboard-pages', GEND_SOCIETY_URL . 'assets/dashboard-pages.js', array( 'wp-i18n' ), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/dashboard-pages.js' ), true );
		wp_set_script_translations( 'gs-dashboard-pages', 'gend-society' );
		$deps[] = 'gs-dashboard-pages';
	}
	if ( function_exists( 'gend_society_bk_get' ) ) {
		// Branding › Voice & Tone, App Styling, Cast Members (inc/brand-kit.php).
		wp_enqueue_style( 'gs-brand-kit-demo', GEND_SOCIETY_URL . 'assets/brand-kit-demo.css', array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/brand-kit-demo.css' ) );
		wp_enqueue_style( 'gs-brand-kit', GEND_SOCIETY_URL . 'assets/brand-kit.css', array( 'gs-design-studio' ), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/brand-kit.css' ) );
		wp_enqueue_script( 'gs-brand-kit', GEND_SOCIETY_URL . 'assets/brand-kit.js', array( 'wp-api-fetch', 'wp-i18n' ), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/brand-kit.js' ), true );
		wp_set_script_translations( 'gs-brand-kit', 'gend-society' );
		$deps[] = 'gs-brand-kit';
	}
	wp_enqueue_script( 'gs-design-studio', GEND_SOCIETY_URL . $js, $deps, GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $js ), true );
	wp_set_script_translations( 'gs-design-studio', 'gend-society' );

	$theme      = wp_get_theme();
	$sections   = gend_society_studio_sections();
	$gs_post_id = class_exists( 'WP_Theme_JSON_Resolver' ) ? WP_Theme_JSON_Resolver::get_user_global_styles_post_id() : 0;

	// Preload the boot requests (the block editor pattern): the studio renders without
	// waiting on 6-8 REST round trips. Paths match assets/design-studio.js exactly; each
	// response runs the route's own permission check for the current user.
	$fields  = 'id,slug,title,description,source,origin,has_theme_file,is_custom,modified,plugin,theme,type,area';
	$sheet   = rawurlencode( get_stylesheet() );
	$preload = array(
		'/wp/v2/templates?context=edit&per_page=100&_fields=' . $fields,
		'/wp/v2/template-parts?context=edit&per_page=100&_fields=' . $fields,
		'/wp/v2/settings',
	);
	if ( $gs_post_id ) {
		$preload[] = '/wp/v2/global-styles/' . (int) $gs_post_id . '?context=edit';
		$preload[] = '/wp/v2/global-styles/themes/' . $sheet . '?context=edit';
		$preload[] = '/wp/v2/global-styles/themes/' . $sheet . '/variations?context=edit';
	}
	if ( current_user_can( 'manage_options' ) ) {
		foreach ( array_unique( array_filter( array( (int) get_option( 'site_logo' ), (int) get_option( 'site_logo_dark' ), (int) get_option( 'site_icon' ) ) ) ) as $media_id ) {
			$preload[] = '/wp/v2/media/' . $media_id . '?_fields=id,source_url,media_details,alt_text';
		}
	}
	$preloaded = array_reduce( $preload, 'rest_preload_api_request', array() );
	if ( $preloaded ) {
		wp_add_inline_script( 'wp-api-fetch', sprintf( 'wp.apiFetch.use( wp.apiFetch.createPreloadingMiddleware( %s ) );', wp_json_encode( $preloaded ) ), 'after' );
	}

	wp_localize_script(
		'gs-design-studio',
		'gsStudio',
		array(
			'sections'       => $sections,
			'isBlockTheme'   => wp_is_block_theme(),
			'stylesheet'     => get_stylesheet(),
			'themeName'      => $theme->get( 'Name' ),
			'globalStylesId' => (int) $gs_post_id,
			'siteEditorUrl'  => admin_url( 'site-editor.php' ),
			'themesUrl'      => admin_url( 'themes.php' ),
			'dashboardUrl'   => admin_url( 'index.php' ),
			'pluginsUrl'     => admin_url( 'plugins.php' ),
			'homeUrl'        => home_url( '/' ),
			'themeUrl'       => get_stylesheet_directory_uri(),
			'specimenUrl'    => add_query_arg( 'gs_studio_specimen', '1', home_url( '/' ) ),
			'siteTitle'      => get_bloginfo( 'name' ),
			'restPreview'    => 'gend-society/v1/studio/preview-css',
		)
	);
}

add_filter( 'admin_body_class', 'gend_society_studio_body_class' );
/**
 * Body classes for the studio page and for screens embedded in it.
 *
 * @param string $classes Space-separated classes.
 * @return string
 */
function gend_society_studio_body_class( $classes ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- page routing.
	if ( isset( $_GET['page'] ) && GEND_SOCIETY_STUDIO_PAGE === $_GET['page'] ) {
		$classes .= ' gs-studio-page';
	}
	if ( gend_society_studio_is_embed() ) {
		$classes .= ' gs-studio-embed';
	}
	return $classes;
}

add_action( 'enqueue_block_assets', 'gend_society_studio_embed_canvas_css' );
/**
 * In a studio editor, the canvas around the page or part is dark like the
 * studio (core's default is light grey, which showed around headers and footers).
 */
function gend_society_studio_embed_canvas_css() {
	if ( ! is_admin() || ! gend_society_studio_is_embed() ) {
		return;
	}
	wp_register_style( 'gend-society-studio-canvas', false, array(), GEND_SOCIETY_VERSION );
	wp_enqueue_style( 'gend-society-studio-canvas' );
	wp_add_inline_style( 'gend-society-studio-canvas', 'html.block-editor-iframe__html{background:#0b0e14}' );
}

add_action( 'enqueue_block_assets', 'gend_society_studio_menu_canvas_css' );
/**
 * A menu edited on its own sits straight on the site background, without the
 * header that gives it its colours there. When the site's text colour can't be
 * read on its background (dark background, default dark text), the menu shows
 * in a colour that can.
 */
function gend_society_studio_menu_canvas_css() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$p = isset( $_GET['p'] ) ? sanitize_text_field( wp_unslash( $_GET['p'] ) ) : '';
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	$type = isset( $_GET['postType'] ) ? sanitize_key( wp_unslash( $_GET['postType'] ) ) : '';
	if ( ! is_admin() || ( 0 !== strpos( $p, '/wp_navigation/' ) && 'wp_navigation' !== $type ) || ! function_exists( 'wp_get_global_styles' ) ) {
		return;
	}
	$bg   = gend_society_studio_rgb( wp_get_global_styles( array( 'color', 'background' ) ) );
	$text = gend_society_studio_rgb( wp_get_global_styles( array( 'color', 'text' ) ) );
	if ( ! $bg || ! $text || gend_society_studio_contrast( $bg, $text ) >= 3 ) {
		return;
	}
	$fix = gend_society_studio_contrast( $bg, array( 255, 255, 255 ) ) >= gend_society_studio_contrast( $bg, array( 17, 17, 17 ) ) ? '#f1f5f9' : '#111111';
	wp_register_style( 'gend-society-studio-menu-canvas', false, array(), GEND_SOCIETY_VERSION );
	wp_enqueue_style( 'gend-society-studio-menu-canvas' );
	wp_add_inline_style( 'gend-society-studio-menu-canvas', '.editor-styles-wrapper{color:' . $fix . '}' );
}

/**
 * A colour from global styles (hex, or a palette preset reference) as RGB.
 *
 * @param mixed $value Colour value.
 * @return int[]|null
 */
function gend_society_studio_rgb( $value ) {
	if ( ! is_string( $value ) ) {
		return null;
	}
	if ( preg_match( '/^var:preset\|color\|([a-z0-9-]+)$|var\(--wp--preset--color--([a-z0-9-]+)\)/i', $value, $m ) ) {
		$slug = '' !== $m[1] ? $m[1] : $m[2];
		$value = null;
		foreach ( (array) wp_get_global_settings( array( 'color', 'palette' ) ) as $origin ) {
			foreach ( (array) $origin as $c ) {
				if ( isset( $c['slug'], $c['color'] ) && $c['slug'] === $slug ) {
					$value = $c['color'];
				}
			}
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
	}
	$hex = ltrim( trim( $value ), '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	if ( ! preg_match( '/^[0-9a-f]{6}/i', $hex ) ) {
		return null;
	}
	return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
}

/**
 * WCAG contrast ratio of two RGB colours.
 *
 * @param int[] $a Colour.
 * @param int[] $b Colour.
 * @return float
 */
function gend_society_studio_contrast( $a, $b ) {
	$lum = function ( $c ) {
		$l = array_map(
			function ( $v ) {
				$v /= 255;
				return $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
			},
			$c
		);
		return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
	};
	$x = $lum( $a );
	$y = $lum( $b );
	return ( max( $x, $y ) + 0.05 ) / ( min( $x, $y ) + 0.05 );
}

add_action( 'admin_head', 'gend_society_studio_embed_css', 99 );
/**
 * Chromeless mode for screens shown inside the studio: hides the admin chrome
 * and, in the block editor, the button that leaves the canvas for core's own
 * navigation (the studio sidebar replaces it).
 */
function gend_society_studio_embed_css() {
	if ( ! gend_society_studio_is_embed() ) {
		return;
	}
	global $pagenow;
	if ( in_array( $pagenow, array( 'site-editor.php', 'post.php', 'post-new.php' ), true ) ) {
		$css = 'assets/design-studio-editor.css';
		echo '<link rel="stylesheet" id="gs-studio-editor-css" href="' . esc_url( GEND_SOCIETY_URL . $css . '?ver=' . GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $css ) ) . '">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- printed last so it overrides the editor's own late styles.
	}
	echo '<style id="gs-studio-embed-css">'
		. 'body.gs-studio-embed{--gs-header-h:0px!important}body.gs-studio-embed::before,body.gs-studio-embed::after{display:none!important}:root{background:#0b0e14!important}'
		. '#main-3d-header,.header-anchor-wrap,#wpadminbar,#adminmenumain,#wpfooter,aipa-widget,.gs-frontend-bar,.update-nag,.em-chat-widget,.em-chat-panel,#gm-cc,.gm-cc-open{display:none!important}'
		. 'html.wp-toolbar{padding-top:0!important}#wpcontent,#wpfooter{margin-left:0!important}#wpbody-content{padding-top:0!important}'
		// An embedded block editor fills its frame: only its canvas scrolls (two scrollbars otherwise). 2026-11-30.
		. 'html:has(body.gs-studio-embed.block-editor-page),body.gs-studio-embed.block-editor-page{overflow:hidden!important;height:100%!important}body.gs-studio-embed.block-editor-page .interface-interface-skeleton{top:0!important;left:0!important}'
		. 'body.gs-studio-embed .edit-site-layout__view-mode-toggle-container,body.gs-studio-embed .edit-site-site-hub__view-mode-toggle-container,body.gs-studio-embed .editor-header__back-button,body.gs-studio-embed .edit-site-layout__hub,body.gs-studio-embed .edit-post-fullscreen-mode-close{visibility:hidden!important;pointer-events:none!important}'
		. '</style>';
}

add_action( 'admin_enqueue_scripts', 'gend_society_studio_visual_editor_script', 99 );
/**
 * Every block editor opens in the visual editor. The studio's "Edit as HTML"
 * switches to the code editor, and WordPress saves that choice for all
 * editors (no blocks, empty settings sidebar), so it never carries over.
 */
function gend_society_studio_visual_editor_script() {
	foreach ( array( 'wp-edit-site', 'wp-edit-post' ) as $handle ) {
		if ( wp_script_is( $handle, 'enqueued' ) ) {
			wp_add_inline_script( $handle, 'wp.domReady(function(){try{if(wp.data.select("core/preferences").get("core","editorMode")==="text"){wp.data.dispatch("core/preferences").set("core","editorMode","visual");}}catch(e){}});' );
		}
	}
}

add_action( 'admin_enqueue_scripts', 'gend_society_studio_embed_editor_script' );
/**
 * In the embedded block editor, skip core's "Edit your site" welcome popup:
 * the studio is the guided entry point. Same effect as clicking "Get started".
 */
function gend_society_studio_embed_editor_script() {
	if ( ! gend_society_studio_is_embed() ) {
		return;
	}
	$editors = array(
		'wp-edit-site' => 'core/edit-site',
		'wp-edit-post' => 'core/edit-post',
	);
	foreach ( $editors as $handle => $scope ) {
		if ( ! wp_script_is( $handle, 'enqueued' ) ) {
			continue;
		}
		wp_add_inline_script(
			$handle,
			// Also turn off Spotlight mode (dims every block but the selected one, so a one-block
			// header looked faded) and distraction-free mode: the studio gives the editor its own frame.
			'wp.domReady(function(){try{var p=wp.data.dispatch("core/preferences"),g=wp.data.select("core/preferences");["welcomeGuide","welcomeGuideTemplate","welcomeGuidePage"].forEach(function(k){if(g.get("' . $scope . '",k)!==false){p.set("' . $scope . '",k,false);}});["focusMode","distractionFree"].forEach(function(k){if(g.get("core",k)){p.set("core",k,false);}});}catch(e){}});'
		);
	}
}

/**
 * Keeps the embed flag on links and redirects inside an embedded admin screen.
 */
add_filter(
	'wp_redirect',
	function ( $location ) {
		if ( gend_society_studio_is_embed() && is_string( $location ) && 0 === strpos( $location, admin_url() ) ) {
			$location = add_query_arg( 'gs_studio_embed', '1', $location );
		}
		return $location;
	}
);

add_action( 'rest_api_init', 'gend_society_studio_register_rest' );
/**
 * REST: compiles an unsaved global styles draft into CSS for the live preview.
 */
function gend_society_studio_register_rest() {
	register_rest_route(
		'gend-society/v1',
		'/studio/shortcode',
		array(
			'methods'             => 'GET',
			'callback'            => 'gend_society_studio_rest_shortcode',
			'permission_callback' => function () {
				return current_user_can( 'edit_theme_options' );
			},
		)
	);
	register_rest_route(
		'gend-society/v1',
		'/studio/preview-css',
		array(
			'methods'             => 'POST',
			'callback'            => 'gend_society_studio_rest_preview_css',
			'permission_callback' => function () {
				return current_user_can( 'edit_theme_options' );
			},
		)
	);
	register_rest_route(
		'gend-society/v1',
		'/studio/wc-account-endpoints',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'gend_society_studio_rest_wc_endpoints_get',
				'permission_callback' => function () {
					return current_user_can( 'edit_theme_options' );
				},
			),
			array(
				'methods'             => 'POST',
				'callback'            => 'gend_society_studio_rest_wc_endpoints_post',
				'permission_callback' => function () {
					return current_user_can( 'edit_theme_options' );
				},
			),
		)
	);
}

/**
 * Option key mapping WooCommerce My Account endpoints to custom visual-editor page IDs.
 */
const GEND_SOCIETY_WC_ENDPOINT_PAGES_OPT = 'gend_society_wc_endpoint_pages';

/**
 * Returns all WooCommerce My Account menu pages and their visual-editor page status.
 *
 * @return WP_REST_Response
 */
function gend_society_studio_rest_wc_endpoints_get() {
	$items = function_exists( 'gend_society_scx_wc_menu_items' ) ? gend_society_scx_wc_menu_items() : array();
	$saved = (array) get_option( GEND_SOCIETY_WC_ENDPOINT_PAGES_OPT, array() );
	$list  = array();
	foreach ( $items as $ep => $label ) {
		$pid        = isset( $saved[ $ep ] ) ? absint( $saved[ $ep ] ) : 0;
		$post       = $pid ? get_post( $pid ) : null;
		$customized = $post && 'page' === $post->post_type && 'trash' !== $post->post_status;
		if ( ! $customized ) {
			$pid = 0;
		}
		$list[] = array(
			'endpoint'   => $ep,
			'label'      => wp_strip_all_tags( (string) $label ),
			'canEdit'    => ( 'customer-logout' !== $ep ),
			'pageId'     => $pid,
			'customized' => $customized,
			'editUrl'    => $customized ? admin_url( 'post.php?post=' . (int) $pid . '&action=edit&gs_studio_embed=1' ) : '',
		);
	}
	$wc_id   = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'myaccount' ) : 0;
	$wc_post = $wc_id > 0 ? get_post( $wc_id ) : null;
	return rest_ensure_response(
		array(
			'endpoints'     => $list,
			'wcPageId'      => $wc_post ? $wc_id : 0,
			'wcPageEditUrl' => $wc_post ? admin_url( 'post.php?post=' . (int) $wc_id . '&action=edit&gs_studio_embed=1' ) : '',
		)
	);
}

/**
 * Creates/opens or resets a visual-editor page for a WooCommerce My Account endpoint.
 *
 * @param WP_REST_Request $request Request with action (create|reset), endpoint, label.
 * @return WP_REST_Response|WP_Error
 */
function gend_society_studio_rest_wc_endpoints_post( WP_REST_Request $request ) {
	$action = sanitize_key( (string) $request->get_param( 'action' ) );
	$ep     = sanitize_key( (string) $request->get_param( 'endpoint' ) );
	$label  = sanitize_text_field( (string) $request->get_param( 'label' ) );
	if ( '' === $ep || 'customer-logout' === $ep ) {
		return new WP_Error( 'gs_wc_ep', __( 'Invalid My Account endpoint.', 'gend-society' ), array( 'status' => 400 ) );
	}
	$saved = (array) get_option( GEND_SOCIETY_WC_ENDPOINT_PAGES_OPT, array() );
	if ( 'reset' === $action ) {
		$pid = isset( $saved[ $ep ] ) ? absint( $saved[ $ep ] ) : 0;
		unset( $saved[ $ep ] );
		update_option( GEND_SOCIETY_WC_ENDPOINT_PAGES_OPT, $saved, false );
		if ( $pid && get_post_meta( $pid, '_gs_wc_endpoint', true ) === $ep ) {
			wp_trash_post( $pid );
		}
		return rest_ensure_response( array( 'ok' => true, 'endpoint' => $ep ) );
	}

	$pid  = isset( $saved[ $ep ] ) ? absint( $saved[ $ep ] ) : 0;
	$post = $pid ? get_post( $pid ) : null;
	if ( ! $post || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
		$title   = sprintf( /* translators: %s: My Account menu label */ __( 'My Account: %s', 'gend-society' ), $label ? $label : ucfirst( $ep ) );
		$content = gend_society_studio_wc_endpoint_default_content( $ep, $label );
		$pid     = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => $content,
			),
			true
		);
		if ( is_wp_error( $pid ) ) {
			return $pid;
		}
		update_post_meta( $pid, '_gs_wc_endpoint', $ep );
		$saved[ $ep ] = (int) $pid;
		update_option( GEND_SOCIETY_WC_ENDPOINT_PAGES_OPT, $saved, false );
	}
	return rest_ensure_response(
		array(
			'ok'       => true,
			'endpoint' => $ep,
			'pageId'   => (int) $pid,
			'editUrl'  => admin_url( 'post.php?post=' . (int) $pid . '&action=edit&gs_studio_embed=1' ),
		)
	);
}

/**
 * Builds an editable visual-editor block layout for a WooCommerce My Account endpoint page.
 *
 * @param string $ep    Endpoint slug.
 * @param string $label Human-readable menu label.
 * @return string
 */
function gend_society_studio_wc_endpoint_default_content( $ep, $label ) {
	$heading = $label ? $label : ucwords( str_replace( '-', ' ', $ep ) );
	$subtitles = array(
		'dashboard'       => __( 'Overview of your account activity, invoices, downloads, and active assets.', 'gend-society' ),
		'wallet'          => __( 'Manage your wallet balance, store credits, and transaction history.', 'gend-society' ),
		'orders'          => __( 'View your recent orders, track status, and download order invoices.', 'gend-society' ),
		'memberships'     => __( 'Review your active memberships, benefits, and renewal details.', 'gend-society' ),
		'subscriptions'   => __( 'Manage recurring subscriptions, billing cycles, and plan changes.', 'gend-society' ),
		'downloads'       => __( 'Access your purchased digital downloads and license keys.', 'gend-society' ),
		'edit-address'    => __( 'Update your billing and shipping addresses.', 'gend-society' ),
		'payment-methods' => __( 'Manage your saved payment methods and default card.', 'gend-society' ),
		'edit-account'    => __( 'Update your display name, email address, and password.', 'gend-society' ),
		'earnings'        => __( 'Track your affiliate commissions, referrals, and payouts.', 'gend-society' ),
	);
	$subtitle = isset( $subtitles[ $ep ] ) ? $subtitles[ $ep ] : __( 'Customize this My Account section using the visual editor.', 'gend-society' );
	$widget   = '[woocommerce_my_account endpoint="' . esc_attr( $ep ) . '"]';
	if ( 'wallet' === $ep && shortcode_exists( 'gend_wallet' ) ) {
		$widget = '[gend_wallet]';
	} elseif ( 'earnings' === $ep && shortcode_exists( 'affiliate_earnings' ) ) {
		$widget = '[affiliate_earnings]';
	}
	// Builder HTML: each nav pill = individual data-gsb-kind="button" widget (individually selectable/styleable).
	// Endpoint content = data-gsb-kind="live" widget so inspector shows "Account Block Style" panel.
	$nav_items = array(
		'dashboard' => 'Dashboard', 'wallet' => 'Wallet', 'orders' => 'Orders',
		'downloads' => 'Downloads', 'edit-address' => 'Addresses', 'edit-account' => 'Account Details',
		'payment-methods' => 'Payment Methods', 'customer-logout' => 'Log out',
	);
	$pill_widgets = '';
	foreach ( $nav_items as $nav_ep => $nav_label ) {
		$is_active = ( $nav_ep === $ep );
		if ( $is_active ) {
			$pill_style = 'display:inline-flex;align-items:center;padding:var(--gam-pad-y,8px) var(--gam-pad-x,16px);border-radius:var(--gam-radius,999px);background:var(--gam-active-bg,rgba(182,8,201,.22));border:1px solid var(--gam-active-border,rgba(225,0,255,.5));color:var(--gam-active-color,#fff);text-decoration:none;font:600 13px/1.2 Inter,system-ui,sans-serif;white-space:nowrap;cursor:pointer;';
		} else {
			$pill_style = 'display:inline-flex;align-items:center;padding:var(--gam-pad-y,8px) var(--gam-pad-x,16px);border-radius:var(--gam-radius,999px);background:var(--gam-bg,rgba(255,255,255,.06));border:1px solid var(--gam-border,rgba(255,255,255,.12));color:var(--gam-color,#e2e8f0);text-decoration:none;font:500 13px/1.2 Inter,system-ui,sans-serif;white-space:nowrap;cursor:pointer;';
		}
		$pill_widgets .= '<a data-gsb="widget" data-gsb-kind="button" class="gsb-btn' . ( $is_active ? ' gsb-btn--primary' : '' ) . '" href="#' . esc_attr( $nav_ep ) . '" style="' . $pill_style . '">' . esc_html( $nav_label ) . '</a>';
	}
	// Live widget for endpoint content — renders live preview and shows Account Block Style inspector.
	// Keep double quotes unescaped (do not use esc_html) so WordPress shortcode_parse_atts() parses endpoint="...".
	$sc_safe = str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), $widget );
	$sc_html = '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( ucwords( str_replace( '-', ' ', $ep ) ) ) . '"><div class="gsb-live-src">' . $sc_safe . '</div></div>';
	return implode( "\n", array(
		'<section data-gsb="section" data-gsb-host class="gsb-section alignfull" style="padding: 32px 28px; gap: 20px;">',
		'<div data-gsb="container" class="gsb-c" style="flex-direction:row;flex-wrap:wrap;gap:var(--gam-gap,8px);padding:0;align-items:center;">',
		$pill_widgets,
		'</div>',
		'<div data-gsb="container" class="gsb-c gsb-card" style="border-radius:16px;border:1px solid rgba(255,255,255,0.12);background:rgba(255,255,255,0.04);padding:24px 28px;gap:10px;">',
		'<h2 style="margin:0;">' . esc_html( $heading ) . '</h2>',
		'<p style="margin:0;opacity:.75;">' . esc_html( $subtitle ) . '</p>',
		'</div>',
		'<div data-gsb="container" class="gsb-c" style="border-radius:16px;border:1px solid rgba(255,255,255,0.10);background:rgba(255,255,255,0.02);padding:24px 28px;">',
		$sc_html,
		'</div>',
		'<div data-gsb="container" class="gsb-c" style="border-radius:14px;border:1px solid rgba(255,255,255,0.08);background:rgba(255,255,255,0.02);padding:18px 24px;">',
		'<p style="margin:0;">Questions or concerns? Contact our support team anytime.</p>',
		'</div>',
		'</section>',
	) );
}

add_filter( 'pre_do_shortcode_tag', 'gend_society_studio_wc_endpoint_shortcode', 10, 3 );
/**
 * Supports [woocommerce_my_account endpoint="..."] for building individual My Account pages in the visual editor.
 *
 * @param false|string $output Shortcode output.
 * @param string       $tag    Shortcode tag.
 * @param array|string $attr   Shortcode attributes.
 * @return false|string
 */
function gend_society_studio_wc_endpoint_shortcode( $output, $tag, $attr ) {
	if ( 'woocommerce_my_account' !== $tag || ! is_array( $attr ) || empty( $attr['endpoint'] ) || ! function_exists( 'WC' ) ) {
		return $output;
	}
	$ep = sanitize_key( (string) $attr['endpoint'] );
	if ( '' === $ep || ! empty( $GLOBALS['gend_society_wc_sc_rendering'] ) ) {
		return $output;
	}
	if ( wp_style_is( 'woocommerce-general', 'registered' ) ) {
		wp_enqueue_style( 'woocommerce-general' );
	}
	if ( wp_style_is( 'woocommerce-layout', 'registered' ) ) {
		wp_enqueue_style( 'woocommerce-layout' );
	}
	if ( ! is_user_logged_in() ) {
		ob_start();
		wc_get_template( 'myaccount/form-login.php' );
		return '<div class="woocommerce">' . ob_get_clean() . '</div>';
	}
	$GLOBALS['gend_society_wc_sc_rendering'] = $ep;
	ob_start();
	if ( 'dashboard' === $ep ) {
		if ( ! empty( $GLOBALS['gend_society_wc_ep_override'] ) && function_exists( 'gend_society_ad_home' ) && gend_society_ad_on() ) {
			// A designed dashboard: its live area holds the order counts, quick actions and recent orders too.
			echo gend_society_ad_home( wp_get_current_user(), false ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the function
		}
		if ( function_exists( 'gw_acct_account_dashboard_on' ) && gw_acct_account_dashboard_on() && shortcode_exists( 'gend_wallet' ) ) {
			$GLOBALS['gw_acct_first'] = 'invoices'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- read by the online-store plugin's account layout (its own name).
			echo '<div class="gw-acct-dash">' . do_shortcode( '[gend_wallet]' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			unset( $GLOBALS['gw_acct_first'] );
			do_action( 'woocommerce_account_dashboard' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook.
		} else {
			wc_get_template(
				'myaccount/dashboard.php',
				array(
					'current_user' => get_user_by( 'id', get_current_user_id() ),
				)
			);
		}
	} else {
		$arg = isset( $attr['order_id'] ) ? sanitize_text_field( (string) $attr['order_id'] ) : '';
		do_action( 'woocommerce_account_' . $ep . '_endpoint', $arg ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WooCommerce core endpoint hook.
	}
	$GLOBALS['gend_society_wc_sc_rendering'] = false;
	$ep_css = '<style>'
		. '.gend-ep-styled{color:var(--gae-text,inherit);width:100%;}'
		. '.gend-ep-styled table.shop_table{background:var(--gae-bg,rgba(255,255,255,.03))!important;border:1px solid var(--gae-border,rgba(255,255,255,.10))!important;border-radius:var(--gae-radius,14px)!important;border-collapse:separate!important;border-spacing:0!important;overflow:hidden;width:100%;margin:0!important;}'
		. '.gend-ep-styled table.shop_table th{color:var(--gae-accent,#e2e8f0)!important;border-bottom:1px solid var(--gae-border,rgba(255,255,255,.10))!important;padding:12px 16px!important;font-weight:600;font-size:12px;text-transform:uppercase;letter-spacing:.05em;background:rgba(255,255,255,.02)!important;}'
		. '.gend-ep-styled table.shop_table td{color:var(--gae-text,#e2e8f0)!important;border-bottom:1px solid var(--gae-border,rgba(255,255,255,.06))!important;padding:12px 16px!important;vertical-align:middle!important;}'
		. '.gend-ep-styled table.shop_table tr:last-child td{border-bottom:none!important;}'
		. '.gend-ep-styled table.shop_table_responsive tr td::before{color:var(--gae-accent,#a1a1aa)!important;font-weight:600!important;}'
		. '.gend-ep-styled .woocommerce-orders-table__cell-order-actions{display:flex;flex-wrap:wrap;gap:6px;align-items:center;justify-content:flex-end;}'
		. '.gend-ep-styled .woocommerce-Address,.gend-ep-styled .woocommerce-Message,.gend-ep-styled .woocommerce-info{background:var(--gae-bg,rgba(255,255,255,.03))!important;border:1px solid var(--gae-border,rgba(255,255,255,.10))!important;border-radius:var(--gae-radius,14px)!important;padding:16px 20px!important;}'
		// 2026-12-16 (a customer's My Account): the wallet's tab bar and dialogs inside a tab keep their own buttons (every tab was painted as the open one).
		. '.gend-ep-styled :is(.button,button,.woocommerce-Button):where(:not(.gw-acct *,.gw-amodal *)){display:inline-flex!important;align-items:center!important;justify-content:center!important;padding:8px 14px!important;font-size:12px!important;font-weight:600!important;line-height:1.2!important;background:var(--gae-btn-bg,var(--wp--preset--color--brand-primary,#b608c9))!important;color:var(--gae-btn-text,#fff)!important;border-radius:var(--gae-radius,10px)!important;border:none!important;text-decoration:none!important;cursor:pointer;margin:0!important;}'
		. '.gend-ep-styled a:not(.button){color:var(--gae-accent,inherit);}'
		. '</style>';
	return $ep_css . '<div class="woocommerce gend-ep-styled"><div class="woocommerce-MyAccount-content">' . ob_get_clean() . '</div></div>';
}

add_shortcode( 'gend_account_menu', 'gend_society_studio_wc_account_menu_shortcode' );
/**
 * Renders only the WooCommerce My Account navigation menu so it can be placed and styled anywhere.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function gend_society_studio_wc_account_menu_shortcode( $atts = array() ) {
	if ( ! function_exists( 'woocommerce_account_navigation' ) ) {
		return '';
	}
	$atts   = shortcode_atts( array( 'layout' => 'horizontal' ), $atts, 'gend_account_menu' );
	$layout = 'vertical' === $atts['layout'] ? 'vertical' : 'horizontal';
	ob_start();
	woocommerce_account_navigation();
	$nav = ob_get_clean();
	$css = '<style>.gend-glass-vault .gend-account-menu-wrap .woocommerce-MyAccount-navigation{display:block!important;}.gend-account-menu-wrap .woocommerce-MyAccount-navigation{width:100%!important;float:none!important;margin:0 0 16px!important;}.gend-account-menu-wrap[data-layout="horizontal"] .woocommerce-MyAccount-navigation ul{display:flex!important;flex-wrap:wrap!important;gap:var(--gam-gap,8px)!important;list-style:none!important;margin:0!important;padding:0!important;}.gend-account-menu-wrap[data-layout="horizontal"] .woocommerce-MyAccount-navigation li{margin:0!important;padding:0!important;list-style:none!important;}.gend-account-menu-wrap .woocommerce-MyAccount-navigation li a{display:inline-flex;align-items:center;padding:var(--gam-pad-y,8px) var(--gam-pad-x,16px);border-radius:var(--gam-radius,999px);background:var(--gam-bg,rgba(255,255,255,.06));border:1px solid var(--gam-border,rgba(255,255,255,.12));color:var(--gam-color,inherit)!important;text-decoration:none!important;transition:all .2s ease;}.gend-account-menu-wrap .woocommerce-MyAccount-navigation li.is-active a,.gend-account-menu-wrap .woocommerce-MyAccount-navigation li a:hover{background:var(--gam-active-bg,rgba(182,8,201,.22))!important;border-color:var(--gam-active-border,rgba(225,0,255,.5))!important;color:var(--gam-active-color,#fff)!important;}.gend-account-menu-wrap[data-layout="vertical"] .woocommerce-MyAccount-navigation ul{display:flex!important;flex-direction:column!important;gap:var(--gam-gap,6px)!important;list-style:none!important;margin:0!important;padding:0!important;}.gend-account-menu-wrap[data-layout="vertical"] .woocommerce-MyAccount-navigation li{margin:0!important;padding:0!important;list-style:none!important;}.gend-account-menu-wrap[data-layout="vertical"] .woocommerce-MyAccount-navigation li a{width:100%;border-radius:var(--gam-radius,12px);}</style>';
	return $css . '<div class="woocommerce gend-account-menu-wrap" data-layout="' . esc_attr( $layout ) . '">' . $nav . '</div>';
}

add_shortcode( 'gend_account_content', 'gend_society_studio_wc_account_content_shortcode' );
/**
 * Renders only the active WooCommerce My Account endpoint content (including custom visual-editor pages).
 *
 * @return string
 */
function gend_society_studio_wc_account_content_shortcode() {
	if ( ! function_exists( 'WC' ) ) {
		return '';
	}
	if ( ! is_user_logged_in() ) {
		ob_start();
		wc_get_template( 'myaccount/form-login.php' );
		return '<div class="woocommerce">' . ob_get_clean() . '</div>';
	}
	ob_start();
	do_action( 'woocommerce_account_content' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core hook.
	return '<div class="woocommerce gend-account-content-wrap"><div class="woocommerce-MyAccount-content">' . ob_get_clean() . '</div></div>';
}

add_action( 'woocommerce_account_content', 'gend_society_studio_wc_endpoint_override', 4 );
/**
 * Renders a custom visual-editor page when a WooCommerce My Account endpoint has been customized.
 */
function gend_society_studio_wc_endpoint_override() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- canvas flag check only.
	if ( is_admin() || ! empty( $_REQUEST['gsb_canvas'] ) || ! empty( $GLOBALS['gend_society_wc_ep_override'] ) || ! function_exists( 'WC' ) || ! WC()->query ) {
		return;
	}
	$ep = WC()->query->get_current_endpoint();
	if ( '' === $ep ) {
		$ep = 'dashboard';
	}
	$saved = (array) get_option( GEND_SOCIETY_WC_ENDPOINT_PAGES_OPT, array() );
	$pid   = isset( $saved[ $ep ] ) ? absint( $saved[ $ep ] ) : 0;
	if ( ! $pid ) {
		return;
	}
	$post = get_post( $pid );
	if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status ) {
		return;
	}
	if ( function_exists( 'gend_builder_maybe_enqueue_runtime' ) ) {
		gend_builder_maybe_enqueue_runtime( $post->post_content, array() );
	}
	if ( function_exists( 'wc_print_notices' ) ) {
		wc_print_notices();
	}
	remove_all_actions( 'woocommerce_account_content' );
	$GLOBALS['gend_society_wc_ep_override'] = $ep;
	$html = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	$GLOBALS['gend_society_wc_ep_override'] = false;
	// Rewrite builder placeholder #endpoint links on nav pills to live WooCommerce endpoint URLs.
	if ( function_exists( 'wc_get_account_endpoint_url' ) ) {
		$html = preg_replace_callback(
			'/href="#([\w-]+)"/',
			static function ( $m ) {
				$target_ep = $m[1];
				if ( 'customer-logout' === $target_ep || 'logout' === $target_ep ) {
					return 'href="' . esc_url( wp_logout_url( wc_get_page_permalink( 'myaccount' ) ) ) . '"';
				}
				return 'href="' . esc_url( wc_get_account_endpoint_url( $target_ep ) ) . '"';
			},
			$html
		);
	}
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/**
 * A shortcode's details for the studio: description, what it shows, who sees
 * it, attributes, source, the pages that use it and a live preview URL.
 *
 * @param WP_REST_Request $request Request with ?tag=.
 * @return WP_REST_Response|WP_Error
 */
function gend_society_studio_rest_shortcode( WP_REST_Request $request ) {
	global $wpdb;
	$tag = sanitize_key( (string) $request->get_param( 'tag' ) );
	if ( '' === $tag || ! shortcode_exists( $tag ) ) {
		return new WP_Error( 'gs_studio_sc', __( 'That shortcode is not available on this site.', 'gend-society' ), array( 'status' => 404 ) );
	}
	$info = gend_society_studio_shortcodes();
	$info = isset( $info[ $tag ] ) ? $info[ $tag ] : array();
	$code = gend_society_studio_shortcode_code_info( $tag );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-only lookup of where a shortcode is used.
	$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item') AND post_content LIKE %s ORDER BY post_modified DESC LIMIT 25", '%' . $wpdb->esc_like( '[' . $tag ) . '%' ) );
	$pages = array();
	foreach ( $ids as $id ) {
		$pages[] = array(
			'id'      => (int) $id,
			'title'   => get_the_title( $id ),
			'type'    => get_post_type( $id ),
			'url'     => get_permalink( $id ),
			'editUrl' => admin_url( 'post.php?post=' . (int) $id . '&action=edit' ),
		);
	}
	return rest_ensure_response(
		array(
			'tag'         => $tag,
			'label'       => isset( $info['label'] ) ? $info['label'] : $tag,
			'description' => isset( $info['description'] ) ? $info['description'] : $code['doc'],
			'shows'       => isset( $info['shows'] ) ? $info['shows'] : array(),
			'audience'    => isset( $info['audience'] ) ? $info['audience'] : '',
			'attributes'  => $code['attributes'],
			'source'      => $code['source'],
			'template'    => isset( $info['template'] ) ? $info['template'] : '',
			'pages'       => $pages,
			'previewUrl'  => add_query_arg( 'gs_studio_shortcode', $tag, home_url( '/' ) ),
			// Its live block (inc/live-blocks.php): what the studio offers instead of the shortcode.
			'block'       => function_exists( 'gend_society_lb_block_for_tag' ) ? gend_society_lb_block_for_tag( $tag ) : '',
		)
	);
}

add_action( 'template_redirect', 'gend_society_studio_shortcode_preview', 0 );
/**
 * Live preview of one shortcode (?gs_studio_shortcode=tag), rendered for you
 * with the site's styles. Site editors only.
 */
function gend_society_studio_shortcode_preview() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview for site editors.
	$tag = isset( $_GET['gs_studio_shortcode'] ) ? sanitize_key( wp_unslash( $_GET['gs_studio_shortcode'] ) ) : '';
	// Or one page's content (?gs_studio_page_preview=id): the template editor's preview of a dashboard page.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview for site editors.
	$page = isset( $_GET['gs_studio_page_preview'] ) ? get_post( absint( $_GET['gs_studio_page_preview'] ) ) : null;
	// Post editors may preview the Sales components (rendered as themselves, as on any page).
	$is_component = '' !== $tag && function_exists( 'gend_society_scx_schema' ) && isset( gend_society_scx_schema()[ $tag ] );
	if ( ! current_user_can( 'edit_theme_options' ) && ! ( $is_component && ! $page && current_user_can( 'edit_posts' ) ) ) {
		return;
	}
	// The studio's Customise card previews unsaved settings on the plain component.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview for site editors.
	if ( ! empty( $_GET['gs_scx_off'] ) ) {
		$GLOBALS['gend_society_scx_off'] = true;
	}
	if ( $page && 'page' === $page->post_type && 'publish' === $page->post_status ) {
		$GLOBALS['post'] = $page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the page's shortcodes read the current post.
		setup_postdata( $page );
		add_filter( 'show_admin_bar', '__return_false' );
		$html = apply_filters( 'the_content', $page->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
	} elseif ( '' !== $tag && shortcode_exists( $tag ) ) {
		add_filter( 'show_admin_bar', '__return_false' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview for site editors.
		$sc_id = isset( $_GET['gs_studio_sc_id'] ) ? sanitize_key( wp_unslash( $_GET['gs_studio_sc_id'] ) ) : '';
		if ( $is_component && isset( $_GET['gs_live_block'] ) && function_exists( 'gend_society_lb_preview' ) ) {
			// A live block with all its settings (?gs_live_block=JSON), as it renders (inc/live-blocks.php).
			$html = gend_society_lb_preview( $tag, wp_unslash( $_GET['gs_live_block'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and sanitised in the renderer.
		} elseif ( $is_component && isset( $_GET['gs_scx_block'] ) && function_exists( 'gend_society_sb_render' ) ) {
			// A Sales block's own settings (?gs_scx_block=JSON), as the block renders them.
			$custom = json_decode( wp_unslash( $_GET['gs_scx_block'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in gend_society_scx_sanitize().
			$custom = is_array( $custom ) ? $custom : array();
			if ( isset( $_GET['gs_dash_section'] ) && function_exists( 'gend_society_sb_dash_section' ) ) {
				// One part of the Affiliate Dashboard (Affiliate Dashboard Section block).
				$html = gend_society_sb_dash_section( sanitize_key( wp_unslash( $_GET['gs_dash_section'] ) ), empty( $_GET['gs_dash_noheader'] ), $custom, false );
			} else {
				$html = gend_society_sb_render( $tag, $custom, false );
			}
		} else {
			$html = do_shortcode( '[' . $tag . ( '' !== $sc_id ? ' id="' . $sc_id . '"' : '' ) . ']' ); // Rendered before wp_head so the styles it enqueues print in <head>.
		}
	} else {
		return;
	}
	?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
	<?php wp_head(); ?>
<style>html,body{margin:0;background:#0b0e14;color:#e8edf5}.gs-sc-preview{padding:24px}.gs-front-sidebar,.gs-sidebar-flyout,.gs-float-menu,.gs-float-dock,aipa-widget,.em-chat-widget,.em-chat-panel,#gm-cc,.gm-cc-open{display:none!important}</style>
</head>
<body <?php body_class( 'gs-studio-preview' ); ?>>
<div class="gs-sc-preview"><?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode output. ?></div>
	<?php wp_footer(); ?>
<script>(function(){var s=function(){if(parent!==window){parent.postMessage({gsPreviewHeight:document.documentElement.scrollHeight},'*');}};addEventListener('load',s);if(window.ResizeObserver){new ResizeObserver(s).observe(document.body);}})();</script>
</body>
</html>
	<?php
	exit;
}

/**
 * Builds the global stylesheet the site would have with the draft user config.
 *
 * @param WP_REST_Request $request Request with JSON { settings, styles }.
 * @return WP_REST_Response|WP_Error
 */
function gend_society_studio_rest_preview_css( WP_REST_Request $request ) {
	if ( ! class_exists( 'WP_Theme_JSON_Resolver' ) || ! class_exists( 'WP_Theme_JSON' ) ) {
		return new WP_Error( 'gs_studio_unsupported', __( 'Live preview needs a newer WordPress.', 'gend-society' ), array( 'status' => 501 ) );
	}
	$body     = $request->get_json_params();
	$settings = isset( $body['settings'] ) && is_array( $body['settings'] ) ? $body['settings'] : array();
	$styles   = isset( $body['styles'] ) && is_array( $body['styles'] ) ? $body['styles'] : array();

	$tree = WP_Theme_JSON_Resolver::get_core_data();
	$tree->merge( WP_Theme_JSON_Resolver::get_block_data() );
	$tree->merge( WP_Theme_JSON_Resolver::get_theme_data() );
	$tree->merge(
		new WP_Theme_JSON(
			array(
				'version'                     => WP_Theme_JSON::LATEST_SCHEMA,
				'isGlobalStylesUserThemeJSON' => true,
				'settings'                    => $settings,
				'styles'                      => $styles,
			),
			'custom'
		)
	);
	$origins = array( 'default', 'theme', 'custom' );
	$css     = $tree->get_stylesheet( array( 'variables' ), $origins )
		. $tree->get_stylesheet( array( 'presets' ), $origins )
		. $tree->get_stylesheet( array( 'styles' ), $origins );
	if ( function_exists( 'gend_society_bt_role_css' ) ) {
		$raw  = $tree->get_raw_data();
		$css .= gend_society_bt_role_css( isset( $raw['styles'] ) ? $raw['styles'] : array() );
	}

	// The CSS goes into a <style> element in a same-origin preview frame; never let it close that element.
	$css = str_ireplace( '</style', '', $css );

	return rest_ensure_response( array( 'css' => $css ) );
}

add_action( 'template_redirect', 'gend_society_studio_specimen_page', 0 );
/**
 * The brand style guide (?gs_studio_specimen=1), the studio's live preview: a
 * client-ready guidelines document built from the site's own logo, palette,
 * fonts and global styles. The guide's frame (labels, grid, numbering) has a
 * fixed neutral look; every specimen inside it is plain markup styled by the
 * site's global styles, so the studio's live preview CSS restyles it as you
 * edit. assets/design-studio-guide.js reads the computed values (hex codes,
 * font names, sizes) so the labels stay true to what is shown. Only for
 * people who can edit the site's design; everyone else gets the normal page.
 */
function gend_society_studio_specimen_page() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview.
	if ( ! isset( $_GET['gs_studio_specimen'] ) || ! current_user_can( 'edit_theme_options' ) || ! wp_is_block_theme() ) {
		return;
	}
	add_filter( 'show_admin_bar', '__return_false' );
	$css = 'assets/design-studio-guide.css';
	$js  = 'assets/design-studio-guide.js';
	wp_enqueue_style( 'gs-studio-guide', GEND_SOCIETY_URL . $css, array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $css ) );
	wp_enqueue_style( 'gs-brand-kit-demo', GEND_SOCIETY_URL . 'assets/brand-kit-demo.css', array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . 'assets/brand-kit-demo.css' ) );
	wp_enqueue_script( 'gs-studio-guide', GEND_SOCIETY_URL . $js, array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $js ), true );

	$name    = get_bloginfo( 'name' );
	$tagline = get_bloginfo( 'description' );
	$logo_id = (int) get_option( 'site_logo' );
	$logo    = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';
	$img_url = static function ( $id, $fallback ) {
		$u = $id ? wp_get_attachment_image_url( (int) $id, 'full' ) : '';
		return $u ? $u : $fallback;
	};
	// One logo per background: light (main), dark, brand colour (falls back dark → main).
	$logos = array( 'light' => $logo );
	$logos['dark']  = $img_url( get_option( 'site_logo_dark' ), $logo );
	$logos['brand'] = $img_url( get_option( 'site_logo_brand' ), $logos['dark'] );
	$cover_pick     = (string) get_option( 'gend_society_guide_cover_logo', 'auto' );
	$cover_logo     = isset( $logos[ $cover_pick ] ) ? $logos[ $cover_pick ] : $logos['dark'];
	$pattern        = (string) get_option( 'gend_society_guide_pattern', '' );
	$pattern_img    = 'image' === $pattern ? $img_url( get_option( 'gend_society_guide_pattern_image' ), '' ) : '';
	$icon           = get_site_icon_url( 512 );
	$icon_light     = $img_url( get_option( 'site_icon_light' ), '' );
	$icon_mono      = $img_url( get_option( 'site_icon_mono' ), '' );
	$palette = wp_get_global_settings( array( 'color', 'palette' ) );
	$colors  = array();
	foreach ( array( 'theme', 'custom' ) as $origin ) {
		foreach ( isset( $palette[ $origin ] ) ? (array) $palette[ $origin ] : array() as $c ) {
			if ( ! empty( $c['slug'] ) ) {
				$colors[ $c['slug'] ] = $c;
			}
		}
	}
	$colors = array_values( $colors );
	$accent = '';
	foreach ( $colors as $c ) {
		if ( 0 === strpos( $c['slug'], 'accent' ) ) {
			$accent = $c['slug'];
			break;
		}
	}
	$date = wp_date( 'F Y' );

	// Specimens: real block markup, so block and element styles apply exactly as on the site.
	$block = function ( $markup ) {
		return do_blocks( $markup );
	};
	$buttons = $block(
		'<!-- wp:buttons --><div class="wp-block-buttons">'
		. '<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#">' . esc_html__( 'Primary action', 'gend-society' ) . '</a></div><!-- /wp:button -->'
		. '<!-- wp:button {"className":"is-style-outline"} --><div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="#">' . esc_html__( 'Secondary', 'gend-society' ) . '</a></div><!-- /wp:button -->'
		. '</div><!-- /wp:buttons -->'
	);
	$quote   = $block( '<!-- wp:quote --><blockquote class="wp-block-quote"><!-- wp:paragraph --><p>' . esc_html__( 'Design is the silent ambassador of your brand.', 'gend-society' ) . '</p><!-- /wp:paragraph --><cite>' . esc_html__( 'Paul Rand', 'gend-society' ) . '</cite></blockquote><!-- /wp:quote -->' );

	$scale = array(
		'h1' => __( 'Display', 'gend-society' ),
		'h2' => __( 'Headline', 'gend-society' ),
		'h3' => __( 'Title', 'gend-society' ),
		'h4' => __( 'Subtitle', 'gend-society' ),
		'h5' => __( 'Overline', 'gend-society' ),
		'h6' => __( 'Caption heading', 'gend-society' ),
	);
	$wordmark = function ( $class, $on = 'light' ) use ( $logos, $name ) {
		$src = isset( $logos[ $on ] ) ? $logos[ $on ] : $logos['light'];
		if ( $src ) {
			return '<img class="' . esc_attr( $class ) . '" src="' . esc_url( $src ) . '" alt="' . esc_attr( $name ) . '">';
		}
		return '<div class="gsg-wordmark ' . esc_attr( $class ) . '"><h2 class="wp-block-heading">' . esc_html( $name ) . '</h2></div>';
	};
	?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( sprintf( /* translators: %s: site name */ __( '%s: Brand Guidelines', 'gend-society' ), $name ) ); ?></title>
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'gs-studio-specimen' ); ?>>
<div class="gsg">

	<section class="gsg-cover<?php echo $pattern ? ' has-pattern is-' . esc_attr( $pattern ) : ''; ?>" id="gsg-cover"<?php echo $pattern_img ? ' style="background-image:linear-gradient(rgba(10,12,16,.55),rgba(10,12,16,.55)),url(' . esc_url( $pattern_img ) . ')"' : ''; ?>>
		<div class="gsg-row gsg-meta">
			<span><?php echo esc_html( $name ); ?></span>
			<span><?php esc_html_e( 'Brand Guidelines', 'gend-society' ); ?></span>
			<span><?php echo esc_html( sprintf( /* translators: %s: month and year */ __( 'Edition 01 · %s', 'gend-society' ), $date ) ); ?></span>
		</div>
		<div class="gsg-cover-main">
			<div class="gsg-cover-mark"><?php echo $cover_logo ? '<img class="gsg-cover-logo" src="' . esc_url( $cover_logo ) . '" alt="' . esc_attr( $name ) . '">' : $wordmark( 'gsg-cover-logo', 'dark' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here / in the closure. ?></div>
			<div class="gsg-cover-title"><?php esc_html_e( 'Identity', 'gend-society' ); ?><br><em><?php esc_html_e( 'System', 'gend-society' ); ?></em></div>
			<?php if ( $tagline ) : ?>
				<div class="gsg-cover-tagline"><?php echo esc_html( $tagline ); ?></div>
			<?php endif; ?>
		</div>
		<div class="gsg-row gsg-meta">
			<span><?php esc_html_e( 'Prepared for the brand team', 'gend-society' ); ?></span>
			<span class="gsg-cover-strip">
				<?php foreach ( array_slice( $colors, 0, 6 ) as $c ) : ?>
					<i style="background:var(--wp--preset--color--<?php echo esc_attr( $c['slug'] ); ?>)"></i>
				<?php endforeach; ?>
			</span>
			<span><?php esc_html_e( 'Confidential', 'gend-society' ); ?></span>
		</div>
	</section>

	<nav class="gsg-index">
		<?php
		// Written chapters (inc/brand-kit.php) sit between the components and the closing spread.
		$kit_chapters = function_exists( 'gend_society_bk_guide_chapters' ) ? gend_society_bk_guide_chapters() : array();
		$chapters     = array(
			'logo'       => __( 'Logo', 'gend-society' ),
			'colour'     => __( 'Colour', 'gend-society' ),
			'type'       => __( 'Typography', 'gend-society' ),
			'components' => __( 'Components', 'gend-society' ),
		);
		foreach ( $kit_chapters as $kid => $kc ) {
			$chapters[ $kid ] = $kc[0];
		}
		$chapters['in-use'] = __( 'In use', 'gend-society' );
		$n = 0;
		foreach ( $chapters as $id => $label ) :
			++$n;
			?>
			<a href="#gsg-<?php echo esc_attr( $id ); ?>"><b><?php echo esc_html( sprintf( '%02d', $n ) ); ?></b><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<section class="gsg-chapter" id="gsg-logo">
		<header class="gsg-chapter-head">
			<span class="gsg-num">01</span>
			<div class="gsg-chapter-title"><?php esc_html_e( 'Logo', 'gend-society' ); ?></div>
			<div class="gsg-chapter-lede"><?php esc_html_e( 'The mark is the most recognisable piece of the identity. Give it room, keep it legible and never redraw it.', 'gend-society' ); ?></div>
		</header>
		<div class="gsg-logo-grid">
			<figure class="gsg-logo-tile is-light"><?php echo $wordmark( 'gsg-logo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?><figcaption><?php esc_html_e( 'Primary · on light', 'gend-society' ); ?></figcaption></figure>
			<figure class="gsg-logo-tile is-dark"><?php echo $wordmark( 'gsg-logo', 'dark' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?><figcaption><?php esc_html_e( 'Reversed · on dark', 'gend-society' ); ?></figcaption></figure>
			<?php if ( true ) : ?>
				<figure class="gsg-logo-tile is-brand" style="background:var(--wp--preset--color--brand-primary, var(--wp--preset--color--<?php echo esc_attr( $accent ); ?>))"><?php echo $wordmark( 'gsg-logo', 'brand' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?><figcaption><?php esc_html_e( 'On brand colour', 'gend-society' ); ?></figcaption></figure>
			<?php endif; ?>
			<figure class="gsg-logo-tile is-clearspace"><div class="gsg-clear"><?php echo $wordmark( 'gsg-logo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?></div><figcaption><?php esc_html_e( 'Clear space · keep the dashed area free', 'gend-society' ); ?></figcaption></figure>
		</div>
		<?php if ( $icon ) : ?>
			<div class="gsg-appicon" id="gsg-icons">
				<div class="gsg-ai-head">
					<div class="gsg-ai-title"><?php esc_html_e( 'App icon and', 'gend-society' ); ?> <em><?php esc_html_e( 'favicon', 'gend-society' ); ?></em></div>
					<p><?php esc_html_e( 'Browser tabs, bookmarks, home screens, the AI bar and the profile image on every social channel.', 'gend-society' ); ?></p>
				</div>
				<div class="gsg-ai-grid">
					<div class="gsg-ai-card gsg-ai-sizes">
						<span class="gsg-ai-label"><?php esc_html_e( 'Sizes · the default tile', 'gend-society' ); ?></span>
						<div class="gsg-ai-ladder">
							<?php foreach ( array( 512 => 'App stores', 180 => 'Home screen', 64 => '', 32 => 'Favicon', 16 => '' ) as $px => $use ) : ?>
								<figure class="gsg-ai-size s<?php echo (int) $px; ?>"><img src="<?php echo esc_url( $icon ); ?>" alt=""><figcaption><?php echo (int) $px . ( $use ? ' · ' . esc_html( $use ) : '' ); ?></figcaption></figure>
							<?php endforeach; ?>
						</div>
					</div>
					<div class="gsg-ai-card">
						<span class="gsg-ai-label"><?php esc_html_e( 'Tones', 'gend-society' ); ?></span>
						<div class="gsg-ai-tones">
							<figure class="on-dark"><img src="<?php echo esc_url( $icon ); ?>" alt=""><figcaption><?php esc_html_e( 'On dark', 'gend-society' ); ?></figcaption></figure>
							<figure class="on-light"><img src="<?php echo esc_url( $icon_light ? $icon_light : $icon ); ?>" alt=""><figcaption><?php esc_html_e( 'On light', 'gend-society' ); ?></figcaption></figure>
							<?php if ( $icon_mono ) : ?><figure class="on-dark"><img src="<?php echo esc_url( $icon_mono ); ?>" alt=""><figcaption><?php esc_html_e( 'One colour', 'gend-society' ); ?></figcaption></figure><?php endif; ?>
						</div>
					</div>
					<div class="gsg-ai-card">
						<span class="gsg-ai-label"><?php esc_html_e( 'Social avatar · circle crop', 'gend-society' ); ?></span>
						<div class="gsg-ai-avatar"><img src="<?php echo esc_url( $icon ); ?>" alt=""><p><?php esc_html_e( 'Platforms crop to a circle. Upload the 512 px tile; keep the mark centred with room to spare.', 'gend-society' ); ?></p></div>
					</div>
					<div class="gsg-ai-card gsg-ai-context">
						<span class="gsg-ai-label"><?php esc_html_e( 'In context', 'gend-society' ); ?></span>
						<div class="gsg-ai-ctx">
							<div class="gsg-ai-tab"><span class="t"><img src="<?php echo esc_url( $icon ); ?>" alt=""><?php echo esc_html( $name ); ?> ×</span><span class="n"><?php esc_html_e( 'New tab', 'gend-society' ); ?></span></div>
							<div class="gsg-ai-home"><i></i><figure><img src="<?php echo esc_url( $icon ); ?>" alt=""><figcaption><?php echo esc_html( $name ); ?></figcaption></figure><i></i></div>
						</div>
					</div>
					<div class="gsg-ai-card">
						<span class="gsg-ai-label"><?php esc_html_e( 'Misuse', 'gend-society' ); ?></span>
						<div class="gsg-ai-misuse">
							<figure class="recolour"><img src="<?php echo esc_url( $icon ); ?>" alt=""><figcaption>✕ <?php esc_html_e( "Don't recolour", 'gend-society' ); ?></figcaption></figure>
							<figure class="lowcontrast"><img src="<?php echo esc_url( $icon ); ?>" alt=""><figcaption>✕ <?php esc_html_e( 'No low contrast', 'gend-society' ); ?></figcaption></figure>
						</div>
					</div>
				</div>
			</div>
		<?php endif; ?>
	</section>

	<section class="gsg-chapter" id="gsg-colour">
		<header class="gsg-chapter-head">
			<span class="gsg-num">02</span>
			<div class="gsg-chapter-title"><?php esc_html_e( 'Colour', 'gend-society' ); ?></div>
			<div class="gsg-chapter-lede"><?php esc_html_e( 'A considered palette carries the brand before a single word is read. Use the primaries generously and the accents with intent.', 'gend-society' ); ?></div>
		</header>
		<div class="gsg-swatches">
			<?php foreach ( $colors as $i => $c ) : ?>
				<div class="gsg-swatch<?php echo $i < 2 ? ' is-major' : ''; ?>">
					<div class="gsg-chip" style="background:var(--wp--preset--color--<?php echo esc_attr( $c['slug'] ); ?>)"></div>
					<div class="gsg-swatch-meta">
						<div class="gsg-swatch-name"><?php echo esc_html( isset( $c['name'] ) ? $c['name'] : $c['slug'] ); ?></div>
						<div class="gsg-code"><span><?php esc_html_e( 'HEX', 'gend-society' ); ?></span><b data-gsg="hex">—</b></div>
						<div class="gsg-code"><span><?php esc_html_e( 'RGB', 'gend-society' ); ?></span><b data-gsg="rgb">—</b></div>
						<div class="gsg-code"><span><?php esc_html_e( 'Token', 'gend-society' ); ?></span><b><?php echo esc_html( $c['slug'] ); ?></b></div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</section>

	<section class="gsg-chapter" id="gsg-type">
		<header class="gsg-chapter-head">
			<span class="gsg-num">03</span>
			<div class="gsg-chapter-title"><?php esc_html_e( 'Typography', 'gend-society' ); ?></div>
			<div class="gsg-chapter-lede"><?php esc_html_e( 'One voice to announce, one to explain, and the details that act and label. The scale below is the system every page is set in.', 'gend-society' ); ?></div>
		</header>
		<div class="gsg-faces" id="gsg-faces">
			<div class="gsg-face">
				<div class="gsg-face-role"><?php esc_html_e( 'Headings', 'gend-society' ); ?></div>
				<div class="gsg-canvas gsg-face-glyph"><h2 class="wp-block-heading" data-gsg-font="heading">Aa</h2></div>
				<div class="gsg-face-name" data-gsg-name="heading">—</div>
				<div class="gsg-canvas gsg-face-set"><h2 class="wp-block-heading">ABCDEFGHIJKLM NOPQRSTUVWXYZ abcdefghijklm nopqrstuvwxyz 0123456789 &amp;!?</h2></div>
			</div>
			<div class="gsg-face">
				<div class="gsg-face-role"><?php esc_html_e( 'Body', 'gend-society' ); ?></div>
				<div class="gsg-canvas gsg-face-glyph"><p data-gsg-font="body">Aa</p></div>
				<div class="gsg-face-name" data-gsg-name="body">—</div>
				<div class="gsg-canvas gsg-face-set"><p>ABCDEFGHIJKLM NOPQRSTUVWXYZ abcdefghijklm nopqrstuvwxyz 0123456789 &amp;!?</p></div>
			</div>
			<div class="gsg-face">
				<div class="gsg-face-role"><?php esc_html_e( 'Buttons', 'gend-society' ); ?></div>
				<div class="gsg-canvas gsg-face-glyph"><p data-gsg-font="button" style="font-family:var(--gs-font-button)">Aa</p></div>
				<div class="gsg-face-name" data-gsg-name="button">—</div>
				<div class="gsg-canvas gsg-face-set"><p style="font-family:var(--gs-font-button)">ABCDEFGHIJKLM NOPQRSTUVWXYZ 0123456789</p></div>
			</div>
			<div class="gsg-face">
				<div class="gsg-face-role"><?php esc_html_e( 'Labels & code', 'gend-society' ); ?></div>
				<div class="gsg-canvas gsg-face-glyph"><p data-gsg-font="mono" style="font-family:var(--gs-font-mono)">Aa</p></div>
				<div class="gsg-face-name" data-gsg-name="mono">—</div>
				<div class="gsg-canvas gsg-face-set"><p style="font-family:var(--gs-font-mono)">ABCDEFGHIJKLM NOPQRSTUVWXYZ 0123456789 // {}</p></div>
			</div>
		</div>
		<div class="gsg-scale">
			<?php foreach ( $scale as $tag => $role ) : ?>
				<div class="gsg-scale-row" id="gsg-type-<?php echo esc_attr( $tag ); ?>">
					<div class="gsg-scale-meta"><b><?php echo esc_html( strtoupper( $tag ) . ' · ' . $role ); ?></b><span data-gsg-spec="<?php echo esc_attr( $tag ); ?>">—</span></div>
					<div class="gsg-canvas"><<?php echo esc_html( $tag ); ?> class="wp-block-heading" data-gsg-el="<?php echo esc_attr( $tag ); ?>"><?php esc_html_e( 'Crafted with intent', 'gend-society' ); ?></<?php echo esc_html( $tag ); ?>></div>
				</div>
			<?php endforeach; ?>
			<div class="gsg-scale-row" id="gsg-type-p">
				<div class="gsg-scale-meta"><b><?php esc_html_e( 'Body · Paragraph', 'gend-society' ); ?></b><span data-gsg-spec="p">—</span></div>
				<div class="gsg-canvas"><p data-gsg-el="p"><?php esc_html_e( 'Good body type disappears: it is calm, comfortable and easy to read at length, so the ideas come through and the type does not get in the way. Inline links', 'gend-society' ); ?> <a href="#" data-gsg-el="a"><?php esc_html_e( 'look like this', 'gend-society' ); ?></a>.</p></div>
			</div>
		</div>
	</section>

	<section class="gsg-chapter" id="gsg-components">
		<header class="gsg-chapter-head">
			<span class="gsg-num">04</span>
			<div class="gsg-chapter-title"><?php esc_html_e( 'Components', 'gend-society' ); ?></div>
			<div class="gsg-chapter-lede"><?php esc_html_e( 'The building blocks people touch: actions, links and editorial accents.', 'gend-society' ); ?></div>
		</header>
		<div class="gsg-comp-grid">
			<div class="gsg-comp" id="gsg-comp-buttons"><div class="gsg-label"><?php esc_html_e( 'Buttons', 'gend-society' ); ?></div><div class="gsg-canvas gsg-pad"><?php echo $buttons; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks. ?></div></div>
			<div class="gsg-comp" id="gsg-comp-links"><div class="gsg-label"><?php esc_html_e( 'Links', 'gend-society' ); ?></div><div class="gsg-canvas gsg-pad"><p><?php esc_html_e( 'Read the', 'gend-society' ); ?> <a href="#"><?php esc_html_e( 'full story', 'gend-society' ); ?></a> <?php esc_html_e( 'or', 'gend-society' ); ?> <a href="#"><?php esc_html_e( 'get in touch', 'gend-society' ); ?></a>.</p></div></div>
			<div class="gsg-comp is-wide"><div class="gsg-label"><?php esc_html_e( 'Quote', 'gend-society' ); ?></div><div class="gsg-canvas gsg-pad"><?php echo $quote; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks. ?></div></div>
		</div>
	</section>

	<?php
	$kn = 4;
	foreach ( $kit_chapters as $kid => $kc ) :
		++$kn;
		?>
	<section class="gsg-chapter" id="gsg-<?php echo esc_attr( $kid ); ?>">
		<header class="gsg-chapter-head">
			<span class="gsg-num"><?php echo esc_html( sprintf( '%02d', $kn ) ); ?></span>
			<div class="gsg-chapter-title"><?php echo esc_html( $kc[0] ); ?></div>
			<div class="gsg-chapter-lede"><?php echo esc_html( $kc[1] ); ?></div>
		</header>
		<?php if ( '' !== $kc[2] ) : ?>
			<div class="gsg-bk"><?php echo $kc[2]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in gend_society_bk_guide_chapters(). ?></div>
		<?php else : ?>
			<div class="gsg-bk-empty"><?php esc_html_e( 'Not written yet. Fill this chapter in from the Design Studio’s Branding screens.', 'gend-society' ); ?></div>
		<?php endif; ?>
	</section>
	<?php endforeach; ?>

	<section class="gsg-chapter" id="gsg-in-use">
		<header class="gsg-chapter-head">
			<span class="gsg-num"><?php echo esc_html( sprintf( '%02d', $kn + 1 ) ); ?></span>
			<div class="gsg-chapter-title"><?php esc_html_e( 'In use', 'gend-society' ); ?></div>
			<div class="gsg-chapter-lede"><?php esc_html_e( 'Everything together, as visitors will meet it.', 'gend-society' ); ?></div>
		</header>
		<div class="gsg-mock">
			<div class="gsg-mock-bar"><i></i><i></i><i></i><span><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></span></div>
			<div class="gsg-canvas gsg-mock-body">
				<div class="gsg-mock-nav"><?php echo $wordmark( 'gsg-mock-logo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure. ?><p><a href="#"><?php esc_html_e( 'Work', 'gend-society' ); ?></a> &nbsp; <a href="#"><?php esc_html_e( 'About', 'gend-society' ); ?></a> &nbsp; <a href="#"><?php esc_html_e( 'Contact', 'gend-society' ); ?></a></p></div>
				<h1 class="wp-block-heading"><?php echo esc_html( $tagline ? $tagline : __( 'Build something people love', 'gend-society' ) ); ?></h1>
				<p><?php esc_html_e( 'A short introduction that says who this is for, what it does and why it matters, in a sentence or two.', 'gend-society' ); ?></p>
				<?php echo $buttons; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks. ?>
			</div>
		</div>
	</section>

	<footer class="gsg-row gsg-meta gsg-end">
		<span><?php echo esc_html( $name ); ?></span>
		<span><?php esc_html_e( 'Brand Guidelines', 'gend-society' ); ?></span>
		<span><?php echo esc_html( $date ); ?></span>
	</footer>
</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
	exit;
}


/* ── Logo for dark backgrounds ──────────────────────────────────────────── */

add_action( 'init', 'gend_society_register_logo_dark' );
/**
 * A second logo for dark backgrounds (the main site_logo stays the default and the email logo).
 */
function gend_society_register_logo_dark() {
	foreach (
		array(
			'site_logo_brand' => __( 'Logo for the brand colour', 'gend-society' ),
			'site_icon_light' => __( 'App icon for light surfaces', 'gend-society' ),
			'site_icon_mono'  => __( 'One-colour app icon', 'gend-society' ),
			'gend_society_guide_pattern_image' => __( 'Brand guide cover image', 'gend-society' ),
		) as $key => $label
	) {
		register_setting( 'general', $key, array( 'type' => 'integer', 'label' => $label, 'default' => 0, 'sanitize_callback' => 'absint', 'show_in_rest' => true ) );
	}
	register_setting(
		'general',
		'gend_society_guide_cover_logo',
		array(
			'type'              => 'string',
			'label'             => __( 'Logo on the brand guide cover', 'gend-society' ),
			'default'           => 'auto',
			'show_in_rest'      => true,
			'sanitize_callback' => static function ( $v ) {
				return in_array( $v, array( 'auto', 'light', 'dark', 'brand' ), true ) ? $v : 'auto';
			},
		)
	);
	register_setting(
		'general',
		'gend_society_guide_pattern',
		array(
			'type'              => 'string',
			'label'             => __( 'Brand guide cover pattern', 'gend-society' ),
			'default'           => '',
			'show_in_rest'      => true,
			'sanitize_callback' => static function ( $v ) {
				return in_array( $v, array( '', 'grid', 'dots', 'lines', 'triangles', 'circles', 'image' ), true ) ? $v : '';
			},
		)
	);
	register_setting(
		'general',
		'site_logo_dark',
		array(
			'type'              => 'integer',
			'label'             => __( 'Logo for dark backgrounds', 'gend-society' ),
			'default'           => 0,
			'sanitize_callback' => 'absint',
			'show_in_rest'      => true,
		)
	);
}

/**
 * Is the site's own background dark (Global Styles background colour)?
 *
 * @return bool
 */
function gend_society_site_bg_is_dark() {
	static $dark = null;
	if ( null !== $dark ) {
		return $dark;
	}
	$bg  = (string) wp_get_global_styles( array( 'color', 'background' ) );
	$hex = '';
	if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $bg ) ) {
		$hex = $bg;
	} elseif ( preg_match( '/(?:var:preset\|color\||--wp--preset--color--)([a-z0-9-]+)/i', $bg, $m ) ) {
		$palette = wp_get_global_settings( array( 'color', 'palette' ) );
		foreach ( array( 'custom', 'theme' ) as $origin ) {
			foreach ( isset( $palette[ $origin ] ) ? (array) $palette[ $origin ] : array() as $c ) {
				if ( isset( $c['slug'], $c['color'] ) && $c['slug'] === $m[1] && preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $c['color'] ) ) {
					$hex = $c['color'];
					break 2;
				}
			}
		}
	}
	if ( '' === $hex ) {
		$dark = false;
		return $dark;
	}
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$lum  = ( 0.2126 * hexdec( substr( $hex, 0, 2 ) ) + 0.7152 * hexdec( substr( $hex, 2, 2 ) ) + 0.0722 * hexdec( substr( $hex, 4, 2 ) ) ) / 255;
	$dark = $lum < 0.45;
	return $dark;
}

/**
 * The logo for a background: 'dark' gives the dark-background logo when one is set.
 *
 * @param string $on 'light' or 'dark'.
 * @return int Attachment id.
 */
function gend_society_logo_id( $on = 'light' ) {
	$dark = (int) get_option( 'site_logo_dark' );
	return ( 'dark' === $on && $dark ) ? $dark : (int) get_option( 'site_logo' );
}

add_filter( 'render_block_core/site-logo', 'gend_society_site_logo_dark_swap', 20 );
/**
 * On a dark site the Site Logo block shows the dark-background logo.
 *
 * @param string $html Block HTML.
 * @return string
 */
function gend_society_site_logo_dark_swap( $html ) {
	$dark = (int) get_option( 'site_logo_dark' );
	if ( ! $dark || false === strpos( $html, '<img' ) || ! gend_society_site_bg_is_dark() ) {
		return $html;
	}
	$src = wp_get_attachment_image_url( $dark, 'full' );
	if ( ! $src ) {
		return $html;
	}
	$html = preg_replace( '/\s(srcset|sizes)="[^"]*"/i', '', $html );
	return (string) preg_replace( '/(<img\b[^>]*?\ssrc=")[^"]*(")/i', '${1}' . esc_url( $src ) . '$2', $html, 1 );
}

/* ── Designable Account Card Shortcodes ─────────────────────────────────── */

/**
 * Shared CSS for [gend_order_cards], [gend_download_cards], and [gend_payment_cards].
 *
 * @return string
 */
function gend_society_account_cards_css() {
	static $printed = false;
	if ( $printed ) {
		return '';
	}
	$printed = true;
	return '<style class="gend-oc-styles">'
		. '.gend-oc-list{display:flex;flex-direction:column;gap:var(--goc-gap,10px);width:100%;box-sizing:border-box;}'
		. '.gend-oc-list[data-layout="grid"]{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));}'
		. '.gend-oc-card{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:var(--goc-field-gap,16px);padding:var(--goc-padding,14px 18px);background:var(--goc-bg,rgba(255,255,255,.04));border:1px solid var(--goc-border,rgba(255,255,255,.10));border-radius:var(--goc-radius,16px);box-sizing:border-box;transition:border-color .15s ease,background .15s ease;}'
		. '.gend-oc-card:hover{border-color:rgba(255,255,255,.22);}'
		. '.gend-oc-list[data-layout="grid"] .gend-oc-card{flex-direction:column;align-items:flex-start;}'
		. '.gend-oc-field{display:flex;align-items:center;min-width:0;}'
		. '.gend-oc-thumbs{display:flex;align-items:center;}'
		. '.gend-oc-thumb{width:var(--goc-thumb-size,44px);height:var(--goc-thumb-size,44px);border-radius:var(--goc-thumb-radius,10px);object-fit:cover;border:2px solid rgba(15,15,24,.85);background:rgba(255,255,255,.08);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#e2e8f0;overflow:hidden;}'
		. '.gend-oc-thumb+.gend-oc-thumb{margin-left:-10px;}'
		. '.gend-oc-thumb--more{background:rgba(30,30,45,.95);color:#cbd5e1;font-size:11px;}'
		. '.gend-oc-meta{display:flex;flex-direction:column;gap:2px;min-width:0;}'
		. '.gend-oc-num{font-weight:700;font-size:14px;color:var(--goc-price-color,#fff);line-height:1.3;}'
		. '.gend-oc-sub{font-size:12px;color:var(--goc-label-color,#94a3b8);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:220px;}'
		. '.gend-oc-date{font-size:12px;color:var(--goc-label-color,#94a3b8);line-height:1.4;}'
		. '.gend-oc-status{display:inline-flex;align-items:center;padding:4px 10px;border-radius:999px;font-size:10px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;background:rgba(148,163,184,.16);color:#cbd5e1;border:1px solid rgba(148,163,184,.25);white-space:nowrap;}'
		. '.gend-oc-status--pending,.gend-oc-status--pending-payment{background:rgba(245,158,11,.15);color:#fbbf24;border-color:rgba(245,158,11,.35);}'
		. '.gend-oc-status--completed{background:rgba(16,185,129,.15);color:#34d399;border-color:rgba(16,185,129,.35);}'
		. '.gend-oc-status--processing{background:rgba(59,130,246,.15);color:#60a5fa;border-color:rgba(59,130,246,.35);}'
		. '.gend-oc-status--cancelled,.gend-oc-status--failed{background:rgba(239,68,68,.15);color:#f87171;border-color:rgba(239,68,68,.35);}'
		. '.gend-oc-total{font-weight:700;font-size:15px;color:var(--goc-price-color,#fff);white-space:nowrap;}'
		. '.gend-oc-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px;}'
		. '.gend-oc-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:7px 14px;border-radius:var(--goc-btn-radius,999px);font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;text-decoration:none!important;border:1px solid rgba(255,255,255,.14);color:var(--goc-btn-view-color,#e2e8f0)!important;background:rgba(255,255,255,.06);transition:opacity .15s ease,transform .15s ease;white-space:nowrap;}'
		. '.gend-oc-btn:hover{opacity:.88;}'
		. '.gend-oc-btn--pay{background:var(--goc-btn-pay-bg,#b608c9);border-color:transparent;color:#fff!important;}'
		. '.gend-oc-btn--cancel,.gend-oc-btn--delete{border-color:rgba(239,68,68,.35);color:#fca5a5!important;background:rgba(239,68,68,.08);}'
		. '.gend-oc-empty{padding:20px;text-align:center;border-radius:var(--goc-radius,16px);background:var(--goc-bg,rgba(255,255,255,.04));border:1px dashed var(--goc-border,rgba(255,255,255,.14));color:var(--goc-label-color,#94a3b8);font-size:13px;}'
		. '.gend-oc-card-icon{display:inline-flex;align-items:center;justify-content:center;padding:6px 10px;border-radius:8px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14);font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:#fff;}'
		. '.gend-oc-footer-actions{margin-top:12px;display:flex;justify-content:flex-start;}'
		. '</style>';
}

/**
 * Parse a comma-separated fields attribute into a sanitized array of field keys.
 *
 * @param string $raw      Raw fields attribute.
 * @param array  $defaults Default field keys.
 * @return array
 */
function gend_society_parse_card_fields( $raw, $defaults ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return $defaults;
	}
	$parts = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
	return ! empty( $parts ) ? array_values( $parts ) : $defaults;
}

add_shortcode( 'gend_order_cards', 'gend_society_order_cards_shortcode' );
/**
 * Render designable WooCommerce order cards.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function gend_society_order_cards_shortcode( $atts ) {
	$a = shortcode_atts(
		array(
			'limit'  => '10',
			'status' => 'any',
			'fields' => 'order_products,order_number,order_date,order_status,order_total,order_actions',
			'layout' => 'list',
		),
		$atts,
		'gend_order_cards'
	);

	$css    = gend_society_account_cards_css();
	$layout = ( 'grid' === strtolower( (string) $a['layout'] ) ) ? 'grid' : 'list';
	$fields = gend_society_parse_card_fields(
		$a['fields'],
		array( 'order_products', 'order_number', 'order_date', 'order_status', 'order_total', 'order_actions' )
	);

	if ( ! is_user_logged_in() || ! function_exists( 'wc_get_orders' ) ) {
		return $css . '<div class="gend-oc-empty">' . esc_html__( 'Sign in to view your orders.', 'gend-society' ) . '</div>';
	}

	$query_args = array(
		'customer' => get_current_user_id(),
		'limit'    => max( 1, (int) $a['limit'] ),
		'orderby'  => 'date',
		'order'    => 'DESC',
	);
	if ( 'any' !== $a['status'] && '' !== $a['status'] ) {
		$query_args['status'] = sanitize_key( $a['status'] );
	}
	$orders = wc_get_orders( $query_args );

	if ( empty( $orders ) ) {
		return $css . '<div class="gend-oc-empty">' . esc_html__( 'No orders have been made yet.', 'gend-society' ) . '</div>';
	}

	$out = $css . '<div class="gend-oc-list" data-layout="' . esc_attr( $layout ) . '">';
	foreach ( $orders as $order ) {
		if ( ! $order instanceof WC_Order ) {
			continue;
		}
		$items      = $order->get_items();
		$item_count = $order->get_item_count();
		$names      = array();
		$thumbs     = array();
		foreach ( $items as $item ) {
			$names[] = $item->get_name();
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			if ( $product ) {
				$img_id = $product->get_image_id();
				$url    = $img_id ? wp_get_attachment_image_url( $img_id, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );
				$thumbs[] = array( 'url' => $url, 'alt' => $item->get_name() );
			}
		}
		$summary_name = ! empty( $names ) ? wp_html_excerpt( implode( ', ', $names ), 28, '…' ) : '';
		$status_slug  = sanitize_html_class( $order->get_status() );
		$status_label = function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $order->get_status() ) : $order->get_status();
		$date_obj     = $order->get_date_created();
		$date_str     = $date_obj ? $date_obj->date_i18n( get_option( 'date_format' ) ) : '';
		$actions      = function_exists( 'wc_get_account_orders_actions' ) ? wc_get_account_orders_actions( $order ) : array();

		$out .= '<div class="gend-oc-card">';
		foreach ( $fields as $f ) {
			switch ( $f ) {
				case 'order_products':
					$out .= '<div class="gend-oc-field gend-oc-thumbs">';
					$shown = array_slice( $thumbs, 0, 4 );
					foreach ( $shown as $th ) {
						$out .= '<img class="gend-oc-thumb" src="' . esc_url( $th['url'] ) . '" alt="' . esc_attr( $th['alt'] ) . '" loading="lazy" />';
					}
					if ( empty( $shown ) ) {
						$out .= '<span class="gend-oc-thumb">#</span>';
					}
					$extra = count( $thumbs ) - 4;
					if ( $extra > 0 ) {
						$out .= '<span class="gend-oc-thumb gend-oc-thumb--more">+' . (int) $extra . '</span>';
					}
					$out .= '</div>';
					break;

				case 'order_number':
					$out .= '<div class="gend-oc-field gend-oc-meta">';
					$out .= '<a class="gend-oc-num" href="' . esc_url( $order->get_view_order_url() ) . '" style="text-decoration:none;">' . esc_html( sprintf( /* translators: %s: order number. */ __( 'Order #%s', 'gend-society' ), $order->get_order_number() ) ) . '</a>';
					if ( '' !== $summary_name ) {
						$out .= '<span class="gend-oc-sub">' . esc_html( $summary_name ) . '</span>';
					}
					$out .= '</div>';
					break;

				case 'order_date':
					$out .= '<div class="gend-oc-field gend-oc-date">';
					$out .= esc_html( $date_str );
					if ( $item_count > 0 ) {
						$out .= ' &middot; ' . esc_html( sprintf( /* translators: %d: number of items in the order. */ _n( '%d item', '%d items', $item_count, 'gend-society' ), $item_count ) );
					}
					$out .= '</div>';
					break;

				case 'order_status':
					$out .= '<div class="gend-oc-field">';
					$out .= '<span class="gend-oc-status gend-oc-status--' . esc_attr( $status_slug ) . '">' . esc_html( $status_label ) . '</span>';
					$out .= '</div>';
					break;

				case 'order_total':
					$out .= '<div class="gend-oc-field gend-oc-total">' . wp_kses_post( $order->get_formatted_order_total() ) . '</div>';
					break;

				case 'order_actions':
					$out .= '<div class="gend-oc-field gend-oc-actions">';
					foreach ( $actions as $key => $action ) {
						$btn_cls = 'gend-oc-btn gend-oc-btn--' . sanitize_html_class( $key );
						$out    .= '<a href="' . esc_url( $action['url'] ) . '" class="' . esc_attr( $btn_cls ) . '">' . esc_html( $action['name'] ) . '</a>';
					}
					$out .= '</div>';
					break;
			}
		}
		$out .= '</div>';
	}
	$out .= '</div>';
	return $out;
}

add_shortcode( 'gend_download_cards', 'gend_society_download_cards_shortcode' );
/**
 * Render designable WooCommerce download cards.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function gend_society_download_cards_shortcode( $atts ) {
	$a = shortcode_atts(
		array(
			'limit'  => '20',
			'fields' => 'dl_image,dl_name,dl_file,dl_remaining,dl_expires,dl_button',
			'layout' => 'list',
		),
		$atts,
		'gend_download_cards'
	);

	$css    = gend_society_account_cards_css();
	$layout = ( 'grid' === strtolower( (string) $a['layout'] ) ) ? 'grid' : 'list';
	$fields = gend_society_parse_card_fields(
		$a['fields'],
		array( 'dl_image', 'dl_name', 'dl_file', 'dl_remaining', 'dl_expires', 'dl_button' )
	);

	if ( ! is_user_logged_in() || ! function_exists( 'WC' ) ) {
		return $css . '<div class="gend-oc-empty">' . esc_html__( 'Sign in to view your downloads.', 'gend-society' ) . '</div>';
	}

	$downloads = array();
	if ( WC()->customer && is_callable( array( WC()->customer, 'get_downloadable_products' ) ) ) {
		$downloads = WC()->customer->get_downloadable_products();
	} elseif ( function_exists( 'wc_get_customer_available_downloads' ) ) {
		$downloads = wc_get_customer_available_downloads( get_current_user_id() );
	}

	if ( empty( $downloads ) ) {
		return $css . '<div class="gend-oc-empty">' . esc_html__( 'No downloads available yet.', 'gend-society' ) . '</div>';
	}

	$downloads = array_slice( $downloads, 0, max( 1, (int) $a['limit'] ) );
	$out       = $css . '<div class="gend-oc-list" data-layout="' . esc_attr( $layout ) . '">';

	foreach ( $downloads as $dl ) {
		$pid       = isset( $dl['product_id'] ) ? (int) $dl['product_id'] : 0;
		$pname     = isset( $dl['product_name'] ) ? $dl['product_name'] : '';
		$purl      = isset( $dl['product_url'] ) ? $dl['product_url'] : ( $pid ? get_permalink( $pid ) : '' );
		$file_name = isset( $dl['file']['name'] ) ? $dl['file']['name'] : ( isset( $dl['download_name'] ) ? $dl['download_name'] : '' );
		$dl_url    = isset( $dl['download_url'] ) ? $dl['download_url'] : '';
		$remaining = ( isset( $dl['downloads_remaining'] ) && '' !== (string) $dl['downloads_remaining'] )
			? sprintf( /* translators: %s: number of downloads left. */ _n( '%s remaining', '%s remaining', (int) $dl['downloads_remaining'], 'gend-society' ), $dl['downloads_remaining'] )
			: __( 'Unlimited', 'gend-society' );
		$expires   = ! empty( $dl['access_expires'] )
			? date_i18n( get_option( 'date_format' ), strtotime( $dl['access_expires'] ) )
			: __( 'Never', 'gend-society' );
		$thumb_url = $pid ? get_the_post_thumbnail_url( $pid, 'thumbnail' ) : '';
		if ( ! $thumb_url && function_exists( 'wc_placeholder_img_src' ) ) {
			$thumb_url = wc_placeholder_img_src( 'thumbnail' );
		}

		$out .= '<div class="gend-oc-card">';
		foreach ( $fields as $f ) {
			switch ( $f ) {
				case 'dl_image':
					$out .= '<div class="gend-oc-field gend-oc-thumbs">';
					if ( $thumb_url ) {
						$out .= '<img class="gend-oc-thumb" src="' . esc_url( $thumb_url ) . '" alt="' . esc_attr( $pname ) . '" loading="lazy" />';
					} else {
						$out .= '<span class="gend-oc-thumb">&#x2B07;</span>';
					}
					$out .= '</div>';
					break;

				case 'dl_name':
					$out .= '<div class="gend-oc-field gend-oc-meta">';
					if ( $purl ) {
						$out .= '<a class="gend-oc-num" href="' . esc_url( $purl ) . '" style="text-decoration:none;">' . esc_html( $pname ) . '</a>';
					} else {
						$out .= '<span class="gend-oc-num">' . esc_html( $pname ) . '</span>';
					}
					$out .= '</div>';
					break;

				case 'dl_file':
					$out .= '<div class="gend-oc-field gend-oc-sub">' . esc_html( $file_name ) . '</div>';
					break;

				case 'dl_remaining':
					$out .= '<div class="gend-oc-field"><span class="gend-oc-status">' . esc_html( $remaining ) . '</span></div>';
					break;

				case 'dl_expires':
					$out .= '<div class="gend-oc-field gend-oc-date">' . esc_html__( 'Expires:', 'gend-society' ) . ' ' . esc_html( $expires ) . '</div>';
					break;

				case 'dl_button':
					$out .= '<div class="gend-oc-field gend-oc-actions">';
					if ( $dl_url ) {
						$out .= '<a href="' . esc_url( $dl_url ) . '" class="gend-oc-btn gend-oc-btn--pay">' . esc_html__( 'Download', 'gend-society' ) . '</a>';
					}
					$out .= '</div>';
					break;
			}
		}
		$out .= '</div>';
	}

	$out .= '</div>';
	return $out;
}

add_shortcode( 'gend_payment_cards', 'gend_society_payment_cards_shortcode' );
/**
 * Render designable WooCommerce saved payment method cards.
 *
 * @param array $atts Shortcode attributes.
 * @return string
 */
function gend_society_payment_cards_shortcode( $atts ) {
	$a = shortcode_atts(
		array(
			'fields' => 'pay_icon,pay_name,pay_expires,pay_default,pay_actions',
			'layout' => 'list',
		),
		$atts,
		'gend_payment_cards'
	);

	$css    = gend_society_account_cards_css();
	$layout = ( 'grid' === strtolower( (string) $a['layout'] ) ) ? 'grid' : 'list';
	$fields = gend_society_parse_card_fields(
		$a['fields'],
		array( 'pay_icon', 'pay_name', 'pay_expires', 'pay_default', 'pay_actions' )
	);

	if ( ! is_user_logged_in() || ! class_exists( 'WC_Payment_Tokens' ) ) {
		return $css . '<div class="gend-oc-empty">' . esc_html__( 'Sign in to manage payment methods.', 'gend-society' ) . '</div>';
	}

	$tokens  = WC_Payment_Tokens::get_customer_tokens( get_current_user_id() );
	$add_url = function_exists( 'wc_get_endpoint_url' ) && function_exists( 'wc_get_page_permalink' )
		? wc_get_endpoint_url( 'add-payment-method', '', wc_get_page_permalink( 'myaccount' ) )
		: '';

	if ( empty( $tokens ) ) {
		$empty = $css . '<div class="gend-oc-empty">' . esc_html__( 'No saved payment methods found.', 'gend-society' ) . '</div>';
		if ( $add_url ) {
			$empty .= '<div class="gend-oc-footer-actions"><a href="' . esc_url( $add_url ) . '" class="gend-oc-btn gend-oc-btn--pay">' . esc_html__( 'Add payment method', 'gend-society' ) . '</a></div>';
		}
		return $empty;
	}

	$out = $css . '<div class="gend-oc-list" data-layout="' . esc_attr( $layout ) . '">';
	foreach ( $tokens as $token ) {
		$tid        = $token->get_id();
		$is_default = $token->is_default();
		$brand      = method_exists( $token, 'get_card_type' ) ? strtoupper( (string) $token->get_card_type() ) : strtoupper( (string) $token->get_type() );
		$last4      = method_exists( $token, 'get_last4' ) ? $token->get_last4() : '';
		$exp        = ( method_exists( $token, 'get_expiry_month' ) && method_exists( $token, 'get_expiry_year' ) )
			? sprintf( '%02d/%s', (int) $token->get_expiry_month(), substr( (string) $token->get_expiry_year(), -2 ) )
			: '';
		$label      = $last4 ? trim( $brand . ' •••• ' . $last4 ) : $token->get_display_name();

		$acct_url   = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '';
		$del_url    = $acct_url ? wp_nonce_url( wc_get_endpoint_url( 'delete-payment-method', $tid, $acct_url ), 'delete-payment-method-' . $tid ) : '';
		$def_url    = ( ! $is_default && $acct_url ) ? wp_nonce_url( wc_get_endpoint_url( 'set-default-payment-method', $tid, $acct_url ), 'set-default-payment-method-' . $tid ) : '';

		$out .= '<div class="gend-oc-card">';
		foreach ( $fields as $f ) {
			switch ( $f ) {
				case 'pay_icon':
					$out .= '<div class="gend-oc-field"><span class="gend-oc-card-icon">' . esc_html( $brand ? $brand : 'CARD' ) . '</span></div>';
					break;

				case 'pay_name':
					$out .= '<div class="gend-oc-field gend-oc-num">' . esc_html( $label ) . '</div>';
					break;

				case 'pay_expires':
					$out .= '<div class="gend-oc-field gend-oc-date">' . ( $exp ? esc_html__( 'Expires', 'gend-society' ) . ' ' . esc_html( $exp ) : '&mdash;' ) . '</div>';
					break;

				case 'pay_default':
					$out .= '<div class="gend-oc-field">';
					if ( $is_default ) {
						$out .= '<span class="gend-oc-status gend-oc-status--completed">' . esc_html__( 'Default', 'gend-society' ) . '</span>';
					}
					$out .= '</div>';
					break;

				case 'pay_actions':
					$out .= '<div class="gend-oc-field gend-oc-actions">';
					if ( $def_url ) {
						$out .= '<a href="' . esc_url( $def_url ) . '" class="gend-oc-btn">' . esc_html__( 'Make default', 'gend-society' ) . '</a>';
					}
					if ( $del_url ) {
						$out .= '<a href="' . esc_url( $del_url ) . '" class="gend-oc-btn gend-oc-btn--delete">' . esc_html__( 'Delete', 'gend-society' ) . '</a>';
					}
					$out .= '</div>';
					break;
			}
		}
		$out .= '</div>';
	}
	$out .= '</div>';

	if ( $add_url ) {
		$out .= '<div class="gend-oc-footer-actions"><a href="' . esc_url( $add_url ) . '" class="gend-oc-btn gend-oc-btn--pay">' . esc_html__( 'Add payment method', 'gend-society' ) . '</a></div>';
	}
	return $out;
}


/*
 * Owner 2026-11-30: a Design Studio "Full screen" editor opens in the same tab with gs_return=<the Studio URL, section
 * hash included>; the builder's back arrow goes back there instead of the post type's bare wp-admin list, and the
 * return survives the editor's save (post.php redirect). Only wp-admin URLs on this site are accepted.
 */
if ( ! function_exists( 'gend_society_studio_return_url' ) ) {
	function gend_society_studio_return_url( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}
		$url = wp_validate_redirect( esc_url_raw( $raw ), '' );
		return ( '' !== $url && 0 === strpos( $url, admin_url() ) ) ? $url : '';
	}
	add_filter(
		'gend_builder_back_url',
		static function ( $url, $post ) {
			$ret = isset( $_GET['gs_return'] ) ? gend_society_studio_return_url( wp_unslash( $_GET['gs_return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- a link target, validated above.
			return '' !== $ret ? $ret : $url;
		},
		20,
		2
	);
	add_filter(
		'redirect_post_location',
		static function ( $location ) {
			$ref = isset( $_POST['_wp_http_referer'] ) ? (string) wp_unslash( $_POST['_wp_http_referer'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- core verified the save; only read for the return link.
			$q   = $ref !== '' ? (string) wp_parse_url( $ref, PHP_URL_QUERY ) : '';
			if ( '' === $q ) {
				return $location;
			}
			parse_str( $q, $args );
			$ret = ! empty( $args['gs_return'] ) ? gend_society_studio_return_url( $args['gs_return'] ) : '';
			return '' !== $ret ? add_query_arg( 'gs_return', rawurlencode( $ret ), $location ) : $location;
		}
	);
}
