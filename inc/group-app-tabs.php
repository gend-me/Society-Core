<?php
/**
 * BuddyPress group tabs that surface the linked web app's management
 * controls right inside the group nav. Each tab mirrors the matching
 * wp-admin sub-tab on the customer dashboard so an admin who lands on
 * a group page on gend.me sees the same surface they'd see if they
 * logged into the underlying install.
 *
 *   Group → Feature Suite  ↔  wp-admin → dashboard → Feature Suite
 *   Group → User Access    ↔  wp-admin → dashboard → User Access
 *   Group → Hosting        ↔  wp-admin → dashboard → Hosting
 *   Group → Compute Gas    ↔  wp-admin → dashboard → Compute Gas
 *
 * Each tab is gated on group-admin OR site-admin so only people with
 * authority over the web app see them. Display callbacks reuse the
 * existing render functions (gs_render_feature_cards_widget,
 * gs_render_hosting_tab, feature-access.php) so what the user sees in
 * the group matches what they'd see in the dashboard — same widgets,
 * same AJAX endpoints, same modals.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Resolve the install_id linked to the current group, if any.
 *
 * Membership-system glue stores `gdc_membership_id` as group meta when
 * a customer's WP-Ultimo membership is wired up to their Business
 * Group. Use that to look up the membership's primary site, then read
 * the site's gdc_install_id meta. Returns '' on unpaired groups.
 */
function gend_society_group_get_linked_install_id( $group_id ) {
    $group_id = (int) $group_id;
    if ( ! $group_id || ! function_exists( 'groups_get_groupmeta' ) ) return '';
    $membership_id = (int) groups_get_groupmeta( $group_id, 'gdc_membership_id' );
    if ( ! $membership_id || ! function_exists( 'wu_get_membership' ) ) return '';
    $membership = wu_get_membership( $membership_id );
    if ( ! $membership ) return '';
    $sites = method_exists( $membership, 'get_sites' ) ? $membership->get_sites() : array();
    if ( ! is_array( $sites ) || empty( $sites ) ) {
        // Phase 108: a Connected (self-hosted, site-less) membership keeps the install on the membership record.
        return gend_society_group_connected_record_meta( $membership, 'gdc_install_id' );
    }
    $primary = $sites[0];
    if ( ! is_object( $primary ) || ! method_exists( $primary, 'get_meta' ) ) return '';
    return (string) $primary->get_meta( 'gdc_install_id', '' );
}

/**
 * Phase 108: one meta value of a Connected install record (membership meta on a
 * site-less self-hosted membership). '' unless the membership is self-hosted and
 * its connection is not disconnected. Only used where the membership has no
 * site rows, so groups with sites keep their 1.3.1 behaviour.
 *
 * @param object $membership WU membership.
 * @param string $key        Meta key.
 */
function gend_society_group_connected_record_meta( $membership, $key ) {
    if ( ! is_object( $membership ) || ! method_exists( $membership, 'get_meta' ) ) return '';
    if ( ! $membership->get_meta( 'gdc_self_hosted', false ) ) return '';
    if ( 'disconnected' === (string) $membership->get_meta( 'gdc_connection_state', '' ) ) return '';
    return (string) $membership->get_meta( $key, '' );
}

/**
 * Phase 108: fire gend_society_group_hosting_connect_panel (vendor-app-manager's
 * purchase-free pairing panel) at most once per page. Both the Hosting tab and the
 * Compute Gas tab call this; the panel prints nothing for groups with a paid site.
 *
 * @param int $group_id BuddyPress group id.
 */
function gend_society_group_hosting_connect_panel( $group_id ) {
    // Owner 2026-11-12: "Connect your own WordPress site" lives on the Digital Society plugin page
    // (/grow/downloads/digital-society-plugin/#connect, [gend_connect_wordpress]); group tabs no longer show it.
    if ( ! apply_filters( 'gend_society_group_tabs_show_connect_panel', false, (int) $group_id ) ) return;
    if ( did_action( 'gend_society_group_hosting_connect_panel' ) ) return;
    ob_start();
    do_action( 'gend_society_group_hosting_connect_panel', (int) $group_id );
    $panel = (string) ob_get_clean();
    // Target of the group's connect entry point (gend_society_group_connect_link_url()); only when a panel printed.
    if ( '' !== $panel ) echo '<span id="gend-society-connect-panel" class="gs-connect-panel-anchor"></span>';
    echo $panel; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the panel callbacks escape their own markup.
}

/**
 * Common access gate — only group admins or site admins see these tabs.
 * Falls back to false on non-group contexts so the extension just
 * doesn't render.
 */
function gend_society_group_tabs_user_has_access() {
    if ( ! is_user_logged_in() ) return false;
    if ( current_user_can( 'manage_options' ) ) return true;
    if ( ! function_exists( 'bp_is_group' ) || ! bp_is_group() ) return false;
    if ( function_exists( 'bp_group_is_admin' ) && bp_group_is_admin() ) return true;
    if ( function_exists( 'bp_group_is_mod' ) && bp_group_is_mod() ) return true;
    return false;
}

/**
 * Small chrome around every tab's content so it picks up the glass
 * treatment defined in frontend-bar.php (.gs-group-tab-panel) and
 * shows the linked install URL when one is known.
 */
function gend_society_group_tab_open( $title, $intro, $group_id ) {
    $install_id = gend_society_group_get_linked_install_id( $group_id );
    $app_link = '';
    if ( function_exists( 'wu_get_membership' ) && function_exists( 'groups_get_groupmeta' ) ) {
        $mid = (int) groups_get_groupmeta( $group_id, 'gdc_membership_id' );
        if ( $mid ) {
            $mem = wu_get_membership( $mid );
            if ( $mem && method_exists( $mem, 'get_sites' ) ) {
                $sites = $mem->get_sites();
                if ( ! empty( $sites[0] ) && method_exists( $sites[0], 'get_active_site_url' ) ) {
                    $app_link = (string) $sites[0]->get_active_site_url();
                } elseif ( ! empty( $sites[0] ) && method_exists( $sites[0], 'get_site_url' ) ) {
                    $app_link = (string) $sites[0]->get_site_url();
                }
            }
        }
    }
    // Phase 108: a Connected (site-less) install links to its own wp-admin as reported by the plugin.
    $admin_link = $app_link ? trailingslashit( $app_link ) . 'wp-admin/' : '';
    if ( ! $app_link && ! empty( $mem ) && empty( $sites ) ) {
        $admin_link = gend_society_group_connected_record_meta( $mem, 'gdc_install_admin_url' );
        if ( '' === $admin_link ) {
            $external   = gend_society_group_connected_record_meta( $mem, 'gdc_external_url' );
            $admin_link = '' !== $external ? trailingslashit( $external ) . 'wp-admin/' : '';
        }
        $app_link = $admin_link;
    }
    ?>
    <div class="gs-group-tab-panel">
        <div style="display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; margin-bottom:14px;">
            <div>
                <h3 style="margin:0 0 4px; color:#fff; font-size:1.15rem;"><?php echo esc_html( $title ); ?></h3>
                <p style="margin:0; color:#cbd5f5; font-size:0.88rem;"><?php echo esc_html( $intro ); ?></p>
            </div>
            <?php if ( $app_link ) : ?>
                <a href="<?php echo esc_url( $admin_link ); ?>" target="_blank" rel="noopener" style="background:rgba(78,170,255,0.18); border:1px solid rgba(78,170,255,0.45); color:#fff; padding:8px 14px; border-radius:8px; text-decoration:none; font-weight:600; font-size:0.82rem;">
                    Open Web App Admin →
                </a>
            <?php endif; ?>
        </div>
        <div class="gs-group-tab-body">
    <?php
}
function gend_society_group_tab_close() {
    echo '</div></div>';
}

