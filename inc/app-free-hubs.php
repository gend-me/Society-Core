<?php
/**
 * Free build (wordpress.org): Store and Social menus for sites that already run WooCommerce, BuddyPress or
 * myCRED.
 *
 *   Store    (WooCommerce active)
 *     Business            the store's business details, what is waiting, and the WooCommerce screens in one place
 *   Social   (BuddyPress or myCRED active)
 *     Member Management   (BuddyPress) members, sign-ups, groups and the BuddyPress screens in one place
 *     Point Bank          (myCRED) point types, top balances and the myCRED screens in one place
 *
 * These are free, working pages: each reads from the plugin it belongs to through that plugin's own functions
 * and links to that plugin's own screens. Nothing is locked, nothing calls gend.me, and no menu shows unless
 * its plugin is active. The full GenD Society plugin replaces them with the full Store Management, Member
 * Management and Point Bank dashboards when the site's membership includes them.
 *
 * The menu entries carry the same look as the App menu (assets/app-free.css, class gend-app-menu).
 *
 * Manifest: core tier, needs standalone + wporg; never in the full build (bin/dist/full.exclude).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_APP_STORE_MENU    = 'gend-app-store';
const GEND_SOCIETY_APP_STORE_PAGE    = 'gend-app-store-business';
const GEND_SOCIETY_APP_SOCIAL_MENU   = 'gend-app-social';
const GEND_SOCIETY_APP_MEMBERS_PAGE  = 'gend-app-members';
const GEND_SOCIETY_APP_POINTS_PAGE   = 'gend-app-points';
const GEND_SOCIETY_APP_HUBS_CACHE    = 'gend_society_app_hub_';
const GEND_SOCIETY_APP_HUBS_CACHE_S  = 300;

/**
 * Is WooCommerce running on this site?
 */
function gend_society_app_has_woocommerce(): bool {
	return class_exists( 'WooCommerce' ) && function_exists( 'WC' );
}

/**
 * Is BuddyPress running on this site?
 */
function gend_society_app_has_buddypress(): bool {
	return function_exists( 'buddypress' ) && function_exists( 'bp_is_active' );
}

/**
 * Is myCRED running on this site?
 */
function gend_society_app_has_mycred(): bool {
	return function_exists( 'mycred' ) && function_exists( 'mycred_get_types' );
}

add_filter( 'gend_society_app_menu_slugs', 'gend_society_app_hubs_menu_slugs' );
/**
 * The Store and Social menus take the App menu's look.
 *
 * @param array $slugs Top-level menu slugs.
 * @return array
 */
function gend_society_app_hubs_menu_slugs( $slugs ) {
	$slugs   = (array) $slugs;
	$slugs[] = GEND_SOCIETY_APP_STORE_MENU;
	$slugs[] = GEND_SOCIETY_APP_SOCIAL_MENU;
	return $slugs;
}

add_action( 'admin_menu', 'gend_society_app_hubs_register', 12 );
/**
 * Register the menus that apply to this site.
 */
function gend_society_app_hubs_register(): void {
	if ( gend_society_app_has_woocommerce() ) {
		add_menu_page(
			__( 'Store', 'gend-society' ),
			__( 'Store', 'gend-society' ),
			'manage_woocommerce',
			GEND_SOCIETY_APP_STORE_MENU,
			'__return_null',
			'dashicons-store',
			'3.11'
		);
		add_submenu_page(
			GEND_SOCIETY_APP_STORE_MENU,
			__( 'Business', 'gend-society' ),
			__( 'Business', 'gend-society' ),
			'manage_woocommerce',
			GEND_SOCIETY_APP_STORE_PAGE,
			'gend_society_app_render_store_page'
		);
		remove_submenu_page( GEND_SOCIETY_APP_STORE_MENU, GEND_SOCIETY_APP_STORE_MENU );
	}

	$buddypress = gend_society_app_has_buddypress();
	$mycred     = gend_society_app_has_mycred();
	if ( ! $buddypress && ! $mycred ) {
		return;
	}
	add_menu_page(
		__( 'Social', 'gend-society' ),
		__( 'Social', 'gend-society' ),
		'manage_options',
		GEND_SOCIETY_APP_SOCIAL_MENU,
		'__return_null',
		'dashicons-groups',
		'3.12'
	);
	if ( $buddypress ) {
		add_submenu_page(
			GEND_SOCIETY_APP_SOCIAL_MENU,
			__( 'Member Management', 'gend-society' ),
			__( 'Member Management', 'gend-society' ),
			'manage_options',
			GEND_SOCIETY_APP_MEMBERS_PAGE,
			'gend_society_app_render_members_page'
		);
	}
	if ( $mycred ) {
		add_submenu_page(
			GEND_SOCIETY_APP_SOCIAL_MENU,
			__( 'Point Bank', 'gend-society' ),
			__( 'Point Bank', 'gend-society' ),
			'manage_options',
			GEND_SOCIETY_APP_POINTS_PAGE,
			'gend_society_app_render_points_page'
		);
	}
	remove_submenu_page( GEND_SOCIETY_APP_SOCIAL_MENU, GEND_SOCIETY_APP_SOCIAL_MENU );
}