if ( class_exists( 'BP_Group_Extension' ) ) :

    /**
     * Feature Suite — the plugin / feature-cards grid the customer sees
     * on wp-admin → Feature Suite.
     */
    class Gend_Society_Group_Tab_Feature_Suite extends BP_Group_Extension {
        public function __construct() {
            parent::init( array(
                'slug'              => 'feature-suite',
                'name'              => __( 'Feature Suite', 'gend-society' ),
                'nav_item_position' => 50,
                // Mirror the args shape the PSOO_*_Group_Extension classes
                // use (those tabs render fine). nav_item_name +
                // display_hook + template_file are what BP_Group_Extension
                // keys on at registration; without them the nav item gets
                // silently skipped on some BP builds.
                'show_tab'          => 'anyone',
                'nav_item_name'     => __( 'Feature Suite', 'gend-society' ),
                'display_hook'      => 'groups_custom_group_boxes',
                'template_file'     => 'groups/single/plugins',
            ) );
        }
        /**
         * Phase 100-04: routes through the Group Page resolution system
         * so feature-suite's content becomes editable via Group Pages,
         * same as the 6 original projects-owned endpoints.
         */
        public function display( $group_id = null ) {
            $group_id = $group_id ?: bp_get_current_group_id();
            // Everyone who cannot open this admin dashboard gets its landing page (projects group-visitor-sales.php).
            if ( ! gend_society_group_tabs_user_has_access() ) {
                if ( function_exists( 'psoo_gvs_render' ) ) echo psoo_gvs_render( $group_id, 'feature-suite' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
                return;
            }
            if ( function_exists( 'gdc_gs_render_endpoint' ) ) {
                echo gdc_gs_render_endpoint( $group_id, 'feature-suite' ); // phpcs:ignore WordPress.Security.EscapeOutput -- pre-rendered, resolved block content
            } else {
                self::render_legacy_content( $group_id );
            }
        }

        /**
         * The original display() body, extracted verbatim. MUST NEVER
         * re-invoke display() — see Plan 97-02's business-plan recursion
         * fix for why.
         */
        public static function render_legacy_content( $group_id ) {
            if ( ! gend_society_group_tabs_user_has_access() ) return;
            // No gs_group_tab_open() wrapper — gs_render_group_feature_suite()
            // ships its own scoped chrome (plan badge hero + filter bar) so
            // the wrapper's small title strip would only duplicate it.
            if ( function_exists( 'gend_society_render_group_feature_suite' ) ) {
                gend_society_render_group_feature_suite( $group_id );
            } elseif ( function_exists( 'gend_society_render_feature_cards_widget' ) ) {
                // Legacy fallback: hub-local plugin grid. Only fires if the
                // vendor-app-manager catalog helpers didn't load (defensive —
                // wouldn't ship on a healthy install).
                gend_society_group_tab_open(
                    __( 'Feature Suite', 'gend-society' ),
                    __( 'Plugins and features available to this web app.', 'gend-society' ),
                    $group_id
                );
                gend_society_render_feature_cards_widget();
                gend_society_group_tab_close();
            } else {
                echo '<p style="color:rgba(203,213,245,0.7);">Feature suite module is not available on this install.</p>';
            }
        }
    }

    // User Access is no longer a standalone group tab — its content
    // has been folded into the Organization (members-hub) page via the
    // `psoo_group_members_after_render` action hook. See
    // gs_group_render_user_access_below_members() at the bottom of this file.

    /**
     * Hosting — Dashboard / Domains / Logs / Tables / Containers /
     * Backups. Reuses gs_render_hosting_tab() so the sidebar nav and
     * every sub-panel render identically to the dashboard surface.
     */
    class Gend_Society_Group_Tab_Hosting extends BP_Group_Extension {
        public function __construct() {
            parent::init( array(
                'slug'              => 'hosting',
                'name'              => __( 'Hosting', 'gend-society' ),
                'nav_item_position' => 70,
                'show_tab'          => 'anyone',
                'nav_item_name'     => __( 'Hosting', 'gend-society' ),
                'display_hook'      => 'groups_custom_group_boxes',
                'template_file'     => 'groups/single/plugins',
            ) );
        }
        /**
         * Phase 100-04: routes through the Group Page resolution system.
         * The site-default gdc_group_page post for 'hosting' already
         * exists with real content (seeded Phase 97-05) -- this plan only
         * changes WHICH plugin's content-callback that post's
         * endpoint-panel block dispatches to (see the self-registered
         * filter below), completing the ownership transfer Plan 100-03
         * started by retiring projects' competing registration.
         */
        public function display( $group_id = null ) {
            $group_id = $group_id ?: bp_get_current_group_id();
            // Everyone who cannot open this admin dashboard gets its landing page (projects group-visitor-sales.php).
            if ( ! gend_society_group_tabs_user_has_access() ) {
                if ( function_exists( 'psoo_gvs_render' ) ) echo psoo_gvs_render( $group_id, 'hosting' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
                return;
            }
            if ( function_exists( 'gdc_gs_render_endpoint' ) ) {
                echo gdc_gs_render_endpoint( $group_id, 'hosting' ); // phpcs:ignore WordPress.Security.EscapeOutput -- pre-rendered, resolved block content
            } else {
                self::render_legacy_content( $group_id );
            }
        }

        /**
         * The original display() body, extracted verbatim. MUST NEVER
         * re-invoke display().
         */
        public static function render_legacy_content( $group_id ) {
            if ( ! gend_society_group_tabs_user_has_access() ) return;
            // No gs_group_tab_open() wrapper — the new suite header below
            // is the only chrome we need. (Same fix that landed on the
            // Compute Gas tab — the wrapper rendered a duplicate title.)
            // Phase 108: vendor-app-manager renders the purchase-free "Connect your
            // own WordPress site" pairing panel here (group admins, groups without
            // a paid site). For other groups the action renders nothing.
            gend_society_group_hosting_connect_panel( (int) $group_id );
            gend_society_group_render_hosting_suite( $group_id );
        }
    }

    /*
     * v12.1 — Hide the standalone 'Connected Devices' (hosting) nav item.
     * Its content is now the Storage tab under Compute Gas. Direct URL to
     * /groups/{slug}/hosting/ still resolves for backward-compat (extension
     * stays registered), but the header nav no longer surfaces the tab.
     */
    // Owner 2026-12-07: no longer hidden. Hosting is a group menu item again (between Organization and Payments); its page
    // is rendered by mu-plugins/gend-go-live.php (gdc_gs_endpoint_content_callbacks @20). The filter function stays defined.
    if ( ! function_exists( 'gend_society_hide_hosting_from_bridge_header_nav' ) ) {
        function gend_society_hide_hosting_from_bridge_header_nav( $whitelist, $group = null ) {
            if ( ! is_array( $whitelist ) ) return $whitelist;
            return array_values( array_diff( $whitelist, array( 'hosting' ) ) );
        }
    }

    /**
     * Resolve the per-group, per-user gates that determine which of the
     * three Compute Gas stat panels are LIVE vs in their empty CTA state.
     *
     *   compute_active   → hosting plan supports on-chain compute tracking
     *                      (networked / containers / server). Self-hosted
     *                      and missing plans show the upgrade CTA.
     *   payments_active  → _psoo_group_payments_active group_meta is true.
     *                      When false, the activate-payments CTA points
     *                      at the group's Payments tab.
     *   node_active      → current user has a registered Gas Station
     *                      blockchain node (_gend_chain_node_active
     *                      user_meta). When false, the three connect-
     *                      device options render instead.
     *
     * URLs returned alongside each gate so the rendering function
     * doesn't need to re-resolve them.
     */
    function gend_society_compute_gas_resolve_state( $group_id, $uid ) {
        $group = function_exists( 'groups_get_group' ) ? groups_get_group( (int) $group_id ) : null;
        $group_link = ( $group && function_exists( 'bp_get_group_permalink' ) ) ? trailingslashit( bp_get_group_permalink( $group ) ) : '';

        // 1. Compute gate — uses the hosting helper from group-hosting-tab.
        $plan = function_exists( 'psoo_get_group_hosting_plan' ) ? psoo_get_group_hosting_plan( (int) $group_id ) : array();
        $sub  = isset( $plan['subgroup'] ) ? (string) $plan['subgroup'] : '';
        $compute_active = in_array( $sub, array( 'networked', 'containers', 'server' ), true );
        $compute_plan_url = isset( $plan['plan_url'] ) ? (string) $plan['plan_url'] : ( $group_link . 'hosting/' );

        // 2. Payments gate.
        $payments_active = function_exists( 'groups_get_groupmeta' )
            ? (bool) groups_get_groupmeta( (int) $group_id, '_psoo_group_payments_active', true )
            : false;
        $payments_activate_url = $group_link . 'payments/';

        // 3. Node gate. The desktop app + node-runner set this user_meta
        // when a Gas Station device successfully registers. We also fall
        // through to any super-admin-managed "node owner" mapping.
        $node_active = (bool) get_user_meta( (int) $uid, '_gend_chain_node_active', true );
        if ( ! $node_active && class_exists( 'Gend_Chain_Node_Scoring' ) ) {
            $caps = get_site_option( 'gend_chain_node_capabilities', array() );
            if ( is_array( $caps ) ) {
                foreach ( $caps as $node ) {
                    if ( is_array( $node ) && (int) ( $node['owner_user_id'] ?? 0 ) === (int) $uid ) {
                        $node_active = true;
                        break;
                    }
                }
            }
        }

        return array(
            'is_super'              => is_super_admin( (int) $uid ), // site-admin check, not a hub signal (104 audit)
            'compute_active'        => $compute_active,
            'compute_plan_url'      => $compute_plan_url,
            'compute_subgroup'      => $sub,
            'payments_active'       => $payments_active,
            'payments_activate_url' => $payments_activate_url,
            'node_active'           => $node_active,
            'gas_station_docs_url'  => 'https://gend.me/grow/blockchain/gas-station/',
            'gas_station_desktop_url' => 'https://gend.me/grow/downloads/gend-web-builder-desktop-app/',
            'gas_station_mobile_url'  => 'https://gend.me/mobile-node-app/',
            'gas_station_server_url'  => 'https://gend.me/server-cli-docs/',
        );
    }

    /**
     * Compute Gas — the value-prop explainer + current-period spend.
     * Pure presentational + AJAX-fetched stats; works the same in a
     * group context as on wp-admin.
     */
    class Gend_Society_Group_Tab_Compute_Gas extends BP_Group_Extension {
        public function __construct() {
            parent::init( array(
                'slug'              => 'compute-gas',
                'name'              => __( 'Compute Gas', 'gend-society' ),
                'nav_item_position' => 80,
                'show_tab'          => 'anyone',
                'nav_item_name'     => __( 'Compute Gas', 'gend-society' ),
                'display_hook'      => 'groups_custom_group_boxes',
                'template_file'     => 'groups/single/plugins',
            ) );
        }
        public static function render_legacy_content( $group_id, $forced_tab = '' ) {
            if ( ! gend_society_group_tabs_user_has_access() ) return;
            $group_id = $group_id ?: bp_get_current_group_id();
            // No gs_group_tab_open() wrapper here — the new design's two
            // glass panels already provide their own chrome, and the
            // wrapper's title/intro strip was rendering as a duplicate of
            // the dashboard's own H2.
            $ajax_url = admin_url( 'admin-ajax.php' );
            $nonce    = wp_create_nonce( 'gs_membership_action' );
            $uid      = 'gs-cg-' . (int) $group_id;
            // Deep-link support: /compute-gas/gas-stations/ lands on the
            // matching tab. Legacy power/storage links land on Consumed Gas.
            $cg_active_tab = function_exists( 'bp_action_variable' ) ? (string) bp_action_variable( 0 ) : '';
            if ( in_array( $cg_active_tab, array( 'power', 'storage' ), true ) ) {
                $cg_active_tab = 'consumed-gas';
            }
            if ( ! in_array( $cg_active_tab, array( 'consumed-gas', 'gas-stations' ), true ) ) {
                $cg_active_tab = 'consumed-gas';
            }
            // $forced_tab lets a caller embed just ONE panel with no tab
            // switcher at all (operator directive) -- used by the Earnings
            // -> Gas Stations sub-tab, which is already inside a
            // "Gas Stations"-labeled context and shouldn't also offer a
            // "Consumed Gas" choice or a nav bar to switch away from it.
            $gs_cg_hide_nav = false;
            if ( in_array( $forced_tab, array( 'consumed-gas', 'gas-stations' ), true ) ) {
                $cg_active_tab  = $forced_tab;
                $gs_cg_hide_nav = true;
            }
            $gs_gas_earnings = array();
            global $wpdb;
            $gs_gas_ledger = $wpdb->base_prefix . 'gdc_gas_ledger';
            // The viewer's own stations only: what other members' devices earn is theirs to see, not this group's.
            $gs_gas_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT station_id, SUM(units) AS units, SUM(owner_amount) AS owner_amount, MAX(created_at) AS last_earned
                 FROM {$gs_gas_ledger}
                 WHERE station_id <> '' AND station_user_id = %d
                 GROUP BY station_id
                 ORDER BY owner_amount DESC",
                get_current_user_id()
            ), ARRAY_A );
            foreach ( (array) $gs_gas_rows as $gs_gas_row ) {
                $gs_gas_earnings[] = array(
                    'station_id'   => (string) ( $gs_gas_row['station_id'] ?? '' ),
                    'units'        => (float) ( $gs_gas_row['units'] ?? 0 ),
                    'owner_amount' => (float) ( $gs_gas_row['owner_amount'] ?? 0 ),
                    'last_earned'  => (string) ( $gs_gas_row['last_earned'] ?? '' ),
                );
            }
            // Pre-compute per-device earning + savings for the Gas Stations tab.
            // Source: Gend_Chain_Node_Scoring (per-device ledger). Falls through
            // to 0 when the class isn't loaded or the user has no registered
            // nodes — the UI still renders + explains the flow.
            $gs_device_stats = array(
                'server'  => array( 'earned' => 0.0, 'saved' => 0.0, 'count' => 0 ),
                'desktop' => array( 'earned' => 0.0, 'saved' => 0.0, 'count' => 0 ),
                'mobile'  => array( 'earned' => 0.0, 'saved' => 0.0, 'count' => 0 ),
            );
            if ( class_exists( 'Gend_Chain_Node_Scoring' )
                && method_exists( 'Gend_Chain_Node_Scoring', 'device_type_summary' ) ) {
                $summary = Gend_Chain_Node_Scoring::device_type_summary( get_current_user_id() );
                if ( is_array( $summary ) ) {
                    foreach ( array( 'server', 'desktop', 'mobile' ) as $dt ) {
                        if ( isset( $summary[ $dt ] ) && is_array( $summary[ $dt ] ) ) {
                            $gs_device_stats[ $dt ]['earned'] = (float) ( $summary[ $dt ]['earned_dgen'] ?? 0 );
                            $gs_device_stats[ $dt ]['saved']  = (float) ( $summary[ $dt ]['saved_dgen']  ?? 0 );
                            $gs_device_stats[ $dt ]['count']  = (int)   ( $summary[ $dt ]['count']       ?? 0 );
                        }
                    }
                }
            }
            ?>
            <style>
                /* Compute Gas has two sections: usage and Gas Stations. */
                .gs-cg-tabsuite {
                    max-width: 1250px; margin: 0 auto; padding: 0 20px;
                    box-sizing: border-box; font-family: Inter, system-ui, sans-serif;
                }
                .gs-cg-toptabs {
                    display: flex; flex-wrap: wrap; justify-content: center; gap: 8px;
                    padding: 8px;
                    background: linear-gradient(180deg, rgba(15,23,42,.65), rgba(15,23,42,.42));
                    border: 1px solid rgba(125, 211, 252, .18);
                    border-radius: 16px;
                    margin: 20px 0 22px;
                    -webkit-backdrop-filter: blur(14px) saturate(150%);
                            backdrop-filter: blur(14px) saturate(150%);
                    box-shadow: 0 22px 48px rgba(0,0,0,.35), inset 0 1px 0 rgba(255,255,255,.05);
                }
                .gs-cg-toptab {
                    display: inline-flex; align-items: center; gap: 10px;
                    padding: 11px 20px;
                    background: transparent;
                    color: rgba(203, 213, 225, .78);
                    border: 1px solid transparent;
                    border-radius: 12px;
                    font-family: Inter, system-ui, sans-serif;
                    font-weight: 700;
                    font-size: .82rem;
                    letter-spacing: .04em;
                    text-transform: uppercase;
                    cursor: pointer;
                    min-height: 44px;
                    transition: color .22s ease, background .22s ease, border-color .22s ease, box-shadow .22s ease, transform .14s ease;
                }
                .gs-cg-toptab:hover { color: #f1f5f9; background: rgba(34,211,238,.08); border-color: rgba(34,211,238,.20); }
                .gs-cg-toptab.is-active {
                    color: #0b0e14;
                    background: linear-gradient(135deg, #22d3ee, #7dd3fc);
                    border-color: rgba(34,211,238,.55);
                    box-shadow: 0 8px 24px rgba(34,211,238,.35), inset 0 1px 0 rgba(255,255,255,.35);
                    transform: translateY(-1px);
                }
                .gs-cg-tabpanel { display: none; }
                .gs-cg-tabpanel.is-active { display: block; }
                .gs-cg-toptab-icon { width: 18px; height: 18px; display: inline-flex; align-items: center; justify-content: center; }
            </style>
            <div class="gs-cg-tabsuite" data-gs-cg-tabsuite>
                <?php
                if ( ! $gs_cg_hide_nav ) :
                    // Phase 108: the Hosting nav item is hidden, so the pairing panel also
                    // shows here, where group admins land (once per page; it prints nothing
                    // for groups with a paid site, so their output is unchanged).
                    gend_society_group_hosting_connect_panel( (int) $group_id );
                    ?>
                <nav class="gs-cg-toptabs" role="tablist" aria-label="<?php esc_attr_e( 'Compute Gas sections', 'gend-society' ); ?>">
                    <button type="button" class="gs-cg-toptab<?php echo $cg_active_tab === 'consumed-gas' ? ' is-active' : ''; ?>" data-cg-tab="consumed-gas" role="tab" aria-selected="<?php echo $cg_active_tab === 'consumed-gas' ? 'true' : 'false'; ?>">
                        <span class="gs-cg-toptab-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                        </span>
                        <span><?php esc_html_e( 'Consumed Gas', 'gend-society' ); ?></span>
                    </button>
                    <button type="button" class="gs-cg-toptab<?php echo $cg_active_tab === 'gas-stations' ? ' is-active' : ''; ?>" data-cg-tab="gas-stations" role="tab" aria-selected="<?php echo $cg_active_tab === 'gas-stations' ? 'true' : 'false'; ?>">
                        <span class="gs-cg-toptab-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 22V6a2 2 0 0 1 2-2h7a2 2 0 0 1 2 2v16"/><path d="M4 22h11"/><path d="M15 8h3a2 2 0 0 1 2 2v8a1.5 1.5 0 0 1-3 0v-3l-2-2"/><path d="M6 14h7"/></svg>
                        </span>
                        <span><?php esc_html_e( 'Gas Stations', 'gend-society' ); ?></span>
                    </button>
                </nav>
                <?php endif; ?>

                <div class="gs-cg-tabpanel<?php echo $cg_active_tab === 'consumed-gas' ? ' is-active' : ''; ?>" data-cg-panel="power" data-cg-panel-key="consumed-gas">
                    <?php
                    // v12.1 — Compute widget moved from Containers (Storage tab)
                    // to the TOP of Power. This is where compute belongs — the
                    // Power tab is the AI-spend + compute-gas command center.
                    // Storage → Containers now shows Media / Database / Codebase
                    // only (compute is here). Live compute reporting is wired to
                    // the hub; values populate once the install's metrics
                    // endpoint is provisioned.
                    $cg_compute_cap = (int) apply_filters( 'gend_society_hosting_compute_plan_minutes', 60 * 24 * 30 );
                    $cg_compute_used = 0;
                    $cg_compute_pct = (int) apply_filters( 'gend_society_hosting_compute_pct', 0 );
                    ?>
                    <style>
                        [data-cg-panel="power"] .gs-cg-compute-hero {
                            max-width: 1250px; margin: 4px auto 24px; padding: 0 20px;
                        }
                        [data-cg-panel="power"] .gs-cg-compute-card {
                            position: relative; overflow: hidden;
                            background: linear-gradient(160deg, rgba(15,23,42,.85), rgba(15,23,42,.65));
                            border: 1px solid rgba(34,211,238,.30);
                            border-radius: 22px;
                            padding: 28px 32px;
                            box-shadow: 0 30px 60px rgba(0,0,0,.45), inset 0 1px 0 rgba(255,255,255,.05);
                            -webkit-backdrop-filter: blur(16px) saturate(160%);
                                    backdrop-filter: blur(16px) saturate(160%);
                        }
                        [data-cg-panel="power"] .gs-cg-compute-card::before {
                            content: ""; position: absolute; inset: 0; pointer-events: none;
                            background: radial-gradient(600px 200px at 100% 0%, rgba(34,211,238,.10), transparent 60%);
                        }
                        [data-cg-panel="power"] .gs-cg-compute-head {
                            display: flex; align-items: center; gap: 14px; margin-bottom: 16px;
                            position: relative; z-index: 1;
                        }
                        [data-cg-panel="power"] .gs-cg-compute-icon {
                            width: 46px; height: 46px; border-radius: 12px;
                            background: rgba(34,211,238,.16);
                            border: 1px solid rgba(34,211,238,.35);
                            color: #22d3ee;
                            display: flex; align-items: center; justify-content: center;
                            flex-shrink: 0;
                        }
                        [data-cg-panel="power"] .gs-cg-compute-titles h3 {
                            color: #f8fafc !important;
                            font-size: 1.15rem !important; font-weight: 900 !important;
                            margin: 0 0 3px !important; letter-spacing: -.01em !important;
                        }
                        [data-cg-panel="power"] .gs-cg-compute-titles p {
                            color: rgba(226,232,240,.6) !important;
                            font-size: .82rem !important; margin: 0 !important;
                        }
                        [data-cg-panel="power"] .gs-cg-compute-values {
                            display: flex; justify-content: space-between; align-items: baseline;
                            gap: 12px; margin-bottom: 12px; position: relative; z-index: 1;
                        }
                        [data-cg-panel="power"] .gs-cg-compute-used {
                            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
                            color: #f8fafc; font-size: 1.6rem; font-weight: 950;
                            letter-spacing: -.02em;
                        }
                        [data-cg-panel="power"] .gs-cg-compute-cap {
                            color: rgba(226,232,240,.5); font-size: .95rem;
                            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
                        }
                        [data-cg-panel="power"] .gs-cg-compute-bar {
                            height: 8px; border-radius: 999px;
                            background: rgba(11,14,20,.6); overflow: hidden;
                            position: relative; z-index: 1;
                        }
                        [data-cg-panel="power"] .gs-cg-compute-bar-fill {
                            height: 100%;
                            background: linear-gradient(90deg, #22d3ee, #6366f1);
                            border-radius: 999px;
                            transition: width .6s cubic-bezier(.2,.9,.3,1);
                        }
                        [data-cg-panel="power"] .gs-cg-compute-meta {
                            color: rgba(226,232,240,.55) !important;
                            font-size: .8rem !important; line-height: 1.5 !important;
                            margin: 12px 0 0 !important; position: relative; z-index: 1;
                        }
                    </style>
                    <div class="gs-cg-compute-hero">
                        <div class="gs-cg-compute-card">
                            <div class="gs-cg-compute-head">
                                <div class="gs-cg-compute-icon" aria-hidden="true">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6"/><path d="M9 2v2M15 2v2M9 20v2M15 20v2M2 9h2M2 15h2M20 9h2M20 15h2"/></svg>
                                </div>
                                <div class="gs-cg-compute-titles">
                                    <h3><?php esc_html_e( 'Compute (CPU · RAM)', 'gend-society' ); ?></h3>
                                    <p><?php esc_html_e( 'Container CPU-minutes consumed this billing period.', 'gend-society' ); ?></p>
                                </div>
                            </div>
                            <div class="gs-cg-compute-values">
                                <span class="gs-cg-compute-used"><?php
                                    if ( $cg_compute_used > 0 ) {
                                        printf( '%s %s', esc_html( number_format_i18n( $cg_compute_used ) ), esc_html__( 'CPU-min', 'gend-society' ) );
                                    } else {
                                        esc_html_e( 'Reporting pending', 'gend-society' );
                                    }
                                ?></span>
                                <span class="gs-cg-compute-cap">/ <?php echo esc_html( number_format_i18n( $cg_compute_cap ) . ' ' . __( 'CPU-min', 'gend-society' ) ); ?></span>
                            </div>
                            <div class="gs-cg-compute-bar">
                                <div class="gs-cg-compute-bar-fill" style="width: <?php echo (int) $cg_compute_pct; ?>%;"></div>
                            </div>
                            <p class="gs-cg-compute-meta">
                                <?php esc_html_e( 'Live compute figures appear here once this web app starts reporting them. You can change a plan at any time from Storage → Containers.', 'gend-society' ); ?>
                            </p>
                        </div>
                    </div>
            <style>
                /* All styles + selectors live under [data-gs-cg-scope] so
                   Youzify's frontend rules (red buttons, white panels,
                   serif headings) can't bleed in. Class names use the
                   gs-cg-* namespace to avoid theme/plugin collisions. */
                [data-gs-cg-scope] {
                    --cg-blue:    var(--gdc-group-accent,#6ec1e4);
                    --cg-magenta: #b608c9;
                    --cg-green:   #00ff88;
                    --cg-obsidian:#0b0e14;
                    --cg-glass-bg: rgba(15, 18, 24, 0.45);
                    --cg-glass-border: rgba(255,255,255,0.08);
                    --cg-ease: cubic-bezier(0.16, 1, 0.3, 1);

                    font-family: 'Inter', system-ui, sans-serif;
                    color: #fff;
                    max-width: 1250px;
                    margin: 0 auto;
                    padding: 20px;
                    box-sizing: border-box;
                }
                [data-gs-cg-scope] * { box-sizing: border-box; }

                [data-gs-cg-scope] .gs-cg-header { text-align: left; margin-bottom: 35px; }
                [data-gs-cg-scope] .gs-cg-header h2 {
                    font-size: 2.2rem !important; font-weight: 950 !important; text-transform: uppercase !important;
                    letter-spacing: -1px !important; margin: 0 0 8px 0 !important; color: #fff !important; font-family: inherit !important;
                }
                [data-gs-cg-scope] .gs-cg-header p { font-size: 0.95rem; opacity: 0.5; margin: 0; color: #fff; }

                [data-gs-cg-scope] .gs-cg-panel {
                    background: var(--cg-glass-bg);
                    border: 1px solid var(--cg-glass-border);
                    border-radius: 32px;
                    backdrop-filter: blur(25px) saturate(160%);
                    -webkit-backdrop-filter: blur(25px) saturate(160%);
                    padding: 45px;
                    margin-bottom: 25px;
                    position: relative; overflow: hidden;
                    box-shadow: 0 20px 50px rgba(0,0,0,0.4);
                }
                [data-gs-cg-scope] .gs-cg-badge {
                    display: inline-flex; align-items: center; gap: 6px;
                    background: rgba(110,193,228,0.10);
                    border: 1px solid rgba(110,193,228,0.25);
                    color: var(--cg-blue);
                    padding: 6px 14px; border-radius: 8px;
                    font-size: 0.65rem; font-weight: 900;
                    text-transform: uppercase; letter-spacing: 2px;
                    margin-bottom: 25px;
                }
                [data-gs-cg-scope] .gs-cg-intro h3 {
                    font-size: 1.5rem !important; font-weight: 900 !important;
                    text-transform: uppercase !important; letter-spacing: -0.5px !important;
                    margin: 0 0 15px 0 !important; color: #fff !important; font-family: inherit !important;
                }
                [data-gs-cg-scope] .gs-cg-intro p {
                    font-size: 1rem; line-height: 1.6; opacity: 0.7;
                    max-width: 950px; margin: 0 0 40px 0; color: #fff;
                }
                [data-gs-cg-scope] .gs-cg-intro p strong { color: #fff; font-weight: 700; }

                [data-gs-cg-scope] .gs-cg-spec-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
                [data-gs-cg-scope] .gs-cg-spec {
                    background: rgba(255,255,255,0.02);
                    border: 1px solid var(--cg-glass-border);
                    border-radius: 20px; padding: 30px; text-align: left;
                    transition: all 0.4s var(--cg-ease);
                }
                [data-gs-cg-scope] .gs-cg-spec:hover {
                    border-color: rgba(255,255,255,0.2);
                    background: rgba(255,255,255,0.04);
                    transform: translateY(-4px);
                }
                [data-gs-cg-scope] .gs-cg-spec-icon {
                    width: 40px; height: 40px; border-radius: 10px;
                    background: rgba(255,255,255,0.03);
                    border: 1px solid var(--cg-glass-border);
                    display: flex; align-items: center; justify-content: center;
                    color: var(--cg-blue); margin-bottom: 20px;
                }
                [data-gs-cg-scope] .gs-cg-spec h4 {
                    font-size: 1.15rem !important; font-weight: 800 !important;
                    text-transform: uppercase !important; margin: 0 0 10px 0 !important;
                    color: #fff !important; font-family: inherit !important; letter-spacing: 0 !important;
                }
                [data-gs-cg-scope] .gs-cg-spec p { font-size: 0.88rem; line-height: 1.5; opacity: 0.45; margin: 0; color: #fff; }

                [data-gs-cg-scope] .gs-cg-usage-head {
                    display: flex; justify-content: space-between; align-items: flex-start;
                    margin-bottom: 35px; gap: 16px; flex-wrap: wrap;
                }
                [data-gs-cg-scope] .gs-cg-usage-head h3 {
                    font-size: 1.5rem !important; font-weight: 900 !important;
                    text-transform: uppercase !important; letter-spacing: -0.5px !important;
                    margin: 0 0 6px 0 !important; color: #fff !important; font-family: inherit !important;
                }
                [data-gs-cg-scope] .gs-cg-usage-head .lede { font-size: 0.9rem; opacity: 0.5; margin: 0; color: #fff; }
                [data-gs-cg-scope] .gs-cg-refresh-btn {
                    background: rgba(255,255,255,0.05) !important;
                    border: 1px solid var(--cg-glass-border) !important;
                    color: #fff !important;
                    padding: 10px 22px !important; border-radius: 10px !important;
                    font-size: 0.75rem !important; font-weight: 800 !important;
                    text-transform: uppercase !important; letter-spacing: 1px !important;
                    cursor: pointer !important;
                    transition: all 0.3s var(--cg-ease) !important;
                    text-shadow: none !important; box-shadow: none !important;
                    font-family: inherit !important;
                }
                [data-gs-cg-scope] .gs-cg-refresh-btn:hover { background: #fff !important; color: #000 !important; border-color: #fff !important; }
                [data-gs-cg-scope] .gs-cg-refresh-btn:disabled { opacity: 0.5; cursor: not-allowed; }

                [data-gs-cg-scope] .gs-cg-acct-grid {
                    display: grid; grid-template-columns: 1fr 1fr 1.2fr;
                    gap: 20px; margin-bottom: 35px;
                }
                [data-gs-cg-scope] .gs-cg-acct-grid--three {
                    grid-template-columns: 1fr 1fr 1.3fr;
                }
                [data-gs-cg-scope] .gs-cg-card[data-gs-cg-state="gated"] { padding-bottom: 22px; }
                [data-gs-cg-scope] .gs-cg-empty {
                    margin-top: 14px; display: flex; flex-direction: column; gap: 14px;
                }
                [data-gs-cg-scope] .gs-cg-empty-msg {
                    font-size: 0.83rem; line-height: 1.55; color: rgba(255,255,255,0.62);
                    margin: 0;
                }
                [data-gs-cg-scope] .gs-cg-cta {
                    display: inline-flex; align-items: center; justify-content: center;
                    align-self: flex-start; padding: 10px 18px;
                    background: linear-gradient(135deg, var(--cg-blue), var(--cg-magenta));
                    color: #0a0e1c !important; text-decoration: none !important;
                    border-radius: 10px; font-size: 0.78rem; font-weight: 900;
                    letter-spacing: 0.6px; text-transform: uppercase;
                    transition: transform 0.18s var(--cg-ease), filter 0.18s var(--cg-ease);
                    border: 0;
                }
                [data-gs-cg-scope] .gs-cg-cta:hover { transform: translateY(-1px); filter: brightness(1.1); }
                [data-gs-cg-scope] .gs-cg-cta--ghost {
                    background: rgba(255,255,255,0.04);
                    color: #fff !important;
                    border: 1px solid rgba(110,193,228,0.30);
                    text-transform: none; letter-spacing: 0.3px;
                    padding: 11px 14px;
                    align-self: stretch;
                    flex-direction: column; align-items: flex-start; gap: 2px;
                    text-align: left;
                }
                [data-gs-cg-scope] .gs-cg-cta--ghost:hover {
                    background: rgba(110,193,228,0.10);
                    border-color: rgba(110,193,228,0.55);
                    filter: none;
                }
                [data-gs-cg-scope] .gs-cg-cta-title { font-size: 0.82rem; font-weight: 800; letter-spacing: 0.3px; }
                [data-gs-cg-scope] .gs-cg-cta-sub   { font-size: 0.7rem; opacity: 0.55; font-weight: 600; letter-spacing: 0; }
                [data-gs-cg-scope] .gs-cg-connect-options {
                    display: grid; grid-template-columns: 1fr; gap: 8px;
                }
                @media (min-width: 1100px) {
                    [data-gs-cg-scope] .gs-cg-acct-grid--three { grid-template-columns: 1fr 1fr 1.4fr; }
                }
                [data-gs-cg-scope] .gs-cg-card[data-gs-cg-card="earned"][data-gs-cg-state="gated"] {
                    /* Earned card gets a slightly stronger highlight when gated
                       because the user can act on it (connect a device) — pull
                       focus to the three connect options. */
                    border-color: rgba(110,193,228,0.30);
                    background: linear-gradient(135deg, rgba(110,193,228,0.04), rgba(0,0,0,0.20));
                }

                /* ─── Connect-device popup ─── */
                .gs-cg-modal { position: fixed; inset: 0; z-index: 99999; display: flex; align-items: center; justify-content: center; padding: 24px; }
                .gs-cg-modal[hidden] { display: none; }
                .gs-cg-modal-backdrop { position: absolute; inset: 0; background: rgba(2,6,12,0.82); backdrop-filter: blur(12px) saturate(140%); -webkit-backdrop-filter: blur(12px) saturate(140%); }
                .gs-cg-modal-dialog { position: relative; width: 100%; max-width: 720px; max-height: calc(100vh - 60px); display: flex; flex-direction: column; background: linear-gradient(180deg, rgba(15,18,24,0.98), rgba(11,14,20,0.98)); border: 1px solid rgba(110,193,228,0.30); border-radius: 24px; box-shadow: 0 30px 70px rgba(0,0,0,0.7); overflow: hidden; color: #fff; font-family: 'Inter', system-ui, sans-serif; }
                .gs-cg-modal-head { display: flex; justify-content: space-between; align-items: center; padding: 22px 26px 18px; border-bottom: 1px solid rgba(255,255,255,0.06); }
                .gs-cg-modal-head h3 { margin: 0; font-size: 1.25rem; font-weight: 900; letter-spacing: -0.3px; color: #fff !important; font-family: inherit !important; }
                .gs-cg-modal-close { background: transparent; border: 0; color: rgba(255,255,255,0.5); font-size: 26px; line-height: 1; cursor: pointer; padding: 4px 10px; transition: color .15s; }
                .gs-cg-modal-close:hover { color: #fff; }
                .gs-cg-modal-body { padding: 22px 26px 28px; overflow-y: auto; }

                .gs-cg-step-intro { font-size: 0.92rem; line-height: 1.6; color: rgba(255,255,255,0.72); margin: 0 0 22px; }

                .gs-cg-release-card {
                    margin: 0 0 24px; padding: 18px 20px;
                    background: linear-gradient(135deg, rgba(110,193,228,0.08), rgba(182,8,201,0.06));
                    border: 1px solid rgba(110,193,228,0.28);
                    border-radius: 14px;
                    display: flex; flex-direction: column; gap: 12px;
                }
                .gs-cg-release-meta { display: flex; flex-wrap: wrap; align-items: baseline; gap: 12px; }
                .gs-cg-release-label { font-size: 0.65rem; font-weight: 900; text-transform: uppercase; letter-spacing: 1.5px; color: var(--cg-blue); }
                .gs-cg-release-version { font-size: 1.4rem; font-weight: 950; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #fff; letter-spacing: -0.5px; }
                .gs-cg-release-date { font-size: 0.72rem; color: rgba(255,255,255,0.40); margin-left: auto; }
                .gs-cg-release-downloads { display: flex; flex-wrap: wrap; gap: 10px; }

                .gs-cg-steps { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 14px; }
                .gs-cg-steps li { display: flex; gap: 14px; align-items: flex-start; padding: 14px 16px; background: rgba(0,0,0,0.22); border: 1px solid rgba(255,255,255,0.06); border-radius: 12px; }
                .gs-cg-step-num {
                    flex-shrink: 0;
                    width: 28px; height: 28px;
                    display: inline-flex; align-items: center; justify-content: center;
                    border-radius: 8px;
                    background: linear-gradient(135deg, var(--cg-blue), var(--cg-magenta));
                    color: #0a0e1c; font-weight: 950; font-size: 0.9rem;
                    box-shadow: 0 4px 12px rgba(110,193,228,0.20);
                }
                .gs-cg-steps li > div h4 { margin: 0 0 4px; font-size: 0.95rem; font-weight: 800; color: #fff !important; font-family: inherit !important; letter-spacing: -0.1px; }
                .gs-cg-steps li > div p  { margin: 0; font-size: 0.83rem; line-height: 1.55; color: rgba(255,255,255,0.62); }
                .gs-cg-steps--preview li { opacity: 0.55; background: rgba(0,0,0,0.10); border-style: dashed; }
                .gs-cg-steps--preview li::before {
                    content: ''; /* no-op — preview state is by reduced opacity */
                }

                .gs-cg-modal-actions { margin-top: 20px; display: flex; gap: 10px; flex-wrap: wrap; }

                .gs-cg-coming-soon { padding: 22px; margin-bottom: 22px; background: rgba(0,0,0,0.22); border: 1px dashed rgba(110,193,228,0.30); border-radius: 14px; text-align: center; }
                .gs-cg-coming-icon { color: var(--cg-magenta); margin-bottom: 10px; }
                .gs-cg-coming-soon h4 { margin: 0 0 6px; font-size: 1rem; font-weight: 800; color: #fff !important; font-family: inherit !important; }
                .gs-cg-coming-soon p { font-size: 0.83rem; color: rgba(255,255,255,0.65); margin: 0 0 16px; line-height: 1.5; }
                .gs-cg-waitlist { display: grid; grid-template-columns: 2fr 1.2fr auto; gap: 8px; align-items: stretch; }
                .gs-cg-waitlist input, .gs-cg-waitlist select {
                    padding: 10px 12px; background: rgba(11,14,20,0.78);
                    border: 1px solid rgba(255,255,255,0.10); color: #fff;
                    border-radius: 9px; font-size: 0.85rem; outline: none; font-family: inherit;
                }
                .gs-cg-waitlist input:focus, .gs-cg-waitlist select:focus { border-color: rgba(110,193,228,0.55); }
                .gs-cg-waitlist button { white-space: nowrap; }
                .gs-cg-waitlist-status { grid-column: 1 / -1; margin: 8px 0 0; font-size: 0.78rem; color: rgba(255,255,255,0.55); }
                .gs-cg-waitlist-status.is-ok  { color: var(--cg-green); }
                .gs-cg-waitlist-status.is-err { color: #fca5a5; }

                .gs-cg-cta.is-disabled { opacity: 0.45; cursor: not-allowed; pointer-events: none; background: rgba(255,255,255,0.04); border-color: rgba(255,255,255,0.10); }

                @media (max-width: 640px) {
                    .gs-cg-modal-dialog { max-width: 100%; border-radius: 16px; }
                    .gs-cg-modal-head { padding: 16px 18px 14px; }
                    .gs-cg-modal-body { padding: 16px 18px 22px; }
                    .gs-cg-release-downloads { flex-direction: column; }
                    .gs-cg-release-downloads .gs-cg-cta { width: 100%; }
                    .gs-cg-waitlist { grid-template-columns: 1fr; }
                }
                [data-gs-cg-scope] .gs-cg-acct {
                    background: rgba(0,0,0,0.2);
                    border: 1px solid var(--cg-glass-border);
                    border-radius: 20px; padding: 25px 30px; text-align: left;
                }
                [data-gs-cg-scope] .gs-cg-acct.is-total {
                    border-color: rgba(110,193,228,0.25);
                    background: linear-gradient(135deg, rgba(110,193,228,0.03), rgba(182,8,201,0.03));
                }
                [data-gs-cg-scope] .gs-cg-meta {
                    font-size: 0.65rem; font-weight: 900;
                    text-transform: uppercase; letter-spacing: 1.5px;
                    opacity: 0.4; display: block; margin-bottom: 10px; color: #fff;
                }
                [data-gs-cg-scope] .gs-cg-acct.is-total .gs-cg-meta { opacity: 0.8; color: var(--cg-blue); }
                [data-gs-cg-scope] .gs-cg-price {
                    font-size: 2.2rem; font-weight: 950;
                    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
                    letter-spacing: -1px; line-height: 1; margin-bottom: 6px; color: #fff;
                }
                [data-gs-cg-scope] .gs-cg-acct.is-total .gs-cg-price {
                    color: var(--cg-green);
                    text-shadow: 0 0 20px rgba(0,255,136,0.2);
                }
                [data-gs-cg-scope] .gs-cg-period { font-size: 0.75rem; opacity: 0.3; color: #fff; }

                [data-gs-cg-scope] .gs-cg-runtime {
                    border-top: 1px solid var(--cg-glass-border);
                    padding-top: 25px; text-align: left;
                }
                [data-gs-cg-scope] .gs-cg-runtime p {
                    font-size: 0.95rem; font-style: italic;
                    opacity: 0.35; margin: 0;
                    display: flex; align-items: center; gap: 8px; color: #fff;
                }
                [data-gs-cg-scope] .gs-cg-runtime svg { color: var(--cg-magenta); flex-shrink: 0; }

                /* Stagger reveal — same dashboardAssemble keyframe the spec uses. */
                [data-gs-cg-scope] .gs-cg-stagger { opacity: 0; animation: gsCgAssemble 1s var(--cg-ease) forwards; }
                @keyframes gsCgAssemble {
                    0%   { opacity: 0; transform: translateY(25px) scale(0.98); filter: blur(8px); }
                    100% { opacity: 1; transform: none;                       filter: blur(0); }
                }
                [data-gs-cg-scope] .gs-cg-stagger.b1 { animation-delay: 0.05s; }
                [data-gs-cg-scope] .gs-cg-stagger.b2 { animation-delay: 0.15s; }
                [data-gs-cg-scope] .gs-cg-stagger.b3 { animation-delay: 0.25s; }
                [data-gs-cg-scope] .gs-cg-stagger.b4 { animation-delay: 0.32s; }
                [data-gs-cg-scope] .gs-cg-stagger.b5 { animation-delay: 0.39s; }
                [data-gs-cg-scope] .gs-cg-stagger.b6 { animation-delay: 0.48s; }

                @media (max-width: 900px) {
                    [data-gs-cg-scope] .gs-cg-spec-grid,
                    [data-gs-cg-scope] .gs-cg-acct-grid { grid-template-columns: 1fr; gap: 15px; }
                    [data-gs-cg-scope] .gs-cg-usage-head { flex-direction: column; gap: 15px; }
                    [data-gs-cg-scope] .gs-cg-refresh-btn { width: 100%; }
                    [data-gs-cg-scope] .gs-cg-panel { padding: 25px; }
                }
                @media (prefers-reduced-motion: reduce) {
                    [data-gs-cg-scope] .gs-cg-stagger { opacity: 1 !important; animation: none !important; }
                }
            </style>

            <div data-gs-cg-scope id="<?php echo esc_attr( $uid ); ?>">

                <?php /* Top header removed 2026-05-27 — the BP group nav
                           already names this tab "Compute Gas" and the
                           gs_group_tab_open() wrapper above was
                           rendering a second smaller title above the big
                           one. Both headers gone; the badge below now
                           introduces the section. */ ?>

                <section class="gs-cg-panel gs-cg-stagger b2">
                    <div class="gs-cg-intro">
                        <span class="gs-cg-badge">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                            <?php esc_html_e( 'No Server to Rent', 'gend-society' ); ?>
                        </span>
                        <h3><?php esc_html_e( 'How Compute Gas Works', 'gend-society' ); ?></h3>
                        <p>
                            <?php
                            printf(
                                /* translators: 1: bold "Blockchain Compute network", 2: bold "Gas Station Nodes" */
                                esc_html__( "Networked businesses on GenD don't rent a server. Your web app runs on our %1\$s: compute is metered as you use it and invoiced once a month, and web app compute on your own server plan is not billed. Members who connect a desktop or server running our %2\$s earn a 70 percent share of the gas for the jobs it runs. You only pay for the compute you consume.", 'gend-society' ),
                                '<strong>' . esc_html__( 'Blockchain Compute network', 'gend-society' ) . '</strong>',
                                '<strong>' . esc_html__( 'Gas Station Nodes', 'gend-society' ) . '</strong>'
                            );
                            ?>
                        </p>
                    </div>

                    <div class="gs-cg-spec-grid">
                        <div class="gs-cg-spec gs-cg-stagger b3">
                            <div class="gs-cg-spec-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
                            </div>
                            <h4><?php esc_html_e( 'Payments', 'gend-society' ); ?></h4>
                            <p><?php esc_html_e( 'Checkouts settle on the network ledger. gend.me Payments charges one transparent 2% fee on gateway sales, and you choose whether your business absorbs it or passes it on.', 'gend-society' ); ?></p>
                        </div>
                        <div class="gs-cg-spec gs-cg-stagger b4">
                            <div class="gs-cg-spec-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><circle cx="12" cy="12" r="3"></circle><path d="M3 12h3m12 0h3M12 3v3m0 12v3m-6.6-13.4l2.1 2.1m8.6 8.6l2.1 2.1M6.4 17.6l2.1-2.1m8.6-8.6l2.1-2.1"></path></svg>
                            </div>
                            <h4><?php esc_html_e( 'Compute', 'gend-society' ); ?></h4>
                            <p><?php esc_html_e( 'Your web app gets its own processing power and memory as it needs them, kept separate from every other web app.', 'gend-society' ); ?></p>
                        </div>
                        <div class="gs-cg-spec gs-cg-stagger b5">
                            <div class="gs-cg-spec-icon">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
                            </div>
                            <h4><?php esc_html_e( 'Smart Contracts', 'gend-society' ); ?></h4>
                            <p><?php esc_html_e( 'Workflows, escrow releases and milestone payouts are recorded on the gend.me ledger as they happen, so every payment has a receipt you can check.', 'gend-society' ); ?></p>
                        </div>
                    </div>
                </section>

                <?php $st = gend_society_compute_gas_resolve_state( (int) $group_id, get_current_user_id() ); ?>
                <section class="gs-cg-panel gs-cg-stagger b6">
                    <div class="gs-cg-usage-head">
                        <div>
                            <h3><?php esc_html_e( 'Usage This Period', 'gend-society' ); ?></h3>
                            <p class="lede"><?php esc_html_e( 'Compute, payments and Gas Station activity for this web app, kept up to date from the ledger.', 'gend-society' ); ?></p>
                        </div>
                        <button type="button" class="gs-cg-refresh-btn" data-gs-cg-refresh><?php esc_html_e( 'Refresh Ledger', 'gend-society' ); ?></button>
                    </div>

                    <div class="gs-cg-acct-grid gs-cg-acct-grid--three">

                        <!-- ─────── Compute fees ─────── -->
                        <div class="gs-cg-acct gs-cg-card" data-gs-cg-card="compute" data-gs-cg-state="<?php echo $st['compute_active'] ? 'active' : 'gated'; ?>">
                            <span class="gs-cg-meta"><?php esc_html_e( 'Gas Fees Paid For Compute', 'gend-society' ); ?></span>
                            <?php if ( $st['compute_active'] ) : ?>
                                <div class="gs-cg-price" data-gs-cg-cell="gas">$0.00</div>
                                <div class="gs-cg-period" data-gs-cg-cell="gas-period"><?php esc_html_e( 'Used this billing month', 'gend-society' ); ?></div>
                            <?php else : ?>
                                <div class="gs-cg-empty">
                                    <p class="gs-cg-empty-msg">
                                        <?php esc_html_e( "This site's hosting plan doesn't include on-chain Compute tracking yet. Upgrade or migrate the linked app to a Networked / Containers / Server plan to start metering Compute gas.", 'gend-society' ); ?>
                                    </p>
                                    <a class="gs-cg-cta" href="<?php echo esc_url( $st['compute_plan_url'] ); ?>">
                                        <?php esc_html_e( 'Upgrade Hosting Plan', 'gend-society' ); ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- ─────── Payments facilitation fees ─────── -->
                        <div class="gs-cg-acct gs-cg-card" data-gs-cg-card="payments" data-gs-cg-state="<?php echo $st['payments_active'] ? 'active' : 'gated'; ?>">
                            <span class="gs-cg-meta"><?php esc_html_e( 'Gas Fees Paid For Payments Facilitation', 'gend-society' ); ?></span>
                            <?php if ( $st['payments_active'] ) : ?>
                                <div class="gs-cg-price" data-gs-cg-cell="payments">$0.00</div>
                                <div class="gs-cg-period" data-gs-cg-cell="payments-period"><?php esc_html_e( 'Used this billing month', 'gend-society' ); ?></div>
                            <?php else : ?>
                                <div class="gs-cg-empty">
                                    <p class="gs-cg-empty-msg">
                                        <?php esc_html_e( "Group Payments aren't activated yet — no payment-facilitation gas is being collected on this group's behalf.", 'gend-society' ); ?>
                                    </p>
                                    <a class="gs-cg-cta" href="<?php echo esc_url( $st['payments_activate_url'] ); ?>">
                                        <?php esc_html_e( 'Activate Payments', 'gend-society' ); ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- ─────── Gas Station earnings ─────── -->
                        <div class="gs-cg-acct gs-cg-card is-total" data-gs-cg-card="earned" data-gs-cg-state="<?php echo $st['node_active'] ? 'active' : 'gated'; ?>">
                            <span class="gs-cg-meta"><?php esc_html_e( 'Gas Station Earned Fees', 'gend-society' ); ?></span>
                            <?php if ( $st['node_active'] ) : ?>
                                <div class="gs-cg-price" data-gs-cg-cell="earned">$0.00</div>
                                <div class="gs-cg-period" data-gs-cg-cell="earned-period"><?php esc_html_e( 'Routed to your connected Gas Station node(s)', 'gend-society' ); ?></div>
                            <?php else : ?>
                                <div class="gs-cg-empty">
                                    <p class="gs-cg-empty-msg">
                                        <?php esc_html_e( 'No Gas Station connected. Connect a desktop or server to share its spare compute with the network and earn 70% of the gas for the AI jobs it runs.', 'gend-society' ); ?>
                                    </p>
                                    <div class="gs-cg-connect-options">
                                        <button type="button" class="gs-cg-cta gs-cg-cta--ghost" data-gs-cg-connect="server">
                                            <span class="gs-cg-cta-title"><?php esc_html_e( 'Connect a Server', 'gend-society' ); ?></span>
                                            <span class="gs-cg-cta-sub"><?php esc_html_e( 'Linux / dedicated host', 'gend-society' ); ?></span>
                                        </button>
                                        <button type="button" class="gs-cg-cta gs-cg-cta--ghost" data-gs-cg-connect="desktop">
                                            <span class="gs-cg-cta-title"><?php esc_html_e( 'Connect Your Computer', 'gend-society' ); ?></span>
                                            <span class="gs-cg-cta-sub"><?php esc_html_e( 'via the GenD Desktop App', 'gend-society' ); ?></span>
                                        </button>
                                        <?php if ( defined( 'GS_MOBILE_APP_PUBLIC' ) && GS_MOBILE_APP_PUBLIC ) : ?>
                                        <button type="button" class="gs-cg-cta gs-cg-cta--ghost" data-gs-cg-connect="mobile">
                                            <span class="gs-cg-cta-title"><?php esc_html_e( 'Get the Mobile App', 'gend-society' ); ?></span>
                                            <span class="gs-cg-cta-sub"><?php esc_html_e( 'iOS / Android', 'gend-society' ); ?></span>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                    </div>

                    <div class="gs-cg-runtime">
                        <p data-gs-cg-runtime>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                            <span data-gs-cg-runtime-text><?php esc_html_e( 'Live gas figures are not available on this server yet.', 'gend-society' ); ?></span>
                        </p>
                    </div>
                </section>

                <?php /* ───────────── Connect-Device step-by-step popups ─────────────
                         One modal shell with three swappable content panels. The
                         buttons in the Gas Station gated card flip [data-gs-cg-active]
                         on the modal to show the matching panel. Each panel walks the
                         user through provisioning that device class as a node. */ ?>
                <?php $release = gend_society_get_desktop_release_info(); ?>
                <div class="gs-cg-modal" data-gs-cg-modal hidden role="dialog" aria-modal="true" aria-labelledby="gs-cg-modal-title-<?php echo esc_attr( $uid ); ?>">
                    <div class="gs-cg-modal-backdrop" data-gs-cg-modal-close></div>
                    <div class="gs-cg-modal-dialog">
                        <header class="gs-cg-modal-head">
                            <h3 id="gs-cg-modal-title-<?php echo esc_attr( $uid ); ?>" data-gs-cg-modal-title>—</h3>
                            <button type="button" class="gs-cg-modal-close" data-gs-cg-modal-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
                        </header>

                        <div class="gs-cg-modal-body">

                            <!-- ─── Server panel ─── -->
                            <div class="gs-cg-step-panel" data-gs-cg-panel="server" hidden>
                                <p class="gs-cg-step-intro">
                                    <?php esc_html_e( 'Turn any Linux server into a Gas Station node. The server uses your existing WordPress Management site + the Contracts & Payments plugin to register the device on-chain — no separate runtime to install.', 'gend-society' ); ?>
                                </p>
                                <ol class="gs-cg-steps">
                                    <li>
                                        <span class="gs-cg-step-num">1</span>
                                        <div>
                                            <h4><?php esc_html_e( 'Have a WordPress Management site ready', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( 'Any WordPress install you control — could be the same site that hosts your business. The Gas Station node piggybacks on its uptime + cron, so the server only needs to host one WP install.', 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                    <li>
                                        <span class="gs-cg-step-num">2</span>
                                        <div>
                                            <h4><?php esc_html_e( 'Install the Contracts &amp; Payments plugin', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( 'wp-admin → Plugins → Add New → "GenD Contracts & Payments". The plugin ships a node runner that registers the install\'s public key with gend.me on activation.', 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                    <li>
                                        <span class="gs-cg-step-num">3</span>
                                        <div>
                                            <h4><?php esc_html_e( 'Open Settings → Gas Station', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( 'The server registers as a Gas Station for this web app. Your web apps run on it first, and it can take open-source AI jobs from the network when it has capacity.', 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                    <li>
                                        <span class="gs-cg-step-num">4</span>
                                        <div>
                                            <h4><?php esc_html_e( 'Watch earnings flow in', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( 'Within minutes the device appears on your web app\'s page on gend.me, next to any other devices you have connected. Earned fees route to the wallet of the gend.me account that signed in to activate the node.', 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                </ol>
                                <div class="gs-cg-modal-actions">
                                    <a class="gs-cg-cta" href="<?php echo esc_url( admin_url( 'admin.php?page=gend-contracts-payments-settings#gas-station' ) ); ?>">
                                        <?php esc_html_e( 'Open Gas Station Settings', 'gend-society' ); ?>
                                    </a>
                                </div>
                            </div>

                            <!-- ─── Desktop panel ─── -->
                            <div class="gs-cg-step-panel" data-gs-cg-panel="desktop" hidden>
                                <p class="gs-cg-step-intro">
                                    <?php esc_html_e( "Turn the computer you're sitting at into a Gas Station. The GenD Desktop App runs in the background and contributes unused CPU/RAM to the network whenever your machine is idle. It auto-updates as new versions ship.", 'gend-society' ); ?>
                                </p>
                                <div class="gs-cg-release-card">
                                    <div class="gs-cg-release-meta">
                                        <span class="gs-cg-release-label"><?php esc_html_e( 'Latest version', 'gend-society' ); ?></span>
                                        <span class="gs-cg-release-version">v<?php echo esc_html( $release['version'] ); ?></span>
                                        <?php if ( ! empty( $release['published_at'] ) ) : ?>
                                            <span class="gs-cg-release-date"><?php echo esc_html( sprintf( __( 'Released %s', 'gend-society' ), human_time_diff( strtotime( $release['published_at'] ) ) . ' ago' ) ); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="gs-cg-release-downloads">
                                        <?php if ( ! empty( $release['windows_url'] ) ) : ?>
                                            <a class="gs-cg-cta" href="<?php echo esc_url( $release['windows_url'] ); ?>" download>
                                                <?php esc_html_e( 'Download for Windows', 'gend-society' ); ?>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ( ! empty( $release['mac_url'] ) ) : ?>
                                            <a class="gs-cg-cta gs-cg-cta--ghost" href="<?php echo esc_url( $release['mac_url'] ); ?>" download>
                                                <?php esc_html_e( 'Download for macOS', 'gend-society' ); ?>
                                            </a>
                                        <?php else : ?>
                                            <span class="gs-cg-cta gs-cg-cta--ghost is-disabled" aria-disabled="true">
                                                <span class="gs-cg-cta-title"><?php esc_html_e( 'macOS — Coming Soon', 'gend-society' ); ?></span>
                                            </span>
                                        <?php endif; ?>
                                        <?php if ( ! empty( $release['linux_url'] ) ) : ?>
                                            <a class="gs-cg-cta gs-cg-cta--ghost" href="<?php echo esc_url( $release['linux_url'] ); ?>" download>
                                                <?php esc_html_e( 'Download for Linux', 'gend-society' ); ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <ol class="gs-cg-steps">
                                    <li>
                                        <span class="gs-cg-step-num">1</span>
                                        <div>
                                            <h4><?php esc_html_e( 'Download &amp; install', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( 'Run the installer above. It registers the auto-updater so every future improvement we ship reaches you without re-downloading manually.', 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                    <li>
                                        <span class="gs-cg-step-num">2</span>
                                        <div>
                                            <h4><?php esc_html_e( 'Sign in with gend.me', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( 'Use the same account you used to land on this page. The OAuth handshake links the device to your wallet so all earnings route to you.', 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                    <li>
                                        <span class="gs-cg-step-num">3</span>
                                        <div>
                                            <h4><?php esc_html_e( 'Open Network &amp; Gas → Gas Station', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( "Toggle Gas Station to ON. Your device takes AI jobs from your own web apps first, then from the network, and earns its share of the gas for each job it runs.", 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                    <li>
                                        <span class="gs-cg-step-num">4</span>
                                        <div>
                                            <h4><?php esc_html_e( 'See it on gend.me', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( 'The device + any web apps it serves show up automatically on your web app\'s page on gend.me, with one view across every Gas Station you have running.', 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                </ol>
                            </div>

                            <!-- ─── Mobile panel ─── -->
                            <?php if ( defined( 'GS_MOBILE_APP_PUBLIC' ) && GS_MOBILE_APP_PUBLIC ) : ?>
                            <div class="gs-cg-step-panel" data-gs-cg-panel="mobile" hidden>
                                <p class="gs-cg-step-intro">
                                    <?php esc_html_e( "The GenD Mobile App will turn your phone or tablet into a Gas Station while it is charging and on Wi-Fi. Mobile devices do not earn gas yet.", 'gend-society' ); ?>
                                </p>
                                <div class="gs-cg-coming-soon">
                                    <div class="gs-cg-coming-icon" aria-hidden="true">
                                        <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>
                                    </div>
                                    <h4><?php esc_html_e( 'iOS &amp; Android apps — coming soon', 'gend-society' ); ?></h4>
                                    <p><?php esc_html_e( "We're porting the desktop runtime to mobile. Drop your email and we'll ping you the moment beta builds open up.", 'gend-society' ); ?></p>
                                    <form class="gs-cg-waitlist" data-gs-cg-waitlist>
                                        <input type="email" name="email" required placeholder="<?php esc_attr_e( 'you@example.com', 'gend-society' ); ?>" value="<?php echo esc_attr( wp_get_current_user()->user_email ?? '' ); ?>" />
                                        <select name="platform">
                                            <option value="both"><?php esc_html_e( 'iOS + Android', 'gend-society' ); ?></option>
                                            <option value="ios"><?php esc_html_e( 'iOS only', 'gend-society' ); ?></option>
                                            <option value="android"><?php esc_html_e( 'Android only', 'gend-society' ); ?></option>
                                        </select>
                                        <button type="submit" class="gs-cg-cta"><?php esc_html_e( 'Join Waitlist', 'gend-society' ); ?></button>
                                        <p class="gs-cg-waitlist-status" data-gs-cg-waitlist-status aria-live="polite"></p>
                                    </form>
                                </div>
                                <ol class="gs-cg-steps gs-cg-steps--preview">
                                    <li>
                                        <span class="gs-cg-step-num">1</span>
                                        <div>
                                            <h4><?php esc_html_e( 'Install from App Store / Play Store', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( 'Same gend.me sign-in as the desktop app. Your devices share one identity + wallet.', 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                    <li>
                                        <span class="gs-cg-step-num">2</span>
                                        <div>
                                            <h4><?php esc_html_e( 'Pick when it runs', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( 'Charging-only, Wi-Fi-only, idle-only — whichever combination protects your battery and data while the device contributes spare capacity.', 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                    <li>
                                        <span class="gs-cg-step-num">3</span>
                                        <div>
                                            <h4><?php esc_html_e( 'Earnings land in the same wallet', 'gend-society' ); ?></h4>
                                            <p><?php esc_html_e( 'Mobile fees will pool with desktop and server fees in your gend.me wallet, to withdraw or spend from one place.', 'gend-society' ); ?></p>
                                        </div>
                                    </li>
                                </ol>
                            </div>
                            <?php endif; // GS_MOBILE_APP_PUBLIC ?>

                        </div>
                    </div>
                </div>

            </div>

            <script>
            (function(){
                var root = document.getElementById('<?php echo esc_js( $uid ); ?>');
                if (!root) return;
                var ajax = <?php echo wp_json_encode( $ajax_url ); ?>;
                var nonce = <?php echo wp_json_encode( $nonce ); ?>;
                var btn = root.querySelector('[data-gs-cg-refresh]');
                var cells = {
                    gas:            root.querySelector('[data-gs-cg-cell="gas"]'),
                    gasPeriod:      root.querySelector('[data-gs-cg-cell="gas-period"]'),
                    payments:       root.querySelector('[data-gs-cg-cell="payments"]'),
                    paymentsPeriod: root.querySelector('[data-gs-cg-cell="payments-period"]'),
                    earned:         root.querySelector('[data-gs-cg-cell="earned"]'),
                    earnedPeriod:   root.querySelector('[data-gs-cg-cell="earned-period"]')
                };
                var runtimeText = root.querySelector('[data-gs-cg-runtime-text]');
                var defaultRuntime = runtimeText ? runtimeText.textContent : '';

                function load() {
                    if (btn) {
                        btn.disabled = true;
                        var prev = btn.textContent;
                        btn.textContent = '<?php echo esc_js( __( 'Syncing…', 'gend-society' ) ); ?>';
                        btn.dataset.prev = prev;
                    }
                    var body = new URLSearchParams({ action: 'gend_society_hosting_compute_gas', nonce: nonce });
                    fetch(ajax, { method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: body.toString() })
                        .then(function(r){ return r.json(); })
                        .then(function(resp){
                            var d = (resp && resp.success && resp.data) ? resp.data : {};
                            if (cells.gas)      cells.gas.textContent      = d.gas_fees_label       || '$0.00';
                            // Payments-facilitation gas falls back to gas_fees_label
                            // when the backend hasn't been extended yet — the
                            // existing endpoint returns combined compute gas; once
                            // /hosting/compute-gas gains a payments_fees_label we
                            // preferentially use that. Same pattern for earnings.
                            if (cells.payments) cells.payments.textContent = d.payments_fees_label    || '$0.00';
                            if (cells.earned)   cells.earned.textContent   = d.gas_station_earned_label || '$0.00';
                            var period = d.period || '<?php echo esc_js( __( 'Used this billing month', 'gend-society' ) ); ?>';
                            if (cells.gasPeriod)      cells.gasPeriod.textContent      = period;
                            if (cells.paymentsPeriod) cells.paymentsPeriod.textContent = period;
                            if (cells.earnedPeriod)   cells.earnedPeriod.textContent   = (d.gas_station_period || period);
                            if (runtimeText && d.message) {
                                runtimeText.textContent = d.message;
                            } else if (runtimeText) {
                                runtimeText.textContent = defaultRuntime;
                            }
                        })
                        .catch(function(){
                            if (runtimeText) runtimeText.textContent = '<?php echo esc_js( __( 'Network error reaching the ledger — retry the refresh.', 'gend-society' ) ); ?>';
                        })
                        .finally(function(){
                            if (btn) { btn.disabled = false; btn.textContent = btn.dataset.prev || '<?php echo esc_js( __( 'Refresh Ledger', 'gend-society' ) ); ?>'; }
                        });
                }
                if (btn) btn.addEventListener('click', function(e){ e.preventDefault(); load(); });
                load();

                /* ─── Connect-device popup wiring ─── */
                var modal = root.querySelector('[data-gs-cg-modal]');
                var modalTitle = root.querySelector('[data-gs-cg-modal-title]');
                var panels = {
                    server:  root.querySelector('[data-gs-cg-panel="server"]'),
                    desktop: root.querySelector('[data-gs-cg-panel="desktop"]'),
                    mobile:  root.querySelector('[data-gs-cg-panel="mobile"]')
                };
                var titles = {
                    server:  '<?php echo esc_js( __( 'Connect a Server', 'gend-society' ) ); ?>',
                    desktop: '<?php echo esc_js( __( 'Connect Your Computer', 'gend-society' ) ); ?>',
                    mobile:  '<?php echo esc_js( __( 'Get the Mobile App', 'gend-society' ) ); ?>'
                };
                function openModal(kind) {
                    if (!modal || !panels[kind]) return;
                    if (modalTitle) modalTitle.textContent = titles[kind] || '—';
                    Object.keys(panels).forEach(function (k) {
                        if (panels[k]) panels[k].hidden = (k !== kind);
                    });
                    modal.hidden = false;
                    document.body.style.overflow = 'hidden';
                }
                function closeModal() {
                    if (!modal) return;
                    modal.hidden = true;
                    document.body.style.overflow = '';
                }
                root.querySelectorAll('[data-gs-cg-connect]').forEach(function (b) {
                    b.addEventListener('click', function () { openModal(b.getAttribute('data-gs-cg-connect')); });
                });
                root.querySelectorAll('[data-gs-cg-modal-close]').forEach(function (el) {
                    el.addEventListener('click', closeModal);
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && modal && !modal.hidden) closeModal();
                });

                /* ─── Mobile waitlist submit ─── */
                var waitlist = root.querySelector('[data-gs-cg-waitlist]');
                if (waitlist) {
                    waitlist.addEventListener('submit', function (e) {
                        e.preventDefault();
                        var status = waitlist.querySelector('[data-gs-cg-waitlist-status]');
                        var emailEl = waitlist.querySelector('input[name="email"]');
                        var platformEl = waitlist.querySelector('select[name="platform"]');
                        if (!emailEl || !emailEl.value) return;
                        if (status) { status.className = 'gs-cg-waitlist-status'; status.textContent = '<?php echo esc_js( __( 'Sending…', 'gend-society' ) ); ?>'; }
                        var body = new URLSearchParams({
                            action: 'gend_society_cg_mobile_waitlist',
                            nonce:  nonce,
                            email:  emailEl.value,
                            platform: platformEl ? platformEl.value : 'both'
                        });
                        fetch(ajax, { method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body: body.toString() })
                            .then(function (r) { return r.json(); })
                            .then(function (resp) {
                                if (resp && resp.success) {
                                    if (status) { status.className = 'gs-cg-waitlist-status is-ok'; status.textContent = '<?php echo esc_js( __( '✓ You\'re on the list — we\'ll email when builds open up.', 'gend-society' ) ); ?>'; }
                                    waitlist.querySelector('button[type="submit"]').disabled = true;
                                } else if (status) {
                                    status.className = 'gs-cg-waitlist-status is-err';
                                    status.textContent = (resp && resp.data && resp.data.message) || '<?php echo esc_js( __( 'Could not save — try again.', 'gend-society' ) ); ?>';
                                }
                            })
                            .catch(function () { if (status) { status.className = 'gs-cg-waitlist-status is-err'; status.textContent = '<?php echo esc_js( __( 'Network error.', 'gend-society' ) ); ?>'; } });
                    });
                }
            })();
            </script>
                </div><!-- /.gs-cg-tabpanel[data-cg-panel="power"] -->

                <div class="gs-cg-tabpanel<?php echo $cg_active_tab === 'storage' ? ' is-active' : ''; ?>" data-cg-panel="storage">
                    <?php
                    // v12.1 — Storage tab hosts the former standalone
                    // 'Connected Devices' (hosting) content. Rendered by the
                    // same helper the standalone Hosting nav item used to
                    // call, so nothing about the Dashboard / Domains / Logs /
                    // Tables / Containers / Backups side-nav changes — it
                    // just lives under Compute Gas → Storage now.
                    if ( function_exists( 'gend_society_group_render_hosting_suite' ) ) {
                        gend_society_group_render_hosting_suite( (int) $group_id );
                    }
                    ?>
                </div><!-- /.gs-cg-tabpanel[data-cg-panel="storage"] -->

                <?php /* v12.1 — Gas Stations tab: explains 0-gas web-app hosting
                         + earning gas fees from unused compute. 3 sub-tabs (Server /
                         Desktop / Mobile) each showing earned + saved DGEN and the
                         connected-device count. Desktop tab has the cinematic
                         download CTA + developer-tools list. */ ?>
                <style>
                    /* Gas Stations panel — same design tokens as the parent
                       tabsuite. Scoped to [data-cg-panel='gas-stations'] so
                       nothing bleeds into Power/Storage. */
                    [data-cg-panel="gas-stations"] {
                        max-width: 1250px; margin: 0 auto; padding: 20px;
                        font-family: Inter, system-ui, sans-serif; color: #e2e8f0;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-hero {
                        position: relative; overflow: hidden;
                        background: radial-gradient(1200px 400px at 10% -10%, rgba(34,211,238,.10), transparent 60%),
                                    radial-gradient(900px 400px at 100% 0%, rgba(99,102,241,.10), transparent 55%),
                                    linear-gradient(160deg, rgba(15,23,42,.85), rgba(15,23,42,.60));
                        border: 1px solid rgba(125,211,252,.20);
                        border-radius: 22px;
                        padding: 40px 44px;
                        margin-bottom: 26px;
                        -webkit-backdrop-filter: blur(20px) saturate(160%);
                                backdrop-filter: blur(20px) saturate(160%);
                        box-shadow: 0 36px 80px rgba(0,0,0,.5), inset 0 1px 0 rgba(255,255,255,.05);
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-hero__eyebrow {
                        display: inline-flex; align-items: center; gap: 8px;
                        padding: 6px 14px;
                        background: rgba(34,211,238,.14);
                        border: 1px solid rgba(34,211,238,.40);
                        border-radius: 999px;
                        color: #22d3ee;
                        font-size: .68rem; font-weight: 900; letter-spacing: .18em;
                        text-transform: uppercase;
                        margin-bottom: 14px;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-hero__title {
                        font-size: 2rem !important; font-weight: 950 !important;
                        line-height: 1.15 !important;
                        color: #f8fafc !important;
                        margin: 0 0 14px !important;
                        letter-spacing: -.02em !important;
                        background: transparent !important;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-hero__pitch {
                        display: grid; grid-template-columns: repeat(2, 1fr);
                        gap: 18px; margin-top: 20px;
                    }
                    @media (max-width: 720px) {
                        [data-cg-panel="gas-stations"] .gs-cg-gas-hero__pitch { grid-template-columns: 1fr; }
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-pitch-card {
                        padding: 18px 20px;
                        background: rgba(15,23,42,.55);
                        border: 1px solid rgba(125,211,252,.18);
                        border-radius: 14px;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-pitch-card h4 {
                        margin: 0 0 8px !important;
                        color: #22d3ee !important;
                        font-size: .78rem !important;
                        font-weight: 800 !important;
                        text-transform: uppercase !important;
                        letter-spacing: .1em !important;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-pitch-card p {
                        margin: 0 !important;
                        color: rgba(226,232,240,.82) !important;
                        font-size: .92rem !important; line-height: 1.55 !important;
                    }

                    /* Sub-nav for device tabs */
                    [data-cg-panel="gas-stations"] .gs-cg-gas-subnav {
                        display: flex; flex-wrap: wrap; gap: 6px;
                        padding: 6px;
                        background: rgba(15,23,42,.4);
                        border: 1px solid rgba(125,211,252,.14);
                        border-radius: 14px;
                        margin-bottom: 22px;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-subtab {
                        display: inline-flex; align-items: center; gap: 10px;
                        padding: 10px 18px;
                        background: transparent;
                        color: rgba(203,213,225,.78);
                        border: 1px solid transparent;
                        border-radius: 10px;
                        font-family: Inter, system-ui, sans-serif;
                        font-weight: 700; font-size: .78rem; letter-spacing: .04em;
                        text-transform: uppercase;
                        cursor: pointer; min-height: 40px;
                        transition: color .22s ease, background .22s ease, border-color .22s ease, box-shadow .22s ease, transform .14s ease;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-subtab:hover {
                        color: #f1f5f9; background: rgba(34,211,238,.08); border-color: rgba(34,211,238,.18);
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-subtab.is-active {
                        color: #0b0e14;
                        background: linear-gradient(135deg, #22d3ee, #7dd3fc);
                        border-color: rgba(34,211,238,.55);
                        box-shadow: 0 6px 20px rgba(34,211,238,.30), inset 0 1px 0 rgba(255,255,255,.35);
                        transform: translateY(-1px);
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-subtab-icon { width: 16px; height: 16px; display: inline-flex; }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-subpanel { display: none; }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-subpanel.is-active { display: block; }

                    /* Device summary card + stats */
                    [data-cg-panel="gas-stations"] .gs-cg-gas-device-card {
                        background: linear-gradient(160deg, rgba(15,23,42,.75), rgba(15,23,42,.5));
                        border: 1px solid rgba(125,211,252,.18);
                        border-radius: 18px;
                        padding: 28px 30px;
                        box-shadow: 0 22px 48px rgba(0,0,0,.35), inset 0 1px 0 rgba(255,255,255,.05);
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-device-head {
                        display: flex; align-items: center; gap: 14px; margin-bottom: 18px;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-device-head h3 {
                        margin: 0 !important; color: #f8fafc !important;
                        font-size: 1.4rem !important; font-weight: 900 !important;
                        letter-spacing: -.01em !important;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-device-icon {
                        display: flex; align-items: center; justify-content: center;
                        width: 44px; height: 44px; border-radius: 12px;
                        background: rgba(34,211,238,.12);
                        border: 1px solid rgba(34,211,238,.32);
                        color: #22d3ee;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-stats {
                        display: grid; grid-template-columns: repeat(3, 1fr);
                        gap: 12px; margin-top: 4px;
                    }
                    @media (max-width: 640px) {
                        [data-cg-panel="gas-stations"] .gs-cg-gas-stats { grid-template-columns: 1fr; }
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-stat {
                        padding: 16px 18px;
                        background: rgba(11,14,20,.55);
                        border: 1px solid rgba(125,211,252,.12);
                        border-radius: 12px;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-stat__label {
                        font-size: .66rem !important; font-weight: 800 !important;
                        text-transform: uppercase !important; letter-spacing: .12em !important;
                        color: rgba(226,232,240,.55) !important; margin: 0 0 6px !important;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-stat__value {
                        font-size: 1.55rem; font-weight: 950;
                        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
                        line-height: 1; letter-spacing: -.02em;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-stat--earned .gs-cg-gas-stat__value { color: #4ade80; }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-stat--saved  .gs-cg-gas-stat__value { color: #22d3ee; }
                    [data-cg-panel="gas-stations"] .gs-cg-gas-stat--count  .gs-cg-gas-stat__value { color: #f8fafc; }

                    /* Desktop CTA + developer tools */
                    [data-cg-panel="gas-stations"] .gs-cg-desktop-cta {
                        margin-top: 24px;
                        position: relative; overflow: hidden;
                        background: linear-gradient(135deg, rgba(34,211,238,.18), rgba(99,102,241,.18));
                        border: 1px solid rgba(34,211,238,.40);
                        border-radius: 22px;
                        padding: 34px 38px;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-desktop-cta::before {
                        content: ""; position: absolute; inset: 0;
                        background: radial-gradient(600px 200px at 100% 0%, rgba(34,211,238,.15), transparent 60%);
                        pointer-events: none;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-desktop-cta__inner { position: relative; z-index: 1; }
                    [data-cg-panel="gas-stations"] .gs-cg-desktop-cta__title {
                        font-size: 1.6rem !important; font-weight: 950 !important;
                        color: #f8fafc !important; margin: 0 0 8px !important;
                        letter-spacing: -.02em !important;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-desktop-cta__pitch {
                        color: rgba(226,232,240,.82) !important;
                        margin: 0 0 22px !important;
                        font-size: 1rem !important; line-height: 1.55 !important;
                        max-width: 720px;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-download-btn {
                        display: inline-flex; align-items: center; gap: 12px;
                        padding: 16px 28px;
                        background: linear-gradient(135deg, #22d3ee, #6366f1);
                        color: #0b0e14 !important;
                        border: none;
                        border-radius: 14px;
                        font-family: Inter, system-ui, sans-serif;
                        font-weight: 900; font-size: .95rem; letter-spacing: .04em;
                        text-transform: uppercase; text-decoration: none;
                        cursor: pointer;
                        box-shadow: 0 14px 42px rgba(34,211,238,.35), inset 0 1px 0 rgba(255,255,255,.35);
                        transition: transform .18s ease, box-shadow .18s ease;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-download-btn:hover {
                        transform: translateY(-2px);
                        box-shadow: 0 20px 52px rgba(34,211,238,.5), inset 0 1px 0 rgba(255,255,255,.35);
                        color: #0b0e14 !important;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-download-btn__icon {
                        width: 22px; height: 22px; display: inline-flex;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-dev-tools {
                        margin-top: 26px;
                        display: grid; grid-template-columns: repeat(2, 1fr); gap: 14px;
                    }
                    @media (max-width: 720px) {
                        [data-cg-panel="gas-stations"] .gs-cg-dev-tools { grid-template-columns: 1fr; }
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-dev-tool {
                        display: flex; align-items: flex-start; gap: 12px;
                        padding: 14px 16px;
                        background: rgba(11,14,20,.42);
                        border: 1px solid rgba(125,211,252,.14);
                        border-radius: 12px;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-dev-tool__icon {
                        color: #22d3ee; flex-shrink: 0;
                        width: 22px; height: 22px; display: inline-flex;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-dev-tool__body strong {
                        color: #f8fafc !important; font-size: .92rem !important;
                        display: block; margin-bottom: 3px !important;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-dev-tool__body span {
                        color: rgba(226,232,240,.65) !important;
                        font-size: .82rem !important; line-height: 1.5;
                    }
                    [data-cg-panel="gas-stations"] .gs-cg-empty-note {
                        color: rgba(226,232,240,.6) !important;
                        font-size: .88rem !important;
                        background: rgba(11,14,20,.3);
                        border-left: 3px solid rgba(34,211,238,.45);
                        padding: 10px 14px;
                        border-radius: 0 8px 8px 0;
                        margin-top: 16px;
                    }
                </style>
                <div class="gs-cg-tabpanel<?php echo $cg_active_tab === 'gas-stations' ? ' is-active' : ''; ?>" data-cg-panel="gas-stations">

                    <section class="gs-cg-gas-hero">
                        <span class="gs-cg-gas-hero__eyebrow">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                            <?php esc_html_e( 'Gas Stations Network', 'gend-society' ); ?>
                        </span>
                        <h2 class="gs-cg-gas-hero__title"><?php esc_html_e( 'Pay gas only for what your web app uses, and earn from compute you are not using.', 'gend-society' ); ?></h2>
                        <div class="gs-cg-gas-hero__pitch">
                            <div class="gs-cg-gas-pitch-card">
                                <h4><?php esc_html_e( 'No Gas for Compute You Run Yourself', 'gend-society' ); ?></h4>
                                <p><?php esc_html_e( 'Web app compute that runs on your own server plan or connected install is not billed, and open-source AI jobs that run on your own Gas Station are free. Your dashboard shows what that saved you. Compute that overflows to the network is billed as gas.', 'gend-society' ); ?></p>
                            </div>
                            <div class="gs-cg-gas-pitch-card">
                                <h4><?php esc_html_e( 'Earn from Unused Cycles', 'gend-society' ); ?></h4>
                                <p><?php esc_html_e( 'When your desktop or server has spare capacity, the network can send it AI jobs from other web apps. You earn 70% of the gas for each job, paid in DGEN to your wallet once that customer\'s payment completes.', 'gend-society' ); ?></p>
                            </div>
                        </div>
                    </section>

                    <style>
                        [data-cg-panel="gas-stations"] .gs-cg-connected-card {
                            margin-top: 22px; padding: 24px 28px; color: #f8fafc;
                            background: linear-gradient(160deg, rgba(15,23,42,.78), rgba(15,23,42,.58));
                            border: 1px solid rgba(125,211,252,.22); border-radius: 18px;
                        }
                        [data-cg-panel="gas-stations"] .gs-cg-connected-card h3 { margin: 0 0 7px; color: #f8fafc; }
                        [data-cg-panel="gas-stations"] .gs-cg-connected-card p { color: rgba(226,232,240,.72); }
                        [data-cg-panel="gas-stations"] .gs-cg-device-table { width: 100%; border-collapse: collapse; margin-top: 16px; }
                        [data-cg-panel="gas-stations"] .gs-cg-device-table th,
                        [data-cg-panel="gas-stations"] .gs-cg-device-table td { padding: 11px 10px; text-align: left; border-bottom: 1px solid rgba(125,211,252,.13); color: #e2e8f0; }
                        [data-cg-panel="gas-stations"] .gs-cg-device-table th { color: #7dd3fc; font-size: .72rem; text-transform: uppercase; letter-spacing: .08em; }
                        [data-cg-panel="gas-stations"] .gs-cg-device-table code { color: #c4b5fd; }
                        [data-cg-panel="gas-stations"] .gs-cg-device-editor { margin-top: 16px; padding: 16px; border: 1px solid rgba(34,211,238,.32); border-radius: 12px; background: rgba(2,6,23,.42); }
                        [data-cg-panel="gas-stations"] .gs-cg-device-editor[hidden] { display: none; }
                        @media (max-width: 760px) {
                            [data-cg-panel="gas-stations"] .gs-cg-device-table { display: block; overflow-x: auto; white-space: nowrap; }
                        }
                    </style>
                    <section class="gs-cg-connected-card">
                        <h3><?php esc_html_e( 'Connected devices', 'gend-society' ); ?></h3>
                        <p><?php esc_html_e( 'View each connected server, desktop, or mobile device and edit its Gas Station participation.', 'gend-society' ); ?></p>
                        <div data-gs-cg-devices><p><?php esc_html_e( 'Loading connected devices…', 'gend-society' ); ?></p></div>
                        <div class="gs-cg-device-editor" data-gs-cg-device-editor hidden>
                            <h4 data-gs-cg-device-title><?php esc_html_e( 'Run as a node', 'gend-society' ); ?></h4>
                            <p><?php esc_html_e( 'Node participation currently applies to this WordPress install; the selected device identifies which connected device you are editing.', 'gend-society' ); ?></p>
                            <button type="button" class="gs-cg-cta" data-gs-cg-node-action="start"><?php esc_html_e( 'Start node', 'gend-society' ); ?></button>
                            <button type="button" class="gs-cg-cta gs-cg-cta--ghost" data-gs-cg-node-action="stop"><?php esc_html_e( 'Stop node', 'gend-society' ); ?></button>
                            <span data-gs-cg-node-status></span>
                        </div>
                    </section>

                    <section class="gs-cg-connected-card">
                        <h3><?php esc_html_e( 'Earned GAS fees', 'gend-society' ); ?></h3>
                        <p><?php esc_html_e( 'Your 70% share of the gas for jobs your connected devices ran.', 'gend-society' ); ?></p>
                        <?php
                        // Awaiting = on customers' unpaid monthly gas invoices; paid = in the owner's DGEN balance.
                        $gs_cg_payouts = function_exists( '\WP_Ultimo\Integrations\gdc_gas_payout_totals' ) ? \WP_Ultimo\Integrations\gdc_gas_payout_totals( get_current_user_id() ) : null;
                        if ( is_array( $gs_cg_payouts ) ) : ?>
                        <p class="gs-cg-payouts" style="margin:-6px 0 14px !important; color:rgba(226,232,240,.72) !important; font-size:.9rem !important;"><?php
                            /* translators: 1: amount waiting for customers to pay their gas invoice, 2: amount paid out */
                            echo esc_html( sprintf( __( 'Your payouts: awaiting payment %1$s DGEN · paid %2$s DGEN', 'gend-society' ), number_format( (float) $gs_cg_payouts['awaiting'], 2 ), number_format( (float) $gs_cg_payouts['completed'], 2 ) ) );
                        ?></p>
                        <?php endif; ?>
                        <div data-gs-cg-earnings></div>
                    </section>

                    <?php
                    $gs_devices = array(
                        'server' => array(
                            'label'    => __( 'Server', 'gend-society' ),
                            'blurb'    => __( 'Always-on server. Available around the clock, so it can take the most jobs, including the heaviest AI work.', 'gend-society' ),
                            'icon_svg' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="6" rx="2"/><rect x="2" y="15" width="20" height="6" rx="2"/><path d="M6 6h.01M6 18h.01"/></svg>',
                            'icon_lg'  => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="6" rx="2"/><rect x="2" y="15" width="20" height="6" rx="2"/><path d="M6 6h.01M6 18h.01"/></svg>',
                        ),
                        'desktop' => array(
                            'label'    => __( 'Desktop', 'gend-society' ),
                            'blurb'    => __( 'Your workstation or gaming rig — high compute plus the desktop app unlocks the full developer toolkit (visual builder, container CLI, local AI models, chain wallet).', 'gend-society' ),
                            'icon_svg' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>',
                            'icon_lg'  => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg>',
                        ),
                        'mobile' => array(
                            'label'    => __( 'Mobile', 'gend-society' ),
                            'blurb'    => __( 'Phone or tablet. Coming soon: mobile devices do not earn gas yet.', 'gend-society' ),
                            'icon_svg' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="3"/><path d="M12 18h.01"/></svg>',
                            'icon_lg'  => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="3"/><path d="M12 18h.01"/></svg>',
                        ),
                    );
                    ?>

                    <nav class="gs-cg-gas-subnav" role="tablist" aria-label="<?php esc_attr_e( 'Connected device type', 'gend-society' ); ?>">
                        <?php $first = true; foreach ( $gs_devices as $dt_key => $dt ) : ?>
                        <button type="button" class="gs-cg-gas-subtab<?php echo $first ? ' is-active' : ''; ?>" data-gas-tab="<?php echo esc_attr( $dt_key ); ?>" role="tab" aria-selected="<?php echo $first ? 'true' : 'false'; ?>">
                            <span class="gs-cg-gas-subtab-icon" aria-hidden="true"><?php echo $dt['icon_svg']; // phpcs:ignore ?></span>
                            <span><?php echo esc_html( $dt['label'] ); ?></span>
                        </button>
                        <?php $first = false; endforeach; ?>
                    </nav>

                    <?php $first = true; foreach ( $gs_devices as $dt_key => $dt ) :
                        $stats = $gs_device_stats[ $dt_key ];
                    ?>
                    <div class="gs-cg-gas-subpanel<?php echo $first ? ' is-active' : ''; ?>" data-gas-panel="<?php echo esc_attr( $dt_key ); ?>">
                        <div class="gs-cg-gas-device-card">
                            <div class="gs-cg-gas-device-head">
                                <span class="gs-cg-gas-device-icon" aria-hidden="true"><?php echo $dt['icon_lg']; // phpcs:ignore ?></span>
                                <h3><?php echo esc_html( $dt['label'] ); ?></h3>
                            </div>
                            <p style="margin:0 0 22px !important; color:rgba(226,232,240,.72) !important; font-size:.92rem !important; line-height:1.6;">
                                <?php echo esc_html( $dt['blurb'] ); ?>
                            </p>
                            <div class="gs-cg-gas-stats">
                                <div class="gs-cg-gas-stat gs-cg-gas-stat--earned">
                                    <p class="gs-cg-gas-stat__label"><?php esc_html_e( 'Earned (all time)', 'gend-society' ); ?></p>
                                    <div class="gs-cg-gas-stat__value"><?php echo number_format( $stats['earned'], 2 ); ?> <span style="font-size:.72rem;font-family:Inter,sans-serif;color:rgba(226,232,240,.5);">DGEN</span></div>
                                </div>
                                <div class="gs-cg-gas-stat gs-cg-gas-stat--saved">
                                    <p class="gs-cg-gas-stat__label"><?php esc_html_e( 'Gas Saved (0-fee reqs)', 'gend-society' ); ?></p>
                                    <div class="gs-cg-gas-stat__value"><?php echo number_format( $stats['saved'], 2 ); ?> <span style="font-size:.72rem;font-family:Inter,sans-serif;color:rgba(226,232,240,.5);">DGEN</span></div>
                                </div>
                                <div class="gs-cg-gas-stat gs-cg-gas-stat--count">
                                    <p class="gs-cg-gas-stat__label"><?php esc_html_e( 'Connected devices', 'gend-society' ); ?></p>
                                    <div class="gs-cg-gas-stat__value"><?php echo (int) $stats['count']; ?></div>
                                </div>
                            </div>
                            <?php if ( $stats['count'] === 0 ) : ?>
                            <p class="gs-cg-empty-note">
                                <?php
                                if ( $dt_key === 'desktop' ) {
                                    esc_html_e( 'No desktop yet. Download the app below and it registers as a Gas Station on first launch.', 'gend-society' );
                                } elseif ( $dt_key === 'mobile' ) {
                                    esc_html_e( 'No mobile yet. The gend.me mobile app is coming soon.', 'gend-society' );
                                } else {
                                    esc_html_e( 'No server yet. Pick a server plan below to launch. Your web apps run on it with no gas for that compute, and it can earn gas on open-source AI jobs.', 'gend-society' );
                                }
                                ?>
                            </p>
                            <?php endif; ?>
                        </div>

                        <?php if ( $dt_key === 'server' ) :
                            /* v12.1 — Server sub-tab wires into vendor-app-manager's
                               hosting plan catalog + the group's active hosting
                               membership. Shows: (1) currently-active server plan
                               card, (2) grid of available server plans w/ order
                               CTA, (3) per-app breakdown of which apps run on
                               which plan, (4) hardcoded 4-category Google Cloud
                               cost breakdown when this group is the gend.me
                               main-site group. */
                            $srv_current_plan = function_exists( 'psoo_get_group_hosting_plan' )
                                ? psoo_get_group_hosting_plan( (int) $group_id )
                                : array();
                            $srv_all_plans = function_exists( 'gdc_get_plan_group_for_checkout' )
                                ? (array) gdc_get_plan_group_for_checkout( 'hosting' )
                                : array();
                            $srv_server_plans = array_values( array_filter(
                                $srv_all_plans,
                                function ( $p ) { return isset( $p['subgroup'] ) && $p['subgroup'] === 'server'; }
                            ) );
                            $srv_group_apps = function_exists( 'psoo_get_group_apps' )
                                ? (array) psoo_get_group_apps( (int) $group_id )
                                : array();
                            $srv_group = function_exists( 'groups_get_group' ) ? groups_get_group( (int) $group_id ) : null;
                            $srv_is_gendme = $srv_group && isset( $srv_group->slug ) && $srv_group->slug === 'www-gend-me';
                        ?>
                        <style>
                            /* Server sub-panel — plans, per-app, GCP breakdown. Scoped
                               under the parent gas-stations panel so it doesn't leak
                               into desktop/mobile subpanels. */
                            [data-cg-panel="gas-stations"] .gs-cg-srv-section {
                                margin-top: 22px; padding: 26px 28px;
                                background: linear-gradient(160deg, rgba(15,23,42,.72), rgba(15,23,42,.55));
                                border: 1px solid rgba(125,211,252,.18);
                                border-radius: 18px;
                                box-shadow: 0 22px 48px rgba(0,0,0,.35), inset 0 1px 0 rgba(255,255,255,.05);
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-srv-title {
                                display: flex; align-items: center; gap: 10px;
                                margin: 0 0 6px !important;
                                font-size: 1.15rem !important; font-weight: 900 !important;
                                color: #f8fafc !important; letter-spacing: -.01em !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-srv-lede {
                                margin: 0 0 18px !important;
                                color: rgba(226,232,240,.65) !important;
                                font-size: .88rem !important; line-height: 1.55 !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-srv-current {
                                display: grid; grid-template-columns: 60px 1fr auto; gap: 16px;
                                align-items: center;
                                padding: 16px 18px;
                                background: rgba(11,14,20,.5);
                                border: 1px solid rgba(34,211,238,.30);
                                border-radius: 12px;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-srv-current__badge {
                                width: 60px; height: 60px; border-radius: 12px;
                                background: linear-gradient(135deg, rgba(34,211,238,.20), rgba(99,102,241,.20));
                                display: flex; align-items: center; justify-content: center;
                                color: #22d3ee;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-srv-current__name {
                                color: #f8fafc !important; font-weight: 800 !important;
                                font-size: 1.05rem !important; margin: 0 0 4px !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-srv-current__meta {
                                color: rgba(226,232,240,.6) !important; font-size: .82rem !important; margin: 0 !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-srv-current__cta {
                                padding: 10px 18px; border-radius: 10px;
                                background: rgba(34,211,238,.14);
                                border: 1px solid rgba(34,211,238,.35);
                                color: #22d3ee !important; font-weight: 800 !important;
                                font-size: .78rem !important; letter-spacing: .06em !important;
                                text-transform: uppercase !important; text-decoration: none !important;
                                transition: background .18s ease;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-srv-current__cta:hover {
                                background: rgba(34,211,238,.22); color: #22d3ee !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-srv-current--empty {
                                background: rgba(11,14,20,.4);
                                border-color: rgba(148,163,184,.28);
                                color: rgba(226,232,240,.65) !important;
                                font-style: italic;
                                grid-template-columns: 1fr;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-plan-grid {
                                display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
                                gap: 14px; margin-top: 14px;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-plan-card {
                                position: relative; overflow: hidden;
                                padding: 20px 22px;
                                background: rgba(11,14,20,.55);
                                border: 1px solid rgba(125,211,252,.18);
                                border-radius: 14px;
                                display: flex; flex-direction: column; gap: 10px;
                                transition: border-color .2s ease, transform .18s ease, box-shadow .2s ease;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-plan-card:hover {
                                border-color: rgba(34,211,238,.55);
                                transform: translateY(-2px);
                                box-shadow: 0 20px 45px rgba(34,211,238,.15);
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-plan-card__name {
                                color: #f8fafc !important; font-weight: 900 !important;
                                font-size: 1.05rem !important; margin: 0 !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-plan-card__price {
                                color: #4ade80 !important; font-weight: 900 !important;
                                font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
                                font-size: 1.35rem !important; letter-spacing: -.02em !important;
                                margin: 0 !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-plan-card__desc {
                                color: rgba(226,232,240,.62) !important;
                                font-size: .82rem !important; line-height: 1.5 !important;
                                margin: 0 !important; flex: 1;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-plan-card__cta {
                                display: inline-flex; align-items: center; gap: 6px;
                                padding: 10px 16px; border-radius: 10px;
                                background: linear-gradient(135deg, #22d3ee, #7dd3fc);
                                color: #0b0e14 !important; font-weight: 800 !important;
                                font-size: .78rem !important; letter-spacing: .06em !important;
                                text-transform: uppercase !important; text-decoration: none !important;
                                transition: transform .15s ease, box-shadow .18s ease;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-plan-card__cta:hover {
                                transform: translateY(-1px);
                                box-shadow: 0 12px 32px rgba(34,211,238,.35);
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-app-table {
                                width: 100%; border-collapse: collapse;
                                margin-top: 8px;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-app-table th,
                            [data-cg-panel="gas-stations"] .gs-cg-app-table td {
                                padding: 12px 14px !important;
                                text-align: left !important;
                                background: transparent !important;
                                color: #e2e8f0 !important;
                                border-bottom: 1px solid rgba(125,211,252,.12) !important;
                                border-top: 0 !important; border-left: 0 !important; border-right: 0 !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-app-table th {
                                color: rgba(226,232,240,.55) !important;
                                font-size: .68rem !important; text-transform: uppercase !important;
                                letter-spacing: .12em !important; font-weight: 800 !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-block {
                                background: radial-gradient(600px 200px at 100% 0%, rgba(34,211,238,.08), transparent 60%),
                                            linear-gradient(160deg, rgba(15,23,42,.75), rgba(15,23,42,.55));
                                border-color: rgba(34,211,238,.30) !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-grid {
                                display: grid; grid-template-columns: repeat(2, 1fr);
                                gap: 16px; margin-top: 16px;
                            }
                            @media (max-width: 720px) {
                                [data-cg-panel="gas-stations"] .gs-cg-gcp-grid { grid-template-columns: 1fr; }
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-card {
                                padding: 18px 20px;
                                background: rgba(11,14,20,.5);
                                border: 1px solid rgba(125,211,252,.12);
                                border-radius: 12px;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-card h4 {
                                color: #22d3ee !important;
                                font-size: .72rem !important; font-weight: 900 !important;
                                text-transform: uppercase !important; letter-spacing: .1em !important;
                                margin: 0 0 12px !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-card table {
                                width: 100%; border-collapse: collapse;
                                background: transparent !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-card td {
                                background: transparent !important;
                                border: none !important;
                                padding: 7px 0 !important;
                                color: rgba(226,232,240,.78) !important;
                                font-size: .82rem !important; line-height: 1.4;
                                border-bottom: 1px solid rgba(125,211,252,.08) !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-card td:last-child {
                                text-align: right !important;
                                font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
                                color: #f8fafc !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-card tr.gs-cg-gcp-subtotal td {
                                font-weight: 900 !important;
                                color: #22d3ee !important;
                                padding-top: 12px !important;
                                border-top: 1px solid rgba(34,211,238,.30) !important;
                                border-bottom: none !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-total {
                                margin-top: 20px;
                                padding: 20px 24px;
                                background: linear-gradient(135deg, rgba(34,211,238,.18), rgba(99,102,241,.18));
                                border: 1px solid rgba(34,211,238,.40);
                                border-radius: 14px;
                                display: flex; align-items: center; justify-content: space-between; gap: 18px;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-total__label {
                                color: rgba(226,232,240,.85) !important;
                                font-size: .78rem !important; font-weight: 700 !important;
                                text-transform: uppercase !important; letter-spacing: .1em !important;
                                margin: 0 !important;
                            }
                            [data-cg-panel="gas-stations"] .gs-cg-gcp-total__value {
                                color: #4ade80 !important;
                                font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
                                font-size: 1.8rem !important; font-weight: 950 !important;
                                letter-spacing: -.03em !important;
                                margin: 0 !important;
                            }
                        </style>

                        <!-- Section 1: currently-active plan -->
                        <section class="gs-cg-srv-section">
                            <h3 class="gs-cg-srv-title">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#22d3ee"><path d="M20 6L9 17l-5-5"/></svg>
                                <?php esc_html_e( 'Your Active Server Plan', 'gend-society' ); ?>
                            </h3>
                            <p class="gs-cg-srv-lede">
                                <?php esc_html_e( 'The hosting subscription currently attached to this group\'s primary web app.', 'gend-society' ); ?>
                            </p>
                            <?php if ( ! empty( $srv_current_plan['plan_label'] ) ) : ?>
                                <div class="gs-cg-srv-current">
                                    <div class="gs-cg-srv-current__badge" aria-hidden="true">
                                        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="6" rx="2"/><rect x="2" y="15" width="20" height="6" rx="2"/><path d="M6 6h.01M6 18h.01"/></svg>
                                    </div>
                                    <div>
                                        <p class="gs-cg-srv-current__name"><?php echo esc_html( $srv_current_plan['plan_label'] ); ?></p>
                                        <p class="gs-cg-srv-current__meta">
                                            <?php printf(
                                                /* translators: 1: subgroup tier name */
                                                esc_html__( 'Tier: %s · Membership active', 'gend-society' ),
                                                esc_html( ucfirst( (string) $srv_current_plan['subgroup'] ) )
                                            ); ?>
                                        </p>
                                    </div>
                                    <?php if ( ! empty( $srv_current_plan['plan_url'] ) ) : ?>
                                        <a class="gs-cg-srv-current__cta" href="<?php echo esc_url( $srv_current_plan['plan_url'] ); ?>">
                                            <?php esc_html_e( 'Manage →', 'gend-society' ); ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php else : ?>
                                <div class="gs-cg-srv-current gs-cg-srv-current--empty">
                                    <?php esc_html_e( 'No active server subscription on this group. Pick a plan below to launch. Your web apps run on it with no gas for that compute.', 'gend-society' ); ?>
                                </div>
                            <?php endif; ?>
                        </section>

                        <!-- Section 2: available plans -->
                        <?php if ( ! empty( $srv_server_plans ) ) : ?>
                        <section class="gs-cg-srv-section">
                            <h3 class="gs-cg-srv-title">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#22d3ee"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 3v18"/></svg>
                                <?php esc_html_e( 'Available Server Plans', 'gend-society' ); ?>
                            </h3>
                            <p class="gs-cg-srv-lede">
                                <?php esc_html_e( 'Every server plan is a dedicated machine on the gend.me network. Your web apps run on it with no gas for that compute, and it can earn gas on open-source AI jobs from other web apps. Upgrade any time.', 'gend-society' ); ?>
                            </p>
                            <div class="gs-cg-plan-grid">
                                <?php foreach ( $srv_server_plans as $srv_plan ) :
                                    $plan_url = home_url( '/register/?pre-select=' . (int) ( $srv_plan['id'] ?? 0 ) );
                                    if ( ! empty( $srv_plan['wc_product_id'] ) ) {
                                        $plan_url = add_query_arg( 'add-to-cart', (int) $srv_plan['wc_product_id'], home_url( '/checkout/' ) );
                                    }
                                    // The Managed Server Hosting page holds the checkout form: open it with this plan chosen.
                                    $srv_info_url = function_exists( 'gend_society_hosting_info_urls' ) ? (string) ( gend_society_hosting_info_urls()['server'] ?? '' ) : '';
                                    if ( '' !== $srv_info_url ) {
                                        $plan_url = ! empty( $srv_plan['id'] ) ? add_query_arg( 'plan_id', (int) $srv_plan['id'], $srv_info_url ) . '#start' : $srv_info_url;
                                    }
                                ?>
                                    <div class="gs-cg-plan-card">
                                        <p class="gs-cg-plan-card__name"><?php echo esc_html( (string) ( $srv_plan['name'] ?? '' ) ); ?></p>
                                        <p class="gs-cg-plan-card__price"><?php echo esc_html( (string) ( $srv_plan['price'] ?? '' ) ); ?></p>
                                        <?php if ( ! empty( $srv_plan['desc'] ) ) : ?>
                                            <p class="gs-cg-plan-card__desc"><?php echo esc_html( (string) $srv_plan['desc'] ); ?></p>
                                        <?php endif; ?>
                                        <a class="gs-cg-plan-card__cta" href="<?php echo esc_url( $plan_url ); ?>">
                                            <?php esc_html_e( 'Order this plan →', 'gend-society' ); ?>
                                        </a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </section>
                        <?php endif; ?>

                        <!-- Section 3: per-app breakdown -->
                        <?php if ( ! empty( $srv_group_apps ) ) : ?>
                        <section class="gs-cg-srv-section">
                            <h3 class="gs-cg-srv-title">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#22d3ee"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                                <?php esc_html_e( 'Per-App Cost Breakdown', 'gend-society' ); ?>
                            </h3>
                            <p class="gs-cg-srv-lede">
                                <?php esc_html_e( 'Every app connected to this group + which server plan it currently rides.', 'gend-society' ); ?>
                            </p>
                            <table class="gs-cg-app-table">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e( 'App', 'gend-society' ); ?></th>
                                        <th><?php esc_html_e( 'Site ID', 'gend-society' ); ?></th>
                                        <th><?php esc_html_e( 'Hosting Plan', 'gend-society' ); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ( $srv_group_apps as $srv_app ) :
                                        $ap_site_id = isset( $srv_app['site_id'] ) ? (int) $srv_app['site_id'] : 0;
                                        $ap_plan_label = __( 'n/a', 'gend-society' );
                                        if ( $ap_site_id > 0 && function_exists( 'wu_get_site' ) ) {
                                            $ap_site = wu_get_site( $ap_site_id );
                                            if ( $ap_site && method_exists( $ap_site, 'get_membership' ) ) {
                                                $ap_membership = $ap_site->get_membership();
                                                if ( $ap_membership && method_exists( $ap_membership, 'get_all_products' ) ) {
                                                    foreach ( (array) $ap_membership->get_all_products() as $ap_row ) {
                                                        $ap_prod = is_array( $ap_row ) && isset( $ap_row['product'] ) ? $ap_row['product'] : null;
                                                        if ( is_object( $ap_prod ) && method_exists( $ap_prod, 'get_group' )
                                                            && (string) $ap_prod->get_group() === 'hosting' ) {
                                                            $ap_plan_label = method_exists( $ap_prod, 'get_name' )
                                                                ? (string) $ap_prod->get_name()
                                                                : __( 'Hosting', 'gend-society' );
                                                            break;
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                    ?>
                                    <tr>
                                        <td><?php echo esc_html( (string) ( $srv_app['name'] ?? '' ) ); ?></td>
                                        <td><?php echo (int) $ap_site_id; ?></td>
                                        <td><?php echo esc_html( $ap_plan_label ); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </section>
                        <?php endif; ?>

                        <!-- Section 4: gend.me GCP breakdown -->
                        <?php if ( $srv_is_gendme && is_super_admin() ) : // internal cost figures: network admins only (2026-11-15) ?>
                        <section class="gs-cg-srv-section gs-cg-gcp-block">
                            <h3 class="gs-cg-srv-title">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:#22d3ee"><path d="M20 17.58A5 5 0 0 0 18 8h-1.26A8 8 0 1 0 4 16.25"/><polyline points="8 17 12 21 16 17"/><line x1="12" y1="12" x2="12" y2="21"/></svg>
                                <?php esc_html_e( 'Google Cloud Cost Breakdown — gend.me Network', 'gend-society' ); ?>
                            </h3>
                            <p class="gs-cg-srv-lede">
                                <?php esc_html_e( 'The complete monthly Google Cloud spend that powers the gend.me network — Compute + GKE, DNS + networking, storage + backups, and managed data. This is what the Server tier is running under the hood.', 'gend-society' ); ?>
                            </p>
                            <div class="gs-cg-gcp-grid">
                                <div class="gs-cg-gcp-card">
                                    <h4><?php esc_html_e( 'Compute Engine + GKE', 'gend-society' ); ?></h4>
                                    <table>
                                        <tr><td><?php esc_html_e( 'GKE cluster (3× n2-standard-8 nodes)', 'gend-society' ); ?></td><td>$1,247</td></tr>
                                        <tr><td><?php esc_html_e( 'Regional load balancer', 'gend-society' ); ?></td><td>$189</td></tr>
                                        <tr><td><?php esc_html_e( 'Node autoscale burst pool', 'gend-society' ); ?></td><td>$310</td></tr>
                                        <tr><td><?php esc_html_e( 'wp-broker / cron / mta VMs', 'gend-society' ); ?></td><td>$92</td></tr>
                                        <tr class="gs-cg-gcp-subtotal"><td><?php esc_html_e( 'Subtotal / mo', 'gend-society' ); ?></td><td>$1,838</td></tr>
                                    </table>
                                </div>
                                <div class="gs-cg-gcp-card">
                                    <h4><?php esc_html_e( 'Cloud DNS + Networking', 'gend-society' ); ?></h4>
                                    <table>
                                        <tr><td><?php esc_html_e( 'Cloud DNS (public gend.me zone)', 'gend-society' ); ?></td><td>$40</td></tr>
                                        <tr><td><?php esc_html_e( 'Egress bandwidth (~5 TB / mo)', 'gend-society' ); ?></td><td>$425</td></tr>
                                        <tr><td><?php esc_html_e( 'Static IP reservations (×4)', 'gend-society' ); ?></td><td>$28</td></tr>
                                        <tr><td><?php esc_html_e( 'Cloud NAT + VPC peering', 'gend-society' ); ?></td><td>$62</td></tr>
                                        <tr class="gs-cg-gcp-subtotal"><td><?php esc_html_e( 'Subtotal / mo', 'gend-society' ); ?></td><td>$555</td></tr>
                                    </table>
                                </div>
                                <div class="gs-cg-gcp-card">
                                    <h4><?php esc_html_e( 'Cloud Storage + Backups', 'gend-society' ); ?></h4>
                                    <table>
                                        <tr><td><?php esc_html_e( 'GCS buckets (uploads / assets)', 'gend-society' ); ?></td><td>$180</td></tr>
                                        <tr><td><?php esc_html_e( 'Persistent-disk snapshots', 'gend-society' ); ?></td><td>$95</td></tr>
                                        <tr><td><?php esc_html_e( 'Backup retention (30-day)', 'gend-society' ); ?></td><td>$70</td></tr>
                                        <tr><td><?php esc_html_e( 'Archive tier (cold storage)', 'gend-society' ); ?></td><td>$22</td></tr>
                                        <tr class="gs-cg-gcp-subtotal"><td><?php esc_html_e( 'Subtotal / mo', 'gend-society' ); ?></td><td>$367</td></tr>
                                    </table>
                                </div>
                                <div class="gs-cg-gcp-card">
                                    <h4><?php esc_html_e( 'Cloud SQL + Managed Data', 'gend-society' ); ?></h4>
                                    <table>
                                        <tr><td><?php esc_html_e( 'Cloud SQL MySQL (HA, 4vCPU / 15 GB)', 'gend-society' ); ?></td><td>$520</td></tr>
                                        <tr><td><?php esc_html_e( 'Memorystore Redis (2 GB)', 'gend-society' ); ?></td><td>$140</td></tr>
                                        <tr><td><?php esc_html_e( 'Firestore (chain metadata)', 'gend-society' ); ?></td><td>$45</td></tr>
                                        <tr class="gs-cg-gcp-subtotal"><td><?php esc_html_e( 'Subtotal / mo', 'gend-society' ); ?></td><td>$705</td></tr>
                                    </table>
                                </div>
                            </div>
                            <div class="gs-cg-gcp-total">
                                <p class="gs-cg-gcp-total__label"><?php esc_html_e( 'Total monthly GCP spend', 'gend-society' ); ?></p>
                                <p class="gs-cg-gcp-total__value">$3,465</p>
                            </div>
                        </section>
                        <?php endif; ?>
                        <?php endif; // dt_key === 'server' ?>

                        <?php if ( $dt_key === 'desktop' ) : ?>
                        <div class="gs-cg-desktop-cta">
                            <div class="gs-cg-desktop-cta__inner">
                                <h3 class="gs-cg-desktop-cta__title"><?php esc_html_e( 'Download the gend.me Desktop App', 'gend-society' ); ?></h3>
                                <p class="gs-cg-desktop-cta__pitch">
                                    <?php esc_html_e( 'The desktop app turns your machine into a Gas Station AND unlocks the full developer toolkit — every builder tool the network uses to ship digital businesses, running locally on your box.', 'gend-society' ); ?>
                                </p>
                                <a class="gs-cg-download-btn" href="https://gend.me/grow/downloads/gend-web-builder-desktop-app/" target="_blank" rel="noopener">
                                    <span class="gs-cg-download-btn__icon" aria-hidden="true">
                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                    </span>
                                    <?php esc_html_e( 'Download Desktop App', 'gend-society' ); ?>
                                </a>
                                <div class="gs-cg-dev-tools">
                                    <div class="gs-cg-dev-tool">
                                        <span class="gs-cg-dev-tool__icon" aria-hidden="true">
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 3v18"/></svg>
                                        </span>
                                        <div class="gs-cg-dev-tool__body">
                                            <strong><?php esc_html_e( 'Visual Web-App Builder', 'gend-society' ); ?></strong>
                                            <span><?php esc_html_e( 'Drag-and-drop your entire site + backend, ship to your Gas Station in one click.', 'gend-society' ); ?></span>
                                        </div>
                                    </div>
                                    <div class="gs-cg-dev-tool">
                                        <span class="gs-cg-dev-tool__icon" aria-hidden="true">
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3H5a2 2 0 0 0-2 2v3M16 3h3a2 2 0 0 1 2 2v3M8 21H5a2 2 0 0 1-2-2v-3M16 21h3a2 2 0 0 0 2-2v-3"/><path d="M9 12l3-3 3 3M9 12h6"/></svg>
                                        </span>
                                        <div class="gs-cg-dev-tool__body">
                                            <strong><?php esc_html_e( 'Container CLI + Registry', 'gend-society' ); ?></strong>
                                            <span><?php esc_html_e( 'Run + publish per-web-app WordPress containers straight from your desktop.', 'gend-society' ); ?></span>
                                        </div>
                                    </div>
                                    <div class="gs-cg-dev-tool">
                                        <span class="gs-cg-dev-tool__icon" aria-hidden="true">
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2a5 5 0 0 0-5 5v3a5 5 0 0 0 10 0V7a5 5 0 0 0-5-5z"/><path d="M19 10a7 7 0 0 1-14 0M12 17v4M8 21h8"/></svg>
                                        </span>
                                        <div class="gs-cg-dev-tool__body">
                                            <strong><?php esc_html_e( 'Local AI Models + Voice', 'gend-society' ); ?></strong>
                                            <span><?php esc_html_e( 'Whisper transcription + Piper TTS + local LLM inference — private, zero-cost, no cloud round-trip.', 'gend-society' ); ?></span>
                                        </div>
                                    </div>
                                    <div class="gs-cg-dev-tool">
                                        <span class="gs-cg-dev-tool__icon" aria-hidden="true">
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><path d="M2 10h20M6 14h4"/></svg>
                                        </span>
                                        <div class="gs-cg-dev-tool__body">
                                            <strong><?php esc_html_e( 'Chain Wallet + Node Runner', 'gend-society' ); ?></strong>
                                            <span><?php esc_html_e( 'Manage your DGEN, sign chain writes, and run a full network node to earn gas fees.', 'gend-society' ); ?></span>
                                        </div>
                                    </div>
                                    <div class="gs-cg-dev-tool">
                                        <span class="gs-cg-dev-tool__icon" aria-hidden="true">
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                                        </span>
                                        <div class="gs-cg-dev-tool__body">
                                            <strong><?php esc_html_e( 'AI Orchestration', 'gend-society' ); ?></strong>
                                            <span><?php esc_html_e( 'Prompt-driven agent flows that build your business plan, wireframes, and marketing copy without leaving the app.', 'gend-society' ); ?></span>
                                        </div>
                                    </div>
                                    <div class="gs-cg-dev-tool">
                                        <span class="gs-cg-dev-tool__icon" aria-hidden="true">
                                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/></svg>
                                        </span>
                                        <div class="gs-cg-dev-tool__body">
                                            <strong><?php esc_html_e( 'One-Click Deploy to Network', 'gend-society' ); ?></strong>
                                            <span><?php esc_html_e( 'Push your web app to the gend.me hosting mesh, mapped to a custom domain, in a single click.', 'gend-society' ); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php $first = false; endforeach; ?>

                    <script>
                    (function () {
                        var panel = document.querySelector('[data-cg-panel="gas-stations"]');
                        if (!panel || panel.dataset.gasSubInited === '1') return;
                        panel.dataset.gasSubInited = '1';
                        var devicesEl = panel.querySelector('[data-gs-cg-devices]');
                        var earningsEl = panel.querySelector('[data-gs-cg-earnings]');
                        var editor = panel.querySelector('[data-gs-cg-device-editor]');
                        var editorTitle = panel.querySelector('[data-gs-cg-device-title]');
                        var nodeStatus = panel.querySelector('[data-gs-cg-node-status]');
                        var selectedDevice = '';
                        var earnings = <?php echo wp_json_encode( $gs_gas_earnings ); ?>;
                        var restRoot = <?php echo wp_json_encode( esc_url_raw( rest_url( 'gend-cp/v1' ) ) ); ?>;
                        var restNonce = <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>;
                        function esc(value) {
                            return String(value == null ? '' : value).replace(/[&<>"']/g, function (c) {
                                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c];
                            });
                        }
                        function renderEarnings(devices) {
                            if (!earningsEl) return;
                            var names = {};
                            devices.forEach(function (d) {
                                var id = d.id != null ? d.id : d.device_id;
                                names[String(id)] = d.label || d.name || id;
                            });
                            if (!earnings.length) {
                                earningsEl.innerHTML = '<p>No GAS fees have been recorded for connected devices yet.</p>';
                                return;
                            }
                            earningsEl.innerHTML = '<table class="gs-cg-device-table"><thead><tr><th>Device</th><th>GAS units</th><th>Owner commission</th><th>Last earned</th></tr></thead><tbody>' +
                                earnings.map(function (row) {
                                    return '<tr><td><strong>' + esc(names[row.station_id] || row.station_id) + '</strong><br><code>' + esc(row.station_id) + '</code></td><td>' +
                                        esc(Number(row.units || 0).toLocaleString()) + '</td><td><strong>' + esc(Number(row.owner_amount || 0).toFixed(8)) +
                                        ' GAS</strong></td><td>' + esc(row.last_earned || '—') + '</td></tr>';
                                }).join('') + '</tbody></table>';
                        }
                        function loadDevices() {
                            if (!devicesEl) return;
                            fetch(<?php echo wp_json_encode( esc_url_raw( rest_url( 'psoo/v1/devices' ) ) ); ?>, {
                                credentials: 'same-origin',
                                headers: { 'X-WP-Nonce': <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?> }
                            }).then(function (response) {
                                if (!response.ok) throw new Error('request_failed');
                                return response.json();
                            }).then(function (payload) {
                                var devices = Array.isArray(payload) ? payload : (Array.isArray(payload.devices) ? payload.devices : []);
                                renderEarnings(devices);
                                if (!devices.length) {
                                    devicesEl.innerHTML = '<p>No connected devices were found. Start a desktop or mobile app to register it.</p>';
                                    return;
                                }
                                devicesEl.innerHTML = '<table class="gs-cg-device-table"><thead><tr><th>Device</th><th>Type</th><th>Status</th><th>Last seen</th><th></th></tr></thead><tbody>' +
                                    devices.map(function (d, i) {
                                        var id = d.id != null ? d.id : d.device_id;
                                        var label = d.label || d.name || d.device_id || d.id || ('Device ' + (i + 1));
                                        var status = d.online === false || d.status === 'offline' ? 'Offline' : 'Connected';
                                        return '<tr><td><strong>' + esc(label) + '</strong><br><code>' + esc(id) + '</code></td><td>' +
                                            esc(String(d.type || d.platform || 'device')) + '</td><td>' + esc(status) + '</td><td>' +
                                            esc(d.last_seen || d.last_seen_at || d.updated_at || '—') + '</td><td><button type="button" class="gs-cg-cta gs-cg-edit-device" data-id="' +
                                            esc(id) + '" data-label="' + esc(label) + '">Edit</button></td></tr>';
                                    }).join('') + '</tbody></table>';
                            }).catch(function () {
                                devicesEl.innerHTML = '<p>Connected devices could not be loaded. Check the device service connection.</p>';
                                renderEarnings([]);
                            });
                        }
                        loadDevices();
                        panel.addEventListener('click', function (e) {
                            var edit = e.target && e.target.closest && e.target.closest('.gs-cg-edit-device');
                            if (edit) {
                                selectedDevice = edit.getAttribute('data-id') || '';
                                if (editorTitle) editorTitle.textContent = 'Run as a node — ' + (edit.getAttribute('data-label') || selectedDevice);
                                if (editor) editor.hidden = false;
                                return;
                            }
                            var action = e.target && e.target.closest && e.target.closest('[data-gs-cg-node-action]');
                            if (!action || !selectedDevice) return;
                            action.disabled = true;
                            fetch(restRoot + '/node/' + action.getAttribute('data-gs-cg-node-action'), {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: { 'X-WP-Nonce': restNonce }
                            }).then(function (response) {
                                if (!response.ok) throw new Error('node_request_failed');
                                if (nodeStatus) nodeStatus.textContent = ' Updated.';
                            }).catch(function () {
                                if (nodeStatus) nodeStatus.textContent = ' Could not update node participation.';
                            }).finally(function () { action.disabled = false; });
                        });
                        panel.addEventListener('click', function (e) {
                            var btn = e.target && e.target.closest && e.target.closest('.gs-cg-gas-subtab');
                            if (!btn) return;
                            var key = btn.getAttribute('data-gas-tab');
                            panel.querySelectorAll('.gs-cg-gas-subtab').forEach(function (b) {
                                var on = b === btn;
                                b.classList.toggle('is-active', on);
                                b.setAttribute('aria-selected', on ? 'true' : 'false');
                            });
                            panel.querySelectorAll('.gs-cg-gas-subpanel').forEach(function (p) {
                                p.classList.toggle('is-active', p.getAttribute('data-gas-panel') === key);
                            });
                        });
                    })();
                    </script>
                </div><!-- /.gs-cg-tabpanel[data-cg-panel="gas-stations"] -->
            </div><!-- /.gs-cg-tabsuite -->
            <script>
            (function () {
                document.addEventListener('click', function (e) {
                    var btn = e.target && e.target.closest && e.target.closest('.gs-cg-toptab');
                    if (!btn) return;
                    var suite = btn.closest('[data-gs-cg-tabsuite]');
                    if (!suite) return;
                    var key = btn.getAttribute('data-cg-tab');
                    suite.querySelectorAll('.gs-cg-toptab').forEach(function (b) {
                        var on = b === btn;
                        b.classList.toggle('is-active', on);
                        b.setAttribute('aria-selected', on ? 'true' : 'false');
                    });
                    suite.querySelectorAll('.gs-cg-tabpanel').forEach(function (p) {
                        p.classList.toggle('is-active', (p.getAttribute('data-cg-panel-key') || p.getAttribute('data-cg-panel')) === key);
                    });
                });
            })();
            </script>
            <?php
            // No gs_group_tab_close() — paired with the skipped
            // gs_group_tab_open() above.
        }

        /**
         * Phase 100-04: routes through the Group Page resolution system.
         */
        public function display( $group_id = null ) {
            $group_id = $group_id ?: bp_get_current_group_id();
            // Everyone who cannot open this admin dashboard gets its landing page (projects group-visitor-sales.php).
            if ( ! gend_society_group_tabs_user_has_access() ) {
                if ( function_exists( 'psoo_gvs_render' ) ) echo psoo_gvs_render( $group_id, 'compute-gas' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside
                return;
            }
            if ( function_exists( 'gdc_gs_render_endpoint' ) ) {
                echo gdc_gs_render_endpoint( $group_id, 'compute-gas' ); // phpcs:ignore WordPress.Security.EscapeOutput -- pre-rendered, resolved block content
            } else {
                self::render_legacy_content( $group_id );
            }
        }
    }

endif; // class_exists( 'BP_Group_Extension' )

add_filter( 'gdc_gs_endpoint_content_callbacks', function ( $callbacks ) {
    $callbacks['feature-suite'] = array( 'Gend_Society_Group_Tab_Feature_Suite', 'render_legacy_content' );
    $callbacks['hosting']       = array( 'Gend_Society_Group_Tab_Hosting', 'render_legacy_content' );
    $callbacks['compute-gas']   = array( 'Gend_Society_Group_Tab_Compute_Gas', 'render_legacy_content' );
    return $callbacks;
} );

add_filter( 'gdc_gs_endpoints', function ( $endpoints ) {
    $endpoints['feature-suite'] = __( 'Feature Suite', 'gend-society' );
    $endpoints['compute-gas']   = __( 'Compute Gas', 'gend-society' );
    // 'hosting' deliberately NOT added here -- already a projects-owned key.
    return $endpoints;
} );

/**
 * Phase 100-04: gdc_gs_bootstrap_defaults() (projects plugin, init@20)
 * already loops gdc_gs_endpoints() generically and will create EMPTY
 * default gdc_group_page posts for 'feature-suite'/'compute-gas' the
 * moment the filters above are active -- this fills them with the real
 * endpoint-panel block so neither tab is blank post-deploy. Idempotent.
 * Mirrors gdc_gs_seed_hosting_and_members_hub_defaults() in
 * projects/includes/group-members-screen.php exactly. 'hosting' is
 * deliberately excluded -- its default page already has real content
 * from Phase 97-05; only its content-callback's owning plugin changed.
 */
add_action( 'init', 'gend_society_gs_feature_suite_and_compute_gas_seed_defaults', 30 );
function gend_society_gs_feature_suite_and_compute_gas_seed_defaults() {
    if ( ! function_exists( 'gdc_gs_get_site_default_page_id' ) ) return;
    $seeds = array(
        'feature-suite' => '<!-- wp:gdc-blocks/endpoint-panel {"slug":"feature-suite"} /-->',
        'compute-gas'   => '<!-- wp:gdc-blocks/endpoint-panel {"slug":"compute-gas"} /-->',
    );
    foreach ( $seeds as $slug => $block_markup ) {
        $post_id = gdc_gs_get_site_default_page_id( $slug );
        if ( ! $post_id ) continue;
        $post = get_post( $post_id );
        if ( ! $post || trim( (string) $post->post_content ) !== '' ) continue;
        wp_update_post( array( 'ID' => $post_id, 'post_content' => $block_markup ) );
    }
}

/**
 * Register all four tabs at bp_init so BuddyPress sees them during
 * its nav setup pass.
 */
// Priority MUST be < 11 — bp_init_group_extensions() runs at bp_init
// priority 11 ([bp-groups-functions.php:3830] in social-network's BP bundle).
// That function reads $bp->groups->group_extensions and instantiates each
// registered class; anything added after priority 11 is silently skipped
// because the iterate-and-instantiate pass already completed. Default
// priority 10 matches the projects-plugin pattern used by every
// PSOO_*_Group_Extension and is the canonical "register before init" slot.
add_action( 'bp_init', 'gend_society_register_group_app_tabs', 10 );
function gend_society_register_group_app_tabs() {
    if ( ! class_exists( 'BP_Group_Extension' ) ) return;
    if ( ! function_exists( 'bp_register_group_extension' ) ) return;

    // Only register if the viewer has admin rights somewhere — keeps
    // these tabs out of the nav for regular members. The extension
    // still loads; access() just returns false so nothing renders for
    // non-admins who hit the URL directly.
    bp_register_group_extension( 'Gend_Society_Group_Tab_Feature_Suite' );
    bp_register_group_extension( 'Gend_Society_Group_Tab_Hosting' );
    bp_register_group_extension( 'Gend_Society_Group_Tab_Compute_Gas' );
}

/**
 * Show the four web-app tabs in the group's nav for any group admin or
 * site admin. By default BP_Group_Extension hides custom tabs from
 * non-admins; this filter flips the visibility ON for users we trust.
 *
 * Hooked late (priority 99) so BP's own enable_nav_item logic runs
 * first and we override only when our gate passes.
 */
add_filter( 'bp_group_extension_nav_show_for_user', 'gend_society_group_app_tabs_nav_visibility', 99, 3 );
function gend_society_group_app_tabs_nav_visibility( $show, $slug, $group_id ) {
    if ( ! in_array( $slug, array( 'feature-suite', 'hosting', 'compute-gas' ), true ) ) {
        return $show;
    }
    return gend_society_group_tabs_user_has_access();
}

/**
 * Render the per-user feature-access management UI at the bottom of the
 * group's Organization page. Hooked to `psoo_group_members_after_render`
 * which fires inside psoo_render_group_members_template() in the projects
 * plugin (group-members-screen.php).
 *
 * The content is the same `inc/pages/feature-access.php` that used to be
 * a standalone group tab — wrapped here in a CSS isolation container that
 * neutralizes Youzify's aggressive widefat / wp-list-table rules that
 * were leaking into the table styling. Same Manage Access modal and AJAX
 * endpoints; only the wrapper changed.
 */
add_action( 'psoo_group_members_after_render', 'gend_society_group_render_user_access_below_members' );
function gend_society_group_render_user_access_below_members() {
    if ( ! gend_society_group_tabs_user_has_access() ) return;
    if ( ! defined( 'GEND_SOCIETY_DIR' ) || ! file_exists( GEND_SOCIETY_DIR . 'inc/pages/feature-access.php' ) ) return;

    // Ensure wp_editor assets are present for the invite modal.
    if ( function_exists( 'wp_enqueue_editor' ) ) {
        wp_enqueue_editor();
    }
    if ( function_exists( 'wp_enqueue_media' ) ) {
        wp_enqueue_media();
    }
    ?>
    <section class="gs-user-access-section" data-gs-user-access-scope>
        <style>
            /* ── Youzify isolation ───────────────────────────────────────
               Youzify's frontend stylesheet applies global rules to
               .widefat / .wp-list-table / .users (the WP admin-styled
               table feature-access.php uses) that bleed into the frontend
               with white backgrounds, dark text, and tight column widths.
               These overrides re-apply our dark-glass treatment ONLY
               inside [data-gs-user-access-scope] so we don't fight
               Youzify elsewhere on the page. */
            [data-gs-user-access-scope] {
                margin-top: 32px;
                padding: 28px clamp(20px, 4vw, 36px);
                background: linear-gradient(180deg, rgba(20, 24, 34, 0.55), rgba(11, 14, 20, 0.65));
                border: 1px solid rgba(255, 255, 255, 0.10);
                border-radius: 16px;
                backdrop-filter: blur(20px) saturate(160%);
                -webkit-backdrop-filter: blur(20px) saturate(160%);
                color: #e6edf7;
            }
            /* Reset all typography inside the scope to inherit the
               frontend body font + neutralize Youzify's serif headings,
               red h1/h2 backgrounds, oversized paragraph leads, and
               red-box icon decorations. */
            [data-gs-user-access-scope],
            [data-gs-user-access-scope] h1,
            [data-gs-user-access-scope] h2,
            [data-gs-user-access-scope] h3,
            [data-gs-user-access-scope] h4,
            [data-gs-user-access-scope] h5,
            [data-gs-user-access-scope] h6,
            [data-gs-user-access-scope] p,
            [data-gs-user-access-scope] span,
            [data-gs-user-access-scope] label,
            [data-gs-user-access-scope] button {
                font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif !important;
            }
            [data-gs-user-access-scope] h1,
            [data-gs-user-access-scope] h2,
            [data-gs-user-access-scope] h3,
            [data-gs-user-access-scope] h4,
            [data-gs-user-access-scope] h5,
            [data-gs-user-access-scope] h6 {
                background: transparent !important;
                background-image: none !important;
                color: #fff !important;
                text-shadow: none !important;
                box-shadow: none !important;
                border: 0 !important;
                padding: 0 !important;
                line-height: 1.3 !important;
            }
            [data-gs-user-access-scope] h1::before,
            [data-gs-user-access-scope] h2::before,
            [data-gs-user-access-scope] h3::before,
            [data-gs-user-access-scope] h4::before,
            [data-gs-user-access-scope] h1::after,
            [data-gs-user-access-scope] h2::after,
            [data-gs-user-access-scope] h3::after,
            [data-gs-user-access-scope] h4::after { content: none !important; display: none !important; background: none !important; }
            [data-gs-user-access-scope] p { font-size: 0.92rem !important; line-height: 1.55 !important; color: #cbd5f5 !important; }

            [data-gs-user-access-scope] .gs-page,
            [data-gs-user-access-scope] .gs-page.wrap { background: transparent !important; padding: 0 !important; margin: 0 !important; max-width: none !important; }
            /* The standalone feature-access.php header duplicates our own
               wrapper header — hide it entirely so we don't see the giant
               serif h1, the red Youzify h1 background, the red list-icon
               ::before decoration, or the oversized lede paragraph. */
            [data-gs-user-access-scope] .gs-page-header { display: none !important; }
            [data-gs-user-access-scope] .gs-page-title,
            [data-gs-user-access-scope] .gs-gradient-text { display: none !important; }
            [data-gs-user-access-scope] .gs-card {
                background: transparent !important;
                border: 0 !important;
                box-shadow: none !important;
                padding: 0 !important;
                margin-top: 18px;
            }
            [data-gs-user-access-scope] .gs-card-header {
                background: transparent !important;
                padding: 0 0 14px !important;
                border-bottom: 1px solid rgba(255, 255, 255, 0.08) !important;
                margin-bottom: 14px;
            }
            [data-gs-user-access-scope] .gs-card-header h3 { color: #fff !important; font-size: 1rem !important; }
            [data-gs-user-access-scope] .gs-card-body { padding: 0 !important; background: transparent !important; }
            /* Override Youzify .widefat / .wp-list-table rules within our scope. */
            [data-gs-user-access-scope] table.widefat,
            [data-gs-user-access-scope] table.wp-list-table {
                background: transparent !important;
                border: 0 !important;
                box-shadow: none !important;
                color: #e6edf7 !important;
            }
            [data-gs-user-access-scope] table.widefat thead,
            [data-gs-user-access-scope] table.widefat thead tr,
            [data-gs-user-access-scope] table.widefat tbody,
            [data-gs-user-access-scope] table.widefat tbody tr,
            [data-gs-user-access-scope] table.widefat tfoot,
            [data-gs-user-access-scope] table.widefat tfoot tr { background: transparent !important; }
            [data-gs-user-access-scope] table.widefat th,
            [data-gs-user-access-scope] table.widefat td,
            [data-gs-user-access-scope] table.widefat tr.alternate th,
            [data-gs-user-access-scope] table.widefat tr.alternate td {
                background: transparent !important;
                color: #e6edf7 !important;
                border-bottom-color: rgba(255, 255, 255, 0.05) !important;
                box-shadow: none !important;
                text-shadow: none !important;
            }
            [data-gs-user-access-scope] table.widefat th { color: #cbd5f5 !important; }
            [data-gs-user-access-scope] .button,
            [data-gs-user-access-scope] input[type=submit],
            [data-gs-user-access-scope] button.button {
                background: rgba(78, 170, 255, 0.12) !important;
                border: 1px solid rgba(78, 170, 255, 0.35) !important;
                color: #8ab4f8 !important;
                box-shadow: none !important;
                text-shadow: none !important;
            }
            [data-gs-user-access-scope] .button.button-primary,
            [data-gs-user-access-scope] input[type=submit].button-primary {
                background: linear-gradient(180deg, #4f46e5, #3b82f6) !important;
                border-color: transparent !important;
                color: #fff !important;
            }
            [data-gs-user-access-scope] .button:hover { background: rgba(78, 170, 255, 0.22) !important; color: #fff !important; }
            [data-gs-user-access-scope] input[type="search"],
            [data-gs-user-access-scope] input[type="text"],
            [data-gs-user-access-scope] input[type="email"] {
                background: rgba(0, 0, 0, 0.25) !important;
                border: 1px solid rgba(255, 255, 255, 0.10) !important;
                color: #fff !important;
                box-shadow: none !important;
            }
            /* The notice block feature-access.php echoes after a save */
            [data-gs-user-access-scope] .notice {
                background: rgba(78, 170, 255, 0.10) !important;
                border-left: 4px solid #4eaaff !important;
                color: #e6edf7 !important;
                padding: 10px 14px;
                border-radius: 8px;
            }
            [data-gs-user-access-scope] .notice-error { background: rgba(239, 68, 68, 0.12) !important; border-left-color: #ef4444 !important; }
            [data-gs-user-access-scope] .notice-success { background: rgba(16, 185, 129, 0.12) !important; border-left-color: #10b981 !important; }
        </style>
        <?php
        // The standalone gs-page-header inside feature-access.php duplicates
        // the section title here; suppress it via display:none above is
        // overkill, but we also surface a section header in our own voice
        // so the embed reads as a continuation of the Organization page
        // rather than a transplanted admin page.
        ?>
        <header style="margin-bottom: 18px;">
            <h2 style="margin: 0 0 6px; color: #fff; font-size: 1.25rem; font-weight: 700;"><?php esc_html_e( 'User Access', 'gend-society' ); ?></h2>
            <p style="margin: 0; color: #cbd5f5; font-size: 0.92rem;"><?php esc_html_e( 'Decide which menu items and dashboard features each user can reach.', 'gend-society' ); ?></p>
        </header>
        <?php require GEND_SOCIETY_DIR . 'inc/pages/feature-access.php'; ?>
    </section>
    <?php
}

/**
 * Render the redesigned Hosting suite — six-pane sidebar layout with
 * staggered entrance animations, glass panels, 3D-tilt metric boxes, and
 * linear progress meters. Wraps everything in [data-gs-host-scope] so
 * Youzify and theme rules can't bleed in. Wires the existing AJAX
 * endpoints (gs_hosting_*, gs_membership_domain_*, gs_membership_backup_*)
 * to the new controls so all hosting actions work the same as the
 * wp-admin surface — only the chrome changed.
 */
/**
 * v12.1 — Google Cloud Storage cost per GB per month, used as the base for
 * container-plan pricing pass-through. Real-time-editable via the
 * `gs_gcp_storage_cost_per_gb` filter (site admin can pin a live rate
 * from a cron sync). Defaults per storage type mirror GCP's public rate
 * card at the time of this ship:
 *   - code:     Standard PD  ($0.040 / GB / mo → $0.04)
 *   - media:    Object Storage Standard ($0.020 / GB / mo)
 *   - database: SSD PD ($0.170 / GB / mo)
 */
function gend_society_gcp_storage_cost_per_gb( $storage_type = 'media' ) {
    $rates = array( 'code' => 0.04, 'media' => 0.02, 'database' => 0.17 );
    $rate  = isset( $rates[ $storage_type ] ) ? (float) $rates[ $storage_type ] : 0.02;
    return (float) apply_filters( 'gend_society_gcp_storage_cost_per_gb', $rate, $storage_type );
}

/**
 * v12.1 — Container-plan retail price given a size + storage type. Base =
 * gs_gcp_storage_cost_per_gb() × size × markup multiplier. Markup default
 * is 5× (recovers infra + provisioning + support overhead) and is filterable
 * via `gs_container_plan_markup`. Returns cents-precise float in USD.
 */
function gend_society_compute_container_plan_price( $size_gb, $storage_type ) {
    $size_gb = (float) $size_gb;
    if ( $size_gb <= 0 ) return 0.0;
    $base   = gend_society_gcp_storage_cost_per_gb( $storage_type ) * $size_gb;
    $markup = (float) apply_filters( 'gend_society_container_plan_markup', 5.0, $storage_type );
    return round( $base * $markup, 2 );
}

/**
 * v12.1 — Fetch container plans tagged with a storage type, ordered by
 * ascending size. Reads from WP Ultimo hosting products where the
 * `wu_container_storage_type` meta matches. Returns an empty list when
 * no such products exist: the upgrade popup then links to the product
 * page instead of showing invented tiers.
 *
 * @param string $resource Frontend resource slug: 'media' | 'database' | 'codebase'
 * @return array List of plans: [{ id, name, size_gb, size_label, price, price_label, is_default }]
 */
function gend_society_get_container_plans_for_resource( $resource ) {
    $storage_type_map = array(
        'media'    => 'media',
        'database' => 'database',
        'codebase' => 'code',
    );
    $storage_type = isset( $storage_type_map[ $resource ] ) ? $storage_type_map[ $resource ] : 'media';

    $out = array();
    if ( function_exists( 'wu_get_products' ) ) {
        try {
            $products = wu_get_products( array( 'number' => 200, 'active' => 1 ) );
        } catch ( \Throwable $e ) {
            $products = array();
        }
        foreach ( (array) $products as $p ) {
            if ( ! is_object( $p ) || ! method_exists( $p, 'get_meta' ) ) continue;
            $st = (string) $p->get_meta( 'wu_container_storage_type', '' );
            if ( $st !== $storage_type ) continue;
            $size_gb = (float) $p->get_meta( 'wu_container_tier_size_gb', 0 );
            if ( $size_gb <= 0 ) continue;
            $price = method_exists( $p, 'get_amount' ) ? (float) $p->get_amount() : 0.0;
            if ( $price <= 0 ) {
                $price = gend_society_compute_container_plan_price( $size_gb, $storage_type );
            }
            $out[] = array(
                'id'          => method_exists( $p, 'get_id' ) ? (int) $p->get_id() : 0,
                'name'        => method_exists( $p, 'get_name' ) ? (string) $p->get_name() : '',
                'size_gb'     => (float) $size_gb,
                'size_label'  => $size_gb >= 1024 ? number_format( $size_gb / 1024, 1 ) . ' TB' : number_format( $size_gb, 0 ) . ' GB',
                'price'       => (float) $price,
                'price_label' => '$' . number_format( (float) $price, 2 ) . ' / mo',
                'is_default'  => false,
                'gcp_base'    => round( gend_society_gcp_storage_cost_per_gb( $storage_type ) * $size_gb, 2 ),
            );
        }
    }
    // Sort ascending by size; middle tier becomes the pre-selected default.
    usort( $out, function ( $a, $b ) { return $a['size_gb'] <=> $b['size_gb']; } );
    if ( ! empty( $out ) ) {
        $mid = (int) floor( count( $out ) / 2 );
        $out[ $mid ]['is_default'] = true;
    }
    return $out;
}

function gend_society_group_render_hosting_suite( $group_id ) {
    $group_id  = (int) $group_id;
    $ajax_url  = admin_url( 'admin-ajax.php' );
    $nonce     = wp_create_nonce( 'gs_membership_action' );
    $uid       = 'gs-host-' . $group_id;

    // Pre-fetch initial values so the panels render with real numbers on
    // first paint instead of waiting on a JS round-trip.
    //
    // gs_hosting_collect_tables()/gs_hosting_collect_media() take no site
    // parameter — they were written for dashboard-hosting.php's wp-admin
    // widget, where they're correctly called on the vendor's OWN site.
    // Reused verbatim here with no switch_to_blog(), they were reading
    // whatever site THIS process is already on — the gend.me hub itself
    // when rendering a group's Hosting tab — showing the hub's own tables/
    // uploads on every group's Containers panel instead of that group's
    // connected app. Scope to the group's linked site the same way every
    // other per-connected-app feature in this codebase does (see e.g.
    // group-media-screen.php's groups_get_groupmeta( ..., 'gdc_site_id', ... )
    // + switch_to_blog() pattern).
    $hosting_site_id = (int) groups_get_groupmeta( $group_id, 'gdc_site_id', true );
    $hosting_site_ok = $hosting_site_id > 0 && (bool) get_blog_details( $hosting_site_id );
    if ( $hosting_site_ok ) {
        switch_to_blog( $hosting_site_id );
    }
    $tables_data = function_exists( 'gend_society_hosting_collect_tables' ) ? gend_society_hosting_collect_tables() : array();
    $media_data  = function_exists( 'gend_society_hosting_collect_media' )  ? gend_society_hosting_collect_media()  : array();
    $resources   = function_exists( 'gend_society_hosting_collect_container_resources' )
        ? gend_society_hosting_collect_container_resources( $media_data, $tables_data )
        : array();
    if ( $hosting_site_ok ) {
        restore_current_blog();
    }

    // Domains / backups from the remote membership payload (best-effort).
    $domains_list = array();
    $backups_list = array();
    if ( function_exists( 'gend_society_remote_membership_get_cached' ) ) {
        $payload = gend_society_remote_membership_get_cached();
        if ( is_array( $payload ) ) {
            if ( ! empty( $payload['domains'] ) && is_array( $payload['domains'] ) ) {
                $domains_list = $payload['domains'];
            }
            if ( ! empty( $payload['backups'] ) && is_array( $payload['backups'] ) ) {
                $backups_list = $payload['backups'];
            }
        }
    }

    // Resource lookup by slug → meter percentage.
    $res_by_slug = array();
    foreach ( $resources as $r ) {
        if ( ! empty( $r['slug'] ) ) $res_by_slug[ $r['slug'] ] = $r;
    }
    $pct = function( $slug ) use ( $res_by_slug ) {
        if ( empty( $res_by_slug[ $slug ] ) ) return 0;
        $r = $res_by_slug[ $slug ];
        if ( empty( $r['cap'] ) ) return 0;
        $p = ( (int) $r['used'] / (int) $r['cap'] ) * 100;
        if ( $p < 0 ) return 0;
        if ( $p > 100 ) return 100;
        return $p;
    };
    $media_pct    = $pct( 'media' );
    $database_pct = $pct( 'database' );
    // v12.1 — 'compute' row moved to Compute Gas → Power tab; 'codebase'
    // is what the Containers panel now tracks in its place.
    $codebase_pct = $pct( 'codebase' );

    $tables_count = (int) ( $tables_data['count']       ?? 0 );
    $tables_bytes = (int) ( $tables_data['total_bytes'] ?? 0 );
    $tables_rows  = (int) ( $tables_data['total_rows']  ?? 0 );
    $largest_tbl  = (string) ( $tables_data['largest_name'] ?? '—' );
    ?>
    <style>
        /* ─────────────────────────────────────────────────────────────
           Hosting Suite — scoped to [data-gs-host-scope] so Youzify
           and theme rules can't reach in. All class names are
           gs-host-* to avoid collisions with the wp-admin renderer.
        ───────────────────────────────────────────────────────────── */
        [data-gs-host-scope] {
            --brand-blue:    var(--gdc-group-accent,#6ec1e4);
            --brand-magenta: #b608c9;
            --brand-green:   #00ff88;
            --brand-red:     #cc0000;
            --obsidian:      #0b0e14;
            --glass-bg:      rgba(15, 18, 24, 0.45);
            --glass-border:  rgba(255,255,255,0.08);
            --ease-out:      cubic-bezier(0.16, 1, 0.3, 1);

            font-family: 'Inter', system-ui, sans-serif;
            color: #fff;
            max-width: 1250px;
            margin: 0 auto;
            padding: 20px;
            box-sizing: border-box;
        }
        [data-gs-host-scope] * { box-sizing: border-box; }
        [data-gs-host-scope] button { font-family: inherit; }

        [data-gs-host-scope] .gs-host-suite-header { text-align: left; margin-bottom: 28px; }
        [data-gs-host-scope] .gs-host-suite-header h2 {
            font-size: 2.2rem !important; font-weight: 950 !important; text-transform: uppercase !important;
            letter-spacing: -1px !important; margin: 0 0 8px 0 !important; color: #fff !important; font-family: inherit !important;
        }
        [data-gs-host-scope] .gs-host-suite-header p { font-size: 0.95rem; opacity: 0.5; margin: 0; color: #fff; }

        [data-gs-host-scope] .hosting-suite-container {
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: 22px;
            align-items: start;
        }

        /* ── Sidebar / vertical pill nav ─────────────────────────── */
        [data-gs-host-scope] .suite-sidebar {
            position: sticky; top: 80px;
            display: flex; flex-direction: column; gap: 6px;
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            padding: 18px;
            backdrop-filter: blur(25px) saturate(160%);
            -webkit-backdrop-filter: blur(25px) saturate(160%);
        }
        [data-gs-host-scope] .tab-pill-trigger {
            display: flex; align-items: center; gap: 12px;
            background: transparent; border: 0; color: rgba(255,255,255,0.55);
            padding: 12px 14px; border-radius: 14px; cursor: pointer;
            font-size: 0.86rem; font-weight: 700; letter-spacing: 0.02em;
            text-transform: none; text-align: left; width: 100%;
            transition: all 0.25s var(--ease-out);
            text-shadow: none; box-shadow: none;
        }
        [data-gs-host-scope] .tab-pill-trigger:hover { background: rgba(255,255,255,0.04); color: #fff; }
        [data-gs-host-scope] .tab-pill-trigger.tab-active {
            background: linear-gradient(135deg, rgba(110,193,228,0.16), rgba(182,8,201,0.10));
            border: 1px solid rgba(110,193,228,0.28);
            color: #fff;
            box-shadow: inset 0 0 24px rgba(110,193,228,0.10);
        }
        [data-gs-host-scope] .tab-pill-trigger .pill-ico {
            width: 18px; height: 18px; flex: 0 0 18px;
            display: inline-flex; align-items: center; justify-content: center;
            color: var(--brand-blue);
        }

        /* ── Main stage / panels ─────────────────────────────────── */
        [data-gs-host-scope] .suite-stage { min-width: 0; }
        [data-gs-host-scope] .suite-stage-view { display: none; }
        [data-gs-host-scope] .suite-stage-view.view-active { display: block; }

        [data-gs-host-scope] .view-title-block { margin-bottom: 18px; }
        [data-gs-host-scope] .view-title-block h3 {
            font-size: 1.4rem !important; font-weight: 900 !important; text-transform: uppercase !important;
            letter-spacing: -0.5px !important; margin: 0 0 6px 0 !important; color: #fff !important; font-family: inherit !important;
        }
        [data-gs-host-scope] .view-title-block p { font-size: 0.9rem; opacity: 0.5; margin: 0; color: #fff; }

        [data-gs-host-scope] .glass-card-panel {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            backdrop-filter: blur(25px) saturate(160%);
            -webkit-backdrop-filter: blur(25px) saturate(160%);
            padding: 28px;
            margin-bottom: 18px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.3);
        }

        /* ── Action rows ─────────────────────────────────────────── */
        [data-gs-host-scope] .action-row {
            display: flex; align-items: center; justify-content: space-between;
            gap: 14px; flex-wrap: wrap;
            padding: 14px 0;
            border-top: 1px solid rgba(255,255,255,0.05);
        }
        [data-gs-host-scope] .action-row:first-child { border-top: 0; padding-top: 0; }
        [data-gs-host-scope] .action-row .ar-text { flex: 1; min-width: 200px; }
        [data-gs-host-scope] .action-row .ar-text strong {
            display: block; color: #fff; font-weight: 700; font-size: 0.95rem; margin-bottom: 4px;
        }
        [data-gs-host-scope] .action-row .ar-text span { color: rgba(255,255,255,0.55); font-size: 0.83rem; }

        [data-gs-host-scope] .btn-action-node {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 9px 18px; border-radius: 999px; border: 1px solid var(--glass-border);
            background: rgba(255,255,255,0.03); color: #fff;
            font-size: 0.78rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em;
            cursor: pointer; transition: all 0.25s var(--ease-out);
            text-shadow: none; box-shadow: none;
        }
        [data-gs-host-scope] .btn-action-node:hover { background: rgba(255,255,255,0.08); border-color: rgba(255,255,255,0.18); }
        [data-gs-host-scope] .btn-action-node.btn-blue {
            background: linear-gradient(135deg, rgba(110,193,228,0.18), rgba(110,193,228,0.06));
            border-color: rgba(110,193,228,0.42); color: var(--brand-blue);
        }
        [data-gs-host-scope] .btn-action-node.btn-blue:hover { background: rgba(110,193,228,0.25); color: #fff; }
        [data-gs-host-scope] .btn-action-node.btn-red {
            background: linear-gradient(135deg, rgba(204,0,0,0.20), rgba(204,0,0,0.06));
            border-color: rgba(204,0,0,0.45); color: #ff6b6b;
        }
        [data-gs-host-scope] .btn-action-node.btn-red:hover { background: rgba(204,0,0,0.30); color: #fff; }
        [data-gs-host-scope] .btn-action-node.btn-disabled { opacity: 0.4; cursor: not-allowed; pointer-events: none; }

        /* ── Form controls ───────────────────────────────────────── */
        [data-gs-host-scope] .glass-input {
            background: rgba(0,0,0,0.30) !important;
            border: 1px solid rgba(255,255,255,0.10) !important;
            color: #fff !important;
            border-radius: 12px !important;
            padding: 10px 14px !important;
            font-size: 0.88rem !important;
            min-width: 0;
            box-shadow: none !important; text-shadow: none !important;
        }
        [data-gs-host-scope] .glass-input::placeholder { color: rgba(255,255,255,0.4); }
        [data-gs-host-scope] .glass-input:focus {
            outline: 0 !important;
            border-color: rgba(110,193,228,0.55) !important;
            box-shadow: 0 0 0 2px rgba(110,193,228,0.16) !important;
        }
        [data-gs-host-scope] .inline-form { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        [data-gs-host-scope] .inline-form .glass-input { flex: 1; min-width: 220px; }

        /* ── Metric data grid + 3D tilt ──────────────────────────── */
        [data-gs-host-scope] .data-card-grid {
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-bottom: 22px;
        }
        @media (max-width: 1100px) { [data-gs-host-scope] .data-card-grid { grid-template-columns: repeat(2, 1fr); } }
        [data-gs-host-scope] .metric-data-box {
            background: rgba(0,0,0,0.22);
            border: 1px solid var(--glass-border);
            border-radius: 18px;
            padding: 20px;
            transition: transform 0.16s var(--ease-out), border-color 0.25s var(--ease-out), background 0.25s var(--ease-out);
            transform-style: preserve-3d;
            will-change: transform;
        }
        [data-gs-host-scope] .metric-data-box:hover {
            border-color: rgba(255,255,255,0.18);
            background: rgba(0,0,0,0.30);
        }
        [data-gs-host-scope] .metric-meta {
            font-size: 0.62rem; font-weight: 900; letter-spacing: 1.4px;
            text-transform: uppercase; opacity: 0.45; color: #fff;
            display: block; margin-bottom: 10px;
        }
        [data-gs-host-scope] .metric-value {
            font-size: 1.8rem; font-weight: 950;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            letter-spacing: -1px; line-height: 1; color: #fff; margin-bottom: 6px;
        }
        [data-gs-host-scope] .metric-sub { font-size: 0.74rem; opacity: 0.4; color: #fff; }

        /* ── Linear progress meters ──────────────────────────────── */
        [data-gs-host-scope] .linear-meter-container { margin-top: 12px; }
        [data-gs-host-scope] .linear-meter-head {
            display: flex; justify-content: space-between; align-items: baseline;
            margin-bottom: 8px;
        }
        [data-gs-host-scope] .linear-meter-head .lm-name { font-size: 0.82rem; font-weight: 700; color: #fff; }
        [data-gs-host-scope] .linear-meter-head .lm-readout {
            font-size: 0.74rem; opacity: 0.55; color: #fff;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        }
        [data-gs-host-scope] .linear-meter-track {
            background: rgba(255,255,255,0.05);
            border: 1px solid var(--glass-border);
            border-radius: 999px;
            height: 8px;
            overflow: hidden;
        }
        [data-gs-host-scope] .linear-meter-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--brand-blue), var(--brand-magenta));
            border-radius: 999px;
            width: 0;
            transition: width 1.2s var(--ease-out);
        }
        [data-gs-host-scope] .linear-meter-fill.is-danger {
            background: linear-gradient(90deg, #ff7f7f, var(--brand-red));
        }
        [data-gs-host-scope] .linear-meter-hint { font-size: 0.72rem; opacity: 0.4; margin-top: 6px; color: #fff; }
        [data-gs-host-scope] .linear-meter-row + .linear-meter-row { margin-top: 18px; }

        /* ── Empty / error states ─────────────────────────────────── */
        [data-gs-host-scope] .empty-state-card {
            background: rgba(255,255,255,0.02);
            border: 1px dashed rgba(255,255,255,0.10);
            border-radius: 18px;
            padding: 28px;
            text-align: center;
        }
        [data-gs-host-scope] .empty-state-card p { margin: 0; color: rgba(255,255,255,0.55); font-size: 0.88rem; }
        [data-gs-host-scope] .error-console {
            background: rgba(204,0,0,0.08);
            border: 1px solid rgba(204,0,0,0.35);
            border-radius: 14px;
            padding: 14px 16px;
            color: #ffb3b3;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.82rem;
            display: none;
            margin-bottom: 14px;
        }
        [data-gs-host-scope] .error-console.is-visible { display: block; }

        /* ── Log console ─────────────────────────────────────────── */
        [data-gs-host-scope] .log-console {
            background: rgba(0,0,0,0.45);
            border: 1px solid var(--glass-border);
            border-radius: 14px;
            padding: 14px;
            max-height: 360px;
            overflow: auto;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.78rem;
            line-height: 1.5;
            color: rgba(255,255,255,0.75);
        }
        [data-gs-host-scope] .log-line { padding: 4px 6px; border-radius: 6px; }
        [data-gs-host-scope] .log-line + .log-line { margin-top: 2px; }
        [data-gs-host-scope] .log-line.is-error { color: #ff8a8a; background: rgba(204,0,0,0.08); }
        [data-gs-host-scope] .log-line.is-warn  { color: #ffd166; background: rgba(255,209,102,0.06); }

        /* ── Domain / backup list ─────────────────────────────────── */
        [data-gs-host-scope] .domain-list, [data-gs-host-scope] .backup-list { display: flex; flex-direction: column; gap: 0; }
        [data-gs-host-scope] .domain-item, [data-gs-host-scope] .backup-item {
            display: flex; align-items: center; justify-content: space-between;
            padding: 12px 0; border-top: 1px solid rgba(255,255,255,0.05);
            gap: 12px; flex-wrap: wrap;
        }
        [data-gs-host-scope] .domain-item:first-child, [data-gs-host-scope] .backup-item:first-child { border-top: 0; }
        [data-gs-host-scope] .domain-item .di-host { color: #fff; font-weight: 700; font-size: 0.95rem; }
        [data-gs-host-scope] .domain-item .di-status {
            display: inline-block; padding: 3px 10px; border-radius: 999px;
            font-size: 0.66rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em;
        }
        [data-gs-host-scope] .di-status.s-ok   { background: rgba(0,255,136,0.10); color: var(--brand-green); border: 1px solid rgba(0,255,136,0.30); }
        [data-gs-host-scope] .di-status.s-warn { background: rgba(255,209,102,0.10); color: #ffd166; border: 1px solid rgba(255,209,102,0.30); }
        [data-gs-host-scope] .di-status.s-err  { background: rgba(204,0,0,0.10); color: #ff8a8a; border: 1px solid rgba(204,0,0,0.30); }
        [data-gs-host-scope] .domain-actions, [data-gs-host-scope] .backup-actions { display: flex; gap: 6px; }

        /* ── Entrance animation ───────────────────────────────────── */
        @keyframes tabViewAssemble {
            0%   { opacity: 0; transform: translateY(22px) scale(0.985); filter: blur(8px); }
            100% { opacity: 1; transform: none;                          filter: blur(0); }
        }
        [data-gs-host-scope] .a-node { opacity: 0; }
        [data-gs-host-scope] .view-visible .a-node {
            animation: tabViewAssemble 0.9s var(--ease-out) forwards;
        }
        [data-gs-host-scope] .view-visible .a-node.x1 { animation-delay: 0.05s; }
        [data-gs-host-scope] .view-visible .a-node.x2 { animation-delay: 0.14s; }
        [data-gs-host-scope] .view-visible .a-node.x3 { animation-delay: 0.22s; }
        [data-gs-host-scope] .view-visible .a-node.x4 { animation-delay: 0.30s; }

        @media (max-width: 900px) {
            [data-gs-host-scope] .hosting-suite-container { grid-template-columns: 1fr; }
            [data-gs-host-scope] .suite-sidebar { position: relative; top: auto; flex-direction: row; flex-wrap: wrap; }
            [data-gs-host-scope] .tab-pill-trigger { flex: 1 1 auto; justify-content: center; }
            [data-gs-host-scope] .data-card-grid { grid-template-columns: 1fr 1fr; }
            [data-gs-host-scope] .glass-card-panel { padding: 22px; }
        }
        @media (prefers-reduced-motion: reduce) {
            [data-gs-host-scope] .a-node { opacity: 1 !important; animation: none !important; }
            [data-gs-host-scope] .linear-meter-fill { transition: none !important; }
        }
    </style>

    <div data-gs-host-scope id="<?php echo esc_attr( $uid ); ?>">

        <header class="gs-host-suite-header">
            <h2><?php esc_html_e( 'Hosting Management', 'gend-society' ); ?></h2>
            <p><?php esc_html_e( 'Caches, domains, error logs, database tables, storage and backups for this web app.', 'gend-society' ); ?></p>
        </header>

        <div class="hosting-suite-container">
            <nav class="suite-sidebar" aria-label="<?php esc_attr_e( 'Hosting panels', 'gend-society' ); ?>">
                <?php
                $tabs = array(
                    array( 'slug' => 'dashboard',  'label' => __( 'Dashboard',  'gend-society' ), 'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/></svg>' ),
                    array( 'slug' => 'domains',    'label' => __( 'Domains',    'gend-society' ), 'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 0 20M12 2a15.3 15.3 0 0 0 0 20"/></svg>' ),
                    array( 'slug' => 'logs',       'label' => __( 'Logs',       'gend-society' ), 'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/></svg>' ),
                    array( 'slug' => 'tables',     'label' => __( 'Tables',     'gend-society' ), 'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v6c0 1.66 4 3 9 3s9-1.34 9-3V5M3 11v6c0 1.66 4 3 9 3s9-1.34 9-3v-6"/></svg>' ),
                    array( 'slug' => 'containers', 'label' => __( 'Containers', 'gend-society' ), 'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>' ),
                    array( 'slug' => 'backups',    'label' => __( 'Backups',    'gend-society' ), 'icon' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3"/><polyline points="21 4 21 10 15 10"/></svg>' ),
                );
                foreach ( $tabs as $i => $t ) :
                    $is_first = ( $i === 0 ); ?>
                    <button type="button" class="tab-pill-trigger <?php echo $is_first ? 'tab-active' : ''; ?>" data-gs-host-tab="<?php echo esc_attr( $t['slug'] ); ?>">
                        <span class="pill-ico"><?php echo $t['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped — static SVG ?></span>
                        <span><?php echo esc_html( $t['label'] ); ?></span>
                    </button>
                <?php endforeach; ?>
            </nav>

            <div class="suite-stage">

                <!-- ── Dashboard ───────────────────────────────────────── -->
                <section class="suite-stage-view view-active view-visible" data-gs-host-view="dashboard">
                    <div class="view-title-block a-node x1">
                        <h3><?php esc_html_e( 'Performance Dashboard', 'gend-society' ); ?></h3>
                        <p><?php esc_html_e( 'Cache controls and template checks for this web app.', 'gend-society' ); ?></p>
                    </div>

                    <div class="glass-card-panel a-node x2">
                        <div class="action-row">
                            <div class="ar-text">
                                <strong><?php esc_html_e( 'Page cache', 'gend-society' ); ?></strong>
                                <span><?php esc_html_e( 'Clear saved pages so visitors get a fresh copy on their next visit.', 'gend-society' ); ?></span>
                            </div>
                            <button type="button" class="btn-action-node btn-blue" data-gs-host-action="cache-page"><?php esc_html_e( 'Clear page cache', 'gend-society' ); ?></button>
                        </div>
                        <div class="action-row">
                            <div class="ar-text">
                                <strong><?php esc_html_e( 'Object cache', 'gend-society' ); ?></strong>
                                <span><?php esc_html_e( 'Drop the in-memory object store. Useful after a config or option flip.', 'gend-society' ); ?></span>
                            </div>
                            <button type="button" class="btn-action-node btn-blue" data-gs-host-action="cache-object"><?php esc_html_e( 'Flush object cache', 'gend-society' ); ?></button>
                        </div>
                        <div class="action-row">
                            <div class="ar-text">
                                <strong><?php esc_html_e( 'Template cascade', 'gend-society' ); ?></strong>
                                <span><?php esc_html_e( 'Look up the header, footer and page templates again when a theme change is not showing.', 'gend-society' ); ?></span>
                            </div>
                            <button type="button" class="btn-action-node" data-gs-host-action="template-reset"><?php esc_html_e( 'Reset template lookup', 'gend-society' ); ?></button>
                        </div>
                    </div>
                </section>

                <!-- ── Domains ─────────────────────────────────────────── -->
                <section class="suite-stage-view" data-gs-host-view="domains">
                    <div class="view-title-block a-node x1">
                        <h3><?php esc_html_e( 'Mapped Domains', 'gend-society' ); ?></h3>
                        <p><?php esc_html_e( 'Custom domains pointed at this container. Verification triggers a fresh DNS read on the hub.', 'gend-society' ); ?></p>
                    </div>

                    <div class="error-console" data-gs-host-error="domains"></div>

                    <div class="glass-card-panel a-node x2">
                        <div class="action-row">
                            <div class="ar-text">
                                <strong><?php esc_html_e( 'Add a domain', 'gend-society' ); ?></strong>
                                <span><?php esc_html_e( 'Point an A record at the hub IP first, then enter the hostname here to register and verify.', 'gend-society' ); ?></span>
                            </div>
                            <form class="inline-form" data-gs-host-form="domain-add">
                                <input type="text" class="glass-input" name="domain" placeholder="example.com" autocomplete="off" required>
                                <button type="submit" class="btn-action-node btn-blue"><?php esc_html_e( 'Add', 'gend-society' ); ?></button>
                            </form>
                        </div>
                    </div>

                    <div class="glass-card-panel a-node x3">
                        <div class="view-title-block" style="margin-bottom:14px;">
                            <h3 style="font-size:1rem !important; letter-spacing:0 !important; text-transform:uppercase !important;"><?php esc_html_e( 'Registered domains', 'gend-society' ); ?></h3>
                        </div>
                        <?php if ( empty( $domains_list ) ) : ?>
                            <div class="empty-state-card"><p><?php esc_html_e( 'No custom domains registered yet — the container is reachable via its hub-issued URL.', 'gend-society' ); ?></p></div>
                        <?php else : ?>
                            <div class="domain-list" data-gs-host-domain-list>
                                <?php foreach ( $domains_list as $d ) :
                                    $hostname = (string) ( $d['domain'] ?? ( is_string( $d ) ? $d : '' ) );
                                    $status   = strtolower( (string) ( $d['status'] ?? 'pending' ) );
                                    $klass    = in_array( $status, array( 'ok', 'verified', 'active', 'live' ), true ) ? 's-ok' : ( in_array( $status, array( 'fail', 'error', 'invalid' ), true ) ? 's-err' : 's-warn' ); ?>
                                    <div class="domain-item" data-domain="<?php echo esc_attr( $hostname ); ?>">
                                        <span class="di-host"><?php echo esc_html( $hostname ); ?></span>
                                        <span class="di-status <?php echo esc_attr( $klass ); ?>"><?php echo esc_html( $status ?: 'pending' ); ?></span>
                                        <span class="domain-actions">
                                            <button type="button" class="btn-action-node" data-gs-host-action="domain-verify" data-domain="<?php echo esc_attr( $hostname ); ?>"><?php esc_html_e( 'Verify', 'gend-society' ); ?></button>
                                            <button type="button" class="btn-action-node btn-red" data-gs-host-action="domain-remove" data-domain="<?php echo esc_attr( $hostname ); ?>"><?php esc_html_e( 'Remove', 'gend-society' ); ?></button>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- ── Logs ────────────────────────────────────────────── -->
                <section class="suite-stage-view" data-gs-host-view="logs">
                    <div class="view-title-block a-node x1">
                        <h3><?php esc_html_e( 'Error Logs', 'gend-society' ); ?></h3>
                        <p><?php esc_html_e( 'Most recent entries from the WordPress debug log and the PHP-FPM error log.', 'gend-society' ); ?></p>
                    </div>

                    <div class="error-console" data-gs-host-error="logs"></div>

                    <div class="glass-card-panel a-node x2">
                        <div class="action-row">
                            <div class="ar-text">
                                <strong><?php esc_html_e( 'Tail the latest entries', 'gend-society' ); ?></strong>
                                <span><?php esc_html_e( 'Pulls the last ~200 lines across the WP debug + PHP error logs.', 'gend-society' ); ?></span>
                            </div>
                            <button type="button" class="btn-action-node btn-blue" data-gs-host-action="logs-refresh"><?php esc_html_e( 'Refresh logs', 'gend-society' ); ?></button>
                        </div>
                    </div>

                    <div class="glass-card-panel a-node x3">
                        <div class="log-console" data-gs-host-log-out>
                            <p style="opacity:0.55; margin:0;"><?php esc_html_e( 'Press Refresh logs to pull the latest entries.', 'gend-society' ); ?></p>
                        </div>
                    </div>
                </section>

                <!-- ── Tables ──────────────────────────────────────────── -->
                <section class="suite-stage-view" data-gs-host-view="tables">
                    <div class="view-title-block a-node x1">
                        <h3><?php esc_html_e( 'Database Tables', 'gend-society' ); ?></h3>
                        <p><?php esc_html_e( 'Live MySQL footprint for this container. Run safe ad-hoc queries through the web app admin.', 'gend-society' ); ?></p>
                    </div>

                    <div class="data-card-grid">
                        <div class="metric-data-box a-node x1">
                            <span class="metric-meta"><?php esc_html_e( 'Tables', 'gend-society' ); ?></span>
                            <div class="metric-value"><?php echo esc_html( number_format_i18n( $tables_count ) ); ?></div>
                            <div class="metric-sub"><?php esc_html_e( 'distinct schema objects', 'gend-society' ); ?></div>
                        </div>
                        <div class="metric-data-box a-node x2">
                            <span class="metric-meta"><?php esc_html_e( 'Total rows', 'gend-society' ); ?></span>
                            <div class="metric-value"><?php echo esc_html( number_format_i18n( $tables_rows ) ); ?></div>
                            <div class="metric-sub"><?php esc_html_e( 'aggregate row count', 'gend-society' ); ?></div>
                        </div>
                        <div class="metric-data-box a-node x3">
                            <span class="metric-meta"><?php esc_html_e( 'On disk', 'gend-society' ); ?></span>
                            <div class="metric-value"><?php echo esc_html( size_format( $tables_bytes, 2 ) ); ?></div>
                            <div class="metric-sub"><?php esc_html_e( 'data + indexes', 'gend-society' ); ?></div>
                        </div>
                        <div class="metric-data-box a-node x4">
                            <span class="metric-meta"><?php esc_html_e( 'Largest table', 'gend-society' ); ?></span>
                            <div class="metric-value" style="font-size:1rem; font-family:'Inter', system-ui, sans-serif; letter-spacing:0;"><?php echo esc_html( $largest_tbl ?: '—' ); ?></div>
                            <div class="metric-sub"><?php esc_html_e( 'by combined size', 'gend-society' ); ?></div>
                        </div>
                    </div>

                    <div class="glass-card-panel a-node x4">
                        <div class="action-row">
                            <div class="ar-text">
                                <strong><?php esc_html_e( 'Launch table runner', 'gend-society' ); ?></strong>
                                <span><?php esc_html_e( 'Opens the wp-admin Tables + Queries surface in the linked web app for full control.', 'gend-society' ); ?></span>
                            </div>
                            <?php
                            $hosting_app_link = '';
                            if ( function_exists( 'wu_get_membership' ) && function_exists( 'groups_get_groupmeta' ) ) {
                                $mid = (int) groups_get_groupmeta( $group_id, 'gdc_membership_id' );
                                if ( $mid ) {
                                    $mem = wu_get_membership( $mid );
                                    if ( $mem && method_exists( $mem, 'get_sites' ) ) {
                                        $sites = $mem->get_sites();
                                        if ( ! empty( $sites[0] ) && method_exists( $sites[0], 'get_active_site_url' ) ) {
                                            $hosting_app_link = (string) $sites[0]->get_active_site_url();
                                        } elseif ( ! empty( $sites[0] ) && method_exists( $sites[0], 'get_site_url' ) ) {
                                            $hosting_app_link = (string) $sites[0]->get_site_url();
                                        }
                                    }
                                }
                            }
                            $tables_href = $hosting_app_link ? trailingslashit( $hosting_app_link ) . 'wp-admin/admin.php?page=gs-dashboard#hosting/tables' : '';
                            ?>
                            <?php if ( $tables_href ) : ?>
                                <a class="btn-action-node btn-blue" href="<?php echo esc_url( $tables_href ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open table runner →', 'gend-society' ); ?></a>
                            <?php else : ?>
                                <span class="btn-action-node btn-disabled"><?php esc_html_e( 'Container not paired', 'gend-society' ); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <!-- ── Containers ──────────────────────────────────────── -->
                <section class="suite-stage-view" data-gs-host-view="containers">
                    <?php
                    // v12.1 — Access gate for upgrade buttons in this Containers
                    // panel. Site admin / super admin / group admin (via the
                    // shared helper).
                    $gs_ct_can_upgrade = current_user_can( 'manage_options' )
                        || is_super_admin() // site-admin check, not a hub signal (104 audit)
                        || ( function_exists( 'gend_society_group_tabs_user_has_access' ) && gend_society_group_tabs_user_has_access() );
                    ?>
                    <style>
                        [data-gs-host-view="containers"] .linear-meter-row { position: relative; }
                        [data-gs-host-view="containers"] .gs-lm-upgrade {
                            position: absolute; top: 0; right: 0;
                            display: inline-flex; align-items: center; gap: 6px;
                            padding: 6px 14px;
                            background: linear-gradient(135deg, #22d3ee, #7dd3fc);
                            color: #0b0e14 !important;
                            border: none; border-radius: 8px;
                            font-family: Inter, system-ui, sans-serif;
                            font-weight: 800; font-size: .68rem;
                            letter-spacing: .06em; text-transform: uppercase;
                            cursor: pointer;
                            box-shadow: 0 6px 18px rgba(34,211,238,.30), inset 0 1px 0 rgba(255,255,255,.35);
                            transition: transform .15s ease, box-shadow .2s ease;
                            z-index: 3;
                        }
                        [data-gs-host-view="containers"] .gs-lm-upgrade:hover {
                            transform: translateY(-1px);
                            box-shadow: 0 12px 32px rgba(34,211,238,.42), inset 0 1px 0 rgba(255,255,255,.35);
                            color: #0b0e14 !important;
                        }
                        [data-gs-host-view="containers"] .linear-meter-head { padding-right: 100px; }
                    </style>
                    <div class="view-title-block a-node x1">
                        <h3><?php esc_html_e( 'Container Resources', 'gend-society' ); ?></h3>
                        <p><?php esc_html_e( 'Plan caps for storage and compute. Meters animate to the live values whenever the panel is opened.', 'gend-society' ); ?></p>
                    </div>

                    <div class="glass-card-panel a-node x2">
                        <div class="linear-meter-container">
                            <div class="linear-meter-row">
                                <div class="linear-meter-head">
                                    <span class="lm-name"><?php esc_html_e( 'Media storage', 'gend-society' ); ?></span>
                                    <span class="lm-readout">
                                        <?php
                                        $m = $res_by_slug['media'] ?? array();
                                        echo esc_html( ( $m['used_label'] ?? '0 B' ) . ' / ' . ( $m['cap_label'] ?? '—' ) );
                                        ?>
                                    </span>
                                </div>
                                <div class="linear-meter-track">
                                    <div class="linear-meter-fill <?php echo $media_pct >= 90 ? 'is-danger' : ''; ?>" data-meter-target="<?php echo esc_attr( $media_pct ); ?>"></div>
                                </div>
                                <div class="linear-meter-hint"><?php echo esc_html( $m['meta'] ?? '' ); ?></div>
                                <?php if ( $gs_ct_can_upgrade ) : ?>
                                <button type="button" class="gs-lm-upgrade"
                                        data-gs-upgrade-open
                                        data-resource="media"
                                        data-resource-label="<?php echo esc_attr__( 'Media Storage', 'gend-society' ); ?>"
                                        data-used-label="<?php echo esc_attr( $m['used_label'] ?? '0 B' ); ?>"
                                        data-cap-label="<?php echo esc_attr( $m['cap_label'] ?? '—' ); ?>"
                                        data-pct="<?php echo esc_attr( (int) $media_pct ); ?>"><?php esc_html_e( 'Upgrade', 'gend-society' ); ?></button>
                                <?php endif; ?>
                            </div>

                            <div class="linear-meter-row">
                                <div class="linear-meter-head">
                                    <span class="lm-name"><?php esc_html_e( 'Database storage', 'gend-society' ); ?></span>
                                    <span class="lm-readout">
                                        <?php
                                        $db = $res_by_slug['database'] ?? array();
                                        echo esc_html( ( $db['used_label'] ?? '0 B' ) . ' / ' . ( $db['cap_label'] ?? '—' ) );
                                        ?>
                                    </span>
                                </div>
                                <div class="linear-meter-track">
                                    <div class="linear-meter-fill <?php echo $database_pct >= 90 ? 'is-danger' : ''; ?>" data-meter-target="<?php echo esc_attr( $database_pct ); ?>"></div>
                                </div>
                                <div class="linear-meter-hint"><?php echo esc_html( $db['meta'] ?? '' ); ?></div>
                                <?php if ( $gs_ct_can_upgrade ) : ?>
                                <button type="button" class="gs-lm-upgrade"
                                        data-gs-upgrade-open
                                        data-resource="database"
                                        data-resource-label="<?php echo esc_attr__( 'Database Storage', 'gend-society' ); ?>"
                                        data-used-label="<?php echo esc_attr( $db['used_label'] ?? '0 B' ); ?>"
                                        data-cap-label="<?php echo esc_attr( $db['cap_label'] ?? '—' ); ?>"
                                        data-pct="<?php echo esc_attr( (int) $database_pct ); ?>"><?php esc_html_e( 'Upgrade', 'gend-society' ); ?></button>
                                <?php endif; ?>
                            </div>

                            <div class="linear-meter-row">
                                <div class="linear-meter-head">
                                    <span class="lm-name"><?php esc_html_e( 'Codebase Storage', 'gend-society' ); ?></span>
                                    <span class="lm-readout">
                                        <?php
                                        $c = $res_by_slug['codebase'] ?? array();
                                        echo esc_html( ( $c['used_label'] ?? '0 B' ) . ' / ' . ( $c['cap_label'] ?? '—' ) );
                                        ?>
                                    </span>
                                </div>
                                <div class="linear-meter-track">
                                    <div class="linear-meter-fill <?php echo $codebase_pct >= 90 ? 'is-danger' : ''; ?>" data-meter-target="<?php echo esc_attr( $codebase_pct ); ?>"></div>
                                </div>
                                <div class="linear-meter-hint"><?php echo esc_html( $c['meta'] ?? '' ); ?></div>
                                <?php if ( $gs_ct_can_upgrade ) : ?>
                                <button type="button" class="gs-lm-upgrade"
                                        data-gs-upgrade-open
                                        data-resource="codebase"
                                        data-resource-label="<?php echo esc_attr__( 'Codebase Storage', 'gend-society' ); ?>"
                                        data-used-label="<?php echo esc_attr( $c['used_label'] ?? '0 B' ); ?>"
                                        data-cap-label="<?php echo esc_attr( $c['cap_label'] ?? '—' ); ?>"
                                        data-pct="<?php echo esc_attr( (int) $codebase_pct ); ?>"><?php esc_html_e( 'Upgrade', 'gend-society' ); ?></button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="glass-card-panel a-node x3">
                        <div class="action-row">
                            <div class="ar-text">
                                <strong><?php esc_html_e( 'Rescan media usage', 'gend-society' ); ?></strong>
                                <span><?php esc_html_e( 'Force a fresh walk of the uploads PVC. Cached for one hour by default.', 'gend-society' ); ?></span>
                            </div>
                            <button type="button" class="btn-action-node" data-gs-host-action="media-rescan"><?php esc_html_e( 'Rescan now', 'gend-society' ); ?></button>
                        </div>
                    </div>

                    <?php if ( $gs_ct_can_upgrade ) : ?>
                    <style>
                        /* Cinematic upgrade popup — same design tokens as the
                           dashboard-hosting.php variant. Scoped to
                           [data-gs-host-view='containers'] so no bleed. */
                        [data-gs-host-view="containers"] .gs-upg-modal { position: fixed; inset: 0; z-index: 999999; display: none; align-items: center; justify-content: center; padding: 24px; }
                        [data-gs-host-view="containers"] .gs-upg-modal.is-open { display: flex; }
                        [data-gs-host-view="containers"] .gs-upg-backdrop {
                            position: absolute; inset: 0;
                            background: radial-gradient(1200px 500px at 20% 10%, rgba(34,211,238,.10), transparent 60%),
                                        radial-gradient(1000px 400px at 80% 90%, rgba(99,102,241,.10), transparent 55%),
                                        rgba(2, 6, 23, .78);
                            -webkit-backdrop-filter: blur(18px) saturate(160%);
                                    backdrop-filter: blur(18px) saturate(160%);
                            opacity: 0; transition: opacity .32s cubic-bezier(.2,.9,.3,1);
                        }
                        [data-gs-host-view="containers"] .gs-upg-modal.is-open .gs-upg-backdrop { opacity: 1; }
                        [data-gs-host-view="containers"] .gs-upg-card {
                            position: relative;
                            width: 100%; max-width: 720px; max-height: 90vh; overflow-y: auto;
                            background: linear-gradient(160deg, rgba(15,23,42,.94), rgba(15,23,42,.78));
                            border: 1px solid rgba(125, 211, 252, .28);
                            border-radius: 24px;
                            box-shadow: 0 48px 96px rgba(0,0,0,.65), inset 0 1px 0 rgba(255,255,255,.05);
                            color: #e2e8f0; font-family: Inter, system-ui, sans-serif;
                            padding: 36px 40px;
                            opacity: 0; transform: translateY(20px) scale(.98);
                            transition: opacity .35s cubic-bezier(.2,.9,.3,1), transform .35s cubic-bezier(.2,.9,.3,1);
                        }
                        [data-gs-host-view="containers"] .gs-upg-modal.is-open .gs-upg-card { opacity: 1; transform: none; }
                        [data-gs-host-view="containers"] .gs-upg-close {
                            position: absolute; top: 14px; right: 14px;
                            width: 36px; height: 36px; border-radius: 50%;
                            background: rgba(11,14,20,.5); border: 1px solid rgba(125,211,252,.20);
                            color: #e2e8f0; font-size: 1.2rem; line-height: 1; cursor: pointer;
                            transition: background .18s ease, transform .15s ease;
                        }
                        [data-gs-host-view="containers"] .gs-upg-close:hover { background: rgba(239,68,68,.20); transform: rotate(90deg); }
                        [data-gs-host-view="containers"] .gs-upg-card > .gs-upg-reveal {
                            opacity: 0; transform: translateY(18px); filter: blur(4px);
                            transition: opacity .55s cubic-bezier(.2,.9,.3,1),
                                        transform .55s cubic-bezier(.2,.9,.3,1),
                                        filter .55s ease;
                        }
                        [data-gs-host-view="containers"] .gs-upg-modal.is-open .gs-upg-card > .gs-upg-reveal { opacity: 1; transform: none; filter: none; transition-delay: calc(var(--gs-i, 0) * 70ms + 100ms); }
                        @media (prefers-reduced-motion: reduce) {
                            [data-gs-host-view="containers"] .gs-upg-backdrop,
                            [data-gs-host-view="containers"] .gs-upg-card,
                            [data-gs-host-view="containers"] .gs-upg-card > .gs-upg-reveal {
                                transition: none !important; transform: none !important; filter: none !important; opacity: 1 !important;
                            }
                        }
                        [data-gs-host-view="containers"] .gs-upg-eyebrow {
                            display: inline-flex; align-items: center; gap: 8px;
                            padding: 6px 14px; background: rgba(34,211,238,.14);
                            border: 1px solid rgba(34,211,238,.40); border-radius: 999px;
                            color: #22d3ee; font-size: .66rem; font-weight: 900;
                            letter-spacing: .18em; text-transform: uppercase; margin: 0 0 14px !important;
                        }
                        [data-gs-host-view="containers"] .gs-upg-title { font-size: 1.85rem !important; font-weight: 950 !important; color: #f8fafc !important; margin: 0 0 10px !important; letter-spacing: -.02em !important; background: transparent !important; }
                        [data-gs-host-view="containers"] .gs-upg-lede { color: rgba(226,232,240,.8) !important; font-size: 1rem !important; line-height: 1.55 !important; margin: 0 0 22px !important; }
                        [data-gs-host-view="containers"] .gs-upg-current { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; padding: 18px 20px; background: rgba(11,14,20,.55); border: 1px solid rgba(125,211,252,.15); border-radius: 12px; margin-bottom: 22px; }
                        [data-gs-host-view="containers"] .gs-upg-cur-label { color: rgba(226,232,240,.55) !important; font-size: .62rem !important; font-weight: 800 !important; letter-spacing: .14em !important; text-transform: uppercase !important; margin: 0 0 6px !important; }
                        [data-gs-host-view="containers"] .gs-upg-cur-val { color: #f8fafc !important; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.2rem; font-weight: 900; letter-spacing: -.02em; }
                        [data-gs-host-view="containers"] .gs-upg-plans { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 24px; }
                        @media (max-width: 640px) { [data-gs-host-view="containers"] .gs-upg-plans { grid-template-columns: 1fr; } }
                        [data-gs-host-view="containers"] .gs-upg-plan { padding: 20px; border-radius: 14px; background: rgba(11,14,20,.55); border: 1px solid rgba(125,211,252,.15); cursor: pointer; transition: border-color .18s ease, transform .18s ease, box-shadow .2s ease; }
                        [data-gs-host-view="containers"] .gs-upg-plan:hover, [data-gs-host-view="containers"] .gs-upg-plan.is-active { border-color: rgba(34,211,238,.55); transform: translateY(-3px); box-shadow: 0 20px 45px rgba(34,211,238,.20); }
                        [data-gs-host-view="containers"] .gs-upg-plan.is-active { background: rgba(34,211,238,.08); }
                        [data-gs-host-view="containers"] .gs-upg-plan-name { font-size: .74rem !important; font-weight: 900 !important; color: #22d3ee !important; text-transform: uppercase !important; letter-spacing: .12em !important; margin: 0 0 8px !important; }
                        [data-gs-host-view="containers"] .gs-upg-plan-cap { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #f8fafc !important; font-size: 1.5rem !important; font-weight: 950 !important; margin: 0 0 4px !important; letter-spacing: -.03em !important; }
                        [data-gs-host-view="containers"] .gs-upg-plan-price { color: #4ade80 !important; font-weight: 800 !important; font-size: .82rem !important; margin: 0 !important; }
                        [data-gs-host-view="containers"] .gs-upg-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
                        [data-gs-host-view="containers"] .gs-upg-primary { display: inline-flex; align-items: center; gap: 8px; padding: 14px 26px; background: linear-gradient(135deg, #22d3ee, #6366f1); color: #0b0e14 !important; border: none; border-radius: 12px; font-weight: 900; font-size: .88rem; letter-spacing: .06em; text-transform: uppercase; cursor: pointer; box-shadow: 0 14px 42px rgba(34,211,238,.35), inset 0 1px 0 rgba(255,255,255,.35); transition: transform .15s ease, box-shadow .18s ease; }
                        [data-gs-host-view="containers"] .gs-upg-primary:hover { transform: translateY(-2px); box-shadow: 0 20px 52px rgba(34,211,238,.5); color: #0b0e14 !important; }
                        [data-gs-host-view="containers"] .gs-upg-secondary { padding: 12px 22px; background: rgba(11,14,20,.45); border: 1px solid rgba(125,211,252,.20); border-radius: 10px; color: #e2e8f0 !important; font-weight: 700; font-size: .82rem; letter-spacing: .04em; text-transform: uppercase; cursor: pointer; }
                        [data-gs-host-view="containers"] .gs-upg-secondary:hover { background: rgba(34,211,238,.10); color: #f1f5f9 !important; }
                    </style>
                    <?php
                    // v12.1 — Bake real plan data into the modal so the popup
                    // shows actual vendor-app-manager container products
                    // instead of hardcoded Standard/Pro/Enterprise stubs.
                    // Prices flow through Google Cloud storage cost × 5×
                    // markup (both filterable) so provisioning cost is
                    // tracked and passed through automatically.
                    $gs_plans_payload = array(
                        'media'    => gend_society_get_container_plans_for_resource( 'media' ),
                        'database' => gend_society_get_container_plans_for_resource( 'database' ),
                        'codebase' => gend_society_get_container_plans_for_resource( 'codebase' ),
                    );
                    // The product page of each storage type holds its checkout form: Confirm opens it with the chosen
                    // plan (?plan_id=<id>#start), and it is the one link offered when no plans are available.
                    $gs_plans_info = function_exists( 'gend_society_hosting_info_urls' ) ? array_intersect_key( gend_society_hosting_info_urls(), $gs_plans_payload ) : array();
                    ?>
                    <div class="gs-upg-modal" data-gs-upg-modal
                         data-gs-plans="<?php echo esc_attr( wp_json_encode( $gs_plans_payload ) ); ?>"
                         data-gs-info-urls="<?php echo esc_attr( wp_json_encode( (object) $gs_plans_info ) ); ?>"
                         data-gs-see-plans="<?php esc_attr_e( 'See the plans', 'gend-society' ); ?>"
                         aria-hidden="true" role="dialog" aria-modal="true">
                        <div class="gs-upg-backdrop" data-gs-upg-close></div>
                        <div class="gs-upg-card">
                            <button type="button" class="gs-upg-close" data-gs-upg-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
                            <span class="gs-upg-reveal gs-upg-eyebrow" style="--gs-i:0">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                                <span data-gs-upg-eyebrow><?php esc_html_e( 'Container Upgrade', 'gend-society' ); ?></span>
                            </span>
                            <h3 class="gs-upg-reveal gs-upg-title" style="--gs-i:1" data-gs-upg-title><?php esc_html_e( 'Grow past your current cap', 'gend-society' ); ?></h3>
                            <p class="gs-upg-reveal gs-upg-lede" style="--gs-i:2" data-gs-upg-lede><?php esc_html_e( 'Bump this container to a bigger tier — settles into effect within a few minutes, no downtime, prorated on your existing membership.', 'gend-society' ); ?></p>
                            <div class="gs-upg-reveal gs-upg-current" style="--gs-i:3">
                                <div>
                                    <p class="gs-upg-cur-label"><?php esc_html_e( 'Current usage', 'gend-society' ); ?></p>
                                    <p class="gs-upg-cur-val" data-gs-upg-current>—</p>
                                </div>
                                <div>
                                    <p class="gs-upg-cur-label"><?php esc_html_e( 'Plan cap', 'gend-society' ); ?></p>
                                    <p class="gs-upg-cur-val" data-gs-upg-cap>—</p>
                                </div>
                            </div>
                            <div class="gs-upg-reveal gs-upg-plans" style="--gs-i:4"><?php // Filled by renderPlanCards() each time the popup opens. ?></div>
                            <div class="gs-upg-reveal gs-upg-actions" style="--gs-i:5">
                                <button type="button" class="gs-upg-primary" data-gs-upg-confirm>
                                    <?php esc_html_e( 'Confirm Upgrade', 'gend-society' ); ?>
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 6 15 12 9 18"/></svg>
                                </button>
                                <button type="button" class="gs-upg-secondary" data-gs-upg-close><?php esc_html_e( 'Cancel', 'gend-society' ); ?></button>
                            </div>
                        </div>
                    </div>
                    <script>
                    (function () {
                        var host = document.querySelector('[data-gs-host-view="containers"]');
                        if (!host || host.dataset.upgInited === '1') return;
                        host.dataset.upgInited = '1';
                        var modal = host.querySelector('[data-gs-upg-modal]');
                        if (!modal) return;
                        var eyebrow = modal.querySelector('[data-gs-upg-eyebrow]');
                        var title   = modal.querySelector('[data-gs-upg-title]');
                        var lede    = modal.querySelector('[data-gs-upg-lede]');
                        var curEl   = modal.querySelector('[data-gs-upg-current]');
                        var capEl   = modal.querySelector('[data-gs-upg-cap]');
                        var plansContainer = modal.querySelector('.gs-upg-plans');
                        var confirm = modal.querySelector('[data-gs-upg-confirm]');

                        var PLANS = {};
                        try { PLANS = JSON.parse(modal.getAttribute('data-gs-plans') || '{}'); } catch (e) { PLANS = {}; }
                        var INFO = {};
                        try { INFO = JSON.parse(modal.getAttribute('data-gs-info-urls') || '{}'); } catch (e) { INFO = {}; }

                        var COPY = {
                            media:    { title: 'More room for uploads',       lede: 'Every image, video, and file lands here. Bump the cap to keep publishing without cleanup runs.' },
                            database: { title: 'Bigger + faster database',    lede: 'MySQL tables + indexes live here. A bigger plan means more rows before you hit the ceiling.' },
                            codebase: { title: 'Space for more plugins',      lede: 'Ship more extensions + themes without pruning the wp-content tree.' }
                        };

                        var currentSlug = 'media';

                        function renderPlanCards(slug) {
                            if (!plansContainer) return;
                            var tiers = PLANS[slug] || [];
                            if (confirm) confirm.style.display = tiers.length ? '' : 'none';
                            if (!tiers.length) {
                                plansContainer.innerHTML = INFO[slug]
                                    ? '<p style="grid-column: 1 / -1; text-align: center; padding: 24px;"><a class="gs-upg-primary" style="text-decoration: none;" href="' + escapeHtml(INFO[slug]) + '" target="_blank" rel="noopener">' + escapeHtml(modal.getAttribute('data-gs-see-plans') || 'See the plans') + '</a></p>'
                                    : '<p style="grid-column: 1 / -1; color: rgba(226,232,240,.6); text-align: center; padding: 24px;">No plans configured for this resource yet.</p>';
                                return;
                            }
                            var html = '';
                            tiers.forEach(function (t, i) {
                                var isActive = t.is_default ? ' is-active' : '';
                                html +=
                                    '<div class="gs-upg-plan' + isActive + '" data-plan-index="' + i + '" data-plan-id="' + (t.id || 0) + '" data-plan-size-gb="' + (t.size_gb || 0) + '">' +
                                        '<p class="gs-upg-plan-name">' + escapeHtml(t.name) + '</p>' +
                                        '<p class="gs-upg-plan-cap">' + escapeHtml(t.size_label) + '</p>' +
                                        '<p class="gs-upg-plan-price">' + escapeHtml(t.price_label) + '</p>' +
                                    '</div>';
                            });
                            plansContainer.innerHTML = html;
                        }

                        function escapeHtml(s) {
                            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                                return { '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c];
                            });
                        }

                        function openFor(btn) {
                            currentSlug = btn.getAttribute('data-resource') || 'media';
                            var label = btn.getAttribute('data-resource-label') || '';
                            var usedL = btn.getAttribute('data-used-label') || '—';
                            var capL  = btn.getAttribute('data-cap-label') || '—';
                            var copy = COPY[currentSlug] || COPY.media;
                            eyebrow.textContent = label ? (label + ' — Upgrade') : 'Upgrade';
                            title.textContent = copy.title;
                            lede.textContent  = copy.lede;
                            curEl.textContent = usedL;
                            capEl.textContent = capL;
                            renderPlanCards(currentSlug);
                            modal.classList.add('is-open');
                            modal.setAttribute('aria-hidden', 'false');
                            document.body.style.overflow = 'hidden';
                        }
                        function close() {
                            modal.classList.remove('is-open');
                            modal.setAttribute('aria-hidden', 'true');
                            document.body.style.overflow = '';
                        }
                        host.addEventListener('click', function (e) {
                            var open = e.target && e.target.closest && e.target.closest('[data-gs-upgrade-open]');
                            if (open && host.contains(open)) { e.preventDefault(); openFor(open); return; }
                        });
                        modal.addEventListener('click', function (e) {
                            var closer = e.target && e.target.closest && e.target.closest('[data-gs-upg-close]');
                            if (closer) { e.preventDefault(); close(); return; }
                            var tier = e.target && e.target.closest && e.target.closest('[data-plan-index]');
                            if (tier) modal.querySelectorAll('[data-plan-index]').forEach(function (t) { t.classList.toggle('is-active', t === tier); });
                        });
                        document.addEventListener('keydown', function (e) {
                            if (e.key === 'Escape' && modal.classList.contains('is-open')) close();
                        });
                        if (confirm) confirm.addEventListener('click', function () {
                            var chosen = modal.querySelector('.gs-upg-plan.is-active');
                            var planId = chosen ? parseInt(chosen.getAttribute('data-plan-id'), 10) : 0;
                            confirm.textContent = 'Redirecting to checkout…';
                            // Plan ids are membership plans, not store products: the product page holds their checkout form.
                            var url = '/checkout/';
                            if (INFO[currentSlug]) url = INFO[currentSlug] + (planId > 0 ? '?plan_id=' + planId + '#start' : '');
                            setTimeout(function () { window.location.href = url; }, 400);
                        });
                    })();
                    </script>
                    <?php endif; ?>
                </section>

                <!-- ── Backups ─────────────────────────────────────────── -->
                <section class="suite-stage-view" data-gs-host-view="backups">
                    <div class="view-title-block a-node x1">
                        <h3><?php esc_html_e( 'Backups', 'gend-society' ); ?></h3>
                        <p><?php esc_html_e( 'On-demand snapshots and a one-click restore for the most recent images.', 'gend-society' ); ?></p>
                    </div>

                    <div class="error-console" data-gs-host-error="backups"></div>

                    <div class="glass-card-panel a-node x2">
                        <div class="action-row">
                            <div class="ar-text">
                                <strong><?php esc_html_e( 'Take a backup now', 'gend-society' ); ?></strong>
                                <span><?php esc_html_e( 'Queues an immediate full snapshot — database + uploads — on the hub.', 'gend-society' ); ?></span>
                            </div>
                            <button type="button" class="btn-action-node btn-blue" data-gs-host-action="backup-now"><?php esc_html_e( 'Backup now', 'gend-society' ); ?></button>
                        </div>
                    </div>

                    <div class="glass-card-panel a-node x3">
                        <div class="view-title-block" style="margin-bottom:14px;">
                            <h3 style="font-size:1rem !important; letter-spacing:0 !important; text-transform:uppercase !important;"><?php esc_html_e( 'Recent snapshots', 'gend-society' ); ?></h3>
                        </div>
                        <?php if ( empty( $backups_list ) ) : ?>
                            <div class="empty-state-card"><p><?php esc_html_e( 'No backups recorded yet. Take a manual snapshot or wait for the next scheduled job.', 'gend-society' ); ?></p></div>
                        <?php else : ?>
                            <div class="backup-list">
                                <?php foreach ( $backups_list as $b ) :
                                    $bid   = (int) ( $b['id'] ?? 0 );
                                    $label = (string) ( $b['label'] ?? ( $b['created_at'] ?? '' ) );
                                    $size  = isset( $b['size_bytes'] ) ? size_format( (int) $b['size_bytes'], 1 ) : ''; ?>
                                    <div class="backup-item">
                                        <span style="color:#fff; font-weight:600;"><?php echo esc_html( $label ?: ( '#' . $bid ) ); ?></span>
                                        <?php if ( $size ) : ?><span style="color:rgba(255,255,255,0.45); font-size:0.8rem;"><?php echo esc_html( $size ); ?></span><?php endif; ?>
                                        <span class="backup-actions">
                                            <button type="button" class="btn-action-node btn-blue" data-gs-host-action="backup-restore" data-backup-id="<?php echo esc_attr( $bid ); ?>"><?php esc_html_e( 'Restore', 'gend-society' ); ?></button>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

            </div><!-- /.suite-stage -->
        </div><!-- /.hosting-suite-container -->
    </div><!-- /[data-gs-host-scope] -->

    <script>
    (function(){
        var root  = document.getElementById('<?php echo esc_js( $uid ); ?>');
        if (!root) return;
        var ajax  = <?php echo wp_json_encode( $ajax_url ); ?>;
        var nonce = <?php echo wp_json_encode( $nonce ); ?>;

        // ── Tab switching ────────────────────────────────────────────
        var triggers = root.querySelectorAll('[data-gs-host-tab]');
        var views    = root.querySelectorAll('[data-gs-host-view]');
        function activate(slug) {
            triggers.forEach(function(t){ t.classList.toggle('tab-active', t.getAttribute('data-gs-host-tab') === slug); });
            views.forEach(function(v){
                var match = v.getAttribute('data-gs-host-view') === slug;
                v.classList.toggle('view-active', match);
                v.classList.remove('view-visible');
                if (match) {
                    // Force reflow so the entrance animation replays cleanly.
                    void v.offsetWidth;
                    v.classList.add('view-visible');
                    replayMeters(v);
                }
            });
        }
        triggers.forEach(function(t){
            t.addEventListener('click', function(e){
                e.preventDefault();
                activate(t.getAttribute('data-gs-host-tab'));
            });
        });

        // ── Linear meter animation ───────────────────────────────────
        function replayMeters(scope) {
            var fills = scope.querySelectorAll('.linear-meter-fill');
            fills.forEach(function(f){
                f.style.width = '0%';
                var target = parseFloat(f.getAttribute('data-meter-target') || '0');
                if (isNaN(target)) target = 0;
                requestAnimationFrame(function(){
                    requestAnimationFrame(function(){
                        f.style.width = Math.max(0, Math.min(100, target)) + '%';
                    });
                });
            });
        }
        // Initial paint of the active view's meters.
        replayMeters(root.querySelector('.suite-stage-view.view-active') || root);

        // ── 3D mouse tilt on metric boxes ────────────────────────────
        var prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (!prefersReducedMotion) {
            var boxes = root.querySelectorAll('.metric-data-box');
            boxes.forEach(function(box){
                box.addEventListener('mousemove', function(e){
                    var r = box.getBoundingClientRect();
                    var x = (e.clientX - r.left) / r.width  - 0.5;
                    var y = (e.clientY - r.top)  / r.height - 0.5;
                    var rx = (-y * 8).toFixed(2);
                    var ry = ( x * 8).toFixed(2);
                    box.style.transform = 'perspective(700px) rotateX(' + rx + 'deg) rotateY(' + ry + 'deg) translateZ(2px)';
                });
                box.addEventListener('mouseleave', function(){
                    box.style.transform = '';
                });
            });
        }

        // ── AJAX helpers ─────────────────────────────────────────────
        function post(action, extra) {
            var body = new URLSearchParams();
            body.append('action', action);
            body.append('nonce',  nonce);
            if (extra) {
                Object.keys(extra).forEach(function(k){ body.append(k, extra[k]); });
            }
            return fetch(ajax, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            }).then(function(r){ return r.json(); });
        }
        function showError(key, msg) {
            var el = root.querySelector('[data-gs-host-error="' + key + '"]');
            if (!el) return;
            if (!msg) { el.classList.remove('is-visible'); el.textContent = ''; return; }
            el.textContent = msg;
            el.classList.add('is-visible');
        }
        function busy(btn, on) {
            if (!btn) return;
            if (on) {
                btn.dataset.prev = btn.textContent;
                btn.textContent  = '<?php echo esc_js( __( 'Working…', 'gend-society' ) ); ?>';
                btn.classList.add('btn-disabled');
            } else {
                if (btn.dataset.prev) btn.textContent = btn.dataset.prev;
                btn.classList.remove('btn-disabled');
            }
        }

        // ── Action delegation ────────────────────────────────────────
        root.addEventListener('click', function(e){
            var btn = e.target.closest('[data-gs-host-action]');
            if (!btn) return;
            e.preventDefault();
            var action = btn.getAttribute('data-gs-host-action');
            var domain = btn.getAttribute('data-domain') || '';
            var bid    = btn.getAttribute('data-backup-id') || '';

            switch (action) {
                case 'cache-page':       fire('gend_society_hosting_cache_page',       null, btn); break;
                case 'cache-object':     fire('gend_society_hosting_cache_object',     null, btn); break;
                case 'template-reset':   fire('gend_society_hosting_template_reset',   null, btn); break;
                case 'logs-refresh':     refreshLogs(btn); break;
                case 'media-rescan':     fire('gend_society_hosting_media_rescan',     { group_id: <?php echo (int) $group_id; ?> }, btn); break;
                case 'backup-now':       fire('gend_society_membership_backup_now',    null, btn, 'backups'); break;
                case 'backup-restore':
                    if (!confirm('<?php echo esc_js( __( 'Restore this snapshot? The container will be overwritten with its contents.', 'gend-society' ) ); ?>')) return;
                    fire('gend_society_membership_backup_restore', { backup_id: bid }, btn, 'backups');
                    break;
                case 'domain-verify':    fire('gend_society_membership_domain_verify', { domain: domain }, btn, 'domains'); break;
                case 'domain-remove':
                    if (!confirm('<?php echo esc_js( __( 'Remove this domain mapping?', 'gend-society' ) ); ?>')) return;
                    fire('gend_society_membership_domain_remove', { domain: domain }, btn, 'domains', true);
                    break;
            }
        });

        function fire(action, extra, btn, errorKey, removeRowOnSuccess) {
            if (errorKey) showError(errorKey, '');
            busy(btn, true);
            post(action, extra).then(function(resp){
                busy(btn, false);
                if (!resp || !resp.success) {
                    var msg = (resp && resp.data && resp.data.message) ? resp.data.message : '<?php echo esc_js( __( 'Request failed.', 'gend-society' ) ); ?>';
                    if (errorKey) showError(errorKey, msg); else alert(msg);
                    return;
                }
                if (removeRowOnSuccess) {
                    var row = btn.closest('.domain-item, .backup-item');
                    if (row && row.parentNode) row.parentNode.removeChild(row);
                }
            }).catch(function(){
                busy(btn, false);
                if (errorKey) showError(errorKey, '<?php echo esc_js( __( 'Network error.', 'gend-society' ) ); ?>');
            });
        }

        // ── Domain add form ──────────────────────────────────────────
        var domainForm = root.querySelector('[data-gs-host-form="domain-add"]');
        if (domainForm) {
            domainForm.addEventListener('submit', function(e){
                e.preventDefault();
                showError('domains', '');
                var input = domainForm.querySelector('input[name="domain"]');
                var val = (input && input.value || '').trim().toLowerCase();
                if (!val) return;
                var btn = domainForm.querySelector('button[type="submit"]');
                busy(btn, true);
                post('gend_society_membership_domain_add', { domain: val }).then(function(resp){
                    busy(btn, false);
                    if (!resp || !resp.success) {
                        showError('domains', (resp && resp.data && resp.data.message) ? resp.data.message : '<?php echo esc_js( __( 'Could not add the domain.', 'gend-society' ) ); ?>');
                        return;
                    }
                    if (input) input.value = '';
                    // Re-render list optimistically — full hydrate is up to a page refresh.
                    var list = root.querySelector('[data-gs-host-domain-list]');
                    var html = '<div class="domain-item" data-domain="' + escapeHtml(val) + '">' +
                        '<span class="di-host">' + escapeHtml(val) + '</span>' +
                        '<span class="di-status s-warn">pending</span>' +
                        '<span class="domain-actions">' +
                            '<button type="button" class="btn-action-node" data-gs-host-action="domain-verify" data-domain="' + escapeHtml(val) + '"><?php echo esc_js( __( 'Verify', 'gend-society' ) ); ?></button>' +
                            '<button type="button" class="btn-action-node btn-red" data-gs-host-action="domain-remove" data-domain="' + escapeHtml(val) + '"><?php echo esc_js( __( 'Remove', 'gend-society' ) ); ?></button>' +
                        '</span>' +
                    '</div>';
                    if (list) {
                        list.insertAdjacentHTML('beforeend', html);
                    } else {
                        // No list yet (empty-state was showing) — drop it in.
                        var empty = root.querySelector('[data-gs-host-view="domains"] .empty-state-card');
                        if (empty && empty.parentNode) {
                            empty.outerHTML = '<div class="domain-list" data-gs-host-domain-list>' + html + '</div>';
                        }
                    }
                }).catch(function(){
                    busy(btn, false);
                    showError('domains', '<?php echo esc_js( __( 'Network error.', 'gend-society' ) ); ?>');
                });
            });
        }

        // ── Logs ─────────────────────────────────────────────────────
        function refreshLogs(btn) {
            showError('logs', '');
            busy(btn, true);
            var out = root.querySelector('[data-gs-host-log-out]');
            if (out) out.innerHTML = '<p style="opacity:0.55; margin:0;">' + '<?php echo esc_js( __( 'Loading…', 'gend-society' ) ); ?>' + '</p>';
            post('gend_society_hosting_logs').then(function(resp){
                busy(btn, false);
                if (!resp || !resp.success) {
                    showError('logs', (resp && resp.data && resp.data.message) ? resp.data.message : '<?php echo esc_js( __( 'Could not read the logs.', 'gend-society' ) ); ?>');
                    if (out) out.innerHTML = '';
                    return;
                }
                var entries = (resp.data && resp.data.entries) || [];
                if (!entries.length) { if (out) out.innerHTML = '<p style="opacity:0.55; margin:0;">' + '<?php echo esc_js( __( 'Clean — no recent errors.', 'gend-society' ) ); ?>' + '</p>'; return; }
                var lines = entries.map(function(e){
                    var sev = (e.severity || '').toLowerCase();
                    var klass = (sev.indexOf('error') >= 0 || sev.indexOf('fatal') >= 0) ? 'is-error'
                        : (sev.indexOf('warn') >= 0 || sev.indexOf('notice') >= 0) ? 'is-warn' : '';
                    return '<div class="log-line ' + klass + '">' +
                        '<span style="opacity:0.5">[' + escapeHtml(e.timestamp || '') + '] </span>' +
                        '<span style="opacity:0.7">' + escapeHtml(e.source || '') + ': </span>' +
                        escapeHtml(e.message || '') +
                    '</div>';
                }).join('');
                if (out) out.innerHTML = lines;
            }).catch(function(){
                busy(btn, false);
                showError('logs', '<?php echo esc_js( __( 'Network error reaching the log tail.', 'gend-society' ) ); ?>');
            });
        }

        function escapeHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#039;');
        }
    })();
    </script>
    <?php
}

/**
 * (Legacy) Youzify-isolation CSS for the prior `.gs-hosting__*` markup.
 * The new suite uses `[data-gs-host-scope]` with its own inline CSS, so
 * this function is kept only as a fallback if a future surface wants to
 * embed the wp-admin renderer directly. Left intact to avoid breaking
 * any callers that may still reach for it.
 */
function gend_society_group_render_hosting_scope_styles() {
    static $printed = false;
    if ( $printed ) return;
    $printed = true;
    ?>
    <style>
        /* ── Padding from the gend-society glass panel edges ─────────── */
        [data-gs-hosting-scope] { padding: 20px clamp(16px, 3vw, 28px); }

        /* ── Youzify isolation overrides ─────────────────────────────── */
        [data-gs-hosting-scope] .gs-hosting,
        [data-gs-hosting-scope] .gs-hosting__main,
        [data-gs-hosting-scope] .gs-hosting__panel { background: transparent !important; color: #e6edf7 !important; }
        [data-gs-hosting-scope] .gs-hosting__section-title,
        [data-gs-hosting-scope] .gs-hosting__panel h4,
        [data-gs-hosting-scope] .gs-hosting__card-title,
        [data-gs-hosting-scope] .gs-hosting__panel h5 {
            font-family: inherit !important;
            color: #fff !important;
            text-transform: none !important;
            letter-spacing: 0 !important;
            font-weight: 700 !important;
        }
        [data-gs-hosting-scope] .gs-hosting__section-sub,
        [data-gs-hosting-scope] .gs-hosting__card-desc { color: #cbd5f5 !important; }

        /* Tables (Youzify paints widefat th red) */
        [data-gs-hosting-scope] table.widefat,
        [data-gs-hosting-scope] table.wp-list-table,
        [data-gs-hosting-scope] .gs-hosting__table {
            background: transparent !important;
            border: 0 !important;
            box-shadow: none !important;
            color: #e6edf7 !important;
            border-radius: 12px;
            overflow: hidden;
        }
        [data-gs-hosting-scope] table.widefat thead,
        [data-gs-hosting-scope] table.widefat thead tr,
        [data-gs-hosting-scope] .gs-hosting__table thead,
        [data-gs-hosting-scope] .gs-hosting__table thead tr { background: transparent !important; }
        [data-gs-hosting-scope] table.widefat th,
        [data-gs-hosting-scope] table.widefat td,
        [data-gs-hosting-scope] .gs-hosting__table th,
        [data-gs-hosting-scope] .gs-hosting__table td {
            background: transparent !important;
            color: #e6edf7 !important;
            border-bottom-color: rgba(255,255,255,0.06) !important;
            box-shadow: none !important;
            text-shadow: none !important;
        }
        [data-gs-hosting-scope] table.widefat th,
        [data-gs-hosting-scope] .gs-hosting__table th {
            color: #cbd5f5 !important;
            font-weight: 700 !important;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            font-size: 0.72rem;
        }
        [data-gs-hosting-scope] table.widefat tr.alternate th,
        [data-gs-hosting-scope] table.widefat tr.alternate td,
        [data-gs-hosting-scope] table.widefat tbody tr:nth-child(even) td { background: transparent !important; }
        [data-gs-hosting-scope] table.widefat tbody tr:hover td { background: rgba(255,255,255,0.03) !important; }

        /* Inputs (Youzify renders these as white panels) */
        [data-gs-hosting-scope] input[type="text"],
        [data-gs-hosting-scope] input[type="search"],
        [data-gs-hosting-scope] input[type="email"],
        [data-gs-hosting-scope] input[type="url"],
        [data-gs-hosting-scope] input[type="number"],
        [data-gs-hosting-scope] input[type="password"],
        [data-gs-hosting-scope] textarea,
        [data-gs-hosting-scope] select {
            background: rgba(0,0,0,0.25) !important;
            border: 1px solid rgba(255,255,255,0.10) !important;
            color: #fff !important;
            box-shadow: none !important;
            border-radius: 8px !important;
            padding: 8px 12px !important;
        }
        [data-gs-hosting-scope] input::placeholder,
        [data-gs-hosting-scope] textarea::placeholder { color: rgba(203,213,245,0.5) !important; }
        [data-gs-hosting-scope] input:focus,
        [data-gs-hosting-scope] textarea:focus,
        [data-gs-hosting-scope] select:focus {
            border-color: rgba(78,170,255,0.55) !important;
            outline: 0 !important;
            box-shadow: 0 0 0 2px rgba(78,170,255,0.18) !important;
        }

        /* Buttons (Youzify makes .button bright red) */
        [data-gs-hosting-scope] .button,
        [data-gs-hosting-scope] button.button,
        [data-gs-hosting-scope] input[type="submit"],
        [data-gs-hosting-scope] .gs-hosting__btn {
            background: linear-gradient(180deg, #4f46e5, #3b82f6) !important;
            border: 0 !important;
            color: #fff !important;
            border-radius: 8px !important;
            box-shadow: none !important;
            text-shadow: none !important;
            padding: 8px 16px !important;
            font-weight: 600 !important;
            cursor: pointer !important;
        }
        [data-gs-hosting-scope] .gs-hosting__btn.is-danger {
            background: linear-gradient(180deg, #dc2626, #b91c1c) !important;
        }

        /* Sidebar nav */
        [data-gs-hosting-scope] .gs-hosting__sidebar { background: transparent !important; }
        [data-gs-hosting-scope] .gs-hosting__nav {
            background: transparent !important;
            color: var(--gs-muted, #94a3b8) !important;
            border: 0 !important;
            text-shadow: none !important;
        }
        [data-gs-hosting-scope] .gs-hosting__nav:hover { background: rgba(255,255,255,0.04) !important; color: #fff !important; }
        [data-gs-hosting-scope] .gs-hosting__nav.is-active {
            background: rgba(78,170,255,0.12) !important;
            color: #4eaaff !important;
        }

        /* ── On-scroll entrance animations ───────────────────────────── */
        @keyframes gs-host-rise {
            from { opacity: 0; transform: translateY(18px); filter: blur(2px); }
            to   { opacity: 1; transform: none; filter: none; }
        }
        [data-gs-hosting-scope] .gs-anim-target {
            opacity: 0;
            transform: translateY(18px);
            will-change: opacity, transform, filter;
        }
        [data-gs-hosting-scope] .gs-anim-target.gs-anim-in {
            animation: gs-host-rise 0.5s cubic-bezier(0.2, 0.9, 0.3, 1) both;
        }
        @media (prefers-reduced-motion: reduce) {
            [data-gs-hosting-scope] .gs-anim-target { opacity: 1 !important; transform: none !important; animation: none !important; }
        }
    </style>
    <script>
    (function(){
        // Tag every visible top-level item inside the hosting tab and
        // observe each with IntersectionObserver. When the item enters
        // the viewport, .gs-anim-in fires the keyframe. Per-item
        // animationDelay (clamped at 14*40ms) creates the cascade feel
        // without dragging the last items too far out on long lists.
        function gsHostingObserveOnce() {
            var scopes = document.querySelectorAll('[data-gs-hosting-scope]');
            if (!scopes.length) return;
            var selector = [
                '.gs-hosting__nav',
                '.gs-hosting__card',
                '.gs-hosting__stat',
                '.gs-hosting__resource',
                '.gs-hosting__panel > h4',
                '.gs-hosting__panel > p',
                '.gs-hosting__panel > .gs-hosting__filter-row',
                '.gs-hosting__panel > .gs-hosting__stat-grid',
                '.gs-hosting__panel > div',
                '.gs-hosting__panel > section',
                '.gs-hosting__panel > table'
            ].join(',');
            if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            scopes.forEach(function(scope){
                var items = scope.querySelectorAll(selector);
                if (!items.length) return;
                items.forEach(function(el, i){
                    if (el.classList.contains('gs-anim-target')) return;
                    el.classList.add('gs-anim-target');
                    el.style.animationDelay = (Math.min(i, 14) * 40) + 'ms';
                });
                if (!('IntersectionObserver' in window)) {
                    items.forEach(function(el){ el.classList.add('gs-anim-in'); });
                    return;
                }
                var io = new IntersectionObserver(function(entries){
                    entries.forEach(function(entry){
                        if (entry.isIntersecting) {
                            entry.target.classList.add('gs-anim-in');
                            io.unobserve(entry.target);
                        }
                    });
                }, { root: null, rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
                items.forEach(function(el){ if (!el.classList.contains('gs-anim-in')) io.observe(el); });
            });
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', gsHostingObserveOnce);
        } else {
            gsHostingObserveOnce();
        }
        // Re-scan on load (BP sub-tabs may inject content late).
        window.addEventListener('load', gsHostingObserveOnce);
    })();
    </script>
    <?php
}

/* ════════════════════════════════════════════════════════════════════
   DESKTOP RELEASE INFO — backs the download link in the Connect Your
   Computer popup. The hub stores the latest release metadata in a site
   option (`gs_desktop_release`) so the link stays current as we ship
   new builds: bumping the option's `version` + `windows_url` is all
   it takes for every group's Compute & Gas tab to start serving the
   new installer immediately. No code redeploy required.

   The build pipeline can keep this option fresh by either:
     - posting to /wp-json/gs/v1/desktop/release (filtered to admins)
     - editing the option directly in wp-admin → Tools

   The defaults below are returned when the option isn't set yet, so
   the popup never renders broken even on a clean install.
   ════════════════════════════════════════════════════════════════════ */

if ( ! function_exists( 'gend_society_get_desktop_release_info' ) ) {

    function gend_society_get_desktop_release_info() {
        $stored = get_site_option( 'gend_society_desktop_release', array() );
        if ( ! is_array( $stored ) ) $stored = array();
        $defaults = array(
            // Default to the version the build pipeline last shipped — bump
            // here whenever a new installer goes out and the
            // gs_desktop_release option isn't being maintained externally.
            'version'      => '1.6.89',
            'windows_url'  => 'https://updates.gend.me/web-builder/GenD%20Web%20Builder-Setup-1.6.89-slim93.exe',
            'mac_url'      => '',
            'linux_url'    => '',
            'published_at' => '2026-05-27T15:43:00Z',
            'sha256'       => '',
            'channel'      => 'latest',
        );
        return array_merge( $defaults, $stored );
    }
}

if ( ! function_exists( 'gend_society_desktop_release_register_rest' ) ) {

    function gend_society_desktop_release_register_rest() {
        register_rest_route( 'gs/v1', '/desktop/info', array(
            'methods'             => 'GET',
            'callback'            => function () {
                return rest_ensure_response( gend_society_get_desktop_release_info() );
            },
            'permission_callback' => '__return_true',
        ) );

        // Redirect helper — bookmarkable "always latest" URL. Hits this
        // endpoint and gets a 302 to whichever platform installer the
        // request's Accept-Platform header (or ?platform=) names; falls
        // back to Windows.
        register_rest_route( 'gs/v1', '/desktop/latest', array(
            'methods'             => 'GET',
            'callback'            => function ( WP_REST_Request $req ) {
                $info = gend_society_get_desktop_release_info();
                $platform = strtolower( (string) $req->get_param( 'platform' ) );
                if ( $platform === '' ) {
                    $ua = strtolower( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
                    if ( strpos( $ua, 'mac' ) !== false )    $platform = 'mac';
                    elseif ( strpos( $ua, 'linux' ) !== false ) $platform = 'linux';
                    else                                      $platform = 'windows';
                }
                $key = $platform . '_url';
                $url = ! empty( $info[ $key ] ) ? $info[ $key ] : $info['windows_url'];
                if ( ! $url ) return new WP_Error( 'no_installer', 'No installer URL configured.', array( 'status' => 503 ) );
                wp_redirect( $url, 302 );
                exit;
            },
            'permission_callback' => '__return_true',
        ) );

        // Admin POST to update the release info — used by the build
        // pipeline to roll the latest version forward without a code
        // deploy. Requires manage_network so only a super-admin can
        // change what the "Connect Your Computer" popup serves.
        register_rest_route( 'gs/v1', '/desktop/release', array(
            'methods'             => 'POST',
            'callback'            => function ( WP_REST_Request $req ) {
                $payload = $req->get_json_params();
                if ( ! is_array( $payload ) ) $payload = $req->get_params();
                $clean = array();
                foreach ( array( 'version', 'windows_url', 'mac_url', 'linux_url', 'published_at', 'sha256', 'channel' ) as $k ) {
                    if ( isset( $payload[ $k ] ) ) {
                        $clean[ $k ] = ( $k === 'windows_url' || $k === 'mac_url' || $k === 'linux_url' )
                            ? esc_url_raw( (string) $payload[ $k ] )
                            : sanitize_text_field( (string) $payload[ $k ] );
                    }
                }
                if ( empty( $clean ) ) return new WP_Error( 'no_payload', 'Nothing to update.', array( 'status' => 400 ) );
                $cur = get_site_option( 'gend_society_desktop_release', array() );
                if ( ! is_array( $cur ) ) $cur = array();
                update_site_option( 'gend_society_desktop_release', array_merge( $cur, $clean ) );
                return rest_ensure_response( gend_society_get_desktop_release_info() );
            },
            'permission_callback' => function () {
                return current_user_can( 'manage_network' );
            },
        ) );
    }
    add_action( 'rest_api_init', 'gend_society_desktop_release_register_rest' );
}

/* ════════════════════════════════════════════════════════════════════
   MOBILE WAITLIST — backs the iOS/Android signup form in the Get the
   Mobile App popup. Stores entries in a site option (one row per
   email). Logged-in users have their user_meta tagged too so we can
   broadcast a "your beta is open" notification later without re-asking.
   ════════════════════════════════════════════════════════════════════ */

if ( ! function_exists( 'gend_society_cg_mobile_waitlist_ajax' ) ) {

    function gend_society_cg_mobile_waitlist_ajax() {
        check_ajax_referer( 'gs_membership_action', 'nonce' );
        $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        $platform = isset( $_POST['platform'] ) ? sanitize_text_field( wp_unslash( $_POST['platform'] ) ) : 'both';
        if ( ! is_email( $email ) ) {
            wp_send_json_error( array( 'message' => __( 'Enter a valid email.', 'gend-society' ) ) );
        }
        if ( ! in_array( $platform, array( 'ios', 'android', 'both' ), true ) ) $platform = 'both';

        $list = get_site_option( 'gend_society_mobile_waitlist', array() );
        if ( ! is_array( $list ) ) $list = array();
        $entry = array(
            'email'      => $email,
            'platform'   => $platform,
            'user_id'    => get_current_user_id(),
            'created_at' => time(),
            'source'     => 'compute-gas-tab',
        );
        // De-dupe by email: keep the latest platform preference.
        $existing_idx = -1;
        foreach ( $list as $i => $row ) {
            if ( isset( $row['email'] ) && strcasecmp( $row['email'], $email ) === 0 ) {
                $existing_idx = $i;
                break;
            }
        }
        if ( $existing_idx >= 0 ) {
            $list[ $existing_idx ] = $entry;
        } else {
            $list[] = $entry;
        }
        update_site_option( 'gend_society_mobile_waitlist', $list );
        if ( get_current_user_id() > 0 ) {
            update_user_meta( get_current_user_id(), '_gend_society_mobile_waitlist', $entry );
        }
        wp_send_json_success( array( 'queued' => true, 'platform' => $platform ) );
    }
    add_action( 'wp_ajax_gend_society_cg_mobile_waitlist', 'gend_society_cg_mobile_waitlist_ajax' );
    // Also allow logged-out signups (popular email-capture pattern) —
    // they still need the nonce, which non-logged users won't have
    // without a wp_create_nonce call from a public-rendered page; the
    // tab itself is admin-gated, so in practice the user IS logged in.
    add_action( 'wp_ajax_nopriv_gend_society_cg_mobile_waitlist', 'gend_society_cg_mobile_waitlist_ajax' );
}

/*
 * Phase 108 / 109-30: target of a group's "connect a self-hosted site" entry point: the pairing panel on the
 * group's Compute Gas tab. Group admins and super admins only, on groups without a paid membership, a site
 * row or a live connection, and only while vendor-app-manager's Connect switch (gdc_connect_enabled) is on.
 * 109-30 (D31): the old bottom-right link under the group nav, its stylesheet and its markup helper are gone;
 * projects' group header shows "Connect your Web App" instead. This URL helper stays unchanged for callers.
 */

/**
 * The link target for $group_id as seen by $user_id, or '' when the link is hidden.
 *
 * @param int $group_id BuddyPress group id.
 * @param int $user_id  Viewer (0 = current user).
 */
function gend_society_group_connect_link_url( $group_id, $user_id = 0 ) {
    $group_id = (int) $group_id;
    $user_id  = $user_id ? (int) $user_id : get_current_user_id();
    if ( $group_id <= 0 || $user_id <= 0 ) return '';
    if ( ! function_exists( 'gdc_connect_enabled' ) || ! gdc_connect_enabled() ) return '';
    if ( ! function_exists( 'gdc_connect_group_state' ) || ! function_exists( 'gdc_connect_user_can_use_group' ) ) return '';
    if ( ! function_exists( 'groups_get_group' ) || ! function_exists( 'bp_get_group_permalink' ) ) return '';
    if ( ! gdc_connect_user_can_use_group( $user_id, $group_id ) ) return '';
    $state = gdc_connect_group_state( $group_id );
    if ( ! is_array( $state ) || 'ok' !== ( isset( $state['state'] ) ? $state['state'] : '' ) ) return '';
    if ( (int) groups_get_groupmeta( $group_id, 'gdc_site_id', true ) > 0 ) return '';
    if ( '' !== gend_society_group_get_linked_install_id( $group_id ) ) return '';
    $group = groups_get_group( $group_id );
    if ( ! $group || empty( $group->id ) ) return '';
    // Owner 2026-11-12: the plugin page's connect section, preselected to this group.
    return function_exists( 'gdc_connect_wordpress_page_url' )
        ? gdc_connect_wordpress_page_url( $group_id )
        : add_query_arg( 'connect_group', $group_id, network_home_url( '/grow/downloads/digital-society-plugin/' ) ) . '#connect';
}