/*
 * -------------------------------------------------------------------------
 * Shared page parts
 * ---------------------------------------------------------------------- */

/**
 * Page header.
 *
 * @param string $eyebrow Small label.
 * @param string $title   Page title.
 * @param string $lead    One or two sentences.
 */
function gend_society_app_hub_header( string $eyebrow, string $title, string $lead ): void {
	?>
	<header class="gend-app-hero">
		<p class="gend-app-eyebrow"><?php echo esc_html( $eyebrow ); ?></p>
		<h1 class="gend-app-title"><?php echo esc_html( $title ); ?></h1>
		<p class="gend-app-lead"><?php echo esc_html( $lead ); ?></p>
	</header>
	<?php
}

/**
 * A row of figures.
 *
 * @param array<int,array{value:string,label:string}> $stats Figures.
 */
function gend_society_app_hub_stats( array $stats ): void {
	if ( ! $stats ) {
		return;
	}
	echo '<div class="gend-app-stats">';
	foreach ( $stats as $stat ) {
		echo '<div class="gend-app-stat"><b>' . esc_html( (string) $stat['value'] ) . '</b><span>' . esc_html( (string) $stat['label'] ) . '</span></div>';
	}
	echo '</div>';
}

/**
 * A grid of links to the other plugin's own screens. Links the current user may not open are left out.
 *
 * @param array<int,array{url:string,title:string,text:string,cap?:string}> $links Links.
 */
function gend_society_app_hub_links( array $links ): void {
	$shown = array();
	foreach ( $links as $link ) {
		if ( ! empty( $link['cap'] ) && ! current_user_can( $link['cap'] ) ) {
			continue;
		}
		$shown[] = $link;
	}
	if ( ! $shown ) {
		return;
	}
	echo '<ul class="gend-app-links">';
	foreach ( $shown as $link ) {
		echo '<li><a href="' . esc_url( $link['url'] ) . '"><strong>' . esc_html( $link['title'] ) . '</strong><span>' . esc_html( $link['text'] ) . '</span></a></li>';
	}
	echo '</ul>';
}

/**
 * The closing note under each page: what a gend.me membership changes here.
 *
 * @param string $text Note.
 */
function gend_society_app_hub_membership_note( string $text ): void {
	echo '<p class="gend-app-note" style="margin-top:20px">' . esc_html( $text ) . ' ';
	if ( current_user_can( 'manage_options' ) ) {
		echo '<a href="' . esc_url( gend_society_app_connect_page_url() ) . '">' . esc_html__( 'Connect to gend.me', 'gend-society' ) . '</a>';
	}
	echo '</p>';
}

/*
 * -------------------------------------------------------------------------
 * Store › Business (WooCommerce)
 * ---------------------------------------------------------------------- */

/**
 * Figures for the Business page, cached for five minutes.
 *
 * @return array{products:int,processing:int,on_hold:int,completed:int,customers:int}
 */
function gend_society_app_store_figures(): array {
	$cached = get_transient( GEND_SOCIETY_APP_HUBS_CACHE . 'store' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$products  = wp_count_posts( 'product' );
	$customers = new WP_User_Query(
		array(
			'role'        => 'customer',
			'number'      => 1,
			'fields'      => 'ID',
			'count_total' => true,
		)
	);
	$figures   = array(
		'products'   => isset( $products->publish ) ? (int) $products->publish : 0,
		'processing' => function_exists( 'wc_orders_count' ) ? (int) wc_orders_count( 'processing' ) : 0,
		'on_hold'    => function_exists( 'wc_orders_count' ) ? (int) wc_orders_count( 'on-hold' ) : 0,
		'completed'  => function_exists( 'wc_orders_count' ) ? (int) wc_orders_count( 'completed' ) : 0,
		'customers'  => (int) $customers->get_total(),
	);
	set_transient( GEND_SOCIETY_APP_HUBS_CACHE . 'store', $figures, GEND_SOCIETY_APP_HUBS_CACHE_S );
	return $figures;
}

/**
 * The store's business details, as WooCommerce holds them.
 *
 * @return array<int,array{label:string,value:string}>
 */
function gend_society_app_store_details(): array {
	$rows    = array();
	$rows[]  = array(
		'label' => __( 'Business name', 'gend-society' ),
		'value' => (string) get_bloginfo( 'name' ),
	);
	$address = array_filter(
		array(
			(string) get_option( 'woocommerce_store_address', '' ),
			(string) get_option( 'woocommerce_store_address_2', '' ),
			(string) get_option( 'woocommerce_store_city', '' ),
			(string) get_option( 'woocommerce_store_postcode', '' ),
		)
	);
	$rows[]  = array(
		'label' => __( 'Address', 'gend-society' ),
		'value' => $address ? implode( ', ', $address ) : __( 'Not set yet', 'gend-society' ),
	);
	if ( function_exists( 'wc_get_base_location' ) ) {
		$base    = (array) wc_get_base_location();
		$country = isset( $base['country'] ) ? (string) $base['country'] : '';
		$state   = isset( $base['state'] ) ? (string) $base['state'] : '';
		$names   = ( '' !== $country && isset( WC()->countries ) && is_object( WC()->countries ) ) ? (array) WC()->countries->get_countries() : array();
		$place   = isset( $names[ $country ] ) ? (string) $names[ $country ] : $country;
		if ( '' !== $state ) {
			$states = ( isset( WC()->countries ) && is_object( WC()->countries ) ) ? (array) WC()->countries->get_states( $country ) : array();
			$place  = ( isset( $states[ $state ] ) ? (string) $states[ $state ] : $state ) . ', ' . $place;
		}
		$rows[] = array(
			'label' => __( 'Country / region', 'gend-society' ),
			'value' => '' !== $place ? $place : __( 'Not set yet', 'gend-society' ),
		);
	}
	if ( function_exists( 'get_woocommerce_currency' ) ) {
		$rows[] = array(
			'label' => __( 'Currency', 'gend-society' ),
			'value' => (string) get_woocommerce_currency(),
		);
	}
	$gateways = 0;
	if ( isset( WC()->payment_gateways ) || method_exists( WC(), 'payment_gateways' ) ) {
		foreach ( (array) WC()->payment_gateways()->payment_gateways() as $gateway ) {
			if ( is_object( $gateway ) && isset( $gateway->enabled ) && 'yes' === $gateway->enabled ) {
				++$gateways;
			}
		}
	}
	$rows[] = array(
		'label' => __( 'Payment methods switched on', 'gend-society' ),
		'value' => number_format_i18n( $gateways ),
	);
	$rows[] = array(
		'label' => __( 'Taxes', 'gend-society' ),
		'value' => ( function_exists( 'wc_tax_enabled' ) && wc_tax_enabled() ) ? __( 'On', 'gend-society' ) : __( 'Off', 'gend-society' ),
	);
	return $rows;
}

/**
 * Render Store › Business.
 */
function gend_society_app_render_store_page(): void {
	if ( ! current_user_can( 'manage_woocommerce' ) || ! gend_society_app_has_woocommerce() ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to manage this store.', 'gend-society' ) );
	}
	$figures = gend_society_app_store_figures();
	?>
	<div class="wrap gend-app-wrap">
	<hr class="wp-header-end" />
	<div class="gend-app-page gend-app-hub">
		<?php
		gend_society_app_hub_header(
			__( 'Store', 'gend-society' ),
			__( 'Business', 'gend-society' ),
			__( 'Your store at a glance: what is waiting for you, the business details WooCommerce holds, and every store screen one click away.', 'gend-society' )
		);
		gend_society_app_hub_stats(
			array(
				array(
					'value' => number_format_i18n( $figures['processing'] ),
					'label' => __( 'Orders to fulfil', 'gend-society' ),
				),
				array(
					'value' => number_format_i18n( $figures['on_hold'] ),
					'label' => __( 'Orders on hold', 'gend-society' ),
				),
				array(
					'value' => number_format_i18n( $figures['completed'] ),
					'label' => __( 'Completed orders', 'gend-society' ),
				),
				array(
					'value' => number_format_i18n( $figures['products'] ),
					'label' => __( 'Products live', 'gend-society' ),
				),
				array(
					'value' => number_format_i18n( $figures['customers'] ),
					'label' => __( 'Customers', 'gend-society' ),
				),
			)
		);
		?>
		<div class="gend-app-grid">
			<section class="gend-app-card" aria-label="<?php esc_attr_e( 'Business details', 'gend-society' ); ?>">
				<h2 class="gend-app-h2"><?php esc_html_e( 'Business details', 'gend-society' ); ?></h2>
				<table class="widefat striped">
					<tbody>
						<?php foreach ( gend_society_app_store_details() as $row ) : ?>
							<tr><th scope="row"><?php echo esc_html( $row['label'] ); ?></th><td><?php echo esc_html( $row['value'] ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="gend-app-actions">
					<a class="gend-app-btn gend-app-btn--primary" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=general' ) ); ?>"><?php esc_html_e( 'Edit business details', 'gend-society' ); ?></a>
					<a class="gend-app-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ); ?>"><?php esc_html_e( 'Payments', 'gend-society' ); ?></a>
				</p>
			</section>
			<section class="gend-app-card" aria-label="<?php esc_attr_e( 'Store screens', 'gend-society' ); ?>">
				<h2 class="gend-app-h2"><?php esc_html_e( 'Run the store', 'gend-society' ); ?></h2>
				<?php
				gend_society_app_hub_links(
					array(
						array(
							'url'   => admin_url( 'admin.php?page=wc-orders' ),
							'title' => __( 'Orders', 'gend-society' ),
							'text'  => __( 'Fulfil, refund and follow up.', 'gend-society' ),
							'cap'   => 'edit_shop_orders',
						),
						array(
							'url'   => admin_url( 'edit.php?post_type=product' ),
							'title' => __( 'Products', 'gend-society' ),
							'text'  => __( 'Add and edit what you sell.', 'gend-society' ),
							'cap'   => 'edit_products',
						),
						array(
							'url'   => admin_url( 'admin.php?page=wc-admin&path=/customers' ),
							'title' => __( 'Customers', 'gend-society' ),
							'text'  => __( 'Who bought, and how often.', 'gend-society' ),
						),
						array(
							'url'   => admin_url( 'edit.php?post_type=shop_coupon' ),
							'title' => __( 'Coupons', 'gend-society' ),
							'text'  => __( 'Discount codes and offers.', 'gend-society' ),
							'cap'   => 'edit_shop_coupons',
						),
						array(
							'url'   => admin_url( 'admin.php?page=wc-settings&tab=shipping' ),
							'title' => __( 'Shipping', 'gend-society' ),
							'text'  => __( 'Zones, rates and pickup.', 'gend-society' ),
						),
						array(
							'url'   => admin_url( 'admin.php?page=wc-settings&tab=tax' ),
							'title' => __( 'Taxes', 'gend-society' ),
							'text'  => __( 'Rates and how prices are shown.', 'gend-society' ),
						),
						array(
							'url'   => admin_url( 'admin.php?page=wc-admin&path=/analytics/overview' ),
							'title' => __( 'Reports', 'gend-society' ),
							'text'  => __( 'Revenue, orders and products.', 'gend-society' ),
							'cap'   => 'view_woocommerce_reports',
						),
					)
				);
				?>
			</section>
		</div>
		<?php gend_society_app_hub_membership_note( __( 'A gend.me Store Owner membership adds the full Store Management, Sales Team and Contracts & Payments dashboards here.', 'gend-society' ) ); ?>
	</div>
	</div>
	<?php
}

/*
 * -------------------------------------------------------------------------
 * Social › Member Management (BuddyPress)
 * ---------------------------------------------------------------------- */

/**
 * Figures for the Member Management page, cached for five minutes.
 *
 * @return array{members:int,active:int,groups:int,pending:int}
 */
function gend_society_app_members_figures(): array {
	$cached = get_transient( GEND_SOCIETY_APP_HUBS_CACHE . 'members' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$users   = new WP_User_Query(
		array(
			'number'      => 1,
			'fields'      => 'ID',
			'count_total' => true,
		)
	);
	$pending = 0;
	if ( class_exists( 'BP_Signup' ) && is_callable( array( 'BP_Signup', 'count_signups' ) ) ) {
		$pending = (int) BP_Signup::count_signups();
	}
	$figures = array(
		'members' => (int) $users->get_total(),
		'active'  => function_exists( 'bp_core_get_active_member_count' ) ? (int) bp_core_get_active_member_count() : 0,
		'groups'  => ( bp_is_active( 'groups' ) && function_exists( 'groups_get_total_group_count' ) ) ? (int) groups_get_total_group_count() : -1,
		'pending' => $pending,
	);
	set_transient( GEND_SOCIETY_APP_HUBS_CACHE . 'members', $figures, GEND_SOCIETY_APP_HUBS_CACHE_S );
	return $figures;
}

/**
 * Render Social › Member Management.
 */
function gend_society_app_render_members_page(): void {
	if ( ! current_user_can( 'manage_options' ) || ! gend_society_app_has_buddypress() ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to manage members.', 'gend-society' ) );
	}
	$figures = gend_society_app_members_figures();
	$stats   = array(
		array(
			'value' => number_format_i18n( $figures['members'] ),
			'label' => __( 'Members', 'gend-society' ),
		),
		array(
			'value' => number_format_i18n( $figures['active'] ),
			'label' => __( 'Active members', 'gend-society' ),
		),
		array(
			'value' => number_format_i18n( $figures['pending'] ),
			'label' => __( 'Sign-ups waiting', 'gend-society' ),
		),
	);
	if ( $figures['groups'] >= 0 ) {
		$stats[] = array(
			'value' => number_format_i18n( $figures['groups'] ),
			'label' => __( 'Groups', 'gend-society' ),
		);
	}
	$newest = get_users(
		array(
			'number'  => 6,
			'orderby' => 'registered',
			'order'   => 'DESC',
			'fields'  => array( 'ID', 'display_name', 'user_registered' ),
		)
	);
	$links  = array(
		array(
			'url'   => admin_url( 'users.php' ),
			'title' => __( 'All members', 'gend-society' ),
			'text'  => __( 'Search, edit roles and remove accounts.', 'gend-society' ),
			'cap'   => 'list_users',
		),
		array(
			'url'   => admin_url( 'users.php?page=bp-signups' ),
			'title' => __( 'Sign-ups', 'gend-society' ),
			'text'  => __( 'Approve, resend or delete pending accounts.', 'gend-society' ),
			'cap'   => 'edit_users',
		),
	);
	if ( bp_is_active( 'xprofile' ) ) {
		$links[] = array(
			'url'   => admin_url( 'users.php?page=bp-profile-setup' ),
			'title' => __( 'Profile fields', 'gend-society' ),
			'text'  => __( 'What members fill in on their profile.', 'gend-society' ),
		);
	}
	if ( bp_is_active( 'groups' ) ) {
		$links[] = array(
			'url'   => admin_url( 'admin.php?page=bp-groups' ),
			'title' => __( 'Groups', 'gend-society' ),
			'text'  => __( 'Edit, moderate and delete groups.', 'gend-society' ),
		);
	}
	if ( bp_is_active( 'activity' ) ) {
		$links[] = array(
			'url'   => admin_url( 'admin.php?page=bp-activity' ),
			'title' => __( 'Activity', 'gend-society' ),
			'text'  => __( 'Moderate posts and mark spam.', 'gend-society' ),
		);
	}
	$links[] = array(
		'url'   => admin_url( 'options-general.php?page=bp-components' ),
		'title' => __( 'Community features', 'gend-society' ),
		'text'  => __( 'Switch BuddyPress components on or off.', 'gend-society' ),
	);
	$links[] = array(
		'url'   => admin_url( 'options-general.php?page=bp-settings' ),
		'title' => __( 'Community settings', 'gend-society' ),
		'text'  => __( 'Registration, avatars and privacy options.', 'gend-society' ),
	);
	?>
	<div class="wrap gend-app-wrap">
	<hr class="wp-header-end" />
	<div class="gend-app-page gend-app-hub">
		<?php
		gend_society_app_hub_header(
			__( 'Social', 'gend-society' ),
			__( 'Member Management', 'gend-society' ),
			__( 'Your community at a glance: who joined, who is waiting for approval, and every member screen one click away.', 'gend-society' )
		);
		gend_society_app_hub_stats( $stats );
		?>
		<div class="gend-app-grid">
			<section class="gend-app-card" aria-label="<?php esc_attr_e( 'Newest members', 'gend-society' ); ?>">
				<h2 class="gend-app-h2"><?php esc_html_e( 'Newest members', 'gend-society' ); ?></h2>
				<table class="widefat striped">
					<tbody>
						<?php foreach ( (array) $newest as $user ) : ?>
							<tr>
								<th scope="row">
									<?php if ( current_user_can( 'edit_user', (int) $user->ID ) ) : ?>
										<a href="<?php echo esc_url( get_edit_user_link( (int) $user->ID ) ); ?>"><?php echo esc_html( (string) $user->display_name ); ?></a>
									<?php else : ?>
										<?php echo esc_html( (string) $user->display_name ); ?>
									<?php endif; ?>
								</th>
								<td><?php echo esc_html( mysql2date( get_option( 'date_format' ), (string) $user->user_registered ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="gend-app-actions">
					<a class="gend-app-btn gend-app-btn--primary" href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>"><?php esc_html_e( 'All members', 'gend-society' ); ?></a>
					<?php if ( $figures['pending'] > 0 ) : ?>
						<a class="gend-app-btn" href="<?php echo esc_url( admin_url( 'users.php?page=bp-signups' ) ); ?>"><?php esc_html_e( 'Review sign-ups', 'gend-society' ); ?></a>
					<?php endif; ?>
				</p>
			</section>
			<section class="gend-app-card" aria-label="<?php esc_attr_e( 'Community screens', 'gend-society' ); ?>">
				<h2 class="gend-app-h2"><?php esc_html_e( 'Run the community', 'gend-society' ); ?></h2>
				<?php gend_society_app_hub_links( $links ); ?>
			</section>
		</div>
		<?php gend_society_app_hub_membership_note( __( 'A gend.me Social Connector membership adds the full Member Management dashboard here.', 'gend-society' ) ); ?>
	</div>
	</div>
	<?php
}

/*
 * -------------------------------------------------------------------------
 * Social › Point Bank (myCRED)
 * ---------------------------------------------------------------------- */

/**
 * Point types with their top balances, cached for five minutes.
 *
 * @return array<int,array{key:string,name:string,top:array<int,array{id:int,name:string,balance:string}>,holders:int}>
 */
function gend_society_app_points_figures(): array {
	$cached = get_transient( GEND_SOCIETY_APP_HUBS_CACHE . 'points' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$out = array();
	foreach ( (array) mycred_get_types() as $key => $label ) {
		$key    = sanitize_key( (string) $key );
		$mycred = mycred( $key );
		$query  = new WP_User_Query(
			array(
				'number'      => 5,
				'meta_key'    => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- five rows, cached for five minutes.
				'orderby'     => 'meta_value_num',
				'order'       => 'DESC',
				'fields'      => array( 'ID', 'display_name' ),
				'count_total' => true,
			)
		);
		$top    = array();
		foreach ( (array) $query->get_results() as $user ) {
			$balance = is_object( $mycred ) && method_exists( $mycred, 'get_users_balance' ) ? $mycred->get_users_balance( (int) $user->ID, $key ) : get_user_meta( (int) $user->ID, $key, true );
			$top[]   = array(
				'id'      => (int) $user->ID,
				'name'    => (string) $user->display_name,
				'balance' => ( is_object( $mycred ) && method_exists( $mycred, 'format_creds' ) ) ? wp_strip_all_tags( (string) $mycred->format_creds( $balance ) ) : (string) $balance,
			);
		}
		$out[] = array(
			'key'     => $key,
			'name'    => (string) $label,
			'top'     => $top,
			'holders' => (int) $query->get_total(),
		);
	}
	set_transient( GEND_SOCIETY_APP_HUBS_CACHE . 'points', $out, GEND_SOCIETY_APP_HUBS_CACHE_S );
	return $out;
}

/**
 * Render Social › Point Bank.
 */
function gend_society_app_render_points_page(): void {
	if ( ! current_user_can( 'manage_options' ) || ! gend_society_app_has_mycred() ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to manage points.', 'gend-society' ) );
	}
	$types   = gend_society_app_points_figures();
	$holders = 0;
	foreach ( $types as $type ) {
		$holders = max( $holders, $type['holders'] );
	}
	$main  = defined( 'MYCRED_SLUG' ) ? (string) MYCRED_SLUG : 'mycred';
	$links = array(
		array(
			'url'   => admin_url( 'admin.php?page=' . $main ),
			'title' => __( 'Points log', 'gend-society' ),
			'text'  => __( 'Every award and deduction.', 'gend-society' ),
		),
		array(
			'url'   => admin_url( 'admin.php?page=' . $main . '-hooks' ),
			'title' => __( 'Ways to earn', 'gend-society' ),
			'text'  => __( 'Which actions give or take points.', 'gend-society' ),
		),
		array(
			'url'   => admin_url( 'users.php' ),
			'title' => __( 'Member balances', 'gend-society' ),
			'text'  => __( 'See and adjust a member\'s balance.', 'gend-society' ),
			'cap'   => 'list_users',
		),
		array(
			'url'   => admin_url( 'admin.php?page=' . $main . '-addons' ),
			'title' => __( 'Add-ons', 'gend-society' ),
			'text'  => __( 'Ranks, badges, transfers and more.', 'gend-society' ),
		),
		array(
			'url'   => admin_url( 'admin.php?page=' . $main . '-settings' ),
			'title' => __( 'Point settings', 'gend-society' ),
			'text'  => __( 'Names, format and who is excluded.', 'gend-society' ),
		),
	);
	if ( post_type_exists( 'mycred_rank' ) ) {
		$links[] = array(
			'url'   => admin_url( 'edit.php?post_type=mycred_rank' ),
			'title' => __( 'Ranks', 'gend-society' ),
			'text'  => __( 'Levels members reach as they earn.', 'gend-society' ),
		);
	}
	if ( post_type_exists( 'mycred_badge' ) ) {
		$links[] = array(
			'url'   => admin_url( 'edit.php?post_type=mycred_badge' ),
			'title' => __( 'Badges', 'gend-society' ),
			'text'  => __( 'Rewards for reaching a goal.', 'gend-society' ),
		);
	}
	?>
	<div class="wrap gend-app-wrap">
	<hr class="wp-header-end" />
	<div class="gend-app-page gend-app-hub">
		<?php
		gend_society_app_hub_header(
			__( 'Social', 'gend-society' ),
			__( 'Point Bank', 'gend-society' ),
			__( 'Your points programme at a glance: the point types you run, who holds the most, and every points screen one click away.', 'gend-society' )
		);
		gend_society_app_hub_stats(
			array(
				array(
					'value' => number_format_i18n( count( $types ) ),
					'label' => __( 'Point types', 'gend-society' ),
				),
				array(
					'value' => number_format_i18n( $holders ),
					'label' => __( 'Members with a balance', 'gend-society' ),
				),
			)
		);
		?>
		<div class="gend-app-grid">
			<section class="gend-app-card" aria-label="<?php esc_attr_e( 'Top balances', 'gend-society' ); ?>">
				<h2 class="gend-app-h2"><?php esc_html_e( 'Top balances', 'gend-society' ); ?></h2>
				<?php foreach ( $types as $type ) : ?>
					<h3><?php echo esc_html( $type['name'] ); ?></h3>
					<?php if ( ! $type['top'] ) : ?>
						<p class="gend-app-note"><?php esc_html_e( 'No member holds these points yet.', 'gend-society' ); ?></p>
					<?php else : ?>
						<table class="widefat striped">
							<tbody>
								<?php foreach ( $type['top'] as $row ) : ?>
									<tr><th scope="row"><?php echo esc_html( $row['name'] ); ?></th><td><?php echo esc_html( $row['balance'] ); ?></td></tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				<?php endforeach; ?>
			</section>
			<section class="gend-app-card" aria-label="<?php esc_attr_e( 'Points screens', 'gend-society' ); ?>">
				<h2 class="gend-app-h2"><?php esc_html_e( 'Run the programme', 'gend-society' ); ?></h2>
				<?php gend_society_app_hub_links( $links ); ?>
			</section>
		</div>
		<?php gend_society_app_hub_membership_note( __( 'A gend.me Social Connector membership adds the full Point Bank with member wallets here.', 'gend-society' ) ); ?>
	</div>
	</div>
	<?php
}
