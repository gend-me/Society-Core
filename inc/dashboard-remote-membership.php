<?php
/**
 * Customer-side dashboard membership panel.
 *
 * Renders the same "membership details" UI on every site type
 * (networked subsite, server-hosted, self-hosted, container) once
 * the user is OAuth-paired with gend.me. Replaces the old four
 * separate cards (App Builder Membership, Account Owner, Domain,
 * Plan Management) with the unified popup layout used on
 * gend.me's /my-account/membership/{id}/ page:
 *
 *   ┌── Header: site title • status badge • Open App • 5-stage progress
 *   ┌── 2-card grid: Membership ▪ Integration Hub (Feature Access now sits atop the Feature Suite tab)
 *   └── Tabs: Orders ▪ Domain ▪ Backups (lazy-loaded inline AJAX)
 *
 * Inline actions:
 *   - Plan upgrade: opens gend.me's checkout in a popup window. On
 *     close (or post-message), the container refreshes the cached
 *     membership payload so plan/price changes appear immediately.
 *   - Domain add/verify/remove: container-side AJAX → install-token
 *     REST proxy → gend.me's /install/{id}/domains/{action}.
 *   - Backup now / restore: same proxy pattern.
 *
 * Auth model: install_token (set by oauth-login.php's auto-pair
 * handshake on the owner's first OAuth login) is the bearer for all
 * gend.me-bound traffic. Container-side AJAX is gated by the standard
 * WP nonce + manage_options capability.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_ajax_gend_society_compute_gas_devices', function () {
    check_ajax_referer( 'gs_membership_action' );
    $gs_cg_hub_mid  = function_exists( 'gend_society_hub_member_context' ) ? gend_society_hub_member_context() : 0;
    $gs_cg_hub_site = ( $gs_cg_hub_mid > 0 && function_exists( 'gdc_member_dashboard_site' ) ) ? gdc_member_dashboard_site( $gs_cg_hub_mid ) : null;
    $gs_cg_hub_ok   = $gs_cg_hub_mid > 0 && function_exists( 'gend_society_hub_member_allowed' ) && gend_society_hub_member_allowed( $gs_cg_hub_mid );
    if ( ! $gs_cg_hub_ok && ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'You are not authorized to view connected devices.', 'gend-society' ) ), 403 );
    }
    // Phase 109-29: a standalone install lists its gend.me group's Gas Station devices from GET /install/{id}/gas
    // (names, kind, online, last seen; no tokens or IPs) - there is no local device registry.
    if ( function_exists( 'gend_society_dashboard_is_standalone' ) && gend_society_dashboard_is_standalone() ) {
        $gas  = gend_society_dashboard_standalone_gas();
        $list = array();
        foreach ( ( is_array( $gas['payload'] ) && isset( $gas['payload']['devices'] ) && is_array( $gas['payload']['devices'] ) ) ? $gas['payload']['devices'] : array() as $d ) {
            if ( ! is_array( $d ) ) {
                continue;
            }
            $seen   = isset( $d['last_seen'] ) ? ( is_numeric( $d['last_seen'] ) ? (int) $d['last_seen'] : (int) strtotime( (string) $d['last_seen'] ) ) : 0;
            $list[] = array(
                'device_id'       => sanitize_text_field( (string) ( $d['device_id'] ?? '' ) ),
                'label'           => sanitize_text_field( (string) ( $d['name'] ?? '' ) ),
                'type'            => sanitize_key( (string) ( $d['kind'] ?? '' ) ),
                'online'          => ! empty( $d['online'] ),
                'last_seen'       => $seen > 0 ? $seen : 0,
                'owner'           => sanitize_key( (string) ( $d['owner'] ?? '' ) ),
                'ai_integrations' => array(),
            );
        }
        if ( 'not_connected' === $gas['state'] ) {
            wp_send_json_error( array( 'message' => __( 'Connect to gend.me to see your connected devices.', 'gend-society' ) ), 409 );
        }
        wp_send_json_success( array( 'devices' => $list ) );
    }
    if ( ! function_exists( 'psoo_device_get_records' ) ) {
        wp_send_json_error( array( 'message' => __( 'The connected-device service is unavailable.', 'gend-society' ) ), 503 );
    }
    $owner_ids = array( get_current_user_id() );
    $site = $gs_cg_hub_ok ? $gs_cg_hub_site : ( function_exists( 'wu_get_site' ) ? wu_get_site( get_current_blog_id() ) : null );
    $group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
    // Security 2026-11-06 (review finding 5): a group id from the request is only used when the caller runs that
    // group. A site admin could otherwise list the devices of any group, the network owners' included.
    if ( $group_id > 0 && ! is_super_admin() ) {
        $gs_cg_uid  = get_current_user_id();
        $gs_cg_runs = function_exists( 'groups_is_user_admin' ) && ( groups_is_user_admin( $gs_cg_uid, $group_id ) || ( function_exists( 'groups_is_user_mod' ) && groups_is_user_mod( $gs_cg_uid, $group_id ) ) );
        if ( ! $gs_cg_runs ) {
            $group_id = 0;
        }
    }
    if ( ! $group_id ) {
        $group_id = $site && method_exists( $site, 'get_meta' ) ? (int) $site->get_meta( 'gdc_bp_group_id', 0 ) : 0;
    }
    if ( $group_id > 0 && function_exists( 'psoo_group_device_owner_uids' ) ) {
        $owner_ids = psoo_group_device_owner_uids( $group_id );
    }
    $devices = array();
    foreach ( $owner_ids as $owner_id ) {
        foreach ( psoo_device_get_records( (int) $owner_id ) as $record ) {
            if ( function_exists( 'psoo_device_online' ) ) {
                $record['online'] = psoo_device_online( $record );
            }
            $record['owner'] = (int) $owner_id;
            if ( $gs_cg_hub_ok && ! current_user_can( 'manage_options' ) ) {
                $record = array(
                    'device_id'       => sanitize_text_field( (string) ( $record['device_id'] ?? '' ) ),
                    'label'           => sanitize_text_field( (string) ( $record['label'] ?? ( $record['name'] ?? '' ) ) ),
                    'type'            => sanitize_key( (string) ( $record['type'] ?? '' ) ),
                    'online'          => ! empty( $record['online'] ),
                    'last_seen'       => (int) ( $record['last_seen'] ?? 0 ),
                    'owner'           => (int) $owner_id,
                    'ai_integrations' => array(),
                );
            }
            $devices[ (string) ( $record['device_id'] ?? wp_generate_uuid4() ) ] = $record;
        }
    }
    wp_send_json_success( array( 'devices' => array_values( $devices ) ) );
} );

const GEND_SOCIETY_REMOTE_MEMBERSHIP_CACHE_OPTION         = 'gend_society_remote_membership_cache';
const GEND_SOCIETY_REMOTE_MEMBERSHIP_CACHE_EXPIRES_OPTION = 'gend_society_remote_membership_cache_expires';
const GEND_SOCIETY_REMOTE_MEMBERSHIP_DEFAULT_TTL          = 5 * MINUTE_IN_SECONDS;

// ────────────────────────────────────────────────────────────────────────
// Remote fetch + caching
// ────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'gend_society_hub_member_context' ) ) {
    /**
     * gend.me's membership page draws this dashboard for one of the signed-in member's web apps (hub only: the hub's
     * vendor-app-manager defines gdc_member_dashboard_inprocess_request()). Returns that membership id, else 0.
     * Set while the page renders the panel; on its AJAX calls it comes from the gs_member parameter the page adds to
     * admin-ajax.php. It only names the membership: the hub checks the signed-in user owns it on every call.
     */
    function gend_society_hub_member_context(): int {
        if ( ! function_exists( 'gdc_member_dashboard_inprocess_request' ) ) {
            return 0;
        }
        if ( ! empty( $GLOBALS['gend_society_hub_member'] ) ) {
            return (int) $GLOBALS['gend_society_hub_member'];
        }
        if ( wp_doing_ajax() && isset( $_REQUEST['gs_member'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- names the membership; the AJAX handlers check the nonce and the hub checks ownership.
            return absint( $_REQUEST['gs_member'] ); // phpcs:ignore WordPress.Security.NonceVerification
        }
        return 0;
    }
}

if ( ! function_exists( 'gend_society_hub_member_allowed' ) ) {
    /** gend.me's membership popup: may the signed-in user open this membership's dashboard (owner or network admin)? */
    function gend_society_hub_member_allowed( int $membership_id ): bool {
        if ( $membership_id <= 0 ) {
            return false;
        }
        if ( function_exists( 'gdc_member_dashboard_allowed' ) ) {
            return gdc_member_dashboard_allowed( $membership_id );
        }
        return function_exists( 'gdc_member_dashboard_site' ) && (bool) gdc_member_dashboard_site( $membership_id );
    }
}

if ( ! function_exists( 'gend_society_hub_member_membership' ) ) {
    /**
     * 2026-11-19: on gend.me's membership page, the membership the dashboard is drawn for (owner or network admin
     * only), else null. Usage meters and plan caps read this one, never gend.me's own "current" membership.
     */
    function gend_society_hub_member_membership() {
        $mid = gend_society_hub_member_context();
        if ( $mid <= 0 || ! gend_society_hub_member_allowed( $mid ) || ! function_exists( 'wu_get_membership' ) ) {
            return null;
        }
        $m = wu_get_membership( $mid );
        return $m ? $m : null;
    }
}

if ( ! function_exists( 'gend_society_hub_member_blog_id' ) ) {
    /**
     * 2026-11-19: on gend.me's membership page, the gend.me sub-site that hosts the member's web app: its blog id.
     * 0 when the app is not hosted on gend.me (a container or a connected install keeps its files and tables itself)
     * or there is no app yet; -1 when the page is not gend.me's membership page. Usage is measured on this blog only.
     */
    function gend_society_hub_member_blog_id(): int {
        if ( gend_society_hub_member_context() <= 0 ) {
            return -1;
        }
        static $memo = array();
        $mid = gend_society_hub_member_context();
        if ( array_key_exists( $mid, $memo ) ) {
            return $memo[ $mid ];
        }
        $blog = 0;
        $m    = gend_society_hub_member_membership();
        if ( $m && method_exists( $m, 'get_sites' ) ) {
            foreach ( (array) $m->get_sites() as $s ) {
                if ( ! is_object( $s ) || ! method_exists( $s, 'get_blog_id' ) || (int) $s->get_blog_id() <= 1 ) {
                    continue;
                }
                if ( method_exists( $s, 'get_meta' ) && '' !== (string) $s->get_meta( 'gdc_install_id', '' ) ) {
                    continue; // a container: its usage lives in the container
                }
                $blog = (int) $s->get_blog_id();
                break;
            }
        }
        $memo[ $mid ] = $blog;
        return $blog;
    }
}

if ( ! function_exists( 'gend_society_membership_viewer_can_manage' ) ) {
    /**
     * May the viewer manage the web app this dashboard is drawn for? A site admin on the web app itself; on gend.me's
     * membership popup, the membership's owner (or a network admin), checked by the hub's gdc_member_dashboard_site().
     */
    function gend_society_membership_viewer_can_manage(): bool {
        if ( current_user_can( 'manage_options' ) ) {
            return true;
        }
        $mid = gend_society_hub_member_context();
        return gend_society_hub_member_allowed( $mid );
    }
}

if ( ! function_exists( 'gend_society_membership_projects_html' ) ) {
    /**
     * The membership dashboard's Projects tab: the group's project workspace (Consult / Developers / Proposals /
     * Projects / ...) and the assets it needs. Rendered inline when the dashboard opens on that tab, else fetched when
     * the tab is first shown (AJAX gend_society_membership_projects_html): it is most of the dashboard's weight (MBs).
     *
     * @param array $group The membership payload's group (id, name, ...).
     * @return string HTML.
     */
    function gend_society_membership_projects_html( $group ): string {
        $group = is_array( $group ) ? $group : array();
        ob_start();
            // See the comment above psoo_render_group_proposals_screen()'s call for why this
            // is needed: psoo-bp.css/.js normally only load via a wp_enqueue_scripts closure
            // that never runs on this admin page.
            if ( defined( 'PSOO_PATH' ) && defined( 'PSOO_URL' ) && defined( 'PSOO_VER' ) && ! wp_style_is( 'psoo-bp', 'enqueued' ) ) {
                $gs_bp_css = PSOO_PATH . 'assets/psoo-bp.css';
                $gs_bp_js  = PSOO_PATH . 'assets/psoo-bp.js';
                if ( file_exists( $gs_bp_css ) || file_exists( $gs_bp_js ) ) {
                    $gs_bp_ver = PSOO_VER . '-' . max(
                        file_exists( $gs_bp_css ) ? filemtime( $gs_bp_css ) : 0,
                        file_exists( $gs_bp_js ) ? filemtime( $gs_bp_js ) : 0,
                        1
                    );
                    wp_enqueue_style( 'psoo-bp', PSOO_URL . 'assets/psoo-bp.css', array(), $gs_bp_ver );
                    if ( ! wp_style_is( 'psoo-bp-header', 'enqueued' ) && file_exists( PSOO_PATH . 'assets/psoo-bp-header.css' ) ) {
                        wp_enqueue_style( 'psoo-bp-header', PSOO_URL . 'assets/psoo-bp-header.css', array( 'psoo-bp' ), $gs_bp_ver );
                    }
                    wp_enqueue_script( 'psoo-bp', PSOO_URL . 'assets/psoo-bp.js', array( 'jquery' ), $gs_bp_ver, true );
                    wp_localize_script( 'psoo-bp', 'PSOOBP', array(
                        'nonce' => wp_create_nonce( 'psoo_bp' ),
                        'ajax'  => admin_url( 'admin-ajax.php' ),
                        'i18n'  => array(
                            'loading_order'   => __( 'Loading order details?', 'gend-society' ),
                            'order_error'     => __( 'Unable to load order.', 'gend-society' ),
                            'assign_loading'  => __( 'Loading project managers?', 'gend-society' ),
                            'assign_none'     => __( 'No matching project managers were found.', 'gend-society' ),
                            'assign_error'    => __( 'We could not load project managers right now. Please try again.', 'gend-society' ),
                            'assign_success'  => __( 'Project Manager assigned successfully.', 'gend-society' ),
                            'assign_confirm'  => __( 'Assign', 'gend-society' ),
                        ),
                        'no_perm' => __( 'You must be an Administrator to view this page.', 'gend-society' ),
                    ) );
                }
            }
            $gs_pm_group_id = isset( $group['id'] ) ? (int) $group['id'] : 0;
            // 2026-11-19: the workspace now carries the Organization "Invite a new member" card (psoo-orgact / psoo-oac)
            // and its People styles; those stylesheets load only on BuddyPress group pages (bp_is_group()), so the
            // popup showed the card unstyled with giant share icons. Same handles as the group page, so never twice.
            if ( $gs_pm_group_id > 0 && defined( 'PSOO_PATH' ) && defined( 'PSOO_FILE' ) && defined( 'PSOO_VER' ) ) {
                foreach ( array( 'psoo-group-access' => 'group-access.css', 'psoo-group-org-people' => 'group-org-people.css' ) as $gs_ga_handle => $gs_ga_file ) {
                    if ( ! wp_style_is( $gs_ga_handle, 'enqueued' ) && ! wp_style_is( $gs_ga_handle, 'done' ) && file_exists( PSOO_PATH . 'assets/' . $gs_ga_file ) ) {
                        wp_enqueue_style( $gs_ga_handle, plugin_dir_url( PSOO_FILE ) . 'assets/' . $gs_ga_file, array(), PSOO_VER . '-' . (int) filemtime( PSOO_PATH . 'assets/' . $gs_ga_file ) );
                    }
                }
            }
            if ( $gs_pm_group_id > 0 && class_exists( 'PSOO_Project_Manager_Group_Extension' ) ) {
                // Same guard/assets as psoo_enqueue_applications_assets_on_workspace_tab()
                // (group-project-manager-tab.php) - that function is hooked to bp_actions,
                // which (like wp_enqueue_scripts) never fires on this admin page, so the
                // Applications sub-tab's CSS/JS (email-manager-admin.css, em-app-support,
                // em-postings, the Inbox SPA) never loaded here, leaving it unstyled.
                if ( function_exists( 'psoo_enqueue_email_manager_tab_assets' ) && defined( 'EMAIL_MANAGER_URL' ) ) {
                    $gs_pc_site_id = (int) groups_get_groupmeta( $gs_pm_group_id, 'gdc_site_id', true );
                    if ( $gs_pc_site_id > 0 ) {
                        psoo_enqueue_email_manager_tab_assets( $gs_pm_group_id, $gs_pc_site_id );
                    }
                }

                $gs_pc_html = PSOO_Project_Manager_Group_Extension::render_legacy_content( $gs_pm_group_id );
                // Strip the "Dive Into High-Velocity Execution" marketing header - redundant
                // in this dense admin dashboard (the Integration Hub card above already
                // gives context). Front-end only, so the real Workspace group tab (which
                // calls the same function through display(), not through here) keeps it.
                $gs_pc_html = preg_replace( '#<section class="workspace-header-section">.*?</section>#s', '', $gs_pc_html, 1 );
                // Its now-orphaned CSS rules (target a class no longer in the DOM, harmless
                // but dead weight) - strip those too rather than leave inert CSS behind.
                $gs_pc_html = preg_replace( '#\.workspace-header-section\{[^}]*\}\s*\.workspace-header-section::before\{[^}]*\}#s', '', $gs_pc_html, 1 );
                echo $gs_pc_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Third-party (projects plugin) rendered workspace markup, already escaped internally; kses would strip its inline style/script.
            } else {
                echo '<div class="gs-mship-empty">' . esc_html__( 'This site is not linked to a project group yet.', 'gend-society' ) . '</div>';
            }
        return (string) ob_get_clean();
    }
}

add_action( 'wp_ajax_gend_society_membership_projects_html', function () {
    gend_society_membership_ajax_authorize();
    $payload = gend_society_remote_membership_get_cached();
    $group   = is_array( $payload ) && is_array( $payload['group'] ?? null ) ? $payload['group'] : array();
    global $wp_scripts, $wp_styles;
    $before_js  = $wp_scripts instanceof WP_Scripts ? (array) $wp_scripts->queue : array();
    $before_css = $wp_styles instanceof WP_Styles ? (array) $wp_styles->queue : array();
    $html = gend_society_membership_projects_html( $group );
    // Assets the workspace queued (psoo-bp, the Applications inbox): printed with it. The page already has jQuery.
    $assets = '';
    if ( $wp_styles instanceof WP_Styles ) {
        $new_css = array_values( array_diff( (array) $wp_styles->queue, $before_css ) );
        if ( $new_css ) { ob_start(); $wp_styles->do_items( $new_css ); $assets .= (string) ob_get_clean(); }
    }
    if ( $wp_scripts instanceof WP_Scripts ) {
        $new_js = array_values( array_diff( (array) $wp_scripts->queue, $before_js ) );
        if ( $new_js ) {
            $wp_scripts->done = array_merge( (array) $wp_scripts->done, array( 'jquery', 'jquery-core', 'jquery-migrate' ) );
            ob_start(); $wp_scripts->do_items( $new_js ); $assets .= (string) ob_get_clean();
        }
    }
    wp_send_json_success( array( 'html' => $assets . $html ) );
} );

if ( ! function_exists( 'gend_society_hub_member_render' ) ) {
    /**
     * gend.me's membership page: this dashboard for one of the signed-in member's web apps, with that app's data and
     * every button acting on that app (as the app's own wp-admin dashboard). '' when the user may not manage it.
     *
     * @param int $membership_id Ultimo membership id.
     * @return string HTML.
     */
    function gend_society_hub_member_render( int $membership_id ): string {
        if ( ! gend_society_hub_member_allowed( $membership_id ) ) {
            return '';
        }
        $GLOBALS['gend_society_hub_member'] = $membership_id;
        // Every admin-ajax.php URL the panel prints names this membership, so its AJAX calls act on this app.
        $tag = function ( $url, $path ) use ( $membership_id ) {
            return 'admin-ajax.php' === ltrim( (string) $path, '/' ) ? add_query_arg( 'gs_member', $membership_id, $url ) : $url;
        };
        add_filter( 'admin_url', $tag, 10, 2 );
        try {
            $payload = gend_society_remote_membership_get_cached();
            // A membership with no web app yet: name it by its plan (never gend.me's own site name) and say so.
            if ( is_array( $payload ) && ( ! isset( $payload['app_title'] ) || '' === (string) $payload['app_title'] ) ) {
                $gs_noapp_plan = ( isset( $payload['dashboard_plan'] ) && is_array( $payload['dashboard_plan'] ) && ! empty( $payload['dashboard_plan']['name'] ) ) ? (string) $payload['dashboard_plan']['name'] : '';
                $payload['app_title'] = '' !== $gs_noapp_plan ? sprintf( /* translators: %s: plan name */ __( '%s plan', 'gend-society' ), $gs_noapp_plan ) : __( 'Your membership', 'gend-society' );
                if ( empty( $payload['app_url'] ) ) {
                    $payload['app_url']   = '';
                    $payload['gs_no_app'] = true;
                }
            }
            $html    = is_array( $payload ) ? gend_society_render_membership_panel( $payload ) : '';
            if ( '' !== $html ) {
                // The panel was built for wp-admin: on gend.me's front end it needs the dashicons font and the admin
                // skin's colour tokens (scoped to this wrapper, never the whole page).
                ob_start();
                wp_print_styles( 'dashicons' );
                $html = (string) ob_get_clean()
                    . '<style>.gs-hub-member-dash{--gs-magenta:#b608c9;--gs-red:#cc0000;--gs-blue:#6ec1e4;--gs-accent:#97e46e;--gs-bg:#0b0e14;--gs-surface:rgba(15,20,32,.95);--gs-glass:rgba(255,255,255,.05);--gs-border:rgba(255,255,255,.10);--gs-text:#e8edf5;--gs-muted:#8b98b0;--gs-radius:14px;color:var(--gs-text);font-family:Inter,"Segoe UI",system-ui,sans-serif;}'
                    . '.gs-hub-member-dash *,.gs-hub-member-dash *::before,.gs-hub-member-dash *::after{box-sizing:border-box;}'
                    . '.gs-hub-member-dash input,.gs-hub-member-dash select,.gs-hub-member-dash textarea,.gs-hub-member-dash button{font-family:inherit;}</style>'
                    . '<div class="gs-hub-member-dash">' . $html . '</div>';
            }
        } finally {
            remove_filter( 'admin_url', $tag, 10 );
            unset( $GLOBALS['gend_society_hub_member'] );
        }
        return (string) $html;
    }
}

function gend_society_remote_membership_get_cached() {
    // gend.me's membership page: that web app's /membership answer, in-process (never this site's own option cache).
    $hub_member = gend_society_hub_member_context();
    if ( $hub_member > 0 ) {
        static $hub_payloads = array();
        if ( ! array_key_exists( $hub_member, $hub_payloads ) ) {
            $r = gdc_member_dashboard_inprocess_request( $hub_member, 'GET', 'membership' );
            $hub_payloads[ $hub_member ] = is_array( $r ) ? $r : null;
        }
        return $hub_payloads[ $hub_member ];
    }
    $expires = (int) get_option( GEND_SOCIETY_REMOTE_MEMBERSHIP_CACHE_EXPIRES_OPTION, 0 );
    if ( $expires > time() ) {
        $cached = get_option( GEND_SOCIETY_REMOTE_MEMBERSHIP_CACHE_OPTION, null );
        if ( is_array( $cached ) ) return $cached;
    }
    $fresh = gend_society_remote_membership_fetch();
    if ( is_array( $fresh ) ) {
        $ttl = isset( $fresh['cache_seconds'] ) ? max( 60, (int) $fresh['cache_seconds'] ) : GEND_SOCIETY_REMOTE_MEMBERSHIP_DEFAULT_TTL;
        update_option( GEND_SOCIETY_REMOTE_MEMBERSHIP_CACHE_OPTION, $fresh, false );
        update_option( GEND_SOCIETY_REMOTE_MEMBERSHIP_CACHE_EXPIRES_OPTION, time() + $ttl, false );
        return $fresh;
    }
    $cached = get_option( GEND_SOCIETY_REMOTE_MEMBERSHIP_CACHE_OPTION, null );
    return is_array( $cached ) ? $cached : null;
}

function gend_society_remote_membership_fetch() {
    // RUN-01: no gend.me request before the owner consented (always true on hub/container).
    if ( function_exists( 'gend_society_remote_allowed' ) && ! gend_society_remote_allowed( 'membership' ) ) return null;
    $install_id    = (string) get_option( 'gend_society_install_id', '' );
    $install_token = (string) get_option( 'gend_society_install_token', '' );
    $gend_base     = (string) get_option( 'gend_society_gend_base_url', '' );
    if ( $install_id === '' || $install_token === '' || $gend_base === '' ) return null;

    $endpoint = trailingslashit( $gend_base ) . 'wp-json/gdc-app-manager/v1/install/' . rawurlencode( $install_id ) . '/membership';
    // The app's own name and address, so gend.me's membership page heads this same dashboard with them.
    $endpoint = add_query_arg( array(
        'site_name' => rawurlencode( wp_strip_all_tags( (string) get_bloginfo( 'name' ) ) ),
        'site_url'  => rawurlencode( home_url( '/' ) ),
    ), $endpoint );
    $response = wp_remote_get( $endpoint, array(
        'timeout' => 8,
        'headers' => array(
            'Authorization' => 'Bearer ' . $install_token,
            'Accept'        => 'application/json',
        ),
    ) );
    if ( is_wp_error( $response ) ) return null;
    $code = (int) wp_remote_retrieve_response_code( $response );
    // Phase 108 (CON-06): report 401/200 to the connection health status (standalone only; the function is absent on hub/container).
    if ( function_exists( 'gend_society_connection_health_note_status' ) ) gend_society_connection_health_note_status( $code );
    if ( $code !== 200 ) return null;
    $raw   = (string) wp_remote_retrieve_body( $response );
    $clean = trim( str_replace( "\xEF\xBB\xBF", '', $raw ) );
    $data  = json_decode( $clean, true );
    if ( json_last_error() !== JSON_ERROR_NONE && preg_match( '/(\{.*\})/s', $clean, $m ) ) {
        $data = json_decode( $m[1], true );
    }
    if ( is_array( $data ) ) {
        // Phase 111-10: a container learns Preview / Live from its own admin-side membership fetch (migration-preview.php).
        do_action( 'gend_society_remote_membership_fetched', $data );
        return $data;
    }
    return null;
}

function gend_society_remote_membership_invalidate() {
    delete_option( GEND_SOCIETY_REMOTE_MEMBERSHIP_CACHE_EXPIRES_OPTION );
}
add_action( 'wp_login', 'gend_society_remote_membership_invalidate' );
add_action( 'gs_remote_membership_invalidate', 'gend_society_remote_membership_invalidate' );

if ( ! function_exists( 'gend_society_hosting_info_urls' ) ) {
    /**
     * gend.me's public product pages of the Hosted Solutions add-ons. Each page holds the add-on's checkout form and
     * opens it with a plan already chosen on ?plan_id=<plan id>#start (Backups and Email Hosting take two ids, e.g.
     * ?plan_id=72,76#start). The URLs carry no query string or fragment.
     *
     * @return array<string,string> Keys: media, database, codebase, backups, server, email.
     */
    function gend_society_hosting_info_urls(): array {
        return (array) apply_filters(
            'gend_society_hosting_info_urls',
            array(
                'media'    => 'https://gend.me/grow/infrastructure/storage/media-storage/',
                'database' => 'https://gend.me/grow/infrastructure/storage/database-storage/',
                'codebase' => 'https://gend.me/grow/infrastructure/storage/code-database/',
                'backups'  => 'https://gend.me/grow/infrastructure/backups/backup-storage/',
                'server'   => 'https://gend.me/grow/infrastructure/servers/managed-server-hosting/',
                'email'    => 'https://gend.me/grow/infrastructure/emails/email-storage/',
            )
        );
    }
}

if ( ! function_exists( 'gend_society_migration_preview_note_html' ) ) {
    /**
     * Phase 111-10 (MIG-09, P1/P4/P6): the Preview note under the existing dashboard header. Shown only while the
     * payload's migration block says preview, and only to a manage_options user (the preview URL is not for visitors).
     * No new surface: it sits inside the same header the progress steps use. The "Catch up changes" button is wired by
     * 111-11 (data-gs-delta); it renders disabled here.
     *
     * @param array $migration The payload's migration block.
     * @return string Escaped HTML, '' when not in Preview or the viewer is not an admin.
     */
    function gend_society_migration_preview_note_html( array $migration ): string {
        if ( empty( $migration['preview'] ) || ! empty( $migration['live'] ) || ! current_user_can( 'manage_options' ) ) {
            return '';
        }
        $url = isset( $migration['preview_url'] ) && is_string( $migration['preview_url'] ) ? trim( $migration['preview_url'] ) : '';
        if ( '' !== $url && ! preg_match( '#^https?://#i', $url ) ) {
            $url = '';
        }
        // The few style lines ride with the note (Preview + admin only), so the panel's own stylesheet - and every
        // free / Live panel - stays byte-identical.
        $out  = '<style>.gs-mship-preview-note{margin:0 0 12px;padding:12px 14px;border:1px solid rgba(78,170,255,.3);border-radius:12px;background:rgba(78,170,255,.06);font-size:.85rem;line-height:1.5}.gs-mship-preview-note p{margin:0 0 6px}.gs-mship-preview-note a{color:#8cc8ff;word-break:break-all}.gs-mship-preview-note .gs-mship-action-btn{margin-top:6px}.gs-mship-preview-note .gs-mship-action-btn[disabled]{cursor:not-allowed}.gs-mship-preview-note__ok{font-weight:700;color:#86efac}.gs-mship-next{margin:8px 0 10px;padding:0;list-style:none;counter-reset:gsnext;display:grid;gap:8px}.gs-mship-next li{counter-increment:gsnext;position:relative;padding:8px 12px 8px 42px;border-radius:10px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07)}.gs-mship-next li::before{content:counter(gsnext);position:absolute;left:11px;top:8px;width:22px;height:22px;border-radius:50%;background:#4eaaff;color:#04121f;font-weight:700;font-size:.8rem;display:flex;align-items:center;justify-content:center}.gs-mship-next li.is-now{border-color:rgba(78,170,255,.55);background:rgba(78,170,255,.1)}.gs-mship-next .gs-mship-action-btn{margin-top:8px}</style>';
        $out .= '<div class="gs-mship-preview-note" data-gs-preview-note="1" role="note">';
        $out .= '<p class="gs-mship-preview-note__ok" data-gs-migration-done="1">' . esc_html__( '✓ Migration complete. Your site has been copied to gend.me hosting.', 'gend-society' ) . '</p>';
        $out .= '<p class="gs-mship-preview-note__title"><strong>' . esc_html__( 'Next steps to put your new site live', 'gend-society' ) . '</strong></p>';
        $out .= '<ol class="gs-mship-next" data-gs-next-steps="1">';
        $out .= '<li><strong>' . esc_html__( 'Check your new site.', 'gend-society' ) . '</strong> ';
        if ( '' !== $url ) {
            $out .= '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a>';
        } else {
            $out .= esc_html__( 'Open it from the app address in the Domains tab.', 'gend-society' );
        }
        $out .= '<br>' . esc_html__( 'You can edit it. The catch-up before you go live overwrites changes made to the same posts.', 'gend-society' ) . '</li>';
        $out .= '<li class="is-now"><strong>' . esc_html__( 'Add your domain.', 'gend-society' ) . '</strong> '
            . esc_html__( 'In the Domains tab, add your domain and update its DNS records (an A record and a TXT record). Your visitors keep seeing your original site until then.', 'gend-society' )
            . '<br><button type="button" class="gs-mship-action-btn" data-gs-go-domains="1">' . esc_html__( 'Go to Domains', 'gend-society' ) . ' &darr;</button></li>';
        $out .= '<li><strong>' . esc_html__( 'Go live.', 'gend-society' ) . '</strong> '
            . esc_html__( 'Your site goes live by itself when your first domain is verified, or press Make live in the Domains tab.', 'gend-society' ) . '</li>';
        $out .= '</ol>';
        // 111-11 (MIG-13, P3): the catch-up control exists only on the ORIGIN (a connected standalone install exports there).
        // Disabled until gend.me says a delta is available; the freeze warning is the click's confirm (gs-dashboard-standalone.js).
        if ( function_exists( 'gend_society_dashboard_standalone_paired' ) && gend_society_dashboard_standalone_paired() ) {
            $delta = isset( $migration['delta'] ) && is_array( $migration['delta'] ) ? $migration['delta'] : array();
            $avail = ! empty( $delta['available'] );
            $dst   = isset( $delta['state'] ) && is_string( $delta['state'] ) ? preg_replace( '/[^a-z]/', '', strtolower( $delta['state'] ) ) : 'idle';
            $busy  = in_array( $dst, array( 'queued', 'exporting', 'applying' ), true );
            $out  .= '<button type="button" class="gs-mship-action-btn is-secondary" data-gs-delta="1"' . ( $avail && ! $busy ? '' : ' disabled' ) . '>' . esc_html__( 'Catch up changes', 'gend-society' ) . '</button>';
            if ( ! $avail && ! $busy ) {
                $out .= '<p class="gs-mship-mig__note" data-gs-delta-off="1">' . esc_html__( 'Catching up late changes is not available yet. Avoid changing your original site until you go live.', 'gend-society' ) . '</p>';
            }
            $out  .= '<p class="gs-mship-mig__note" data-gs-delta-msg="1" data-gs-delta-state="' . esc_attr( '' !== $dst ? $dst : 'idle' ) . '" role="status"></p>';
        }
        $out .= '</div>';
        return $out;
    }
}

// ────────────────────────────────────────────────────────────────────────
// Phase 109-29 (D28/D29/D32/D33): standalone data for the EXISTING panels
// ────────────────────────────────────────────────────────────────────────
// A standalone install renders this same dashboard; only its data comes from gend.me's install-token routes
// (GET /install/{id}/gas, /backups-status; contract 109-27) through plan-access.php's cached, ETag-aware
// fetcher. Nothing is requested before Connect + consent, and hub/container never take these paths.

const GEND_SOCIETY_DASHBOARD_GAS_CACHE_OPTION     = 'gend_society_gas_cache';
const GEND_SOCIETY_DASHBOARD_BACKUPS_CACHE_OPTION = 'gend_society_backups_status_cache';

if ( ! function_exists( 'gend_society_dashboard_is_standalone' ) ) {
    /**
     * True on a plain (standalone) WordPress install.
     */
    function gend_society_dashboard_is_standalone(): bool {
        return function_exists( 'gend_society_runtime_mode' ) && 'standalone' === gend_society_runtime_mode();
    }
}

if ( ! function_exists( 'gend_society_dashboard_standalone_paired' ) ) {
    /**
     * Standalone + connected to gend.me (install id, token and hub stored) + consent given.
     */
    function gend_society_dashboard_standalone_paired(): bool {
        if ( ! gend_society_dashboard_is_standalone() ) {
            return false;
        }
        if ( '' === (string) get_option( 'gend_society_install_id', '' ) || '' === (string) get_option( 'gend_society_install_token', '' ) || '' === (string) get_option( 'gend_society_gend_base_url', '' ) ) {
            return false;
        }
        return ! function_exists( 'gend_society_remote_allowed' ) || gend_society_remote_allowed( 'membership' );
    }
}

if ( ! function_exists( 'gend_society_dashboard_standalone_route' ) ) {
    /**
     * One install route for the standalone panels: cached (option, cache_seconds, ETag/304), fetched at most once
     * per request. state: ok | not_connected | revoked | unreachable; payload: the (possibly stale) answer or null.
     *
     * @param string $route  Route after /install/{id}/.
     * @param string $option Cache option.
     * @return array{state:string,payload:?array}
     */
    function gend_society_dashboard_standalone_route( string $route, string $option ): array {
        if ( ! gend_society_dashboard_standalone_paired() || ! function_exists( 'gend_society_plan_hub_get' ) ) {
            return array( 'state' => 'not_connected', 'payload' => null );
        }
        if ( ! isset( $GLOBALS['gend_society_dashboard_routes'] ) || ! is_array( $GLOBALS['gend_society_dashboard_routes'] ) ) {
            $GLOBALS['gend_society_dashboard_routes'] = array();
        }
        if ( ! isset( $GLOBALS['gend_society_dashboard_routes'][ $route ] ) ) {
            $r = gend_society_plan_hub_get( $route, $option );
            $GLOBALS['gend_society_dashboard_routes'][ $route ] = array(
                'state'   => (string) $r['state'],
                'payload' => is_array( $r['payload'] ) ? $r['payload'] : null,
            );
        }
        return $GLOBALS['gend_society_dashboard_routes'][ $route ];
    }
}

if ( ! function_exists( 'gend_society_dashboard_standalone_gas' ) ) {
    /**
     * GET /install/{id}/gas (the gend.me account's compute gas: earned, used, owed, billing, servers, devices).
     *
     * @return array{state:string,payload:?array}
     */
    function gend_society_dashboard_standalone_gas(): array {
        // 2026-11-10: a hosted web app (and gend.me's page for one) reads the same route through the install API: the
        // gas ledger lives on gend.me, and the old local query found nothing there (Compute Gas showed 0 owed, no usage).
        if ( ! ( function_exists( 'gend_society_dashboard_is_standalone' ) && gend_society_dashboard_is_standalone() ) && function_exists( 'gend_society_remote_membership_call' ) ) {
            $hub_member = function_exists( 'gend_society_hub_member_context' ) ? gend_society_hub_member_context() : 0;
            static $memo = array();
            if ( ! array_key_exists( $hub_member, $memo ) ) {
                $raw = $hub_member > 0 ? false : get_transient( 'gend_society_gas_payload' );
                if ( ! is_array( $raw ) ) {
                    $raw = gend_society_remote_membership_call( 'gas', array(), 'GET' );
                    if ( is_wp_error( $raw ) || ! is_array( $raw ) ) {
                        $raw = null;
                    } elseif ( $hub_member <= 0 ) {
                        set_transient( 'gend_society_gas_payload', $raw, 5 * MINUTE_IN_SECONDS );
                    }
                }
                $memo[ $hub_member ] = array( 'state' => is_array( $raw ) ? 'ok' : 'unreachable', 'payload' => $raw );
            }
            return $memo[ $hub_member ];
        }
        return gend_society_dashboard_standalone_route( 'gas', GEND_SOCIETY_DASHBOARD_GAS_CACHE_OPTION );
    }
}

if ( ! function_exists( 'gend_society_gas_from_hub' ) ) {
    /**
     * Whether this dashboard's Compute Gas figures come from gend.me's GET /install/{id}/gas: on a standalone install, a
     * hosted web app, and gend.me's membership page for one - everywhere except gend.me's own sites (local ledger).
     */
    function gend_society_gas_from_hub(): bool {
        if ( function_exists( 'gend_society_hub_member_context' ) && gend_society_hub_member_context() > 0 ) {
            return true;
        }
        if ( function_exists( 'gend_society_dashboard_is_standalone' ) && gend_society_dashboard_is_standalone() ) {
            return true;
        }
        return ! ( function_exists( 'gend_society_oauth_is_hub_site' ) && gend_society_oauth_is_hub_site() );
    }
}

if ( ! function_exists( 'gend_society_dashboard_standalone_backups' ) ) {
    /**
     * GET /install/{id}/backups-status.
     *
     * @return array{state:string,payload:?array}
     */
    function gend_society_dashboard_standalone_backups(): array {
        return gend_society_dashboard_standalone_route( 'backups-status', GEND_SOCIETY_DASHBOARD_BACKUPS_CACHE_OPTION );
    }
}

if ( ! function_exists( 'gend_society_dashboard_standalone_url' ) ) {
    /**
     * $url when it is an absolute URL on the paired gend.me hub, else ''.
     *
     * @param mixed $url Candidate.
     */
    function gend_society_dashboard_standalone_url( $url ): string {
        $url = is_string( $url ) ? trim( $url ) : '';
        if ( '' === $url || ! function_exists( 'gend_society_plan_is_hub_url' ) || ! gend_society_plan_is_hub_url( $url ) ) {
            return '';
        }
        return $url;
    }
}

if ( ! function_exists( 'gend_society_dashboard_standalone_action_url' ) ) {
    /**
     * gend.me page for a panel action, opened in a popup / new tab (D14), never in a frame. '' when unavailable.
     *
     * @param string $what add_server | pay_gas | choose_backups | membership.
     */
    function gend_society_dashboard_standalone_action_url( string $what ): string {
        if ( ! gend_society_dashboard_standalone_paired() ) {
            return '';
        }
        if ( 'add_server' === $what || 'pay_gas' === $what ) {
            $gas = gend_society_dashboard_standalone_gas();
            $p   = is_array( $gas['payload'] ) ? $gas['payload'] : array();
            if ( 'add_server' === $what ) {
                return gend_society_dashboard_standalone_url( $p['servers']['add_server_url'] ?? '' );
            }
            return gend_society_dashboard_standalone_url( $p['billing']['pending']['pay_url'] ?? '' );
        }
        if ( 'choose_backups' === $what ) {
            $bk = gend_society_dashboard_standalone_backups();
            return gend_society_dashboard_standalone_url( is_array( $bk['payload'] ) ? ( $bk['payload']['choose_url'] ?? '' ) : '' );
        }
        if ( 'membership' === $what ) {
            $m = get_option( GEND_SOCIETY_REMOTE_MEMBERSHIP_CACHE_OPTION, null );
            return gend_society_dashboard_standalone_url( is_array( $m ) ? ( $m['membership_url'] ?? '' ) : '' );
        }
        return '';
    }
}

if ( ! function_exists( 'gend_society_dashboard_standalone_backups_view' ) ) {
    /**
     * What the existing Backups panels show on a standalone install (D33).
     *
     * @return array{state:string,hosted:bool,badge:string,text:string,backup_now:bool,choose_url:string,learn_url:string,plan:string}
     */
    function gend_society_dashboard_standalone_backups_view(): array {
        $bk = gend_society_dashboard_standalone_backups();
        $p  = is_array( $bk['payload'] ) ? $bk['payload'] : array();
        $v  = array(
            'state'      => (string) $bk['state'],
            'hosted'     => ! empty( $p['hosted'] ),
            'badge'      => __( 'After migration', 'gend-society' ),
            'text'       => __( 'Backups run on gend.me hosting. Your site keeps its own backups until you move it.', 'gend-society' ),
            'backup_now' => ! empty( $p['hosted'] ) && ! empty( $p['actions']['backup_now'] ),
            'choose_url' => '',
            'learn_url'  => gend_society_dashboard_standalone_paired() ? (string) ( gend_society_hosting_info_urls()['backups'] ?? '' ) : '', // the Backups product page
            'plan'       => '',
            'moved'      => false,
        );
        if ( 'not_connected' === $bk['state'] ) {
            $v['badge'] = __( 'Not connected', 'gend-society' );
            $v['text']  = __( 'Connect to gend.me to see backups. Your site keeps its own backups until you move it to gend.me hosting.', 'gend-society' );
        } elseif ( ! $p ) {
            $v['badge'] = __( 'Unavailable', 'gend-society' );
            $v['text']  = 'revoked' === $bk['state']
                ? __( 'gend.me no longer accepts this site\'s connection. Reconnect to see backups.', 'gend-society' )
                : __( 'Could not reach gend.me. Backups will show again once it answers.', 'gend-society' );
        } else {
            // The plan belongs to the membership, so it is shown (and can be changed) wherever the site runs.
            $names       = isset( $p['plan']['names'] ) && is_array( $p['plan']['names'] ) ? array_map( 'strval', $p['plan']['names'] ) : array();
            $v['plan']   = implode( ' + ', $names );
            $v['badge']  = '' !== $v['plan'] ? sprintf( /* translators: %s: Backup plan name. */ __( 'Active: %s', 'gend-society' ), $v['plan'] ) : __( 'No Active Plan', 'gend-society' );
            if ( $v['hosted'] ) {
                $v['text'] = __( 'Daily automatic snapshots plus on-demand backups, protecting the storage containers below.', 'gend-society' );
            } elseif ( '' !== $v['plan'] ) {
                $v['text'] = __( 'Your backup plan is active. Snapshots and Backup now run on gend.me hosting, so they begin once your site runs there; until then your site keeps its own backups.', 'gend-society' );
            } else {
                $v['text'] = __( 'Choose a backup plan for daily snapshots and on-demand backups. They run on gend.me hosting, so they begin once your site runs there; until then your site keeps its own backups.', 'gend-society' );
            }
            $v['choose_url'] = gend_society_dashboard_standalone_url( $p['choose_url'] ?? '' );
        }
        // The site now lives on gend.me hosting (Live): this original copy keeps no backups of its own to promise, so say where they are.
        $moved = function_exists( 'gend_society_origin_moved' ) ? gend_society_origin_moved() : array( 'moved' => false );
        if ( ! empty( $moved['moved'] ) ) {
            $v['hosted']     = false;
            $v['backup_now'] = false;
            $v['moved']      = true;
            $v['text']       = '' !== $v['plan']
                ? __( 'Your backup plan is active and now runs on your new site on gend.me hosting. Open your new site to manage backups.', 'gend-society' )
                : __( 'Backups now run on your new site on gend.me hosting. Choose a plan here or open your new site to manage them.', 'gend-society' );
            $v['learn_url']  = (string) $moved['to'];
        }
        return $v;
    }
}

if ( ! function_exists( 'gend_society_email_plan_env' ) ) {
    /**
     * Inputs of the Email hosting card, read from what this install already has (no new remote call):
     * the Emails plans (hosting group, subgroup "emails", product meta gdc_email_kind storage | sending) and the
     * membership's current ones where Vendor App Manager runs (gend.me and its sites); usage from the hub mail
     * service (gend_mail_state()) on gend.me, or from the state the mail relay stored on a container
     * (gend_society_mail_service_state, gend_society_mail_relay_state); on a standalone install only the pairing state.
     *
     * @return array
     */
    function gend_society_email_plan_env(): array {
        $sa   = function_exists( 'gend_society_dashboard_is_standalone' ) && gend_society_dashboard_is_standalone();
        $same = function_exists( 'gend_society_oauth_is_hub_site' ) ? gend_society_oauth_is_hub_site() : true;
        $env  = array(
            'mode'       => $sa ? 'standalone' : ( $same ? 'hub' : 'container' ),
            'paired'     => $sa && function_exists( 'gend_society_dashboard_standalone_paired' ) && gend_society_dashboard_standalone_paired(),
            'plans'      => array(),
            'current'    => array(),
            'mail_state' => null,
            'free'       => array(
                'storage_gb' => (float) get_site_option( 'gend_mail_free_storage_gb', defined( 'GEND_MAIL_FREE_STORAGE_GB' ) ? GEND_MAIL_FREE_STORAGE_GB : 1 ),
                'sends'      => (int) get_site_option( 'gend_mail_free_sends', defined( 'GEND_MAIL_FREE_SENDS' ) ? GEND_MAIL_FREE_SENDS : 300 ),
            ),
            'upgrade'    => array(),
            'choose_url' => '',
            'learn_url'  => '',
            'manage_url' => defined( 'EMAIL_MANAGER_PATH' ) ? admin_url( 'admin.php?page=talk-flows' ) : '',
        );
        if ( $sa ) {
            $env['learn_url'] = (string) ( gend_society_hosting_info_urls()['email'] ?? '' ); // the Email Hosting product page
            // The Emails plans belong to the membership: read them from gend.me's /membership answer (hosting_plans.emails).
            $mc = function_exists( 'gend_society_remote_membership_get_cached' ) ? gend_society_remote_membership_get_cached() : null;
            $hp = ( is_array( $mc ) && is_array( $mc['hosting_plans']['emails'] ?? null ) ) ? $mc['hosting_plans']['emails'] : array();
            foreach ( array( 'storage', 'sending' ) as $kind ) {
                if ( ! empty( $hp['current'][ $kind ]['name'] ) ) {
                    $env['current'][ $kind ] = array( 'id' => (int) ( $hp['current'][ $kind ]['id'] ?? 0 ), 'name' => (string) $hp['current'][ $kind ]['name'] );
                }
            }
            if ( $hp && function_exists( 'gend_society_dashboard_standalone_url' ) ) {
                $env['choose_url'] = gend_society_dashboard_standalone_url( $hp['choose_url'] ?? '' );
            }
            return $env;
        }

        // Emails plans: the same 'hosting' plan group the Backups plans come from (gdc_plan_attach_get_plans()).
        if ( function_exists( 'gdc_get_plan_group_for_checkout' ) && function_exists( 'wu_get_product' ) ) {
            foreach ( (array) gdc_get_plan_group_for_checkout( 'hosting' ) as $plan ) {
                if ( ! is_array( $plan ) || 'emails' !== strtolower( (string) ( $plan['subgroup'] ?? '' ) ) ) {
                    continue;
                }
                $p    = wu_get_product( (int) ( $plan['id'] ?? 0 ) );
                $kind = ( $p && method_exists( $p, 'get_meta' ) ) ? (string) $p->get_meta( 'gdc_email_kind', '' ) : '';
                if ( 'storage' === $kind || 'sending' === $kind ) {
                    $env['plans'][] = array(
                        'id'   => (int) $p->get_id(),
                        'kind' => $kind,
                        'name' => (string) $p->get_name(),
                    );
                }
            }
        }

        // The membership this dashboard belongs to (WP Ultimo's current one), as the Backups card reads it.
        // 2026-11-19: on gend.me's membership page it is the membership the page is drawn for (owner-checked), never
        // gend.me's own: the card showed gend.me's plans and its 580 sends to a new member.
        $gs_em_hub_blog = function_exists( 'gend_society_hub_member_blog_id' ) ? gend_society_hub_member_blog_id() : -1;
        $m = $gs_em_hub_blog >= 0
            ? gend_society_hub_member_membership()
            : ( function_exists( 'gend_society_dashboard_get_membership' ) ? gend_society_dashboard_get_membership() : null );
        if ( ! $m && $gs_em_hub_blog < 0 && function_exists( 'WP_Ultimo' ) ) {
            try {
                $m = WP_Ultimo()->is_loaded() ? WP_Ultimo()->currents->get_membership() : null;
            } catch ( Throwable $e ) {
                $m = null;
            }
        }
        if ( $m && is_object( $m ) && method_exists( $m, 'get_all_products' ) ) {
            foreach ( (array) $m->get_all_products() as $row ) {
                $p = is_array( $row ) && isset( $row['product'] ) ? $row['product'] : null;
                if ( ! $p || ! is_object( $p ) || ! method_exists( $p, 'get_subgroup' ) || 'emails' !== strtolower( (string) $p->get_subgroup() ) ) {
                    continue;
                }
                $kind = method_exists( $p, 'get_meta' ) ? (string) $p->get_meta( 'gdc_email_kind', '' ) : '';
                if ( ( 'storage' === $kind || 'sending' === $kind ) && empty( $env['current'][ $kind ] ) ) {
                    $env['current'][ $kind ] = array(
                        'id'   => (int) $p->get_id(),
                        'name' => (string) $p->get_name(),
                    );
                }
            }
        }

        // Usage this month. On gend.me's membership page: the member's app (its gend.me sub-site, or its container's
        // WP Ultimo site), never the site the page runs on.
        $gs_em_key = function_exists( 'gend_mail_current_site_key' ) ? gend_mail_current_site_key() : '';
        if ( $gs_em_hub_blog > 0 ) {
            $gs_em_key = 'blog:' . $gs_em_hub_blog;
        } elseif ( 0 === $gs_em_hub_blog ) {
            $gs_em_key = '';
            if ( $m && is_object( $m ) && method_exists( $m, 'get_sites' ) ) {
                foreach ( (array) $m->get_sites() as $gs_em_site ) {
                    if ( is_object( $gs_em_site ) && method_exists( $gs_em_site, 'get_meta' ) && '' !== (string) $gs_em_site->get_meta( 'gdc_install_id', '' ) ) {
                        $gs_em_key = 'wu:' . (int) $gs_em_site->get_id();
                        break;
                    }
                }
            }
        }
        if ( $gs_em_hub_blog >= 0 ) {
            // "Manage email" opens the member's own app, never gend.me's Talk Flows.
            $env['manage_url'] = ( $gs_em_hub_blog > 0 && defined( 'EMAIL_MANAGER_PATH' ) ) ? get_admin_url( $gs_em_hub_blog, 'admin.php?page=talk-flows' ) : '';
        }
        if ( $gs_em_hub_blog >= 0 && '' === $gs_em_key ) {
            $env['mail_state'] = null; // no web app yet: nothing has been sent
        } elseif ( function_exists( 'gend_mail_state' ) && '' !== $gs_em_key ) {
            $st = gend_mail_state( $gs_em_key );
            // Exact bytes for the storage meter (gend_mail_state() rounds to 0.001 GB, so small mailboxes read 0.00).
            if ( is_array( $st ) && ! isset( $st['storage_bytes'] ) && function_exists( 'gend_mail_usage' ) ) {
                $em_use              = gend_mail_usage( $gs_em_key );
                $st['storage_bytes'] = (int) ( $em_use['storage_bytes'] ?? 0 );
            }
            $env['mail_state'] = is_array( $st ) ? $st : null;
        } else {
            $st = get_option( 'gend_society_mail_service_state', null );
            $env['mail_state'] = is_array( $st ) && isset( $st['limit'] ) ? $st : null;
        }

        if ( 'hub' === $env['mode'] ) {
            // Same popup + checkout as Backups: My Account > Memberships in its Emails-only mode
            // (?gdc_open_modal=<membership>&gdc_open_emails=1, Vendor App Manager's storage + sending picker).
            $mid = ( $m && is_object( $m ) && method_exists( $m, 'get_id' ) ) ? (int) $m->get_id() : 0;
            if ( ! $mid && function_exists( 'gdc_plan_attach_get_memberships' ) ) {
                $eligible = array_values( (array) gdc_plan_attach_get_memberships( 'backups' ) );
                if ( 1 === count( $eligible ) ) {
                    $mid = (int) ( is_array( $eligible[0] ) ? ( $eligible[0]['id'] ?? 0 ) : 0 );
                }
            }
            $account = get_home_url( get_main_site_id(), '/my-account/memberships/' );
            if ( $mid ) {
                $env['upgrade'] = array( 'data-embed-url' => add_query_arg( array( 'gdc_open_modal' => $mid, 'gdc_open_emails' => 1 ), $account ) );
            } else {
                // Several memberships, or none tied to this dashboard: the memberships page lets the owner pick.
                $env['upgrade'] = array( 'data-embed-url' => $account );
            }
        } elseif ( is_array( $env['mail_state'] ) ) {
            // A container: the hub's own upgrade link when the relay stored one, else its memberships page.
            $relay = get_option( 'gend_society_mail_relay_state', null );
            $url   = is_array( $relay ) ? (string) ( $relay['upgrade_url'] ?? '' ) : '';
            $hub   = function_exists( 'gend_society_oauth_hub_url' ) ? gend_society_oauth_hub_url() : '';
            if ( '' === $url || '' === $hub || 0 !== strpos( $url, $hub . '/' ) ) {
                $url = '' !== $hub ? $hub . '/my-account/memberships/' : '';
            }
            $env['choose_url'] = $url;
        }
        return $env;
    }
}

if ( ! function_exists( 'gend_society_email_plan_view' ) ) {
    /**
     * What the Email hosting card shows (same states as the Backups card): badge, text, the two selections
     * (storage + sending, the two sections of the Emails picker), usage meters and the plan button.
     *
     * @param array|null $env gend_society_email_plan_env() shape; null = read it.
     * @return array
     */
    function gend_society_email_plan_view( $env = null ): array {
        $env  = is_array( $env ) ? $env : gend_society_email_plan_env();
        $mode = (string) ( $env['mode'] ?? 'hub' );
        $v    = array(
            'mode'        => $mode,
            'state'       => '',
            'badge'       => '',
            'badge_class' => '',
            'text'        => __( 'Mailboxes for your site\'s agents and Talk Flows inboxes, sent through gend.me. Pick how much mail to keep and how many emails your site can send each month.', 'gend-society' ),
            'tiles'       => array(),
            'meters'      => array(),
            'cta'         => null,
            'cta_label'   => '',
            'learn_url'   => '',
            'learn_label' => __( 'Learn more', 'gend-society' ),
            'manage_url'  => (string) ( $env['manage_url'] ?? '' ),
        );

        if ( 'standalone' === $mode ) {
            $v['badge_class'] = 'is-neutral';
            if ( empty( $env['paired'] ) ) {
                $v['state'] = 'not_connected';
                $v['badge'] = __( 'Not connected', 'gend-society' );
                $v['text']  = __( 'Connect to gend.me to see email hosting. Your site keeps sending mail its own way until you move it to gend.me hosting.', 'gend-society' );
            } else {
                $v['learn_url'] = (string) ( $env['learn_url'] ?? '' );
                $moved           = function_exists( 'gend_society_origin_moved' ) ? gend_society_origin_moved() : array( 'moved' => false );
                $v['text']      .= ' ' . ( ! empty( $moved['moved'] )
                    ? __( 'Your mail now goes out from your new site on gend.me hosting, under this plan.', 'gend-society' )
                    : __( 'Mail goes out through gend.me once your site runs on gend.me hosting; until then your site keeps sending mail its own way.', 'gend-society' ) );
                if ( ! empty( $moved['moved'] ) ) {
                    $v['learn_url']   = (string) $moved['to'];
                    $v['learn_label'] = __( 'Open your new site', 'gend-society' );
                }
            }
            $v['manage_url'] = '';
            if ( 'not_connected' === $v['state'] ) {
                return $v;
            }
        }

        $plans   = is_array( $env['plans'] ?? null ) ? $env['plans'] : array();
        $current = is_array( $env['current'] ?? null ) ? $env['current'] : array();
        $st      = is_array( $env['mail_state'] ?? null ) ? $env['mail_state'] : null;
        $free    = is_array( $env['free'] ?? null ) ? $env['free'] : array();
        $names   = array();
        foreach ( array( 'storage', 'sending' ) as $kind ) {
            if ( ! empty( $current[ $kind ]['name'] ) ) {
                $names[] = (string) $current[ $kind ]['name'];
            }
        }
        $active = ! empty( $names ) || ( $st && isset( $st['free'] ) && ! $st['free'] );

        if ( empty( $plans ) && ! $st && 'standalone' !== $mode ) {
            $v['state']       = 'no_plans';
            $v['badge']       = __( 'No Email Plans Configured', 'gend-society' );
            $v['badge_class'] = 'is-neutral';
        } elseif ( $active ) {
            $v['state'] = 'active';
            $v['badge'] = $names
                /* translators: %s: Email plan name(s). */
                ? sprintf( __( 'Active: %s', 'gend-society' ), implode( ' + ', $names ) )
                : __( 'Active', 'gend-society' );
        } else {
            $v['state']       = 'no_active';
            $v['badge']       = __( 'No Active Plan', 'gend-society' );
            $v['badge_class'] = 'is-warn';
        }

        $upgrade = is_array( $env['upgrade'] ?? null ) ? array_filter( array_map( 'strval', $env['upgrade'] ) ) : array();
        if ( $upgrade && $plans ) {
            $v['cta'] = array( 'type' => 'upgrade', 'attrs' => $upgrade );
        } elseif ( '' !== (string) ( $env['choose_url'] ?? '' ) ) {
            $v['cta'] = array( 'type' => 'popup', 'url' => (string) $env['choose_url'] );
        }
        $v['cta_label'] = $active ? __( 'Change plan', 'gend-society' ) : __( 'Choose a plan', 'gend-society' );
        if ( 'standalone' === $mode ) {
            $v['cta']        = '' !== (string) ( $env['choose_url'] ?? '' ) ? array( 'type' => 'popup', 'url' => (string) $env['choose_url'] ) : null;
            $v['manage_url'] = '';
        }

        $free_gb    = isset( $free['storage_gb'] ) ? (float) $free['storage_gb'] : 1.0;
        $free_sends = isset( $free['sends'] ) ? (int) $free['sends'] : 300;
        $paid_st    = $st && isset( $st['free'] ) && ! $st['free'];
        $v['tiles'] = array(
            'storage' => array(
                'label'      => __( 'Storage', 'gend-society' ),
                'icon'       => 'dashicons-database',
                'is_current' => ! empty( $current['storage']['name'] ),
                'value'      => ! empty( $current['storage']['name'] ) ? (string) $current['storage']['name']
                    /* translators: %s: Storage in GB. */
                    : ( $paid_st ? sprintf( __( '%s GB', 'gend-society' ), number_format_i18n( (float) ( $st['storage_gb'] ?? 0 ), 0 ) )
                    /* translators: %s: Free storage in GB. */
                    : sprintf( __( 'Free (%s GB)', 'gend-society' ), number_format_i18n( $free_gb ) ) ),
            ),
            'sending' => array(
                'label'      => __( 'Sending', 'gend-society' ),
                'icon'       => 'dashicons-email-alt',
                'is_current' => ! empty( $current['sending']['name'] ),
                'value'      => ! empty( $current['sending']['name'] ) ? (string) $current['sending']['name']
                    /* translators: %s: Emails per month. */
                    : ( $paid_st ? sprintf( __( '%s emails a month', 'gend-society' ), number_format_i18n( (int) ( $st['limit'] ?? 0 ) ) )
                    /* translators: %s: Free emails per month. */
                    : sprintf( __( 'Free (%s emails a month)', 'gend-society' ), number_format_i18n( $free_sends ) ) ),
            ),
        );

        if ( $st ) {
            $limit = max( 0, (int) ( $st['limit'] ?? 0 ) );
            $used  = max( 0, (int) ( $st['used'] ?? 0 ) );
            $gb    = max( 0.0, (float) ( $st['storage_gb'] ?? 0 ) );
            $ugb   = max( 0.0, (float) ( $st['storage_used_gb'] ?? 0 ) );
            $ubytes = isset( $st['storage_bytes'] ) ? max( 0, (int) $st['storage_bytes'] ) : (int) round( $ugb * GB_IN_BYTES );
            // Used storage carries its own unit (KB / MB / GB) so a small mailbox does not read "0.00 / 1 GB".
            if ( $ubytes < MB_IN_BYTES ) {
                $s_val = $ubytes / KB_IN_BYTES; $s_dec = 0; $s_unit = __( 'KB', 'gend-society' );
            } elseif ( $ubytes < GB_IN_BYTES ) {
                $s_val = $ubytes / MB_IN_BYTES; $s_dec = 1; $s_unit = __( 'MB', 'gend-society' );
            } else {
                $s_val = $ubytes / GB_IN_BYTES; $s_dec = 2; $s_unit = __( 'GB', 'gend-society' );
            }
            $s_val = round( $s_val, $s_dec );
            $over_send = $limit > 0 && $used > $limit;
            if ( $over_send ) {
                $send_note = ( 'hub' === $mode && is_main_site() && ! ( function_exists( 'gend_society_hub_member_context' ) && gend_society_hub_member_context() > 0 ) )
                    /* translators: 1: emails sent this month, 2: monthly allowance. */
                    ? sprintf( __( 'Over the free allowance: %1$s of %2$s emails sent this month. The gend.me site itself is not held, so its mail keeps going out.', 'gend-society' ), number_format_i18n( $used ), number_format_i18n( $limit ) )
                    /* translators: 1: emails sent this month, 2: monthly allowance. */
                    : sprintf( __( 'Over your allowance: %1$s of %2$s emails sent this month. New mail from your agents and Talk Flows inboxes now waits in the outbox until you choose a bigger plan or the allowance renews next month. Account emails such as password resets still go out.', 'gend-society' ), number_format_i18n( $used ), number_format_i18n( $limit ) );
            } elseif ( $limit > 0 && $used >= $limit ) {
                $send_note = __( 'You have used this month\'s allowance. Further mail from your agents and Talk Flows inboxes waits in the outbox until you choose a bigger plan or the allowance renews next month.', 'gend-society' );
            } else {
                $send_note = '';
            }
            $v['meters'] = array(
                'sending' => array(
                    'label'    => __( 'Sent this month', 'gend-society' ),
                    'value'    => $used,
                    'decimals' => 0,
                    'unit'     => '',
                    /* translators: %s: Monthly sending allowance. */
                    'of'       => sprintf( __( '/ %s', 'gend-society' ), number_format_i18n( $limit ) ),
                    'pct'      => $limit > 0 ? (int) min( 100, round( $used * 100 / $limit ) ) : 100,
                    'over'     => $used >= $limit,
                    'note'     => $send_note,
                ),
                'storage' => array(
                    'label'    => __( 'Mailbox storage', 'gend-society' ),
                    'value'    => $s_val,
                    'decimals' => $s_dec,
                    'unit'     => $s_unit,
                    /* translators: %s: Storage allowance in GB. */
                    'of'       => sprintf( __( '/ %s GB', 'gend-society' ), number_format_i18n( $gb, $gb === floor( $gb ) ? 0 : 2 ) ),
                    'pct'      => $gb > 0 ? (int) min( 100, round( $ubytes * 100 / ( $gb * GB_IN_BYTES ) ) ) : 0,
                    'over'     => $gb > 0 && $ubytes > $gb * GB_IN_BYTES,
                    'note'     => ( $gb > 0 && $ubytes > $gb * GB_IN_BYTES ) ? __( 'Mailbox storage is over this plan. Choose a bigger storage plan.', 'gend-society' ) : '',
                ),
            );
        }
        return $v;
    }
}

if ( ! function_exists( 'gend_society_twoset_picker_enabled' ) ) {
    /**
     * The two-set plan picker (Emails: storage + sending, Backups: storage + frequency) is used on a web app and on
     * gend.me's membership page for one; a standalone install keeps its gend.me popup and the hub's own sites keep
     * their memberships-page picker.
     */
    function gend_society_twoset_picker_enabled(): bool {
        if ( function_exists( 'gend_society_dashboard_is_standalone' ) && gend_society_dashboard_is_standalone() ) {
            return false;
        }
        $on_hub = function_exists( 'gend_society_oauth_is_hub_site' ) && gend_society_oauth_is_hub_site();
        return ! $on_hub || ( function_exists( 'gend_society_hub_member_context' ) && gend_society_hub_member_context() > 0 );
    }
}

if ( ! function_exists( 'gend_society_twoset_picker_assets' ) ) {
    /**
     * Prints, once per page, the popup that buttons with data-gs-twoset="emails|backups" open: the plans of both sets
     * side by side (current plan marked and pre-selected), a summary of what changes, and one checkout for both
     * choices, opened in a popup window; the dashboard reloads when it closes.
     */
    function gend_society_twoset_picker_assets(): void {
        static $done = false;
        if ( $done ) {
            return;
        }
        $done = true;
        $sets = array(
            'emails'  => array(
                'title' => __( 'Email plans', 'gend-society' ),
                'sub'   => __( 'Pick how much mail you keep and how much you send. Change one or both: you only pay for what changes.', 'gend-society' ),
                'kinds' => array(
                    'storage' => array( 'label' => __( 'Mailbox storage', 'gend-society' ), 'hint' => __( 'Space for every inbox on your domain', 'gend-society' ), 'icon' => 'dashicons-database' ),
                    'sending' => array( 'label' => __( 'Sending', 'gend-society' ), 'hint' => __( 'Emails you can send each month', 'gend-society' ), 'icon' => 'dashicons-email-alt' ),
                ),
            ),
            'backups' => array(
                'title' => __( 'Backup plans', 'gend-society' ),
                'sub'   => __( 'Pick how much backup history you keep and how often it is taken. Change one or both: you only pay for what changes.', 'gend-society' ),
                'kinds' => array(
                    'storage'   => array( 'label' => __( 'Backup storage', 'gend-society' ), 'hint' => __( 'How much backup history is kept', 'gend-society' ), 'icon' => 'dashicons-database' ),
                    'frequency' => array( 'label' => __( 'Backup frequency', 'gend-society' ), 'hint' => __( 'Daily is included; go more often', 'gend-society' ), 'icon' => 'dashicons-backup' ),
                ),
            ),
        );
        $cfg = array(
            'ajax'  => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'gs_membership_action' ),
            'sets'  => $sets,
            'i18n'  => array(
                'loading'  => __( 'Loading plans…', 'gend-society' ),
                'none'     => __( 'No plans are available yet.', 'gend-society' ),
                'current'  => __( 'Current', 'gend-society' ),
                'choose'   => __( 'Choose', 'gend-society' ),
                'selected' => __( 'Selected', 'gend-society' ),
                'keep'     => __( 'Keeping your current plans', 'gend-society' ),
                'pick'     => __( 'Pick a plan in either set', 'gend-society' ),
                'checkout' => __( 'Continue to checkout', 'gend-society' ),
                'working'  => __( 'Opening checkout…', 'gend-society' ),
                'waiting'  => __( 'Finish paying in the checkout window. This page refreshes when you close it.', 'gend-society' ),
                'blocked'  => __( 'Your browser blocked the checkout window. Allow pop-ups for this site, then try again.', 'gend-society' ),
                'error'    => __( 'Could not load the plans.', 'gend-society' ),
                'close'    => __( 'Close', 'gend-society' ),
                /* translators: %d: Step number (1 or 2) of the two-set plan picker. */
                'step'     => __( 'Step %d', 'gend-society' ),
            ),
        );
        ?>
<style id="gs-twoset-css">
.gs-ts-modal{position:fixed;inset:0;z-index:100050;display:none;align-items:center;justify-content:center;padding:20px;box-sizing:border-box}
.gs-ts-modal.is-open{display:flex}
.gs-ts-backdrop{position:absolute;inset:0;background:rgba(5,7,10,.74);-webkit-backdrop-filter:blur(8px);backdrop-filter:blur(8px)}
.gs-ts-dialog{position:relative;width:min(980px,100%);max-height:calc(100vh - 40px);display:flex;flex-direction:column;border-radius:24px;background:radial-gradient(700px 300px at 0% 0%,rgba(34,211,238,.10),transparent 60%),radial-gradient(600px 300px at 100% 0%,rgba(182,8,201,.12),transparent 60%),#0f131c;border:1px solid rgba(255,255,255,.10);box-shadow:0 40px 100px -30px rgba(0,0,0,.9);color:#e8edf5;font-family:Inter,"Segoe UI",system-ui,sans-serif;overflow:hidden;animation:gsTsIn .28s cubic-bezier(.2,.9,.3,1)}
@keyframes gsTsIn{from{opacity:0;transform:translateY(14px) scale(.98)}to{opacity:1;transform:none}}
.gs-ts-head{padding:26px 30px 6px;position:relative}
.gs-ts-head h2{margin:0 0 6px;font-size:1.45rem;font-weight:800;color:#fff;letter-spacing:-.01em}
.gs-ts-head p{margin:0;max-width:640px;color:#9aa6bd;font-size:.9rem;line-height:1.5}
.gs-ts-x{position:absolute;top:18px;right:18px;width:38px;height:38px;border-radius:50%;border:1px solid rgba(255,255,255,.15);background:rgba(255,255,255,.04);color:#fff;font-size:22px;line-height:34px;cursor:pointer;transition:background .15s}
.gs-ts-x:hover,.gs-ts-x:focus-visible{background:rgba(255,255,255,.12);outline:none}
.gs-ts-body{padding:18px 30px 8px;overflow:auto;display:grid;grid-template-columns:1fr 1fr;gap:22px}
.gs-ts-set{min-width:0}
.gs-ts-set__head{display:flex;align-items:center;gap:12px;margin:0 0 12px}
.gs-ts-set__icon{width:40px;height:40px;border-radius:12px;display:grid;place-content:center;background:linear-gradient(135deg,rgba(34,211,238,.18),rgba(182,8,201,.18));border:1px solid rgba(255,255,255,.10);color:#7dd3fc}
.gs-ts-set__icon .dashicons{font-size:20px;width:20px;height:20px}
.gs-ts-set__step{display:block;color:#7dd3fc;font-size:.66rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase}
.gs-ts-set__title{display:block;color:#fff;font-size:1rem;font-weight:800}
.gs-ts-set__hint{display:block;color:#8b98b0;font-size:.78rem}
.gs-ts-list{display:flex;flex-direction:column;gap:10px}
.gs-ts-card{position:relative;display:grid;grid-template-columns:22px minmax(0,1fr) auto;align-items:center;gap:12px;width:100%;padding:14px 16px;border-radius:16px;border:1px solid rgba(255,255,255,.09);background:linear-gradient(180deg,rgba(255,255,255,.045),rgba(255,255,255,.015));color:#e8edf5;font:inherit;text-align:left;cursor:pointer;transition:border-color .18s,background .18s,transform .18s,box-shadow .18s}
.gs-ts-card:hover,.gs-ts-card:focus-visible{border-color:rgba(125,211,252,.5);transform:translateY(-1px);outline:none}
.gs-ts-card.is-selected{border-color:rgba(182,8,201,.75);background:linear-gradient(180deg,rgba(182,8,201,.16),rgba(182,8,201,.05));box-shadow:0 16px 36px -22px rgba(182,8,201,.9)}
.gs-ts-card.is-current:not(.is-selected){border-color:rgba(78,230,138,.35)}
.gs-ts-radio{width:20px;height:20px;border-radius:50%;border:2px solid rgba(255,255,255,.3);display:grid;place-content:center;transition:border-color .15s}
.gs-ts-card.is-selected .gs-ts-radio{border-color:#e06bff}
.gs-ts-card.is-selected .gs-ts-radio::after{content:"";width:10px;height:10px;border-radius:50%;background:linear-gradient(135deg,#e06bff,#b608c9)}
.gs-ts-main{min-width:0;display:flex;flex-direction:column;gap:3px}
.gs-ts-name{font-weight:700;font-size:.98rem;color:#fff;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.gs-ts-tag{display:inline-block;padding:2px 8px;border-radius:999px;font-size:.62rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;background:rgba(78,230,138,.12);border:1px solid rgba(78,230,138,.4);color:#4ee68a}
.gs-ts-desc{color:#8b98b0;font-size:.78rem;line-height:1.4;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.gs-ts-price{text-align:right;white-space:nowrap;font-weight:800;color:#fff;font-size:1.02rem}
.gs-ts-price small{display:block;color:#8b98b0;font-size:.7rem;font-weight:500}
.gs-ts-empty,.gs-ts-status{padding:16px;border-radius:14px;border:1px dashed rgba(255,255,255,.12);color:#8b98b0;font-size:.85rem;text-align:center}
.gs-ts-foot{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:18px 30px 24px;border-top:1px solid rgba(255,255,255,.07);background:rgba(5,7,10,.35)}
.gs-ts-summary{display:flex;flex-wrap:wrap;gap:8px;align-items:center;color:#9aa6bd;font-size:.85rem;min-width:0}
.gs-ts-chip{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:rgba(182,8,201,.14);border:1px solid rgba(182,8,201,.45);color:#fff;font-weight:700;font-size:.8rem}
.gs-ts-chip b{color:#e9b8ff;font-weight:800}
.gs-ts-go{padding:14px 26px;border-radius:14px;border:0;background:linear-gradient(135deg,#b608c9,#7e058a);color:#fff;font-weight:800;font-size:.8rem;letter-spacing:.1em;text-transform:uppercase;cursor:pointer;box-shadow:0 10px 26px -10px rgba(182,8,201,.8);transition:opacity .15s,transform .15s}
.gs-ts-go:hover:not([disabled]){transform:translateY(-1px)}
.gs-ts-go[disabled]{opacity:.4;cursor:not-allowed;box-shadow:none}
.gs-ts-msg{flex:1 1 100%;color:#fcd34d;font-size:.82rem}
.gs-ts-msg:empty{display:none}
@media (max-width:760px){.gs-ts-body{grid-template-columns:1fr}.gs-ts-head,.gs-ts-body,.gs-ts-foot{padding-left:18px;padding-right:18px}.gs-ts-go{width:100%}}
</style>
<script id="gs-twoset-js">
(function () {
    var CFG = <?php echo wp_json_encode( $cfg ); ?>;
    var T = CFG.i18n, modal = null, state = null;
    function el(tag, cls, text) { var e = document.createElement(tag); if (cls) { e.className = cls; } if (text !== undefined && text !== null) { e.textContent = text; } return e; }
    function post(action, data) {
        var fd = new FormData(); fd.append('action', action); fd.append('nonce', CFG.nonce);
        Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(CFG.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
            if (!j || !j.success) { throw new Error((j && j.data && j.data.message) || T.error); }
            return j.data || {};
        });
    }
    function splitPrice(label) {
        var m = String(label || '').match(/^(.*?\d[\d.,]*)\s+(.+)$/);
        return m ? { amount: m[1].replace(/\s+/g, ''), per: m[2] } : { amount: String(label || ''), per: '' };
    }
    function close() { if (modal) { modal.classList.remove('is-open'); document.body.style.overflow = ''; } }
    function build() {
        modal = el('div', 'gs-ts-modal'); modal.setAttribute('role', 'dialog'); modal.setAttribute('aria-modal', 'true');
        var bd = el('div', 'gs-ts-backdrop'); bd.addEventListener('click', close);
        var dlg = el('div', 'gs-ts-dialog');
        var head = el('div', 'gs-ts-head'); var h = el('h2'); var p = el('p');
        var x = el('button', 'gs-ts-x', '×'); x.type = 'button'; x.setAttribute('aria-label', T.close); x.addEventListener('click', close);
        head.appendChild(h); head.appendChild(p); head.appendChild(x);
        var body = el('div', 'gs-ts-body');
        var foot = el('div', 'gs-ts-foot'); var sum = el('div', 'gs-ts-summary'); var go = el('button', 'gs-ts-go', T.checkout); go.type = 'button';
        var msg = el('div', 'gs-ts-msg'); msg.setAttribute('aria-live', 'polite');
        foot.appendChild(sum); foot.appendChild(go); foot.appendChild(msg);
        dlg.appendChild(head); dlg.appendChild(body); dlg.appendChild(foot);
        modal.appendChild(bd); modal.appendChild(dlg); document.body.appendChild(modal);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('is-open')) { close(); } });
        go.addEventListener('click', checkout);
        modal._h = h; modal._p = p; modal._body = body; modal._sum = sum; modal._go = go; modal._msg = msg;
    }
    function changed() {
        var out = [];
        Object.keys(state.sel).forEach(function (k) { if (state.sel[k] && state.sel[k] !== state.cur[k]) { out.push(state.sel[k]); } });
        return out;
    }
    function renderSummary() {
        var sum = modal._sum; sum.innerHTML = '';
        var ids = changed();
        if (!ids.length) { sum.appendChild(el('span', '', Object.keys(state.cur).some(function (k) { return state.cur[k]; }) ? T.keep : T.pick)); }
        ids.forEach(function (id) {
            var p = state.byId[id]; var pr = splitPrice(p.price_label);
            var chip = el('span', 'gs-ts-chip', p.name + ' '); var b = el('b', '', pr.amount + (pr.per ? ' ' + pr.per : '')); chip.appendChild(b); sum.appendChild(chip);
        });
        modal._go.disabled = !ids.length;
    }
    function renderSets(plans) {
        var setCfg = CFG.sets[state.type]; var body = modal._body; body.innerHTML = '';
        var kinds = Object.keys(setCfg.kinds); state.sel = {}; state.cur = {}; state.byId = {};
        kinds.forEach(function (k, i) {
            var list = plans.filter(function (p) { return (p.kind || kinds[0]) === k; });
            var cur = list.filter(function (p) { return p.is_current; })[0];
            state.cur[k] = cur ? String(cur.id) : ''; state.sel[k] = state.cur[k];
            var kc = setCfg.kinds[k]; var col = el('section', 'gs-ts-set');
            var sh = el('div', 'gs-ts-set__head'); var ic = el('span', 'gs-ts-set__icon'); var ii = el('span', 'dashicons ' + kc.icon); ic.appendChild(ii);
            var tx = el('div'); tx.appendChild(el('span', 'gs-ts-set__step', T.step.replace('%d', i + 1))); tx.appendChild(el('span', 'gs-ts-set__title', kc.label)); tx.appendChild(el('span', 'gs-ts-set__hint', kc.hint));
            sh.appendChild(ic); sh.appendChild(tx); col.appendChild(sh);
            var ul = el('div', 'gs-ts-list'); ul.setAttribute('role', 'radiogroup'); ul.setAttribute('aria-label', kc.label);
            if (!list.length) { ul.appendChild(el('div', 'gs-ts-empty', T.none)); }
            list.forEach(function (p) {
                state.byId[String(p.id)] = p;
                var c = el('button', 'gs-ts-card'); c.type = 'button'; c.setAttribute('role', 'radio'); c.dataset.id = String(p.id); c.dataset.kind = k;
                if (p.is_current) { c.classList.add('is-current'); }
                var r = el('span', 'gs-ts-radio'); var m = el('span', 'gs-ts-main'); var n = el('span', 'gs-ts-name', p.name || ('Plan #' + p.id));
                if (p.is_current) { n.appendChild(el('span', 'gs-ts-tag', T.current)); }
                m.appendChild(n); if (p.description) { m.appendChild(el('span', 'gs-ts-desc', p.description)); }
                var pr = splitPrice(p.price_label); var pe = el('span', 'gs-ts-price', pr.amount); if (pr.per) { pe.appendChild(el('small', '', pr.per)); }
                c.appendChild(r); c.appendChild(m); c.appendChild(pe);
                c.addEventListener('click', function () {
                    state.sel[k] = state.sel[k] === String(p.id) && !p.is_current ? state.cur[k] : String(p.id);
                    paint();
                });
                ul.appendChild(c);
            });
            col.appendChild(ul); body.appendChild(col);
        });
        paint();
    }
    function paint() {
        modal._body.querySelectorAll('.gs-ts-card').forEach(function (c) {
            var on = state.sel[c.dataset.kind] === c.dataset.id; c.classList.toggle('is-selected', on); c.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        renderSummary();
    }
    function checkout() {
        var ids = changed(); if (!ids.length) { return; }
        var go = modal._go; go.disabled = true; go.textContent = T.working; modal._msg.textContent = '';
        // Open the window now (in the click) so pop-up blockers allow it, then point it at the checkout.
        var w = 760, h = 820, win = window.open('', 'gs_plan_checkout', 'width=' + w + ',height=' + h + ',left=' + Math.max(0, (screen.width - w) / 2) + ',top=' + Math.max(0, (screen.height - h) / 2) + ',scrollbars=yes,resizable=yes');
        post('gend_society_membership_change_plan', ids.length > 1 ? { plan_ids: ids.join(',') } : { plan_id: ids[0] }).then(function (d) {
            if (!d.checkout_url) { throw new Error(T.error); }
            if (!win || win.closed) { modal._msg.textContent = T.blocked; go.disabled = false; go.textContent = T.checkout; return; }
            win.location.href = d.checkout_url; go.textContent = T.waiting;
            var t = setInterval(function () {
                if (win.closed) {
                    clearInterval(t);
                    post('gend_society_membership_refresh', {}).catch(function () {}).then(function () { window.location.reload(); });
                }
            }, 800);
        }).catch(function (e) {
            if (win && !win.closed) { win.close(); }
            modal._msg.textContent = e.message || T.error; go.disabled = false; go.textContent = T.checkout;
        });
    }
    function open(type) {
        if (!CFG.sets[type]) { return; }
        if (!modal) { build(); }
        state = { type: type }; var s = CFG.sets[type];
        // Brand: the last word of the title in italic ("Backup <em>plans</em>").
        var tWords = String(s.title || '').split(' '); var tLast = tWords.length > 1 ? tWords.pop() : '';
        modal._h.textContent = tWords.join(' ') + (tLast ? ' ' : '');
        if (tLast) { var tEm = document.createElement('em'); tEm.textContent = tLast; modal._h.appendChild(tEm); }
        modal._p.textContent = s.sub; modal._msg.textContent = '';
        modal._go.disabled = true; modal._go.textContent = T.checkout; modal._sum.innerHTML = '';
        modal._body.innerHTML = ''; modal._body.appendChild(el('div', 'gs-ts-status', T.loading));
        modal.classList.add('is-open'); document.body.style.overflow = 'hidden';
        post('gend_society_membership_plan_options', { resource: type }).then(function (d) {
            renderSets(Array.isArray(d.plans) ? d.plans : []);
        }).catch(function (e) { modal._body.innerHTML = ''; modal._body.appendChild(el('div', 'gs-ts-status', e.message || T.error)); });
    }
    document.addEventListener('click', function (e) {
        var b = e.target && e.target.closest ? e.target.closest('[data-gs-twoset]') : null;
        if (!b) { return; }
        e.preventDefault(); e.stopPropagation();
        open(b.getAttribute('data-gs-twoset'));
    }, true);
})();
</script>
        <?php
    }
}

if ( ! function_exists( 'gend_society_render_email_plan_card' ) ) {
    /**
     * The Email hosting card: the Backups card's markup and classes (.gs-bk-hero / .gs-bk-badge / .gs-bk-btn),
     * the same [data-gs-upgrade-open] popup and checkout, plus the two selection tiles and usage meters.
     * context 'dashboard' sits above Backups on the GenD Society dashboard (its stylesheet + popup are there);
     * context 'talk-flows' sits at the top of Talk Flows > Email and prints a copy of the card CSS and the
     * shared upgrade popup once per page.
     *
     * @param array $args context, view (gend_society_email_plan_view() result; default = computed).
     */
    function gend_society_render_email_plan_card( array $args = array() ): void {
        static $printed = array();
        $context = ( isset( $args['context'] ) && 'talk-flows' === $args['context'] ) ? 'talk-flows' : 'dashboard';
        $v       = isset( $args['view'] ) && is_array( $args['view'] ) ? $args['view'] : gend_society_email_plan_view();
        $cta     = is_array( $v['cta'] ) ? $v['cta'] : null;
        // A web app (and gend.me's page for one): the two-set picker popup instead of a trip to the memberships page.
        if ( $cta && function_exists( 'gend_society_twoset_picker_enabled' ) && gend_society_twoset_picker_enabled() ) {
            $cta = array( 'type' => 'twoset' );
            gend_society_twoset_picker_assets();
        }
        $attrs   = '';
        if ( $cta && 'upgrade' === $cta['type'] ) {
            foreach ( (array) $cta['attrs'] as $k => $val ) {
                if ( preg_match( '/^data-[a-z-]+$/', (string) $k ) ) {
                    $attrs .= ' ' . $k . '="' . esc_attr( $val ) . '"';
                }
            }
        }

        if ( empty( $printed['css'] ) ) {
            $printed['css'] = true;
            ?>
<style id="gs-em-plan-css">
.gs-em-hero a.gs-bk-btn { box-sizing: border-box; color: #e6edf7; }
.gs-em-hero a.gs-bk-btn:hover, .gs-em-hero a.gs-bk-btn:focus { color: #fff; }
.gs-bk-hero.gs-em-hero { padding: 22px 26px; gap: 16px 24px; align-items: center; }
.gs-em-hero .gs-bk-badge { margin-bottom: 10px; }
.gs-em-hero .gs-bk-title { margin-bottom: 4px; }
.gs-em-hero .gs-bk-sub { max-width: 620px; }
.gs-em-hero .gs-bk-actions { gap: 8px; }
.gs-em-sels { position: relative; z-index: 1; flex: 1 1 100%; display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px 14px; }
.gs-em-col { display: flex; flex-direction: column; gap: 9px; min-width: 0; }
.gs-em-col > .gs-em-sel { width: 100%; }
.gs-em-col > .gs-em-meter { padding: 0 4px; }
.gs-em-meter, .gs-em-meter__k, .gs-em-meter__v, .gs-em-meter__bar { display: block; box-sizing: border-box; }
.gs-em-sel > .gs-em-meter { align-self: stretch; margin: 7px 0 0 -30px; padding-top: 9px; border-top: 1px solid rgba(255,255,255,.07); }
.gs-em-sel:has(> .gs-em-meter) > .dashicons { top: 22px; margin-top: 0; }
.gs-em-sel { box-sizing: border-box; position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 3px; padding: 12px 14px 12px 44px; border-radius: 12px; background: rgba(11,14,20,.45); border: 1px solid rgba(255,255,255,.10); color: #e6edf7; font: inherit; text-align: left; text-decoration: none; cursor: default; transition: transform .18s ease, border-color .18s ease, background .18s ease, box-shadow .18s ease; }
button.gs-em-sel, a.gs-em-sel { cursor: pointer; }
button.gs-em-sel:hover, a.gs-em-sel:hover, button.gs-em-sel:focus-visible, a.gs-em-sel:focus-visible { transform: translateY(-2px); border-color: rgba(16,185,129,.55); background: rgba(16,185,129,.10); box-shadow: 0 10px 24px rgba(16,185,129,.16); color: #fff; outline: none; }
.gs-em-sel > .dashicons { position: absolute; left: 14px; top: 50%; margin-top: -9px; font-size: 18px; width: 18px; height: 18px; color: #6ee7b7; transition: transform .25s cubic-bezier(.2,.9,.3,1); }
button.gs-em-sel:hover > .dashicons, a.gs-em-sel:hover > .dashicons { transform: scale(1.15) rotate(-6deg); }
.gs-em-sel__k { color: rgba(226,232,240,.55); font-size: 0.66rem; text-transform: uppercase; letter-spacing: 0.08em; font-weight: 800; }
.gs-em-sel__v { color: #fff; font-size: 0.9rem; font-weight: 700; line-height: 1.3; }
.gs-em-sel.is-current { border-color: rgba(16,185,129,.45); }
.gs-em-sel.is-current::after { content: '\f147'; font-family: dashicons; position: absolute; top: 8px; right: 10px; font-size: 16px; color: #6ee7b7; }
.gs-em-meter__k { color: rgba(226,232,240,.55); font-size: 0.66rem; text-transform: uppercase; letter-spacing: 0.08em; font-weight: 800; }
.gs-em-meter__head { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
.gs-em-meter__v { color: #fff; font-size: 0.95rem; font-weight: 800; margin: 0 0 5px; white-space: nowrap; }
.gs-em-meter__v small { color: rgba(226,232,240,.6); font-weight: 600; font-size: 0.78rem; }
.gs-em-meter__bar { height: 6px; border-radius: 999px; background: rgba(255,255,255,.08); overflow: hidden; }
.gs-em-meter__bar > span { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, #10b981, #22d3ee); transition: width .9s cubic-bezier(.2,.9,.3,1); }
.gs-em-meter.is-over .gs-em-meter__bar > span { background: linear-gradient(90deg, #f59e0b, #ef4444); }
.gs-em-meter.is-over .gs-em-meter__v { color: #fcd34d; }
.gs-em-over { margin: 0; padding: 10px 12px; border-radius: 10px; background: rgba(245,158,11,.10); border: 1px solid rgba(245,158,11,.32); color: #fde68a; font-size: 0.8rem; line-height: 1.45; }
.gs-em-over__link { display: inline; margin: 0; padding: 0; border: 0; background: none; color: #7dd3fc; font: inherit; font-weight: 700; text-decoration: underline; cursor: pointer; }
.gs-em-over__link:hover, .gs-em-over__link:focus-visible { color: #fff; }
@media (max-width: 640px) { .gs-bk-hero.gs-em-hero { padding: 20px 18px; align-items: stretch; } .gs-em-hero > .gs-bk-main, .gs-em-hero > .gs-em-sels { flex: 0 0 auto; min-width: 0; } .gs-em-sels { grid-template-columns: 1fr; } }
@media (prefers-reduced-motion: reduce) { .gs-em-sel, .gs-em-sel > .dashicons, .gs-em-meter__bar > span { transition: none; } }
/* gend.me brand (2026-11-24): the same card on the web app dashboard and Talk Flows > Email. */
html body .gs-bk-hero.gs-em-hero { display: grid !important; grid-template-columns: minmax(0, 1fr) auto; align-items: start; gap: 18px 24px !important; padding: 24px 26px !important; border-radius: 20px !important; border: 1px solid rgba(255, 255, 255, .085) !important; background: radial-gradient(600px 200px at 100% 0%, rgba(182, 8, 201, .14), transparent 70%), #17191e !important; box-shadow: 0 30px 70px -36px rgba(0, 0, 0, .85) !important; color: #f2f4f7; font-family: var(--gs-font-body, Inter), "Segoe UI", system-ui, sans-serif; }
html body .gs-bk-hero.gs-em-hero::before, html body .gs-bk-hero.gs-em-hero::after { display: none !important; }
html body .gs-em-hero > .gs-em-sels { grid-column: 1 / -1; }
html body .gs-em-hero .gs-bk-main { display: flex !important; flex-wrap: wrap !important; align-items: center !important; gap: 6px 12px !important; min-width: 0; }
html body .gs-em-hero .gs-bk-main > .gs-bk-sub { flex: 1 1 100% !important; width: 100%; max-width: none !important; }
html body .gs-em-plan .gs-bk-hero.gs-em-hero h2.gs-bk-title, html body .gs-em-hero .gs-bk-title { order: 1; margin: 0 !important; padding: 0 !important; border: 0 !important; font-family: var(--gs-font-heading, "Playfair Display"), Georgia, serif !important; font-size: 1.55rem !important; font-weight: 700 !important; letter-spacing: -.01em !important; text-transform: none !important; color: #fff !important; background: none !important; -webkit-text-fill-color: #fff !important; }
html body .gs-em-hero .gs-bk-title::before { display: none !important; }
html body .gs-em-hero .gs-bk-badge { order: 2; margin: 0 !important; padding: 3px 10px !important; border-radius: 999px !important; font-family: var(--gs-font-mono, "JetBrains Mono"), ui-monospace, Menlo, monospace !important; font-size: .6rem !important; font-weight: 700 !important; letter-spacing: .18em !important; background: rgba(110, 193, 228, .08) !important; border: 1px solid rgba(110, 193, 228, .5) !important; color: #6ec1e4 !important; }
html body .gs-em-hero .gs-bk-badge.is-warn { background: rgba(245, 208, 138, .07) !important; border-color: rgba(245, 208, 138, .55) !important; color: #f5d08a !important; }
html body .gs-em-hero .gs-bk-badge .dashicons { display: none !important; }
html body .gs-em-hero .gs-bk-sub { order: 3; margin: 0 !important; max-width: 680px !important; color: #c9ced6 !important; font-size: .9rem !important; line-height: 1.55; }
html body .gs-em-hero .gs-bk-actions { display: flex !important; flex-direction: column; align-items: stretch; gap: 8px !important; min-width: 200px; }
html body .gs-em-hero .gs-bk-btn { display: inline-flex !important; align-items: center; justify-content: center; gap: 8px; min-height: 40px; padding: 8px 20px !important; border-radius: 999px !important; border: 1px solid rgba(255, 255, 255, .16) !important; background: rgba(255, 255, 255, .02) !important; color: #fff !important; font-family: inherit !important; font-size: .88rem !important; font-weight: 600 !important; letter-spacing: 0 !important; text-transform: none !important; text-decoration: none !important; box-shadow: none !important; }
html body .gs-em-hero .gs-bk-btn .dashicons { display: none !important; }
html body .gs-em-hero .gs-bk-btn--cta, html body .gs-em-hero .gs-upgrade-cta.gs-bk-btn { background: #b608c9 !important; border-color: #b608c9 !important; font-weight: 700 !important; box-shadow: 0 10px 28px -10px rgba(182, 8, 201, .85) !important; }
html body .gs-em-hero .gs-bk-btn--cta:hover { background: #c91ddc !important; border-color: #c91ddc !important; }
html body .gs-em-hero .gs-em-sel { border-radius: 14px !important; border: 1px solid rgba(255, 255, 255, .085) !important; background: rgba(255, 255, 255, .025) !important; box-shadow: none !important; }
html body .gs-em-hero .gs-em-sel > .dashicons { color: #e06bff !important; }
html body .gs-em-hero :is(.gs-em-sel__k, .gs-em-meter__k) { font-family: var(--gs-font-mono, "JetBrains Mono"), ui-monospace, Menlo, monospace !important; font-weight: 600 !important; letter-spacing: .16em !important; color: #8b929c !important; }
html body .gs-em-hero .gs-em-sel__v, html body .gs-em-hero .gs-em-meter__v { color: #fff !important; }
html body .gs-em-hero .gs-em-meter__bar { height: 5px !important; background: rgba(255, 255, 255, .08) !important; }
html body .gs-em-hero .gs-em-meter__bar > span { background: linear-gradient(90deg, #6ec1e4, #e06bff) !important; }
html body .gs-em-hero .gs-em-over__link, html body .gs-em-hero a:not(.gs-bk-btn) { color: #6ec1e4 !important; }
@media (max-width: 760px) { html body .gs-bk-hero.gs-em-hero { grid-template-columns: 1fr; padding: 20px 16px !important; } }
</style>
<script>
(function () {
    if (window.gsEmPlanInited) { return; }
    window.gsEmPlanInited = true;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function fmt(n, d) { return Number(n).toLocaleString(undefined, { minimumFractionDigits: d, maximumFractionDigits: d }); }
    function count(el) {
        var target = parseFloat(el.getAttribute('data-value')) || 0, d = parseInt(el.getAttribute('data-decimals'), 10) || 0, t0 = null;
        if (reduce || !target) { return; }
        function step(ts) {
            if (!t0) { t0 = ts; }
            var p = Math.min((ts - t0) / 900, 1);
            el.textContent = fmt(target * (1 - Math.pow(1 - p, 3)), d);
            if (p < 1) { requestAnimationFrame(step); }
        }
        requestAnimationFrame(step);
    }
    function play(card) {
        if (card.getAttribute('data-gs-em-played')) { return; }
        card.setAttribute('data-gs-em-played', '1');
        card.querySelectorAll('[data-gs-em-count]').forEach(count);
        if (reduce) { return; }
        var bars = card.querySelectorAll('[data-gs-em-bar]');
        bars.forEach(function (b) { b.style.transition = 'none'; b.style.width = '0%'; });
        void card.offsetWidth;
        requestAnimationFrame(function () { bars.forEach(function (b) { b.style.transition = ''; b.style.width = (parseFloat(b.getAttribute('data-pct')) || 0) + '%'; }); });
    }
    function init() {
        var cards = document.querySelectorAll('[data-gs-em-card]');
        if (!('IntersectionObserver' in window)) { cards.forEach(play); return; }
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) { if (e.isIntersecting && e.target.offsetParent !== null) { play(e.target); io.unobserve(e.target); } });
        }, { threshold: 0.2 });
        cards.forEach(function (c) { io.observe(c); });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
</script>
            <?php
        }
        if ( 'talk-flows' === $context && empty( $printed['bk_css'] ) ) {
            $printed['bk_css'] = true;
            // Copy of the Backups card rules in gend_society_render_membership_panel() (that stylesheet is only on
            // the dashboard) plus its entrance animation, so the card looks and moves the same in Talk Flows.
            ?>
<style id="gs-em-plan-bk-css">
.gs-bk-hero { position: relative; overflow: hidden; background: linear-gradient(135deg, rgba(16,185,129,0.16) 0%, rgba(34,211,238,0.12) 55%, rgba(11,14,20,0.5) 100%); border: 1px solid rgba(16,185,129,0.28); border-radius: 20px; padding: 28px 30px; display: flex; justify-content: space-between; align-items: flex-start; gap: 28px; flex-wrap: wrap; }
.gs-bk-hero::before { content: ''; position: absolute; inset: 0; background-image: radial-gradient(circle at 88% 8%, rgba(16,185,129,.20), transparent 55%), radial-gradient(circle at 6% 95%, rgba(34,211,238,.16), transparent 50%); pointer-events: none; }
.gs-bk-main { position: relative; z-index: 1; flex: 1 1 280px; min-width: 220px; }
.gs-bk-badge { position: relative; z-index: 1; display: inline-flex; align-items: center; gap: 6px; padding: 5px 14px; border-radius: 999px; background: rgba(16,185,129,.16); border: 1px solid rgba(16,185,129,.4); color: #6ee7b7; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 16px; }
.gs-bk-badge.is-warn { background: rgba(245,158,11,.16); border-color: rgba(245,158,11,.4); color: #fcd34d; }
.gs-bk-badge.is-neutral { background: rgba(148,163,184,.14); border-color: rgba(148,163,184,.35); color: #cbd5e1; }
.gs-bk-badge .dashicons { font-size: 14px; width: 14px; height: 14px; }
.gs-bk-title { margin: 0 0 6px; font-size: 1.55rem; line-height: 1.35; padding-bottom: 2px; font-weight: 900; letter-spacing: -0.01em; background: linear-gradient(90deg, #fff, #6ee7b7); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
.gs-bk-sub { margin: 0; color: rgba(226,232,240,.65); font-size: 0.9rem; max-width: 460px; }
.gs-bk-actions { position: relative; z-index: 1; display: flex; flex-direction: column; gap: 10px; flex-shrink: 0; width: 210px; }
.gs-bk-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; width: 100%; padding: 10px 18px; border-radius: 10px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #e6edf7; font-size: 0.8rem; font-weight: 700; cursor: pointer; text-decoration: none; transition: background .18s ease, border-color .18s ease, transform .18s ease; }
.gs-bk-btn .dashicons { font-size: 15px; width: 15px; height: 15px; }
.gs-bk-btn:hover { background: rgba(255,255,255,0.12); border-color: rgba(255,255,255,.28); transform: translateY(-1px); color: #fff; }
.gs-bk-btn:disabled { opacity: 0.5; cursor: not-allowed; }
.gs-bk-btn:disabled:hover { background: rgba(255,255,255,0.06); border-color: rgba(255,255,255,0.14); transform: none; color: #e6edf7; }
.gs-bk-btn--cta { background: linear-gradient(135deg, #22d3ee, #7dd3fc); color: #0b0e14 !important; border: none; text-transform: uppercase; letter-spacing: 0.05em; box-shadow: 0 8px 22px rgba(34,211,238,.32); }
.gs-bk-btn--cta:hover { filter: brightness(1.08); transform: translateY(-2px); box-shadow: 0 10px 26px rgba(34,211,238,.4); }
@media (max-width: 640px) { .gs-bk-hero { padding: 22px 20px; flex-direction: column; } .gs-bk-actions { width: 100%; } }
@keyframes gs-em-rise { from { opacity: 0; transform: translateY(12px); filter: blur(2px); } to { opacity: 1; transform: none; filter: none; } }
.gs-em-plan--talk-flows { margin: 0 0 22px; }
.gs-em-plan--talk-flows .gs-bk-hero h2.gs-bk-title { margin: 0 0 6px; font-size: 1.55rem; line-height: 1.35; letter-spacing: -0.01em; text-transform: none; }
.gs-em-plan--talk-flows .gs-bk-hero { animation: gs-em-rise 0.55s cubic-bezier(0.2, 0.9, 0.3, 1) 0.04s both; }
.gs-em-plan--talk-flows .gs-bk-main > * { animation: gs-em-rise 0.5s cubic-bezier(0.2, 0.9, 0.3, 1) both; }
.gs-em-plan--talk-flows .gs-bk-main > *:nth-child(2) { animation-delay: 0.10s; }
.gs-em-plan--talk-flows .gs-bk-main > *:nth-child(3) { animation-delay: 0.16s; }
.gs-em-plan--talk-flows .gs-bk-main > *:nth-child(4) { animation-delay: 0.22s; }
.gs-em-plan--talk-flows .gs-bk-main > *:nth-child(n+5) { animation-delay: 0.28s; }
.gs-em-plan--talk-flows .gs-em-sels { animation: gs-em-rise 0.5s cubic-bezier(0.2, 0.9, 0.3, 1) 0.22s both; }
@media (prefers-reduced-motion: reduce) { .gs-em-plan--talk-flows .gs-bk-hero, .gs-em-plan--talk-flows .gs-bk-main > *, .gs-em-plan--talk-flows .gs-em-sels { animation: none; } }
</style>
            <?php
        }
        if ( 'talk-flows' === $context && $cta && 'upgrade' === $cta['type'] && empty( $printed['modal'] ) && function_exists( 'gend_society_hosting_render_upgrade_modal' ) ) {
            $printed['modal'] = true;
            gend_society_hosting_render_upgrade_modal( false );
        }

        $tile_open = function ( $kind, $cur ) use ( $cta, $attrs ) {
            $cls = 'gs-em-sel' . ( $cur ? ' is-current' : '' );
            if ( $cta && 'upgrade' === $cta['type'] ) {
                return '<button type="button" class="' . esc_attr( $cls ) . '" data-gs-em-kind="' . esc_attr( $kind ) . '" data-gs-upgrade-open data-resource="emails" data-resource-label="' . esc_attr__( 'Email hosting', 'gend-society' ) . '"' . $attrs . '>';
            }
            if ( $cta && 'twoset' === $cta['type'] ) {
                return '<button type="button" class="' . esc_attr( $cls ) . '" data-gs-em-kind="' . esc_attr( $kind ) . '" data-gs-twoset="emails">';
            }
            if ( $cta && 'popup' === $cta['type'] ) {
                return '<a class="' . esc_attr( $cls ) . '" data-gs-em-kind="' . esc_attr( $kind ) . '" data-gs-popup href="' . esc_url( $cta['url'] ) . '" target="_blank" rel="opener">';
            }
            return '<div class="' . esc_attr( $cls ) . '" data-gs-em-kind="' . esc_attr( $kind ) . '">';
        };
        $tile_close = ( $cta && in_array( $cta['type'], array( 'upgrade', 'twoset' ), true ) ) ? '</button>' : ( ( $cta && 'popup' === $cta['type'] ) ? '</a>' : '</div>' );
        // Over-quota note link: the same picker as the plan button (kept outside the tile, which is itself a button).
        $note_cta   = '';
        $note_label = esc_html__( 'Choose a plan', 'gend-society' );
        if ( $cta && 'upgrade' === $cta['type'] ) {
            $note_cta = ' <button type="button" class="gs-em-over__link" data-gs-upgrade-open data-resource="emails" data-resource-label="' . esc_attr__( 'Email hosting', 'gend-society' ) . '"' . $attrs . '>' . $note_label . '</button>';
        } elseif ( $cta && 'twoset' === $cta['type'] ) {
            $note_cta = ' <button type="button" class="gs-em-over__link" data-gs-twoset="emails">' . $note_label . '</button>';
        } elseif ( $cta && 'popup' === $cta['type'] ) {
            $note_cta = ' <a class="gs-em-over__link" data-gs-popup href="' . esc_url( $cta['url'] ) . '" target="_blank" rel="opener">' . $note_label . '</a>';
        }
        ?>
<?php if ( 'talk-flows' === $context ) : ?>
<div class="gs-em-plan gs-em-plan--talk-flows">
<?php else : ?>
<div class="gs-em-plan" style="margin-top: 28px; padding-top: 24px; border-top: 1px solid rgba(255,255,255,0.08);">
<?php endif; ?>
    <div class="gs-bk-hero gs-em-hero" data-gs-em-card data-gs-em-state="<?php echo esc_attr( $v['state'] ); ?>">
        <div class="gs-bk-main">
            <span class="gs-bk-badge<?php echo '' !== $v['badge_class'] ? ' ' . esc_attr( $v['badge_class'] ) : ''; ?>"><span class="dashicons dashicons-email-alt"></span><?php echo esc_html( $v['badge'] ); ?></span>
            <h2 class="gs-bk-title"><?php esc_html_e( 'Email hosting', 'gend-society' ); ?></h2>
            <p class="gs-bk-sub"><?php echo esc_html( $v['text'] ); ?></p>
        </div>
        <div class="gs-bk-actions">
<?php if ( $cta && 'upgrade' === $cta['type'] ) : ?>
            <button type="button" class="gs-bk-btn gs-bk-btn--cta gs-upgrade-cta" data-gs-upgrade-open data-resource="emails" data-resource-label="<?php esc_attr_e( 'Email hosting', 'gend-society' ); ?>"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above; every value esc_attr()'d. ?>><span class="dashicons dashicons-money-alt"></span><?php echo esc_html( $v['cta_label'] ); ?></button>
<?php elseif ( $cta && 'twoset' === $cta['type'] ) : ?>
            <button type="button" class="gs-bk-btn gs-bk-btn--cta" data-gs-twoset="emails"><span class="dashicons dashicons-money-alt"></span><?php echo esc_html( $v['cta_label'] ); ?></button>
<?php elseif ( $cta && 'popup' === $cta['type'] ) : ?>
            <a class="gs-bk-btn gs-bk-btn--cta" data-gs-popup href="<?php echo esc_url( $cta['url'] ); ?>" target="_blank" rel="opener"><span class="dashicons dashicons-money-alt"></span><?php echo esc_html( $v['cta_label'] ); ?></a>
<?php endif; ?>
<?php if ( '' !== $v['learn_url'] ) : ?>
            <a class="gs-bk-btn" href="<?php echo esc_url( $v['learn_url'] ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-external"></span><?php echo esc_html( $v['learn_label'] ); ?></a>
<?php endif; ?>
<?php if ( 'dashboard' === $context && '' !== $v['manage_url'] ) : ?>
            <a class="gs-bk-btn" href="<?php echo esc_url( $v['manage_url'] ); ?>"><span class="dashicons dashicons-email"></span><?php esc_html_e( 'Manage email', 'gend-society' ); ?></a>
<?php endif; ?>
        </div>
<?php
$em_kinds = array_keys( (array) $v['tiles'] );
foreach ( array_keys( (array) $v['meters'] ) as $em_k ) {
    if ( ! in_array( $em_k, $em_kinds, true ) ) {
        $em_kinds[] = $em_k;
    }
}
?>
<?php if ( ! empty( $em_kinds ) ) : ?>
        <div class="gs-em-sels">
<?php foreach ( $em_kinds as $kind ) : ?>
            <div class="gs-em-col" data-gs-em-col="<?php echo esc_attr( $kind ); ?>">
<?php
$em_meter = '';
if ( isset( $v['meters'][ $kind ] ) ) {
    $mt       = $v['meters'][ $kind ];
    $em_meter = '<span class="gs-em-meter' . ( ! empty( $mt['over'] ) ? ' is-over' : '' ) . '" data-gs-em-meter="' . esc_attr( $kind ) . '">'
        . '<span class="gs-em-meter__head"><span class="gs-em-meter__k">' . esc_html( $mt['label'] ) . '</span><span class="gs-em-meter__v"><span data-gs-em-count data-value="' . esc_attr( (string) $mt['value'] ) . '" data-decimals="' . (int) $mt['decimals'] . '">' . esc_html( number_format_i18n( $mt['value'], (int) $mt['decimals'] ) ) . '</span>' . ( ! empty( $mt['unit'] ) ? ' ' . esc_html( $mt['unit'] ) : '' ) . ' <small>' . esc_html( $mt['of'] ) . '</small></span></span>'
        . '<span class="gs-em-meter__bar"><span data-gs-em-bar data-pct="' . (int) $mt['pct'] . '" style="width: ' . (int) $mt['pct'] . '%;"></span></span>'
        . '</span>';
}
?>
<?php if ( isset( $v['tiles'][ $kind ] ) ) : $t = $v['tiles'][ $kind ]; ?>
                <?php echo $tile_open( $kind, ! empty( $t['is_current'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above; every value esc_attr()/esc_url()'d. ?><span class="dashicons <?php echo esc_attr( $t['icon'] ); ?>"></span><span class="gs-em-sel__k"><?php echo esc_html( $t['label'] ); ?></span><span class="gs-em-sel__v"><?php echo esc_html( $t['value'] ); ?></span><?php echo $em_meter; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above; every value esc_attr()/esc_html()'d or cast. ?><?php echo $tile_close; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literal closing tag. ?>

<?php elseif ( '' !== $em_meter ) : ?>
                <?php echo $em_meter; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above; every value esc_attr()/esc_html()'d or cast. ?>

<?php endif; ?>
<?php if ( ! empty( $v['meters'][ $kind ]['note'] ) ) : ?>
                <p class="gs-em-over" role="status"><?php echo esc_html( $v['meters'][ $kind ]['note'] ); ?><?php echo $note_cta; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above; every value esc_attr()/esc_url()/esc_html()'d. ?></p>
<?php endif; ?>
            </div>
<?php endforeach; ?>
        </div>
<?php endif; ?>
    </div>
</div>
        <?php
    }
}

if ( ! function_exists( 'gend_society_dashboard_standalone_invalidate' ) ) {
    /**
     * Drop the gas + backups caches (kept as the offline fallback) when the plan caches are invalidated
     * (Refresh, popup closed / plan changed signal, login).
     */
    function gend_society_dashboard_standalone_invalidate(): void {
        unset( $GLOBALS['gend_society_dashboard_routes'] );
        if ( function_exists( 'gend_society_plan_cache_expire' ) ) {
            gend_society_plan_cache_expire( GEND_SOCIETY_DASHBOARD_GAS_CACHE_OPTION, true );
            gend_society_plan_cache_expire( GEND_SOCIETY_DASHBOARD_BACKUPS_CACHE_OPTION, true );
        }
    }
    add_action( 'gend_society_plan_invalidated', 'gend_society_dashboard_standalone_invalidate' );
}

if ( ! function_exists( 'gend_society_dashboard_standalone_local_payload' ) ) {
    /**
     * The panel payload for a standalone install that has no gend.me membership data (not connected yet, or the
     * hub has not answered): this site's own title and URL only, so the same dashboard renders with its
     * "Connect to gend.me" states instead of the Site Administrators fallback. No request, no group.
     *
     * @return array
     */
    function gend_society_dashboard_standalone_local_payload(): array {
        return array(
            'install_id'     => (string) get_option( 'gend_society_install_id', '' ),
            'membership_id'  => 0,
            'membership_url' => '',
            'embed_url'      => '',
            'hub_url'        => '',
            'app_url'        => home_url( '/' ),
            'app_title'      => (string) get_bloginfo( 'name' ),
            'status'         => '',
            'status_label'   => '',
            'billing'        => array( 'amount' => 0, 'currency' => '', 'unit' => '', 'label' => '' ),
            'dates'          => array( 'created' => '', 'activated' => '', 'expires' => '', 'renews' => '' ),
            'migration'      => array( 'stage' => '', 'index' => 0, 'live' => false, 'steps' => array(), 'preview' => false, 'preview_url' => '', 'migrated_to' => '', 'migrated_at' => 0, 'domain_cutover' => false, 'delta' => array( 'available' => false, 'state' => 'idle' ) ),
            'dashboard_plan' => null,
            'hosting_plan'   => null,
            'customer'       => null,
            'group'          => null,
            'orders'         => array(),
            'backups'        => array(),
            'domains'        => array(),
            'cache_seconds'  => 0,
        );
    }
}

// ────────────────────────────────────────────────────────────────────────
// Container-side AJAX proxies → gend.me install-token REST endpoints
// ────────────────────────────────────────────────────────────────────────

/**
 * Proxy a POST or GET to gend.me with the local install_token. Used by
 * every gs_membership_* AJAX action so we don't expose the token to
 * the browser.
 *
 * @param string $path  Path under /wp-json/gdc-app-manager/v1/install/{install_id}/
 *                      e.g. "backups/now", "domains/add"
 * @param array  $body  Body params (POST). Empty for GET.
 * @param string $method "POST" or "GET"
 * @return array|\WP_Error
 */
function gend_society_remote_membership_call( string $path, array $body = array(), string $method = 'POST' ) {
    // gend.me's membership page: the web app's route in-process, as that app (the hub checks the owner).
    $hub_member = gend_society_hub_member_context();
    if ( $hub_member > 0 ) {
        return gdc_member_dashboard_inprocess_request( $hub_member, $method, $path, $body );
    }
    // Sub-site launched from gend.me/launch: the hub answers in-process (no token, no HTTP).
    if ( function_exists( 'gend_society_plan_launch_membership_id' ) && gend_society_plan_launch_membership_id() > 0 ) {
        return gdc_launch_inprocess_request( gend_society_plan_launch_membership_id(), $method, $path, $body );
    }
    // RUN-01: no gend.me request before the owner consented (always true on hub/container).
    if ( function_exists( 'gend_society_remote_allowed' ) && ! gend_society_remote_allowed( 'membership' ) ) {
        return new WP_Error( 'not_consented', __( 'This site has not been connected to gend.me yet. Press Connect first.', 'gend-society' ) );
    }
    $install_id    = (string) get_option( 'gend_society_install_id', '' );
    $install_token = (string) get_option( 'gend_society_install_token', '' );
    $gend_base     = (string) get_option( 'gend_society_gend_base_url', '' );
    if ( $install_id === '' || $install_token === '' || $gend_base === '' ) {
        return new WP_Error( 'not_paired', __( 'This install is not paired with gend.me. Sign in via OAuth first.', 'gend-society' ) );
    }
    $endpoint = trailingslashit( $gend_base ) . 'wp-json/gdc-app-manager/v1/install/' . rawurlencode( $install_id ) . '/' . ltrim( $path, '/' );

    $args = array(
        'timeout' => 20,
        'headers' => array(
            'Authorization' => 'Bearer ' . $install_token,
            'Accept'        => 'application/json',
        ),
    );
    if ( $method === 'POST' ) {
        $args['headers']['Content-Type'] = 'application/json';
        $args['body']                    = wp_json_encode( $body );
        $resp = wp_remote_post( $endpoint, $args );
    } else {
        // $body was previously silently dropped for GET calls - every
        // existing caller passes an empty array, so this is a no-op for
        // them and only takes effect for a caller that actually needs a
        // query param (e.g. membership/plan-options?resource=server).
        $resp = wp_remote_get( $body ? add_query_arg( $body, $endpoint ) : $endpoint, $args );
    }
    if ( is_wp_error( $resp ) ) return $resp;

    $raw   = (string) wp_remote_retrieve_body( $resp );
    $clean = trim( str_replace( "\xEF\xBB\xBF", '', $raw ) );
    $data  = json_decode( $clean, true );
    $code  = (int) wp_remote_retrieve_response_code( $resp );
    if ( $code < 200 || $code >= 300 ) {
        $msg = is_array( $data ) && ! empty( $data['message'] ) ? (string) $data['message'] : substr( $clean, 0, 200 );
        return new WP_Error( 'remote_' . $code, $msg, array( 'status' => $code ) );
    }
    return is_array( $data ) ? $data : array();
}

function gend_society_membership_ajax_authorize() {
    // gend.me's membership page: the member manages their own web app, not this site (no manage_options); every
    // call is then checked against the membership's owner by the hub (gdc_member_dashboard_inprocess_request()).
    if ( gend_society_hub_member_context() > 0 ) {
        if ( ! is_user_logged_in() || ! gend_society_hub_member_allowed( gend_society_hub_member_context() ) ) {
            wp_send_json_error( array( 'message' => __( 'Forbidden.', 'gend-society' ) ), 403 );
        }
        check_ajax_referer( 'gs_membership_action', 'nonce' );
        return;
    }
    if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => __( 'Forbidden.', 'gend-society' ) ), 403 );
    }
    check_ajax_referer( 'gs_membership_action', 'nonce' );
}

add_action( 'wp_ajax_gend_society_membership_backup_now', function () {
    gend_society_membership_ajax_authorize();
    $r = gend_society_remote_membership_call( 'backups/now' );
    if ( is_wp_error( $r ) ) wp_send_json_error( array( 'message' => $r->get_error_message() ) );
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_backup_restore', function () {
    gend_society_membership_ajax_authorize();
    $bid = isset( $_POST['backup_id'] ) ? (int) $_POST['backup_id'] : 0;
    if ( $bid <= 0 ) wp_send_json_error( array( 'message' => __( 'backup_id required.', 'gend-society' ) ) );
    $r = gend_society_remote_membership_call( 'backups/restore', array( 'backup_id' => $bid ) );
    if ( is_wp_error( $r ) ) wp_send_json_error( array( 'message' => $r->get_error_message() ) );
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_add', function () {
    gend_society_membership_ajax_authorize();
    $domain = isset( $_POST['domain'] ) ? strtolower( trim( wp_unslash( (string) $_POST['domain'] ) ) ) : '';
    if ( $domain === '' ) wp_send_json_error( array( 'message' => __( 'Domain required.', 'gend-society' ) ) );
    $r = gend_society_remote_membership_call( 'domains/add', array( 'domain' => $domain ) );
    if ( is_wp_error( $r ) ) wp_send_json_error( array( 'message' => $r->get_error_message() ) );
    gend_society_remote_membership_invalidate();
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_verify', function () {
    gend_society_membership_ajax_authorize();
    $domain = isset( $_POST['domain'] ) ? strtolower( trim( wp_unslash( (string) $_POST['domain'] ) ) ) : '';
    if ( $domain === '' ) wp_send_json_error( array( 'message' => __( 'Domain required.', 'gend-society' ) ) );
    $r = gend_society_remote_membership_call( 'domains/verify', array( 'domain' => $domain ) );
    if ( is_wp_error( $r ) ) wp_send_json_error( array( 'message' => $r->get_error_message() ) );
    gend_society_remote_membership_invalidate();
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_remove', function () {
    gend_society_membership_ajax_authorize();
    $domain = isset( $_POST['domain'] ) ? strtolower( trim( wp_unslash( (string) $_POST['domain'] ) ) ) : '';
    if ( $domain === '' ) wp_send_json_error( array( 'message' => __( 'Domain required.', 'gend-society' ) ) );
    $r = gend_society_remote_membership_call( 'domains/remove', array( 'domain' => $domain ) );
    if ( is_wp_error( $r ) ) wp_send_json_error( array( 'message' => $r->get_error_message() ) );
    gend_society_remote_membership_invalidate();
    wp_send_json_success( $r );
} );

// ─── Native (no-iframe) change-plan picker: list options + resolve the
// checkout URL for a switch. Both proxy to gend.me's install-token REST
// routes (gdc-self-hosted-handshake.php). Dashboard-group plans by
// default; an optional resource= (server/media/database/codebase/
// backups) switches to that hosting-group resource-upgrade type's
// plans instead - same hub endpoint, now hosting-aware (see
// gdc_self_hosted_rest_plan_options() on the hub). Replaces the old
// popup-window + embedded-iframe checkout, which blanked because a
// cross-origin iframe can't carry gend.me's session cookie.
add_action( 'wp_ajax_gend_society_membership_plan_options', function () {
    gend_society_membership_ajax_authorize();
    $resource = isset( $_POST['resource'] ) ? sanitize_key( wp_unslash( $_POST['resource'] ) ) : '';
    $params   = $resource !== '' ? array( 'resource' => $resource ) : array();
    $r = gend_society_remote_membership_call( 'membership/plan-options', $params, 'GET' );
    if ( is_wp_error( $r ) ) wp_send_json_error( array( 'message' => $r->get_error_message() ) );
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_change_plan', function () {
    gend_society_membership_ajax_authorize();
    // Two-set pickers (Emails, Backups) send plan_ids: one plan per set, checked out together on gend.me.
    $plan_ids = isset( $_POST['plan_ids'] ) ? array_slice( array_values( array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( (string) $_POST['plan_ids'] ) ) ) ) ) ), 0, 2 ) : array();
    $plan_id  = isset( $_POST['plan_id'] ) ? absint( $_POST['plan_id'] ) : 0;
    if ( ! $plan_id && ! $plan_ids ) wp_send_json_error( array( 'message' => __( 'Please select a plan.', 'gend-society' ) ) );
    $r = gend_society_remote_membership_call( 'membership/change-plan', $plan_ids ? array( 'plan_ids' => implode( ',', $plan_ids ) ) : array( 'plan_id' => $plan_id ), 'POST' );
    if ( is_wp_error( $r ) ) wp_send_json_error( array( 'message' => $r->get_error_message() ) );
    gend_society_remote_membership_invalidate();
    wp_send_json_success( $r );
} );

// ─── Phase 72-02: Connect-a-Domain wizard AJAX proxies ─────────────────
// Each handler wraps gs_remote_membership_call to the new hosting/domains/* REST
// routes from Phase 72-01. Error responses preserve code+status so wizard JS can
// distinguish e.g. 409 import_review_required from generic 500.

add_action( 'wp_ajax_gend_society_membership_domain_connect', function () {
    gend_society_membership_ajax_authorize();
    $domain = isset( $_POST['domain'] ) ? strtolower( trim( wp_unslash( (string) $_POST['domain'] ) ) ) : '';
    if ( $domain === '' ) {
        wp_send_json_error( array( 'message' => __( 'Domain required.', 'gend-society' ), 'code' => 'missing_domain' ), 400 );
    }
    $r = gend_society_remote_membership_call( 'hosting/domains/connect', array( 'host' => $domain ), 'POST' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    gend_society_remote_membership_invalidate();
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_import_records', function () {
    gend_society_membership_ajax_authorize();
    $zone_id = isset( $_POST['zone_id'] ) ? (int) $_POST['zone_id'] : 0;
    if ( $zone_id <= 0 ) {
        wp_send_json_error( array( 'message' => __( 'zone_id required.', 'gend-society' ), 'code' => 'missing_zone_id' ), 400 );
    }
    $r = gend_society_remote_membership_call( 'hosting/domains/' . $zone_id . '/import-records', array(), 'POST' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_records', function () {
    gend_society_membership_ajax_authorize();
    $zone_id = isset( $_POST['zone_id'] ) ? (int) $_POST['zone_id'] : 0;
    if ( $zone_id <= 0 ) {
        wp_send_json_error( array( 'message' => __( 'zone_id required.', 'gend-society' ), 'code' => 'missing_zone_id' ), 400 );
    }
    $r = gend_society_remote_membership_call( 'hosting/domains/' . $zone_id . '/records', array(), 'GET' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    // ── Phase 73-02 last_change enrichment ─────────────────────────────
    // Gated behind include_last_change=1 so the Phase 72 wizard's Step 2 records-list
    // call (which does NOT set this param) keeps receiving the bare-array shape it
    // expects. Only records-editor.js (73-02) sets include_last_change=1 and gets
    // the wrapped shape {records:[...], last_change:{...}|null}.
    if ( ! empty( $_POST['include_last_change'] ) && is_array( $r ) ) {
        global $wpdb;
        $audit_table = $wpdb->base_prefix . 'gend_domain_audit';
        $install_id  = (string) get_option( 'gend_society_install_id', '' );
        $zone_host   = isset( $_POST['zone_host'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['zone_host'] ) ) : '';
        $last_change = null;
        if ( $install_id !== '' && $zone_host !== '' ) {
            // Gend_Domain_Audit::ACTION_RECORD_CHANGED = 'record.changed' (73-01 SUMMARY).
            // Cross-tenant guard at SQL WHERE — install_id + host match in the SELECT itself,
            // defense in depth on top of Repository::get_zone_by_id IDOR check.
            $row = $wpdb->get_row( $wpdb->prepare(
                "SELECT id, action, before_json, after_json, created_at FROM {$audit_table}
                 WHERE install_id = %s AND host = %s AND action = %s
                 ORDER BY created_at DESC LIMIT 1",
                $install_id, $zone_host, 'record.changed'
            ), ARRAY_A );
            if ( is_array( $row ) ) {
                $after = json_decode( isset( $row['after_json'] ) ? (string) $row['after_json'] : '', true );
                $last_change = array(
                    'audit_id'   => (int) $row['id'],
                    'op'         => is_array( $after ) && isset( $after['op'] ) ? (string) $after['op'] : '',
                    'created_at' => isset( $row['created_at'] ) ? (string) $row['created_at'] : '',
                );
            }
        }
        $r = array(
            'records'     => $r,
            'last_change' => $last_change,
        );
    }
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_get_nameservers', function () {
    gend_society_membership_ajax_authorize();
    $zone_id = isset( $_POST['zone_id'] ) ? (int) $_POST['zone_id'] : 0;
    if ( $zone_id <= 0 ) {
        wp_send_json_error( array( 'message' => __( 'zone_id required.', 'gend-society' ), 'code' => 'missing_zone_id' ), 400 );
    }
    $r = gend_society_remote_membership_call( 'hosting/domains/' . $zone_id . '/nameservers', array(), 'GET' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        // CRITICAL: 409 import_review_required surfaces verbatim to wizard JS which jumps UI back to Step 2.
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_get_status', function () {
    gend_society_membership_ajax_authorize();
    $zone_id = isset( $_POST['zone_id'] ) ? (int) $_POST['zone_id'] : 0;
    if ( $zone_id <= 0 ) {
        wp_send_json_error( array( 'message' => __( 'zone_id required.', 'gend-society' ), 'code' => 'missing_zone_id' ), 400 );
    }
    $r = gend_society_remote_membership_call( 'hosting/domains/' . $zone_id . '/status', array(), 'GET' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_list', function () {
    gend_society_membership_ajax_authorize();
    $r = gend_society_remote_membership_call( 'hosting/domains', array(), 'GET' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

// ─── Phase 73-02: DNS records CRUD + Undo AJAX proxies ──────────────────
// Each handler mirrors the Phase 72 6-handler pattern verbatim (nonce → param
// sanitize → gs_remote_membership_call → WP_Error passthrough → success). Pipes
// to the 4 new REST routes from Phase 73-01 under gdc-app-manager/v1/install/{id}/
// hosting/domains/{zone_id}/records[/{record_id}[/{audit_id}]]. Force-bypass for
// destructive-edit 409s: delete uses ?force=true query param (DELETE bodies are
// unreliable); update accepts force in the body (some clients can't add query
// params on PUT).
//
// Error codes preserved verbatim so records-editor.js can switch on them:
//   validation_failed / proxied_not_supported / txt_too_long → 400
//   delete_mx_breaks_email / delete_apex_a_breaks_site       → 409 (force=true bypasses)
//   undo_unsupported_event                                    → 400
//   cf_auth_missing                                           → 401
//   cf_rate_limit                                             → 429
//   cf_network / cf_api_error                                 → 502
//   not_found                                                 → 404 (IDOR OR missing record/audit)

add_action( 'wp_ajax_gend_society_membership_domain_record_create', function () {
    gend_society_membership_ajax_authorize();
    $zone_id = isset( $_POST['zone_id'] ) ? (int) $_POST['zone_id'] : 0;
    if ( $zone_id <= 0 ) {
        wp_send_json_error( array( 'message' => __( 'zone_id required.', 'gend-society' ), 'code' => 'missing_zone_id' ), 400 );
    }
    $body = array(
        'type'    => isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['type'] ) ) : '',
        'name'    => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '',
        'content' => isset( $_POST['content'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['content'] ) ) : '',
        'ttl'     => isset( $_POST['ttl'] ) ? (int) $_POST['ttl'] : 1,
        'proxied' => ! empty( $_POST['proxied'] ),
    );
    if ( isset( $_POST['priority'] ) && $_POST['priority'] !== '' ) {
        $body['priority'] = (int) $_POST['priority'];
    }
    if ( isset( $_POST['data'] ) && is_array( $_POST['data'] ) ) {
        $body['data'] = array_map( 'sanitize_text_field', wp_unslash( $_POST['data'] ) );
    }
    $r = gend_society_remote_membership_call( 'hosting/domains/' . $zone_id . '/records', $body, 'POST' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_record_update', function () {
    gend_society_membership_ajax_authorize();
    $zone_id   = isset( $_POST['zone_id'] ) ? (int) $_POST['zone_id'] : 0;
    $record_id = isset( $_POST['record_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['record_id'] ) ) : '';
    if ( $zone_id <= 0 || $record_id === '' ) {
        wp_send_json_error( array( 'message' => __( 'zone_id or record_id missing.', 'gend-society' ), 'code' => 'missing_params' ), 400 );
    }
    $body = array(
        'type'    => isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['type'] ) ) : '',
        'name'    => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '',
        'content' => isset( $_POST['content'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['content'] ) ) : '',
        'ttl'     => isset( $_POST['ttl'] ) ? (int) $_POST['ttl'] : 1,
        'proxied' => ! empty( $_POST['proxied'] ),
    );
    if ( isset( $_POST['priority'] ) && $_POST['priority'] !== '' ) {
        $body['priority'] = (int) $_POST['priority'];
    }
    if ( isset( $_POST['data'] ) && is_array( $_POST['data'] ) ) {
        $body['data'] = array_map( 'sanitize_text_field', wp_unslash( $_POST['data'] ) );
    }
    if ( ! empty( $_POST['force'] ) ) {
        $body['force'] = true;
    }
    $r = gend_society_remote_membership_call( 'hosting/domains/' . $zone_id . '/records/' . rawurlencode( $record_id ), $body, 'PUT' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_record_delete', function () {
    gend_society_membership_ajax_authorize();
    $zone_id   = isset( $_POST['zone_id'] ) ? (int) $_POST['zone_id'] : 0;
    $record_id = isset( $_POST['record_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['record_id'] ) ) : '';
    if ( $zone_id <= 0 || $record_id === '' ) {
        wp_send_json_error( array( 'message' => __( 'zone_id or record_id missing.', 'gend-society' ), 'code' => 'missing_params' ), 400 );
    }
    // Delete uses query-param force=true (DELETE bodies are not universally serialized per 73-01 decision).
    $path = 'hosting/domains/' . $zone_id . '/records/' . rawurlencode( $record_id );
    if ( ! empty( $_POST['force'] ) ) {
        $path .= '?force=true';
    }
    $r = gend_society_remote_membership_call( $path, array(), 'DELETE' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_record_undo', function () {
    gend_society_membership_ajax_authorize();
    $zone_id  = isset( $_POST['zone_id'] ) ? (int) $_POST['zone_id'] : 0;
    $audit_id = isset( $_POST['audit_id'] ) ? (int) $_POST['audit_id'] : 0;
    if ( $zone_id <= 0 || $audit_id <= 0 ) {
        wp_send_json_error( array( 'message' => __( 'zone_id or audit_id missing.', 'gend-society' ), 'code' => 'missing_params' ), 400 );
    }
    $r = gend_society_remote_membership_call( 'hosting/domains/' . $zone_id . '/records/undo/' . $audit_id, array(), 'POST' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        // undo_unsupported_event (422 per Phase 73-01 error map — actual is 400 per 73-01 SUMMARY) surfaces verbatim so
        // JS can toast "Change cannot be undone" without retrying.
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

// ────────────────────────────────────────────────────────────────────────
// Phase 74-02: Point-to-App + SSL status + advanced SSL mode override.
// 3 new proxies that pipe to Phase 74-01 host-scoped REST routes:
//   POST /install/{install_id}/hosting/domains/{host}/point-to-app
//   GET  /install/{install_id}/hosting/domains/{host}/ssl-status
//   POST /install/{install_id}/hosting/domains/{host}/point-to-app  (with ssl_mode_only=1)
// NOTE: routes are HOST-scoped (verified against 74-01 SUMMARY cross-plan constants),
// hence the URL uses rawurlencode($host) — NOT $zone_id like Phase 73 record CRUD.
// gs_remote_membership_call signature: ($path, $body, $method) with install_id
// auto-injected from get_option('gs_install_id') inside the helper.
// ────────────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_gend_society_membership_domain_point_to_app', function () {
    gend_society_membership_ajax_authorize();
    $host  = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['host'] ) ) : '';
    $force = ! empty( $_POST['force'] );
    if ( $host === '' ) {
        wp_send_json_error( array( 'message' => __( 'host required.', 'gend-society' ), 'code' => 'missing_params' ), 400 );
    }
    $r = gend_society_remote_membership_call(
        'hosting/domains/' . rawurlencode( $host ) . '/point-to-app',
        array( 'force' => $force ),
        'POST'
    );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_ssl_status', function () {
    gend_society_membership_ajax_authorize();
    $host = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['host'] ) ) : '';
    if ( $host === '' ) {
        wp_send_json_error( array( 'message' => __( 'host required.', 'gend-society' ), 'code' => 'missing_params' ), 400 );
    }
    // GET — body is ignored by wp_remote_get; pass empty array().
    $r = gend_society_remote_membership_call( 'hosting/domains/' . rawurlencode( $host ) . '/ssl-status', array(), 'GET' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_ssl_mode_set', function () {
    gend_society_membership_ajax_authorize();
    $host  = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['host'] ) ) : '';
    $mode  = isset( $_POST['mode'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['mode'] ) ) : '';
    $force = ! empty( $_POST['force'] );
    $allowed = array( 'off', 'flexible', 'full', 'strict', 'origin_pull' );
    if ( ! in_array( $mode, $allowed, true ) ) {
        wp_send_json_error( array( 'message' => __( 'Invalid SSL mode.', 'gend-society' ), 'code' => 'invalid_mode' ), 400 );
    }
    if ( $host === '' ) {
        wp_send_json_error( array( 'message' => __( 'host required.', 'gend-society' ), 'code' => 'missing_params' ), 400 );
    }
    // Client-side Flexible SSL destructive-warning shim — front-of-door UX guard requiring force=true.
    // Server (74-01) does not yet honor this branch explicitly; this early-return guarantees the modal
    // fires even if the operator's Wave 1 backend build lands before the SSL-mode-only param handler.
    if ( $mode === 'flexible' && ! $force ) {
        wp_send_json_error( array(
            'code'    => 'flexible_ssl_destructive',
            'message' => __( 'Flexible SSL is plaintext to origin (MITM-able). Confirm with force=true to proceed.', 'gend-society' ),
        ), 409 );
    }
    // Route through 74-01's route_point_to_app handler with ssl_mode_only body param.
    // NOTE: 74-01 was not shipped with an explicit ssl_mode_only branch (per plan file interface note);
    // interim behavior — this becomes a full idempotent re-point (writes same apex A + wildcard CNAME +
    // sets requested SSL mode). Non-destructive because Phase 73 records are already the target values.
    // A future 74-01 patch can short-circuit on ssl_mode_only=true to skip the DNS writes.
    $body = array(
        'ssl_mode_only' => true,
        'mode'          => $mode,
        'force'         => $force,
    );
    $r = gend_society_remote_membership_call(
        'hosting/domains/' . rawurlencode( $host ) . '/point-to-app',
        $body,
        'POST'
    );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 500;
        wp_send_json_error( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), $status );
    }
    wp_send_json_success( $r );
} );

// ────────────────────────────────────────────────────────────────────────
// Phase 75-02: Email (MX) preset apply + list.
// 2 new proxies that pipe to Phase 75-01 host-scoped REST routes:
//   POST /install/{install_id}/hosting/domains/{host}/email-preset
//   GET  /install/{install_id}/hosting/domains/{host}/email-presets
// gs_remote_membership_call signature: ($path, $body, $method) with install_id
// auto-injected from get_option('gs_install_id') inside the helper.
// Forwards backend response verbatim (200 success, 400 preset_validation_failed,
// 409 spf_conflict_detected, 500 rolled_back — all pass-through so records-editor.js
// can render per-code UX).
// ────────────────────────────────────────────────────────────────────────

add_action( 'wp_ajax_gend_society_membership_domain_email_preset_apply', function () {
    gend_society_membership_ajax_authorize();

    $host = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['host'] ) ) : '';
    if ( $host === '' ) {
        wp_send_json_error( array( 'message' => __( 'host required.', 'gend-society' ), 'code' => 'missing_params' ), 400 );
    }

    $body = array(
        'preset' => isset( $_POST['preset'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['preset'] ) ) : '',
        'force'  => ! empty( $_POST['force'] ),
    );
    // Optional overrides — accept only known keys.
    foreach ( array( 'mx_host', 'dkim_selector', 'dkim_value', 'dmarc_policy' ) as $k ) {
        if ( isset( $_POST[ $k ] ) ) {
            $body[ $k ] = sanitize_text_field( wp_unslash( (string) $_POST[ $k ] ) );
        }
    }
    if ( isset( $_POST['spf_includes'] ) ) {
        $raw_spf = is_array( $_POST['spf_includes'] )
            ? wp_unslash( $_POST['spf_includes'] )
            : (array) json_decode( wp_unslash( (string) $_POST['spf_includes'] ), true );
        $body['spf_includes'] = array_values( array_filter( array_map( 'sanitize_text_field', (array) $raw_spf ) ) );
    }
    if ( isset( $_POST['spf_replace'] ) ) {
        $body['spf_replace'] = ! empty( $_POST['spf_replace'] );
    }

    $r = gend_society_remote_membership_call(
        'hosting/domains/' . rawurlencode( $host ) . '/email-preset',
        $body,
        'POST'
    );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 502;
        wp_send_json_error( array_merge( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), (array) $data ), $status );
    }
    wp_send_json_success( $r );
} );

add_action( 'wp_ajax_gend_society_membership_domain_email_preset_list', function () {
    gend_society_membership_ajax_authorize();
    $host = isset( $_POST['host'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['host'] ) ) : '';
    if ( $host === '' ) {
        wp_send_json_error( array( 'message' => __( 'host required.', 'gend-society' ), 'code' => 'missing_params' ), 400 );
    }
    $r = gend_society_remote_membership_call(
        'hosting/domains/' . rawurlencode( $host ) . '/email-presets',
        array(),
        'GET'
    );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 502;
        wp_send_json_error( array_merge( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), (array) $data ), $status );
    }
    wp_send_json_success( $r );
} );

// Real WooCommerce "Media Storage" tier catalog (size + price) for the
// gend-media-optimizer Media tab's Upgrade dropdown. Cached 1h (server-
// side, via the same option-cache shape gs_remote_membership_get_cached
// uses) since pricing/tiers change rarely — avoids a remote round trip
// on every Media tab page load.
add_action( 'wp_ajax_gend_society_get_media_storage_plans', function () {
    gend_society_membership_ajax_authorize();

    $cache_key     = 'gend_society_media_storage_plans_cache';
    $cache_expires = 'gend_society_media_storage_plans_cache_expires';
    $expires       = (int) get_option( $cache_expires, 0 );
    if ( $expires > time() ) {
        $cached = get_option( $cache_key, null );
        if ( is_array( $cached ) ) {
            wp_send_json_success( $cached );
        }
    }

    $r = gend_society_remote_membership_call( 'media-storage-plans', array(), 'GET' );
    if ( is_wp_error( $r ) ) {
        $data   = $r->get_error_data();
        $status = ( is_array( $data ) && isset( $data['status'] ) ) ? (int) $data['status'] : 502;
        // Fall back to a stale cache rather than a hard error, if we have one.
        $stale = get_option( $cache_key, null );
        if ( is_array( $stale ) ) {
            wp_send_json_success( $stale );
        }
        wp_send_json_error( array_merge( array( 'message' => $r->get_error_message(), 'code' => $r->get_error_code() ), (array) $data ), $status );
    }

    $ttl = isset( $r['cache_seconds'] ) ? max( 300, (int) $r['cache_seconds'] ) : HOUR_IN_SECONDS;
    update_option( $cache_key, $r, false );
    update_option( $cache_expires, time() + $ttl, false );
    wp_send_json_success( $r );
} );

// Refresh-cache hook — used after the plan-upgrade popup closes so
// the new plan appears immediately without waiting out the TTL.
add_action( 'wp_ajax_gend_society_membership_refresh', function () {
    gend_society_membership_ajax_authorize();
    gend_society_remote_membership_invalidate();
    $fresh = gend_society_remote_membership_get_cached();
    wp_send_json_success( array( 'data' => $fresh ) );
} );

// ────────────────────────────────────────────────────────────────────────
// Renderer
// ────────────────────────────────────────────────────────────────────────

/**
 * Render the unified membership panel. Accepts EITHER a remote payload
 * (from /install/{id}/membership) OR null — when null and a payload is
 * cached we use that, otherwise emit a friendly "not paired" message.
 *
 * @param array|null $payload Remote membership payload, or null to use cache.
 * @return string
 */
function gend_society_render_membership_panel( $payload = null ) {

    if ( ! is_array( $payload ) ) {
        $payload = gend_society_remote_membership_get_cached();
    }
    if ( ! is_array( $payload ) ) {
        return '<div class="notice notice-warning gs-membership-not-paired" style="padding:16px; background:rgba(255,255,255,0.04); border-radius:12px; color:var(--gs-muted);"><p>' .
            esc_html__( 'Membership data unavailable. Sign in with gend.me to load your plan details.', 'gend-society' ) .
            '</p></div>';
    }

    $hub_url        = isset( $payload['hub_url'] ) ? rtrim( (string) $payload['hub_url'], '/' ) . '/' : '';
    $membership_url = isset( $payload['membership_url'] ) ? (string) $payload['membership_url'] : '';
    // The panel is drawn on the member's own site, so its own address and name are the truth: the hub's copy is the
    // Ultimo site record, which for an outside migration keeps the source site's domain and title, and lags a domain
    // switch. The hub's values remain the fallback (e.g. a site whose name is empty).
    $local_title    = (string) get_bloginfo( 'name' );
    $app_url        = home_url( '/' );
    $app_title      = '' !== $local_title ? $local_title : ( isset( $payload['app_title'] ) ? (string) $payload['app_title'] : '' );
    if ( '' === $app_title ) {
        $app_title = (string) wp_parse_url( $app_url, PHP_URL_HOST );
    }

    $status         = isset( $payload['status'] ) ? (string) $payload['status'] : '';
    $status_label   = isset( $payload['status_label'] ) ? (string) $payload['status_label'] : ucfirst( $status );

    $billing        = isset( $payload['billing'] ) && is_array( $payload['billing'] ) ? $payload['billing'] : array();
    $dates          = isset( $payload['dates'] )   && is_array( $payload['dates'] )   ? $payload['dates']   : array();
    $migration      = isset( $payload['migration'] ) && is_array( $payload['migration'] ) ? $payload['migration'] : array();

    $dash_plan      = isset( $payload['dashboard_plan'] ) && is_array( $payload['dashboard_plan'] ) ? $payload['dashboard_plan'] : null;
    $host_plan      = isset( $payload['hosting_plan'] )   && is_array( $payload['hosting_plan'] )   ? $payload['hosting_plan']   : null;
    $customer       = isset( $payload['customer'] )       && is_array( $payload['customer'] )       ? $payload['customer']       : null;
    $group          = isset( $payload['group'] )          && is_array( $payload['group'] )          ? $payload['group']          : null;

    $orders         = isset( $payload['orders'] )  && is_array( $payload['orders'] )  ? $payload['orders']  : array();
    $backups        = isset( $payload['backups'] ) && is_array( $payload['backups'] ) ? $payload['backups'] : array();
    $domains        = isset( $payload['domains'] ) && is_array( $payload['domains'] ) ? $payload['domains'] : array();

    // Phase 109-29 (D28/D29/D32): standalone renders this same panel from install-token data. On hub/container every
    // $gs_sa* value is false/'' and each standalone branch below sits behind column-0 control lines, so their output
    // stays byte-identical.
    $gs_sa         = function_exists( 'gend_society_dashboard_is_standalone' ) && gend_society_dashboard_is_standalone();
    $gs_sa_paired  = $gs_sa && gend_society_dashboard_standalone_paired();
    $gs_sa_health  = ( $gs_sa_paired && function_exists( 'gend_society_connection_health_get' ) ) ? (string) gend_society_connection_health_get()['status'] : '';
    $gs_sa_revoked = 'unauthorized' === $gs_sa_health;
    $gs_launch     = function_exists( 'gend_society_plan_launch_membership_id' ) && gend_society_plan_launch_membership_id() > 0;
    $gs_sa_change  = ( ( $gs_sa_paired && ! $gs_sa_revoked || $gs_launch ) && function_exists( 'gend_society_plan_change_plan_url' ) ) ? gend_society_plan_change_plan_url( $payload ) : '';
    $gs_sa_inherit = ( $gs_sa && 'group' === ( $payload['plan_source'] ?? '' ) && is_array( $payload['inherited_from'] ?? null ) ) ? (string) ( $payload['inherited_from']['group_name'] ?? '' ) : '';
    $gs_sa_connect = $gs_sa_revoked ? __( 'Reconnect', 'gend-society' ) : ( $gs_sa_paired ? __( 'Manage connection', 'gend-society' ) : __( 'Connect to gend.me', 'gend-society' ) );
    // Phase 110-12 (M2): on a connected standalone install the header progress carries Start / Schedule / Cancel /
    // Retry (inc/migration-preflight.php); the friendly error goes in the status badge slot. Null elsewhere.
    $gs_sa_mig     = ( $gs_sa_paired && function_exists( 'gend_society_migration_view' ) ) ? gend_society_migration_view( $payload ) : null;
    if ( $gs_sa_mig && gend_society_migration_view_shows( $gs_sa_mig ) ) {
        gend_society_migration_poll_schedule();
    }

    ob_start();
    ?>
    <style>
        .gs-mship-card { background: rgba(11,14,20,0.6); border: 1px solid var(--gs-border, rgba(255,255,255,0.08)); border-radius: 16px; padding: 24px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); backdrop-filter: blur(20px); }
        .gs-mship-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; margin-bottom: 16px; }
        .gs-mship-title { display: flex; align-items: center; gap: 16px; }
        .gs-mship-title h2 { margin: 0; font-size: 1.5rem; font-weight: 800; color: #fff; text-transform: uppercase; letter-spacing: 0.04em; }
        .gs-mship-status-badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 12px; border-radius: 999px; background: rgba(0,180,80,0.15); border: 1px solid rgba(0,180,80,0.4); color: #4ee68a; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; }
        .gs-mship-open-app { display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; border-radius: 999px; background: linear-gradient(135deg, #00b450, #008c3a); color: #fff !important; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; text-decoration: none; box-shadow: 0 6px 16px -4px rgba(0,180,80,0.4); }
        .gs-mship-open-app:hover { transform: translateY(-1px); }
        .gs-mship-progress { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin: 16px 0 8px; padding: 16px 8px; background: rgba(255,255,255,0.02); border: 1px solid rgba(0,180,80,0.3); border-radius: 14px; }
        .gs-mship-step { display: flex; flex-direction: column; align-items: center; gap: 8px; position: relative; }
        .gs-mship-step::before { content: ''; position: absolute; top: 8px; left: 50%; right: -50%; height: 2px; background: rgba(255,255,255,0.06); z-index: 0; }
        .gs-mship-step:last-child::before { display: none; }
        .gs-mship-step.is-done::before { background: #00b450; }
        .gs-mship-step .dot { width: 16px; height: 16px; border-radius: 50%; background: rgba(255,255,255,0.1); border: 2px solid rgba(255,255,255,0.15); position: relative; z-index: 1; }
        .gs-mship-step.is-done .dot { background: #00b450; border-color: #00b450; box-shadow: 0 0 12px rgba(0,180,80,0.5); }
        .gs-mship-step .label { font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: var(--gs-muted); }
        .gs-mship-step.is-done .label { color: #4ee68a; }
        .gs-mship-grid { display: grid; grid-template-columns: 1fr; gap: 16px; margin-top: 24px; }
        .gs-mship-cell { background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.06); border-radius: 14px; padding: 18px; }
        .gs-mship-cell--group[style*="background-image"] { background-color: rgba(255,255,255,0.03); }
        .gs-mship-group-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
        .gs-mship-group-head h3 { margin: 0; }
        .gs-mship-cell--group h3 { display: inline-block; background: rgba(11,14,20,.72); color: #fff; padding: 5px 16px; border-radius: 999px; border: 1px solid rgba(255,255,255,.14); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); box-shadow: 0 2px 10px rgba(0,0,0,.35); }
        .gs-mship-hub-visit-btn { padding: 6px 14px; font-size: 0.72rem; white-space: nowrap; flex-shrink: 0; box-shadow: 0 2px 10px rgba(0,0,0,.35); }
        .gs-mship-plan-card--link { text-decoration: none; cursor: pointer; border-radius: 14px; transition: transform .15s ease, background .15s ease; }
        .gs-mship-plan-card--link:hover { transform: translateY(-2px); background: rgba(255,255,255,.05); }
        .gs-mship-plan-card--link:hover .gs-mship-plan-name { text-decoration: underline; }
        .gs-mship-cell h3 { margin: 0 0 12px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.1em; color: var(--gs-muted); text-align: center; }
        .gs-mship-row { display: flex; flex-direction: column; gap: 4px; margin-bottom: 12px; font-size: 0.85rem; }
        .gs-mship-row .label { font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--gs-muted); font-weight: 600; }
        .gs-mship-row .value { color: #fff; font-weight: 500; }
        .gs-mship-row .pill { display: inline-block; padding: 2px 10px; background: rgba(255,180,0,0.15); border: 1px solid rgba(255,180,0,0.35); color: #ffd166; border-radius: 999px; font-size: 0.7rem; font-weight: 700; text-transform: uppercase; }
        .gs-mship-plan-card { display: flex; flex-direction: column; align-items: center; gap: 12px; text-align: center; padding: 16px 8px; }
        .gs-mship-plan-img { width: 96px; height: 96px; border-radius: 16px; background: rgba(255,255,255,0.04); display: flex; align-items: center; justify-content: center; overflow: hidden; }
        .gs-mship-plan-img img { width: 100%; height: 100%; object-fit: cover; }
        .gs-mship-plan-img .dashicons { font-size: 48px; color: rgba(255,255,255,0.3); }
        .gs-mship-plan-name { color: #fff; font-weight: 700; font-size: 1rem; }
        .gs-mship-plan-price { color: #4eaaff; font-size: 0.9rem; font-weight: 600; }
        /* Dashboard Plan card — horizontal layout on desktop (image left,
           name/price stacked to the right), stays centered/stacked on
           narrower screens where a row would feel cramped. */
        .gs-mship-plan-card--dashboard .gs-mship-plan-text { display: flex; flex-direction: column; gap: 4px; }
        @media (min-width: 821px) {
            .gs-mship-plan-card--dashboard { flex-direction: row; text-align: left; justify-content: flex-start; }
            .gs-mship-plan-card--dashboard .gs-mship-plan-img { flex-shrink: 0; }
        }
        /* Status / Dashboard Plan — 2 equal columns on desktop, stacked on
           narrower screens (Membership title removed, so these sit right
           at the top of the cell). */
        .gs-mship-status-plan-row { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; align-items: start; }
        @media (max-width: 820px) { .gs-mship-status-plan-row { grid-template-columns: 1fr; } }
        /* Gas Used — History / Connected Devices popups. Same dark-glass
           dialog language as the Upgrade popup (gs_hosting_render_storage_resource_cards()
           in dashboard-hosting.php) so this reads as the same design system. */
        .gs-gas-modal { position: fixed; inset: 0; z-index: 999999; display: none; align-items: center; justify-content: center; padding: 24px; }
        .gs-gas-modal.is-open { display: flex; }
        .gs-gas-modal__overlay { position: absolute; inset: 0; background: rgba(2, 6, 23, .78); backdrop-filter: blur(18px) saturate(160%); -webkit-backdrop-filter: blur(18px) saturate(160%); }
        .gs-gas-modal__dialog { position: relative; width: 100%; max-width: 720px; max-height: 84vh; background: linear-gradient(160deg, rgba(15,23,42,.97), rgba(15,23,42,.90)); border: 1px solid rgba(125, 211, 252, .28); border-radius: 20px; box-shadow: 0 40px 80px rgba(0,0,0,.6); display: flex; flex-direction: column; overflow: hidden; }
        .gs-gas-modal__header { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 18px 22px; border-bottom: 1px solid rgba(255,255,255,0.08); flex-shrink: 0; }
        .gs-gas-modal__header h3 { margin: 0; color: #f8fafc; font-size: 1.1rem; display: flex; align-items: center; gap: 10px; }
        .gs-gas-modal__close { background: none; border: 0; color: #e6edf7; font-size: 22px; cursor: pointer; line-height: 1; padding: 0 4px; }
        .gs-gas-modal__close:hover { color: #fff; }
        .gs-gas-modal__body { padding: 20px 22px; overflow-y: auto; flex: 1 1 auto; min-height: 0; }
        .gs-gas-history-filters { display: flex; gap: 8px; margin-bottom: 14px; }
        .gs-gas-filter { background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); color: #cbd5f5; border-radius: 999px; padding: 6px 16px; font-size: 0.8rem; font-weight: 600; cursor: pointer; }
        .gs-gas-filter.is-active { background: rgba(78,170,255,0.18); border-color: rgba(78,170,255,0.4); color: #4eaaff; }
        .gs-gas-devices-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin-bottom: 18px; }
        .gs-gas-devices-stat { background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08); border-radius: 12px; padding: 14px 16px; }
        .gs-gas-devices-stat .k { color: var(--gs-muted, #94a3b8); font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.06em; }
        .gs-gas-devices-stat .v { color: #fff; font-size: 1.15rem; font-weight: 700; margin-top: 4px; }
        .gs-gas-devices-stat .hint { color: var(--gs-muted, #94a3b8); font-size: 0.72rem; margin-top: 2px; }
        .gs-gas-device-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; margin-bottom: 8px; }
        .gs-gas-device-name { color: #fff; font-weight: 700; font-size: 0.92rem; }
        .gs-gas-device-meta { color: var(--gs-muted, #94a3b8); font-size: 0.78rem; margin-top: 2px; }
        /* Blockchain Compute Gas — bespoke "crypto ledger" hero, matching
           the real Compute Gas sub-tab's own gradient/glow visual language
           (.gs-compute-gas__hero, dashboard-hosting.php) rather than the
           plain shared analytics-hero used by Media/Codebase/Tables/Backups. */
        .gs-bcg-hero { position: relative; overflow: hidden; background: linear-gradient(135deg, rgba(78,170,255,0.16) 0%, rgba(168,85,247,0.14) 55%, rgba(11,14,20,0.5) 100%); border: 1px solid rgba(168,85,247,0.28); border-radius: 20px; padding: 28px 30px; }
        .gs-bcg-hero::before { content: ''; position: absolute; inset: 0; background-image: radial-gradient(circle at 88% 8%, rgba(168,85,247,.22), transparent 55%), radial-gradient(circle at 6% 95%, rgba(34,211,238,.16), transparent 50%); pointer-events: none; }
        .gs-bcg-badge { position: relative; z-index: 1; display: inline-flex; align-items: center; gap: 6px; padding: 5px 14px; border-radius: 999px; background: rgba(168,85,247,.16); border: 1px solid rgba(168,85,247,.4); color: #d8b4fe; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 16px; }
        .gs-bcg-badge .dashicons { font-size: 14px; width: 14px; height: 14px; }
        .gs-bcg-head { position: relative; z-index: 1; display: flex; justify-content: space-between; align-items: flex-start; gap: 18px; flex-wrap: wrap; margin-bottom: 24px; }
        .gs-bcg-title { margin: 0 0 6px; font-size: 1.55rem; line-height: 1.35; padding-bottom: 2px; font-weight: 900; letter-spacing: -0.01em; background: linear-gradient(90deg, #fff, #d8b4fe); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .gs-bcg-sub { margin: 0; color: rgba(226,232,240,.65); font-size: 0.9rem; max-width: 460px; }
        .gs-bcg-actions { display: flex; gap: 10px; flex-wrap: wrap; }
        .gs-bcg-btn { display: inline-flex; align-items: center; gap: 7px; padding: 10px 18px; border-radius: 10px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #e6edf7; font-size: 0.8rem; font-weight: 700; cursor: pointer; text-decoration: none; transition: background .18s ease, border-color .18s ease, transform .18s ease; }
        .gs-bcg-btn .dashicons { font-size: 15px; width: 15px; height: 15px; }
        .gs-bcg-btn:hover { background: rgba(255,255,255,0.12); border-color: rgba(255,255,255,.28); transform: translateY(-1px); color: #fff; }
        .gs-bcg-btn--cta { background: linear-gradient(135deg, #22d3ee, #7dd3fc); color: #0b0e14 !important; border: none; text-transform: uppercase; letter-spacing: 0.05em; box-shadow: 0 8px 22px rgba(34,211,238,.32); }
        .gs-bcg-btn--cta:hover { filter: brightness(1.08); transform: translateY(-2px); box-shadow: 0 10px 26px rgba(34,211,238,.4); }
        .gs-bcg-stats { position: relative; z-index: 1; display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 14px; }
        .gs-bcg-stat { position: relative; background: rgba(11,14,20,.55); border: 1px solid rgba(255,255,255,.08); border-radius: 14px; padding: 16px 18px 14px 20px; overflow: hidden; }
        .gs-bcg-stat::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 3px; background: var(--gs-bcg-accent, #4eaaff); }
        .gs-bcg-stat .icon { color: var(--gs-bcg-accent, #4eaaff); font-size: 18px; width: 18px; height: 18px; display: block; margin-bottom: 10px; }
        .gs-bcg-stat .k { color: rgba(226,232,240,.55); font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.07em; font-weight: 700; }
        .gs-bcg-stat .v { color: #fff; font-size: 1.3rem; font-weight: 800; margin-top: 5px; line-height: 1.25; }
        @media (max-width: 640px) { .gs-bcg-hero { padding: 22px 20px; } .gs-bcg-head { flex-direction: column; } }

        /* Backups — same bespoke hero treatment as Blockchain Compute Gas
           above (.gs-bcg-*), own accent (emerald/teal instead of purple/blue)
           and own class prefix so the two sections stay independently
           editable. */
        .gs-bk-hero { position: relative; overflow: hidden; background: linear-gradient(135deg, rgba(16,185,129,0.16) 0%, rgba(34,211,238,0.12) 55%, rgba(11,14,20,0.5) 100%); border: 1px solid rgba(16,185,129,0.28); border-radius: 20px; padding: 28px 30px; display: flex; justify-content: space-between; align-items: flex-start; gap: 28px; flex-wrap: wrap; }
        .gs-bk-hero::before { content: ''; position: absolute; inset: 0; background-image: radial-gradient(circle at 88% 8%, rgba(16,185,129,.20), transparent 55%), radial-gradient(circle at 6% 95%, rgba(34,211,238,.16), transparent 50%); pointer-events: none; }
        .gs-bk-main { position: relative; z-index: 1; flex: 1 1 280px; min-width: 220px; }
        .gs-bk-badge { position: relative; z-index: 1; display: inline-flex; align-items: center; gap: 6px; padding: 5px 14px; border-radius: 999px; background: rgba(16,185,129,.16); border: 1px solid rgba(16,185,129,.4); color: #6ee7b7; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; margin-bottom: 16px; }
        .gs-bk-badge.is-warn { background: rgba(245,158,11,.16); border-color: rgba(245,158,11,.4); color: #fcd34d; }
        .gs-bk-badge.is-neutral { background: rgba(148,163,184,.14); border-color: rgba(148,163,184,.35); color: #cbd5e1; }
        .gs-bk-badge .dashicons { font-size: 14px; width: 14px; height: 14px; }
        .gs-bk-title { margin: 0 0 6px; font-size: 1.55rem; line-height: 1.35; padding-bottom: 2px; font-weight: 900; letter-spacing: -0.01em; background: linear-gradient(90deg, #fff, #6ee7b7); -webkit-background-clip: text; -webkit-text-fill-color: transparent; }
        .gs-bk-sub { margin: 0; color: rgba(226,232,240,.65); font-size: 0.9rem; max-width: 460px; }
        .gs-bk-actions { position: relative; z-index: 1; display: flex; flex-direction: column; gap: 10px; flex-shrink: 0; width: 210px; }
        .gs-bk-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; width: 100%; padding: 10px 18px; border-radius: 10px; background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.14); color: #e6edf7; font-size: 0.8rem; font-weight: 700; cursor: pointer; text-decoration: none; transition: background .18s ease, border-color .18s ease, transform .18s ease; }
        .gs-bk-btn .dashicons { font-size: 15px; width: 15px; height: 15px; }
        .gs-bk-btn:hover { background: rgba(255,255,255,0.12); border-color: rgba(255,255,255,.28); transform: translateY(-1px); color: #fff; }
        .gs-bk-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .gs-bk-btn:disabled:hover { background: rgba(255,255,255,0.06); border-color: rgba(255,255,255,0.14); transform: none; color: #e6edf7; }
        .gs-bk-btn--cta { background: linear-gradient(135deg, #22d3ee, #7dd3fc); color: #0b0e14 !important; border: none; text-transform: uppercase; letter-spacing: 0.05em; box-shadow: 0 8px 22px rgba(34,211,238,.32); }
        .gs-bk-btn--cta:hover { filter: brightness(1.08); transform: translateY(-2px); box-shadow: 0 10px 26px rgba(34,211,238,.4); }
        @media (max-width: 640px) { .gs-bk-hero { padding: 22px 20px; flex-direction: column; } .gs-bk-actions { width: 100%; } }
        .gs-plan-picker { margin-top: 16px; }
        .gs-plan-picker__status { color: var(--gs-muted); font-size: 0.85rem; padding: 8px 2px; }
        .gs-plan-picker__grid { display: flex; flex-direction: column; gap: 10px; }
        /* Plan option cards: thumbnail | name + info + description | price + action. */
        .gs-plan-picker__card { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 14px; padding: 14px 16px; border-radius: 16px; background: linear-gradient(180deg, rgba(255,255,255,0.045), rgba(255,255,255,0.02)); border: 1px solid var(--gs-border, rgba(255,255,255,0.09)); cursor: pointer; text-align: left; width: 100%; color: #fff; font: inherit; transition: border-color .18s ease, background .18s ease, transform .18s ease, box-shadow .18s ease; }
        .gs-plan-picker__card:hover:not([disabled]), .gs-plan-picker__card:focus-visible { border-color: rgba(182,8,201,0.65); background: linear-gradient(180deg, rgba(182,8,201,0.12), rgba(182,8,201,0.04)); transform: translateY(-1px); box-shadow: 0 14px 30px -18px rgba(182,8,201,0.7); outline: none; }
        .gs-plan-picker__card[disabled] { cursor: default; }
        .gs-plan-picker__card.is-busy { opacity: 0.55; cursor: wait; }
        .gs-plan-picker__card.is-current { border-color: rgba(78,230,138,0.45); background: linear-gradient(180deg, rgba(0,180,80,0.10), rgba(0,180,80,0.03)); }
        .gs-plan-picker__thumb { width: 52px; height: 52px; border-radius: 12px; background: rgba(255,255,255,0.06) center / cover no-repeat; border: 1px solid rgba(255,255,255,0.08); flex: none; display: grid; place-content: center; font-weight: 800; font-size: 1.15rem; color: rgba(255,255,255,0.75); }
        .gs-plan-picker__body { min-width: 0; display: flex; flex-direction: column; gap: 4px; }
        .gs-plan-picker__title { display: flex; align-items: center; gap: 8px; min-width: 0; }
        .gs-plan-picker__card-name { font-weight: 700; font-size: 1rem; line-height: 1.25; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .gs-plan-picker__info { flex: none; width: 22px; height: 22px; border-radius: 50%; border: 1px solid rgba(148,163,184,0.45); color: #c4d6ff; font: 700 0.72rem/20px Georgia, serif; font-style: italic; text-align: center; cursor: pointer; transition: border-color .15s ease, color .15s ease, background .15s ease; }
        .gs-plan-picker__info:hover, .gs-plan-picker__info:focus { border-color: rgba(122,167,255,0.9); background: rgba(122,167,255,0.12); color: #fff; outline: none; }
        .gs-plan-picker__desc { color: var(--gs-muted, #8b98b0); font-size: 0.8rem; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .gs-plan-picker__side { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; text-align: right; white-space: nowrap; }
        .gs-plan-picker__card-price { color: #fff; font-size: 1.05rem; font-weight: 800; letter-spacing: -0.01em; }
        .gs-plan-picker__card-price small { display: block; color: var(--gs-muted, #8b98b0); font-size: 0.72rem; font-weight: 500; letter-spacing: 0; }
        .gs-plan-picker__cta { display: inline-block; padding: 5px 12px; border-radius: 999px; background: linear-gradient(135deg, #b608c9, #7e058a); color: #fff; font-size: 0.68rem; font-weight: 800; letter-spacing: 0.1em; text-transform: uppercase; }
        .gs-plan-picker__card-badge { display: inline-block; padding: 5px 10px; border-radius: 999px; background: rgba(78,230,138,0.12); border: 1px solid rgba(78,230,138,0.4); font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.08em; color: #4ee68a; font-weight: 800; }
        @media (max-width: 480px) {
            .gs-plan-picker__card { grid-template-columns: auto minmax(0, 1fr); }
            .gs-plan-picker__side { grid-column: 1 / -1; flex-direction: row; justify-content: space-between; align-items: center; }
        }
        .gs-mship-tabs { margin-top: 28px; border-top: 1px solid rgba(255,255,255,0.06); padding-top: 22px; }
        .gs-mship-tabs-nav { display: flex; justify-content: center; gap: 14px; border-bottom: 0; margin-bottom: 24px; flex-wrap: wrap; padding-bottom: 4px; }
        /* Glassmorphic, "3D" tab buttons: translucent + blurred glass body,
           an animated gradient-ring border (mask-composite cuts out the
           interior so only the stroke shows) that fades/sweeps in on
           hover, plus a lift + layered glow for a raised, tactile feel. */
        .gs-mship-tab-btn {
            position: relative;
            padding: 14px 26px;
            background: rgba(255,255,255,0.045);
            backdrop-filter: blur(16px) saturate(140%);
            -webkit-backdrop-filter: blur(16px) saturate(140%);
            border: 1px solid rgba(255,255,255,0.10);
            border-radius: 14px;
            color: var(--gs-muted);
            font-size: 0.82rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.07em;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 9px;
            overflow: hidden;
            isolation: isolate;
            transition: color 0.25s ease, transform 0.25s cubic-bezier(0.2,0.9,0.3,1), box-shadow 0.25s cubic-bezier(0.2,0.9,0.3,1), border-color 0.25s ease, background 0.25s ease;
            box-shadow: 0 1px 0 rgba(255,255,255,0.06) inset, 0 6px 14px rgba(0,0,0,0.18);
        }
        .gs-mship-tab-btn::before {
            content: '';
            position: absolute;
            inset: -1px;
            border-radius: 14px;
            padding: 1.5px;
            background: linear-gradient(130deg, transparent 20%, rgba(78,170,255,0.6), rgba(182,8,201,0.6), transparent 80%);
            background-size: 220% 220%;
            background-position: 0% 50%;
            -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
            -webkit-mask-composite: xor;
            mask-composite: exclude;
            opacity: 0;
            transition: opacity 0.3s ease, background-position 0.8s ease;
            z-index: -1;
            pointer-events: none;
        }
        .gs-mship-tab-btn:hover {
            color: #fff;
            transform: translateY(-3px);
            border-color: rgba(255,255,255,0.22);
            background: rgba(255,255,255,0.07);
            box-shadow: 0 1px 0 rgba(255,255,255,0.10) inset, 0 14px 30px -6px rgba(78,170,255,0.28), 0 4px 14px rgba(0,0,0,0.30);
        }
        .gs-mship-tab-btn:hover::before { opacity: 1; background-position: 100% 50%; }
        .gs-mship-tab-btn:active { transform: translateY(-1px) scale(0.98); }
        .gs-mship-tab-btn.is-active {
            color: #fff;
            background: linear-gradient(160deg, rgba(78,170,255,0.16), rgba(182,8,201,0.12));
            border-color: rgba(78,170,255,0.45);
            box-shadow: 0 1px 0 rgba(255,255,255,0.12) inset, 0 10px 26px -6px rgba(78,170,255,0.35), 0 2px 10px rgba(0,0,0,0.25);
        }
        .gs-mship-tab-btn.is-active::before { opacity: 0.85; }
        .gs-mship-tab-icon { font-size: 17px; width: 17px; height: 17px; line-height: 17px; opacity: 0.85; transition: transform 0.25s cubic-bezier(0.2,0.9,0.3,1), opacity 0.2s ease; }
        .gs-mship-tab-btn:hover .gs-mship-tab-icon { transform: translateY(-1px) scale(1.12) rotate(-4deg); opacity: 1; }
        .gs-mship-tab-btn.is-active .gs-mship-tab-icon { opacity: 1; filter: drop-shadow(0 0 6px rgba(78,170,255,0.6)); }
        .gs-mship-tab-panel { display: none; }
        .gs-mship-tab-panel.is-active { display: block; }
        /* Storage and Compute Gas are two top-level tabs over one console (data-view = storage | gas). */
        .gs-blk { margin: 0 0 22px; }
        .gs-panel-top { margin: 0 0 22px; }
        .gs-mship-tab-panel[data-panel="hosting"][data-view="storage"] .gs-view--gas,
        .gs-mship-tab-panel[data-panel="hosting"][data-view="gas"] .gs-view--storage { display: none; }
        .gs-mship-tab-panel[data-panel="hosting"][data-view="storage"] .gs-hosting__nav[data-section="compute-gas"],
        .gs-mship-tab-panel[data-panel="hosting"][data-view="storage"] .gs-hosting__panel[data-panel="compute-gas"] { display: none !important; }
        .gs-mship-tab-panel[data-panel="hosting"][data-view="gas"] .gs-hosting__sidebar,
        .gs-mship-tab-panel[data-panel="hosting"][data-view="gas"] .gs-hosting__panel:not([data-panel="compute-gas"]) { display: none !important; }
        .gs-mship-tab-panel[data-panel="hosting"][data-view="gas"] .gs-hosting { grid-template-columns: 1fr; }
        /* ═══ High-end dashboard layer: one set of tokens and surfaces for the header, tabs, sub-tabs, cards and buttons ═══ */
        #gs-mship-root { --hx-line: rgba(148,163,184,.14); --hx-line2: rgba(148,163,184,.26); --hx-mute: #8c9bb5; --hx-text: #e8eefb; --hx-a: #7aa7ff; --hx-b: #b79cff; --hx-surface: linear-gradient(165deg, rgba(24,34,60,.80), rgba(10,15,28,.78)); --hx-shadow: 0 30px 70px -36px rgba(0,0,0,.9), inset 0 1px 0 rgba(255,255,255,.07); font-feature-settings: "tnum" 1, "cv11" 1; }
        /* Header */
        #gs-mship-root .gs-mship-header { flex-wrap: wrap; gap: 10px 14px; }
        #gs-mship-root .gs-mship-header h2 { min-width: 0; line-height: 1.25; overflow-wrap: anywhere; text-transform: none; letter-spacing: -.02em; font-size: 1.75rem; font-weight: 700; color: #fff; }
        #gs-mship-root .gs-mship-cell { background: var(--hx-surface); border: 1px solid var(--hx-line2); border-radius: 22px; box-shadow: var(--hx-shadow); }
        #gs-mship-root .gs-mship-action-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: 0; border-radius: 999px; padding: 11px 24px; font-size: .74rem; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; color: #fff; background: linear-gradient(135deg, #6d7cff, #a86bff); box-shadow: 0 10px 28px -10px rgba(120,110,255,.8), inset 0 1px 0 rgba(255,255,255,.25); transition: transform .2s ease, box-shadow .2s ease, filter .2s ease; }
        #gs-mship-root .gs-mship-action-btn:hover { transform: translateY(-1px); filter: brightness(1.08); box-shadow: 0 16px 34px -10px rgba(140,120,255,.9), inset 0 1px 0 rgba(255,255,255,.3); }
        #gs-mship-root .gs-mship-open-app { border-radius: 999px; letter-spacing: .12em; }
        /* Header section: ONE surface (the card) holding two equal tiles. No card inside a card: the grid wrapper is flat, the Integration Hub
           and the plan share one tile style (label row, content row, one action at the bottom), and the two actions line up. */
        #gs-mship-root .gs-mship-header { padding-bottom: 18px; margin-bottom: 0; border-bottom: 1px solid var(--hx-line); }
        #gs-mship-root .gs-mship-grid { margin-top: 20px; }
        #gs-mship-root .gs-mship-grid > .gs-mship-cell { background: none; border: 0; box-shadow: none; padding: 0; border-radius: 0; }
        #gs-mship-root .gs-mship-status-plan-row { align-items: stretch; gap: 18px; }
        #gs-mship-root .gs-mship-status-col { display: flex; flex-direction: column; min-width: 0; }
        #gs-mship-root .gs-mship-status-col > .gs-mship-cell--group,
        #gs-mship-root .gs-mship-plan-col { flex: 1 1 auto; display: flex; flex-direction: column; gap: 16px; min-width: 0; padding: 20px 22px; border: 1px solid var(--hx-line2); border-radius: 18px; background: rgba(255,255,255,.035); box-shadow: none; }
        #gs-mship-root .gs-mship-cell--group[style*="background-image"] { background-image: none !important; background-color: rgba(255,255,255,.035) !important; }
        #gs-mship-root .gs-mship-group-head { margin: 0; align-items: center; }
        #gs-mship-root .gs-mship-cell--group h3 { display: block; margin: 0; padding: 0; background: none; border: 0; box-shadow: none; backdrop-filter: none; -webkit-backdrop-filter: none; text-align: left; font-size: .7rem; font-weight: 700; letter-spacing: .16em; color: var(--hx-mute); }
        #gs-mship-root .gs-mship-renewal { display: flex; align-items: center; gap: 10px; margin: 0; padding: 0; background: none; border: 0; box-shadow: none; }
        #gs-mship-root .gs-mship-renewal .dashicons { color: var(--hx-a); font-size: 18px; width: 18px; height: 18px; }
        #gs-mship-root .gs-mship-renewal > div > div:first-child { font-size: .7rem; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; color: var(--hx-mute); }
        #gs-mship-root .gs-mship-renewal > div > div:last-child { font-size: .92rem; font-weight: 600; color: var(--hx-text); }
        #gs-mship-root .gs-mship-status-plan-row .gs-mship-plan-card { flex-direction: row; align-items: center; justify-content: flex-start; gap: 16px; text-align: left; padding: 0; margin: 0; background: none; border: 0; box-shadow: none; }
        #gs-mship-root .gs-mship-status-plan-row .gs-mship-plan-card--link:hover { background: none; transform: none; }
        #gs-mship-root .gs-mship-status-plan-row .gs-mship-plan-img { width: 64px; height: 64px; border-radius: 14px; flex: 0 0 auto; }
        #gs-mship-root .gs-mship-status-plan-row .gs-mship-plan-name { font-size: 1.05rem; }
        /* actions: Visit Hub and Manage connection are quiet, Upgrade is the call to action; all sit at the bottom of their tile */
        #gs-mship-root .gs-mship-status-plan-row .gs-mship-action-btn { width: 100%; margin-top: auto; padding: 12px 20px; }
        #gs-mship-root .gs-mship-cell--group .gs-mship-action-btn { background: rgba(255,255,255,.06); border: 1px solid var(--hx-line2); box-shadow: none; color: var(--hx-text); }
        #gs-mship-root .gs-mship-cell--group .gs-mship-action-btn:hover { background: rgba(122,167,255,.16); border-color: rgba(122,167,255,.55); box-shadow: none; }
        #gs-mship-root .gs-mship-cell--group .gs-mship-hub-visit-btn { width: auto; margin: 0; padding: 7px 16px; }
        #gs-mship-root .gs-mship-plan-col { align-items: stretch; text-align: left; }
        #gs-mship-root .gs-mship-plan-col .gs-mship-renewal { align-self: stretch; width: auto; background: none !important; border: 0 !important; box-shadow: none !important; padding: 0 !important; border-radius: 0 !important; }
        #gs-mship-root .gs-mship-plan-col .gs-mship-plan-card { align-self: stretch; justify-content: flex-start !important; }
        #gs-mship-root .gs-mship-plan-col .gs-dash-sa-upgrade { align-self: stretch; width: 100%; }
        .gs-mship-grid ~ .gs-trial, .gs-mship-grid ~ .gs-setup, .gs-mship-grid ~ .gs-unlock { margin: 22px 0 0; }
        #gs-mship-root .gs-mship-plan-col > * { margin-left: 0 !important; margin-right: 0 !important; max-width: none !important; }
        #gs-mship-root .gs-mship-plan-col .gs-mship-renewal, #gs-mship-root .gs-mship-plan-col .gs-mship-plan-card { width: 100% !important; justify-content: flex-start !important; }
        #gs-mship-root .gs-mship-status-plan-row .gs-mship-action-btn { width: 100% !important; max-width: none !important; box-sizing: border-box; }
        #gs-mship-root .gs-mship-status-plan-row .gs-mship-hub-visit-btn { width: auto !important; flex: 0 0 auto; }
        #gs-mship-root .gs-mship-cell--group .gs-mship-group-head h3 { white-space: nowrap; }
        /* Top-level tabs: a glass segmented control */
        #gs-mship-root .gs-mship-tabs { border-top: 0; margin-top: 34px; padding-top: 0; }
        #gs-mship-root .gs-mship-tabs-nav { width: fit-content; max-width: 100%; margin: 0 auto 30px; padding: 5px; gap: 4px; border-radius: 999px; background: rgba(255,255,255,.04); border: 1px solid var(--hx-line); backdrop-filter: blur(14px); box-shadow: inset 0 1px 0 rgba(255,255,255,.05); }
        #gs-mship-root .gs-mship-tab-btn { padding: 11px 24px; border-radius: 999px; border: 0; background: transparent; box-shadow: none; color: var(--hx-mute); font-size: .74rem; font-weight: 700; letter-spacing: .16em; transition: color .2s ease, background .25s ease, box-shadow .25s ease; }
        #gs-mship-root .gs-mship-tab-btn::before { display: none; }
        #gs-mship-root .gs-mship-tab-btn:hover { color: #fff; background: rgba(255,255,255,.05); transform: none; }
        #gs-mship-root .gs-mship-tab-btn.is-active { color: #fff; background: linear-gradient(135deg, rgba(122,167,255,.28), rgba(183,156,255,.26)); box-shadow: inset 0 0 0 1px rgba(150,180,255,.45), 0 8px 26px -8px rgba(100,130,255,.55); }
        /* Sub-tabs: a horizontal underline bar instead of the left sidebar */
        #gs-mship-root .gs-hosting { display: block; min-height: 0; }
        #gs-mship-root .gs-hosting__sidebar { position: static; flex-direction: row; flex-wrap: wrap; gap: 4px; padding: 0; margin: 0 0 28px; border-right: 0; border-bottom: 1px solid var(--hx-line); overflow: visible; }
        #gs-mship-root .gs-hosting__nav { flex: 0 0 auto; border-radius: 0; margin-bottom: -1px; padding: 12px 18px; border-bottom: 2px solid transparent; background: transparent; color: var(--hx-mute); font-size: .8rem; font-weight: 600; letter-spacing: .06em; transition: color .2s ease, border-color .2s ease; }
        #gs-mship-root .gs-hosting__nav:hover { background: transparent; color: #fff; }
        #gs-mship-root .gs-hosting__nav.is-active { background: transparent; color: #fff; border-bottom-color: var(--hx-a); box-shadow: 0 12px 22px -16px rgba(122,167,255,.95); }
        /* Cards: the same surface everywhere */
        #gs-mship-root :is(.gs-bk-hero, .gs-bcg-hero, .gs-hosting__resource-card, .gs-hosting__analytics-hero, .gs-hosting__card) { background: var(--hx-surface) !important; border: 1px solid var(--hx-line2) !important; border-radius: 22px !important; box-shadow: var(--hx-shadow) !important; }
        #gs-mship-root .gs-hosting__resource-card { padding: 20px 22px; transition: transform .25s ease, border-color .25s ease, box-shadow .25s ease; }
        #gs-mship-root .gs-hosting__resource-card:hover { transform: translateY(-3px); border-color: rgba(122,167,255,.5) !important; box-shadow: 0 34px 70px -34px rgba(60,100,255,.55), inset 0 1px 0 rgba(255,255,255,.08) !important; }
        #gs-mship-root .gs-hosting__resource-card-usage { font-size: 1.55rem; font-weight: 700; letter-spacing: -.02em; color: #fff; }
        #gs-mship-root .gs-hosting__resource-card-title { font-weight: 700; color: #fff; }
        #gs-mship-root .gs-hosting__resource-card-hint, #gs-mship-root .gs-hosting__resource-card-meta, #gs-mship-root .gs-hosting__resource-card-cap { color: var(--hx-mute); }
        #gs-mship-root .gs-hosting__resources-grid { gap: 18px; }
        #gs-mship-root .gs-hosting__section-title { margin: 0 0 4px; font-size: .72rem; font-weight: 700; letter-spacing: .2em; text-transform: uppercase; color: var(--hx-a); }
        #gs-mship-root .gs-hosting__section-sub { color: var(--hx-mute); }
        #gs-mship-root :is(.gs-bk-title, .gs-bcg-title, .gs-hosting__analytics-title) { font-size: 1.4rem; font-weight: 700; letter-spacing: -.02em; color: #fff; background: none; -webkit-text-fill-color: #fff; }
        #gs-mship-root :is(.gs-bk-sub, .gs-bcg-sub, .gs-hosting__analytics-sub) { color: var(--hx-mute); }
        #gs-mship-root :is(.gs-bk-badge, .gs-bcg-badge):not(.is-warn) { background: rgba(122,167,255,.10); border: 1px solid rgba(122,167,255,.30); color: #c4d6ff; font-size: .66rem; letter-spacing: .16em; border-radius: 999px; padding: 5px 13px; }
        #gs-mship-root .gs-bk-hero { padding: 26px 30px; }
        #gs-mship-root .gs-bk-hero::before, #gs-mship-root .gs-bk-hero::after { display: none; }
        #gs-mship-root .gs-bcg-stat { background: rgba(255,255,255,.04); border: 1px solid var(--hx-line); border-radius: 16px; }
        #gs-mship-root .gs-bcg-stat .v { letter-spacing: -.02em; }
        /* Buttons inside cards: ghost by default, gradient for the main action */
        #gs-mship-root :is(.gs-bk-btn, .gs-bcg-btn, .gs-hosting__btn) { display: inline-flex; align-items: center; gap: 8px; border-radius: 999px; padding: 10px 20px; border: 1px solid var(--hx-line2); background: rgba(255,255,255,.05); color: var(--hx-text); font-size: .76rem; font-weight: 700; letter-spacing: .08em; text-transform: none; box-shadow: none; transition: border-color .2s ease, background .2s ease, transform .2s ease; }
        #gs-mship-root :is(.gs-bk-btn, .gs-bcg-btn, .gs-hosting__btn):hover { border-color: rgba(122,167,255,.6); background: rgba(122,167,255,.10); color: #fff; transform: translateY(-1px); }
        #gs-mship-root :is(.gs-bk-btn--cta, .gs-bcg-btn--cta) { border: 0; color: #fff !important; background: linear-gradient(135deg, #6d7cff, #a86bff); box-shadow: 0 10px 28px -10px rgba(120,110,255,.8), inset 0 1px 0 rgba(255,255,255,.25); }
        #gs-mship-root :is(.gs-bk-btn--cta, .gs-bcg-btn--cta):hover { filter: brightness(1.08); }
        #gs-mship-root .gs-hosting__btn.is-danger { border-color: rgba(244,63,94,.45); color: #fda4af; background: rgba(244,63,94,.08); }
        #gs-mship-root .gs-hosting__table th { letter-spacing: .12em; }
        #gs-mship-root .gs-hosting__table tbody tr:hover { background: rgba(122,167,255,.05); }
        #gs-mship-root .gs-bk-hero { display: flex; align-items: center; justify-content: space-between; gap: 24px; flex-wrap: wrap; }
        #gs-mship-root .gs-bk-main { flex: 1 1 320px; min-width: 0; }
        #gs-mship-root .gs-bk-actions { flex: 0 0 auto; display: flex; flex-direction: row; justify-content: flex-end; width: auto; gap: 10px; flex-wrap: wrap; }
        #gs-mship-root :is(.gs-hosting__search, .gs-hosting__select, .gs-hosting input[type="search"], .gs-hosting input[type="text"], .gs-hosting select) { background: rgba(8,14,28,.8); color: var(--hx-text); border: 1px solid var(--hx-line2); border-radius: 12px; padding: 9px 14px; font-size: .84rem; box-shadow: none; }
        #gs-mship-root :is(.gs-hosting__search, .gs-hosting input[type="search"], .gs-hosting input[type="text"]):focus { outline: none; border-color: rgba(122,167,255,.7); box-shadow: 0 0 0 3px rgba(122,167,255,.16); }
        /* The Backups / Email cards on top already carry the title: the stats panel below keeps only its numbers. */
        #gs-mship-root [data-panel="backups"] .gs-panel-top + .gs-hosting__analytics-hero .gs-hosting__analytics-title,
        #gs-mship-root [data-panel="backups"] .gs-panel-top + .gs-hosting__analytics-hero .gs-hosting__analytics-sub { display: none; }
        #gs-mship-root .gs-hosting__panel > .gs-panel-top + * { margin-top: 0; }
        @media (max-width: 720px) { #gs-mship-root .gs-mship-tab-btn { padding: 10px 14px; letter-spacing: .1em; } #gs-mship-root .gs-bk-hero { padding: 20px; } }

        /* ── Futuristic dashboard build-up animations ──────────────────
           Each layer of the membership card fades up and into place with
           a staggered delay so the dashboard "constructs itself" when
           the page (or a tab) becomes visible. Tab-panel children also
           re-animate on tab switch — the .is-active class flip restarts
           the keyframes because the selector match changes. */
        @keyframes gs-mship-rise {
            from { opacity: 0; transform: translateY(12px); filter: blur(2px); }
            to   { opacity: 1; transform: none; filter: none; }
        }
        @keyframes gs-mship-fade {
            from { opacity: 0; }
            to   { opacity: 1; }
        }
        .gs-mship-card { animation: gs-mship-rise 0.55s cubic-bezier(0.2, 0.9, 0.3, 1) 0.02s both; }
        .gs-mship-card .gs-mship-header   { animation: gs-mship-rise 0.5s cubic-bezier(0.2, 0.9, 0.3, 1) 0.10s both; }
        .gs-mship-card .gs-mship-progress { animation: gs-mship-rise 0.5s cubic-bezier(0.2, 0.9, 0.3, 1) 0.18s both; }
        .gs-mship-card .gs-mship-grid     { animation: gs-mship-fade 0.5s ease-out 0.20s both; }
        .gs-mship-card .gs-mship-cell:nth-child(1) { animation: gs-mship-rise 0.5s cubic-bezier(0.2, 0.9, 0.3, 1) 0.26s both; }
        .gs-mship-card .gs-mship-cell:nth-child(2) { animation: gs-mship-rise 0.5s cubic-bezier(0.2, 0.9, 0.3, 1) 0.34s both; }
        .gs-mship-card .gs-mship-cell:nth-child(3) { animation: gs-mship-rise 0.5s cubic-bezier(0.2, 0.9, 0.3, 1) 0.42s both; }
        .gs-mship-card .gs-mship-cell:nth-child(4) { animation: gs-mship-rise 0.5s cubic-bezier(0.2, 0.9, 0.3, 1) 0.50s both; }
        .gs-mship-card .gs-mship-tabs     { animation: gs-mship-rise 0.5s cubic-bezier(0.2, 0.9, 0.3, 1) 0.58s both; }

        /* Tab nav buttons sweep in one after another. Each becomes the
           reveal cue for its icon. */
        .gs-mship-card .gs-mship-tabs-nav .gs-mship-tab-btn { animation: gs-mship-rise 0.4s cubic-bezier(0.2, 0.9, 0.3, 1) both; }
        .gs-mship-card .gs-mship-tabs-nav .gs-mship-tab-btn:nth-child(1) { animation-delay: 0.62s; }
        .gs-mship-card .gs-mship-tabs-nav .gs-mship-tab-btn:nth-child(2) { animation-delay: 0.68s; }
        .gs-mship-card .gs-mship-tabs-nav .gs-mship-tab-btn:nth-child(3) { animation-delay: 0.74s; }
        .gs-mship-card .gs-mship-tabs-nav .gs-mship-tab-btn:nth-child(4) { animation-delay: 0.80s; }
        .gs-mship-card .gs-mship-tabs-nav .gs-mship-tab-btn:nth-child(5) { animation-delay: 0.86s; }
        .gs-mship-card .gs-mship-tabs-nav .gs-mship-tab-btn:nth-child(6) { animation-delay: 0.92s; }

        /* Each active tab panel: its direct children stagger in.
           Re-fires on tab switch because removing/re-adding .is-active
           toggles the selector match and CSS restarts the keyframes. */
        .gs-mship-tab-panel.is-active > * { animation: gs-mship-rise 0.42s cubic-bezier(0.2, 0.9, 0.3, 1) both; }
        .gs-mship-tab-panel.is-active > *:nth-child(1)  { animation-delay: 0.04s; }
        .gs-mship-tab-panel.is-active > *:nth-child(2)  { animation-delay: 0.10s; }
        .gs-mship-tab-panel.is-active > *:nth-child(3)  { animation-delay: 0.16s; }
        .gs-mship-tab-panel.is-active > *:nth-child(4)  { animation-delay: 0.22s; }
        .gs-mship-tab-panel.is-active > *:nth-child(5)  { animation-delay: 0.28s; }
        .gs-mship-tab-panel.is-active > *:nth-child(6)  { animation-delay: 0.34s; }
        .gs-mship-tab-panel.is-active > *:nth-child(7)  { animation-delay: 0.40s; }
        .gs-mship-tab-panel.is-active > *:nth-child(8)  { animation-delay: 0.46s; }
        .gs-mship-tab-panel.is-active > *:nth-child(n+9) { animation-delay: 0.52s; }

        /* Hosting sidebar items: same idea, stagger one after another. */
        .gs-mship-tab-panel.is-active .gs-hosting__sidebar .gs-hosting__nav {
            animation: gs-mship-rise 0.4s cubic-bezier(0.2, 0.9, 0.3, 1) both;
        }
        .gs-mship-tab-panel.is-active .gs-hosting__sidebar .gs-hosting__nav:nth-child(1) { animation-delay: 0.10s; }
        .gs-mship-tab-panel.is-active .gs-hosting__sidebar .gs-hosting__nav:nth-child(2) { animation-delay: 0.16s; }
        .gs-mship-tab-panel.is-active .gs-hosting__sidebar .gs-hosting__nav:nth-child(3) { animation-delay: 0.22s; }
        .gs-mship-tab-panel.is-active .gs-hosting__sidebar .gs-hosting__nav:nth-child(4) { animation-delay: 0.28s; }
        .gs-mship-tab-panel.is-active .gs-hosting__sidebar .gs-hosting__nav:nth-child(5) { animation-delay: 0.34s; }
        .gs-mship-tab-panel.is-active .gs-hosting__sidebar .gs-hosting__nav:nth-child(6) { animation-delay: 0.40s; }
        .gs-mship-tab-panel.is-active .gs-hosting__sidebar .gs-hosting__nav:nth-child(7) { animation-delay: 0.46s; }

        /* Hosting sub-panel: stagger the cards / stat tiles inside. */
        .gs-mship-tab-panel.is-active .gs-hosting__panel.is-active > * {
            animation: gs-mship-rise 0.4s cubic-bezier(0.2, 0.9, 0.3, 1) both;
        }
        .gs-mship-tab-panel.is-active .gs-hosting__panel.is-active > *:nth-child(1) { animation-delay: 0.20s; }
        .gs-mship-tab-panel.is-active .gs-hosting__panel.is-active > *:nth-child(2) { animation-delay: 0.26s; }
        .gs-mship-tab-panel.is-active .gs-hosting__panel.is-active > *:nth-child(3) { animation-delay: 0.32s; }
        .gs-mship-tab-panel.is-active .gs-hosting__panel.is-active > *:nth-child(4) { animation-delay: 0.38s; }
        .gs-mship-tab-panel.is-active .gs-hosting__panel.is-active > *:nth-child(n+5) { animation-delay: 0.44s; }

        /* Hosting sub-panel switch — restart child animations when a
           hosting nav button activates a different sub-panel. */
        .gs-hosting__panel.is-active .gs-hosting__stat-grid > *,
        .gs-hosting__panel.is-active .gs-hosting__card,
        .gs-hosting__panel.is-active .gs-hosting__section-title,
        .gs-hosting__panel.is-active .gs-hosting__section-sub {
            animation: gs-mship-rise 0.35s cubic-bezier(0.2, 0.9, 0.3, 1) both;
        }
        .gs-hosting__panel.is-active .gs-hosting__stat-grid > *:nth-child(1) { animation-delay: 0.04s; }
        .gs-hosting__panel.is-active .gs-hosting__stat-grid > *:nth-child(2) { animation-delay: 0.10s; }
        .gs-hosting__panel.is-active .gs-hosting__stat-grid > *:nth-child(3) { animation-delay: 0.16s; }
        .gs-hosting__panel.is-active .gs-hosting__stat-grid > *:nth-child(4) { animation-delay: 0.22s; }

        /* Respect a user's reduced-motion preference — disables every
           one of the build-up animations above so the dashboard just
           appears instantly. */
        @media (prefers-reduced-motion: reduce) {
            .gs-mship-card, .gs-mship-card *, .gs-mship-tab-panel.is-active > *,
            .gs-mship-tab-panel.is-active .gs-hosting__sidebar .gs-hosting__nav,
            .gs-mship-tab-panel.is-active .gs-hosting__panel.is-active > *,
            .gs-hosting__panel.is-active .gs-hosting__stat-grid > *,
            .gs-hosting__panel.is-active .gs-hosting__card { animation: none !important; }
        }
        .gs-mship-empty { padding: 24px; text-align: center; color: var(--gs-muted); background: rgba(255,255,255,0.02); border-radius: 12px; }
        .gs-mship-action-btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 8px; background: linear-gradient(135deg, #b608c9, #7e058a); color: #fff !important; font-size: 0.8rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; border: 0; cursor: pointer; text-decoration: none; }
        .gs-mship-action-btn[disabled] { opacity: 0.5; cursor: wait; }
        .gs-mship-action-btn.is-secondary { background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); }
        .gs-mship-action-btn.is-danger { background: rgba(255,40,40,0.15); border: 1px solid rgba(255,40,40,0.4); color: #ff8888 !important; }
        .gs-mship-list { list-style: none; margin: 0; padding: 0; }
        .gs-mship-list li { display: flex; justify-content: space-between; align-items: center; padding: 12px 14px; margin-bottom: 6px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.04); border-radius: 10px; gap: 12px; flex-wrap: wrap; }
        .gs-mship-list li .meta { font-size: 0.75rem; color: var(--gs-muted); }
        .gs-mship-form { display: flex; gap: 8px; margin-bottom: 16px; }
        .gs-mship-form input { flex: 1; padding: 10px 14px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.1); background: rgba(0,0,0,0.25); color: #fff; font-size: 0.9rem; }
        .gs-mship-form input:focus { border-color: #b608c9; outline: none; }
        .gs-mship-toast { position: fixed; bottom: 30px; right: 30px; padding: 14px 22px; background: rgba(11,14,20,0.95); border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; color: #fff; font-size: 0.9rem; box-shadow: 0 12px 32px -4px rgba(0,0,0,0.6); z-index: 99999; opacity: 0; transition: opacity 0.2s, transform 0.2s; transform: translateY(10px); }
        .gs-mship-toast.is-visible { opacity: 1; transform: translateY(0); }
        .gs-mship-toast.is-success { border-color: rgba(0,180,80,0.4); }
        .gs-mship-toast.is-error { border-color: rgba(255,80,80,0.4); }
    </style>

    <div class="gs-mship-card gs-mx" id="gs-mship-root" data-app-title="<?php echo esc_attr( $app_title ); ?>" data-tab="GS_MX_DEFTAB">

        <!-- ── Header: app icon + title + status + subtitle, Open App, then the App / Storage / Compute gas tabs
             (brand redesign 2026-11-24: the tab bar is printed in the GS_MX_TABS slot below). ── -->
        <?php
        // The app's own site icon in its wp-admin; on gend.me's popup (hub context) the group's avatar. Never BuddyPress's placeholder.
        $gs_mx_icon = ( function_exists( 'get_site_icon_url' ) && ! gend_society_hub_member_context() ) ? (string) get_site_icon_url( 96 ) : '';
        if ( '' === $gs_mx_icon && $group && ! empty( $group['avatar'] ) && ! preg_match( '/mystery-group|bp-core\/images/', (string) $group['avatar'] ) ) {
            $gs_mx_icon = (string) $group['avatar'];
        }
        $gs_mx_host = '' !== $app_url ? (string) wp_parse_url( $app_url, PHP_URL_HOST ) : '';
        $gs_mx_pill = array( 'trialing' => __( 'Trial', 'gend-society' ), 'active' => __( 'Active', 'gend-society' ), 'pending' => __( 'Pending', 'gend-society' ), 'on-hold' => __( 'On hold', 'gend-society' ), 'expired' => __( 'Expired', 'gend-society' ), 'cancelled' => __( 'Cancelled', 'gend-society' ) )[ $status ] ?? $status_label;
        ?>
        <div class="gs-mship-header gs-mx-head">
            <div class="gs-mship-title">
                <span class="gs-mx-icon" aria-hidden="true"><?php if ( '' !== $gs_mx_icon ) : ?><img src="<?php echo esc_url( $gs_mx_icon ); ?>" alt="" /><?php else : ?><b><?php echo esc_html( function_exists( 'mb_substr' ) ? mb_substr( $app_title, 0, 1 ) : substr( $app_title, 0, 1 ) ); ?></b><?php endif; ?></span>
                <div class="gs-mx-titletext">
                <div class="gs-mx-titlerow">
                <h2><?php echo esc_html( $app_title ); ?></h2>
<?php if ( $gs_sa_mig && 'failed' === $gs_sa_mig['state'] && '' !== $gs_sa_mig['error'] ) : ?>
                    <span class="gs-mship-status-badge" data-gs-mig-error="1" style="background:rgba(255,180,0,0.15); border-color:rgba(255,180,0,0.4); color:#ffd166;"><?php echo esc_html( $gs_sa_mig['error'] ); ?></span>
<?php else : ?>
                <?php if ( ! empty( $migration['live'] ) ) : ?>
                    <span class="gs-mship-status-badge">● <?php esc_html_e( 'Container Live', 'gend-society' ); ?></span>
                <?php elseif ( ! empty( $migration['preview'] ) ) : /* Phase 111-10 (P1): Verify is Preview; Live only at cutover. */ ?>
                    <span class="gs-mship-status-badge gs-mship-status-badge--preview" style="background:rgba(78,170,255,0.15); border-color:rgba(78,170,255,0.4); color:#8cc8ff;">● <?php esc_html_e( 'Preview', 'gend-society' ); ?></span>
                <?php elseif ( $gs_mx_pill !== '' ) : ?>
                    <span class="gs-mship-status-badge gs-mx-pill" data-status="<?php echo esc_attr( $status ); ?>"><?php echo esc_html( $gs_mx_pill ); ?></span>
                <?php endif; ?>
<?php endif; ?>
                </div>
                <p class="gs-mx-sub"><?php esc_html_e( 'Web app on gend.me', 'gend-society' ); ?><?php if ( '' !== $gs_mx_host ) : ?> &middot; <a href="<?php echo esc_url( $app_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $gs_mx_host ); ?></a><?php endif; ?></p>
                </div>
            </div>
            <?php if ( $app_url !== '' ) : ?>
                <a class="gs-mship-open-app" href="<?php echo esc_url( $app_url ); ?>" target="_blank" rel="noopener">
                    <?php esc_html_e( 'Open app', 'gend-society' ); ?> <span aria-hidden="true">&rarr;</span>
                </a>
            <?php endif; ?>
        </div>
<?php
        // Owner 2026-11-30: the container migration card ("Start Migration") sits above the tabs (it was on the Storage
        // cards, which were removed). Its button opens the shared upgrade popup, printed with it.
        $gs_mx_mig = function_exists( 'gend_society_hosting_migrate_cta' ) ? gend_society_hosting_migrate_cta() : array( 'html' => '' );
        if ( '' !== $gs_mx_mig['html'] ) :
            ?>
        <div class="gs-mx-migrate"><?php echo $gs_mx_mig['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts. ?></div>
            <?php
            if ( function_exists( 'gend_society_hosting_render_upgrade_modal' ) ) {
                gend_society_hosting_render_upgrade_modal( function_exists( 'gend_society_dashboard_is_standalone' ) && gend_society_dashboard_is_standalone() );
            }
        endif;
        ?>
        <!--GS_MX_TABS-->
        <?php if ( ! empty( $payload['gs_no_app'] ) ) : ?>
        <div class="gs-mship-noapp" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin:14px 0 4px;padding:16px 20px;border-radius:16px;background:rgba(122,167,255,.08);border:1px solid rgba(122,167,255,.3);color:#dbe4ee;">
            <span><b style="color:#fff;"><?php esc_html_e( 'No web app is attached to this membership yet.', 'gend-society' ); ?></b> <?php esc_html_e( 'Launch one and its hosting, gas and projects appear here.', 'gend-society' ); ?></span>
            <a href="https://gend.me/launch" target="_blank" rel="noopener" style="padding:10px 18px;border-radius:999px;background:linear-gradient(90deg,#6ec1e4,#b608c9);color:#05070a !important;font-weight:800;text-decoration:none !important;white-space:nowrap;"><?php esc_html_e( 'Launch a web app', 'gend-society' ); ?> &rarr;</a>
        </div>
        <?php endif; ?>

        <!-- ── 5-stage migration progress ────────────────────────────
             Only renders while a container migration is actively in
             flight. Hidden once the site is live (final stage reached)
             AND on hub / self-hosted installs where no migration ever
             happens (no migration payload from gend.me). -->
        <?php
        $steps    = array( 'prepare' => __('Prepare', 'gend-society'), 'export' => __('Export', 'gend-society'), 'provision' => __('Provision', 'gend-society'), 'verify' => __('Verify', 'gend-society'), 'live' => __('Live', 'gend-society') );
        $stage_ix = isset( $migration['index'] ) ? (int) $migration['index'] : 0;
        $show_migration_progress =
            ! empty( $migration )
            && empty( $migration['live'] )
            && $stage_ix > 0
            && $stage_ix < count( $steps )
            && ! $gs_sa_mig; // 110-12: a connected standalone install renders its own header progress below.
        ?>
        <?php if ( $show_migration_progress ) : ?>
        <div class="gs-mship-progress">
            <?php $i = 0; foreach ( $steps as $key => $label ) : $i++; $done = $i <= max( 1, $stage_ix ); ?>
                <div class="gs-mship-step<?php echo $done ? ' is-done' : ''; ?>">
                    <span class="dot"></span>
                    <span class="label"><?php echo esc_html( $label ); ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
<?php if ( $gs_sa_mig ) : echo gend_society_migration_progress_html( $payload ); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the builder. */ endif; ?>
<?php echo gend_society_migration_preview_note_html( $migration ); /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the builder; empty unless Preview + manage_options. */ ?>

        <!-- ── 2-card grid: Membership / Integration Hub. Feature Access moved to the top of the
             Feature Suite tab (see below) so it sits with the feature cards it controls. ── -->
        <div class="gs-mship-grid">

            <!-- Membership cell — now full width (see .gs-mship-grid above).
                 Order: Integration Hub / Dashboard Plan (2-col row, was a
                 separate row above), Activated / Next Renewal, Storage
                 (moved here from Hosting → Storage), Backup plan, Gas Used
                 / Server Costs. -->
            <div class="gs-mship-cell">
<?php if ( ! $gs_sa ) : ?>
                <?php
                // Brand redesign 2026-11-24: one "Your plan" strip (plan, price, trial or renewal, Change plan).
                $gs_mx_end_label = ! empty( $dates['expires'] ) ? (string) $dates['expires'] : (string) ( $dates['renews'] ?? '' );
                $gs_mx_end_ts    = '' !== $gs_mx_end_label ? strtotime( $gs_mx_end_label ) : false;
                $gs_mx_trial     = 'trialing' === $status;
                $gs_mx_days      = ( $gs_mx_trial && $gs_mx_end_ts ) ? max( 0, (int) ceil( ( $gs_mx_end_ts - time() ) / DAY_IN_SECONDS ) ) : -1;
                $gs_mx_total     = 7; // gend.me trials are 7 days, shared across plans.
                $gs_mx_used      = $gs_mx_days >= 0 ? max( 0, min( 100, (int) round( ( ( $gs_mx_total - min( $gs_mx_total, $gs_mx_days ) ) / $gs_mx_total ) * 100 ) ) ) : 0;
                $gs_mx_unit      = $dash_plan && ! empty( $dash_plan['duration_unit'] ) ? (string) $dash_plan['duration_unit'] : '';
                ?>
                <div class="gs-mx-plan">
                    <span class="gs-mx-plan__ico" aria-hidden="true"><?php if ( $dash_plan && ! empty( $dash_plan['image'] ) ) : ?><img src="<?php echo esc_url( $dash_plan['image'] ); ?>" alt="" /><?php else : ?><span class="dashicons dashicons-share"></span><?php endif; ?></span>
                    <div class="gs-mx-plan__txt">
                        <div class="gs-mx-label"><?php esc_html_e( 'Your plan', 'gend-society' ); ?></div>
                        <div class="gs-mx-plan__name">
                            <b><?php echo esc_html( $dash_plan && ! empty( $dash_plan['name'] ) ? $dash_plan['name'] : __( 'No plan yet', 'gend-society' ) ); ?></b>
                            <?php if ( $dash_plan && ! empty( $dash_plan['amount_label'] ) ) : ?>
                                <span>&middot; <?php echo esc_html( $dash_plan['amount_label'] ); ?><?php echo '' !== $gs_mx_unit ? ' ' . esc_html( sprintf( /* translators: %s: billing period unit, e.g. month. */ __( 'a %s', 'gend-society' ), $gs_mx_unit ) ) : ''; ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if ( $gs_mx_trial && '' !== $gs_mx_end_label ) : ?>
                            <div class="gs-mx-plan__note is-trial"><?php echo esc_html( sprintf( /* translators: %s: date and time the trial ends. */ __( 'Trial ends %s. Billing starts then unless you change plan.', 'gend-society' ), $gs_mx_end_label ) ); ?></div>
                        <?php elseif ( '' !== $gs_mx_end_label ) : ?>
                            <div class="gs-mx-plan__note"><?php echo esc_html( sprintf( /* translators: %s: renewal date. */ __( 'Renews %s', 'gend-society' ), $gs_mx_end_label ) ); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ( $gs_mx_days >= 0 ) : ?>
                        <div class="gs-mx-plan__days">
                            <div><b><?php echo esc_html( number_format_i18n( $gs_mx_days ) ); ?></b> <?php echo esc_html( _n( 'day left', 'days left', $gs_mx_days, 'gend-society' ) ); ?></div>
                            <div class="gs-mx-plan__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $gs_mx_used ); ?>"><span style="width: <?php echo esc_attr( (string) $gs_mx_used ); ?>%"></span></div>
                        </div>
                    <?php endif; ?>
<?php if ( $gs_launch ) : ?>
<?php if ( '' !== $gs_sa_change ) : ?>
                    <a class="gs-mship-action-btn gs-mx-plan__btn gs-dash-sa-upgrade" data-gs-popup href="<?php echo esc_url( $gs_sa_change ); ?>" target="_blank" rel="opener"><?php esc_html_e( 'Change plan', 'gend-society' ); ?></a>
<?php endif; ?>
<?php elseif ( $dash_plan && ! empty( $dash_plan['name'] ) ) : ?>
                    <button type="button" class="gs-mship-action-btn gs-mx-plan__btn" data-gs-mship="upgrade-plan" data-group="dashboard" aria-expanded="false" aria-controls="gs-plan-picker-membership-top"><?php esc_html_e( 'Change plan', 'gend-society' ); ?></button>
<?php endif; ?>
                </div>
<?php if ( ! $gs_launch && $dash_plan && ! empty( $dash_plan['name'] ) ) : ?>
                <div class="gs-plan-picker" id="gs-plan-picker-membership-top" hidden></div>
<?php endif; ?>
<?php else : ?>
                <div class="gs-mship-status-plan-row">
                    <div class="gs-mship-status-col">
                        <?php
                            $g_link = ( $group && ! empty( $group['id'] ) && $hub_url !== '' ) ? trailingslashit( $hub_url ) . 'groups/' . sanitize_title( $group['slug'] ?: $group['id'] ) . '/' : '';
                            if ( $gs_sa && $group && ! empty( $group['id'] ) && function_exists( 'gend_society_dashboard_standalone_url' ) && '' !== gend_society_dashboard_standalone_url( $group['url'] ?? '' ) ) {
                                $g_link = gend_society_dashboard_standalone_url( $group['url'] );
                            }
                        ?>
                        <!-- Integration Hub (was "Business Group") — moved here from its own row above. -->
                        <div class="gs-mship-cell gs-mship-cell--group"<?php echo ( $group && ! empty( $group['cover'] ) ) ? ' style="background-image:linear-gradient(180deg, rgba(11,14,20,.35), rgba(11,14,20,.92) 78%), url(' . esc_url( $group['cover'] ) . ');background-size:cover;background-position:center;"' : ''; ?>>
                            <div class="gs-mship-group-head">
                                <h3><?php esc_html_e( 'Your web app on gend.me', 'gend-society' ); ?></h3>
                                <?php if ( $g_link !== '' ) : ?>
                                    <a class="gs-mship-action-btn gs-mship-hub-visit-btn" href="<?php echo esc_url( $g_link ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open it', 'gend-society' ); ?></a>
                                <?php endif; ?>
                            </div>
                            <?php if ( $group && ! empty( $group['id'] ) ) : ?>
                                <a class="gs-mship-plan-card gs-mship-plan-card--link" href="<?php echo esc_url( $g_link ); ?>" target="_blank" rel="noopener">
                                    <div class="gs-mship-plan-img">
                                        <?php if ( ! empty( $group['avatar'] ) ) : ?>
                                            <img src="<?php echo esc_url( $group['avatar'] ); ?>" alt="" />
                                        <?php else : ?>
                                            <span class="dashicons dashicons-groups"></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="gs-mship-plan-name"><?php echo esc_html( $group['name'] ?? '' ); ?></div>
                                </a>
                            <?php else : ?>
<?php if ( $gs_sa ) : ?>
                                <div class="gs-mship-empty"><?php echo esc_html( $gs_sa_paired ? __( 'No web app page linked yet.', 'gend-society' ) : __( 'Not connected to gend.me yet.', 'gend-society' ) ); ?></div>
<?php else : ?>
                                <div class="gs-mship-empty"><?php esc_html_e( 'No group linked.', 'gend-society' ); ?></div>
<?php endif; ?>
                            <?php endif; ?>
<?php if ( $gs_sa ) : ?>
                            <button type="button" class="gs-mship-action-btn gs-ih-connect" data-gs-connect-open><?php echo esc_html( $gs_sa_connect ); ?></button>
<?php do_action( 'gend_society_integration_hub_card_slot' ); ?>
<?php endif; ?>
                        </div>
                    </div>
                    <div class="gs-mship-plan-col">
<?php if ( $gs_sa && ! $gs_sa_paired ) : ?>
                        <div class="gs-mship-empty gs-dash-sa-plan-empty"><?php esc_html_e( 'Connect to gend.me to see your dashboard plan and upgrade it.', 'gend-society' ); ?></div>
<?php elseif ( $gs_sa_revoked ) : ?>
                        <div class="gs-mship-empty gs-dash-sa-plan-empty" data-gs-dash-reconnect><?php esc_html_e( 'gend.me no longer accepts this site\'s connection. Reconnect to see and change your plan.', 'gend-society' ); ?> <button type="button" class="gs-mship-action-btn" data-gs-connect-open><?php esc_html_e( 'Reconnect', 'gend-society' ); ?></button></div>
<?php endif; ?>
                        <?php if ( ! empty( $dates['expires'] ) || ! empty( $dates['renews'] ) ) : ?>
                            <!-- Next Renewal — moved up here from its own full-width row below the grid. -->
                            <div class="gs-mship-renewal" style="max-width: 420px; margin: 10px auto 0; display: flex; align-items: center; gap: 14px; padding: 14px 18px; border-radius: 14px; background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08);">
                                <span class="dashicons dashicons-calendar-alt" style="color: #4eaaff; font-size: 26px; width: 26px; height: 26px; flex-shrink: 0;"></span>
                                <div style="min-width: 0;">
                                    <div style="color: var(--gs-muted, #94a3b8); font-size: 0.72rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase;"><?php esc_html_e( 'Next Renewal / Expiration', 'gend-society' ); ?></div>
                                    <div style="color: #fff; font-size: 1.05rem; font-weight: 700; margin-top: 2px;"><?php echo esc_html( ! empty( $dates['expires'] ) ? $dates['expires'] : $dates['renews'] ); ?></div>
                                </div>
                            </div>
                        <?php endif; ?>
                        <?php if ( $dash_plan && ! empty( $dash_plan['name'] ) ) : ?>
                            <div class="gs-mship-plan-card gs-mship-plan-card--dashboard" style="max-width: 420px; margin: 10px auto 0;">
                                <div class="gs-mship-plan-img">
                                    <?php if ( ! empty( $dash_plan['image'] ) ) : ?>
                                        <img src="<?php echo esc_url( $dash_plan['image'] ); ?>" alt="" />
                                    <?php else : ?>
                                        <span class="dashicons dashicons-admin-users"></span>
                                    <?php endif; ?>
                                </div>
                                <div class="gs-mship-plan-text">
                                    <div class="gs-mship-plan-name"><?php echo esc_html( $dash_plan['name'] ); ?></div>
                                    <?php if ( ! empty( $dash_plan['amount_label'] ) ) : ?>
                                        <div class="gs-mship-plan-price"><?php echo esc_html( $dash_plan['amount_label'] ); ?> <?php echo ! empty( $dash_plan['duration_unit'] ) ? esc_html( sprintf( /* translators: %s: Billing period unit, e.g. month. */ __( 'every %s', 'gend-society' ), $dash_plan['duration_unit'] ) ) : ''; ?></div>
                                    <?php endif; ?>
<?php if ( $gs_sa && empty( $dash_plan['amount_label'] ) && (float) ( $dash_plan['amount'] ?? 0 ) <= 0 ) : ?>
                                        <div class="gs-mship-plan-price"><?php esc_html_e( 'Free', 'gend-society' ); ?></div>
<?php endif; ?>
<?php if ( '' !== $gs_sa_inherit ) : ?>
                                        <div class="gs-dash-sa-inherit" data-gs-dash-inherit><?php echo esc_html( sprintf( /* translators: %s: gend.me group name. */ __( 'Included through %s', 'gend-society' ), $gs_sa_inherit ) ); ?></div>
<?php endif; ?>
                                </div>
                            </div>
<?php /* Phase 109-29: standalone UPGRADE opens gend.me's own Change Plan page (membership_url + ?ui=embed&plan_only=1&group=dashboard) in a popup (D14); control lines at column 0 keep hub/container output byte-identical. */ ?>
<?php if ( $gs_sa || $gs_launch ) : ?>
<?php if ( '' !== $gs_sa_change ) : ?>
                            <a class="gs-mship-action-btn gs-dash-sa-upgrade" data-gs-popup href="<?php echo esc_url( $gs_sa_change ); ?>" target="_blank" rel="opener"><?php echo esc_html( function_exists( 'gend_society_plan_change_label' ) ? gend_society_plan_change_label() : __( 'Upgrade', 'gend-society' ) ); ?></a>
<?php endif; ?>
<?php else : ?>
                            <button type="button" class="gs-mship-action-btn" data-gs-mship="upgrade-plan" data-group="dashboard" style="display: block; width: 100%; max-width: 420px; margin: 12px auto 0;" aria-expanded="false" aria-controls="gs-plan-picker-membership-top">
                                <?php esc_html_e( 'Upgrade', 'gend-society' ); ?>
                            </button>
                            <div class="gs-plan-picker" id="gs-plan-picker-membership-top" style="max-width: 420px; margin: 0 auto;" hidden></div>
<?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if ( ! empty( $dates['activated'] ) ) : ?>
                    <div class="gs-mship-row"><span class="label"><?php esc_html_e( 'Activated', 'gend-society' ); ?></span><span class="value"><?php echo esc_html( $dates['activated'] ); ?></span></div>
                <?php endif; ?>
<?php endif; // ! $gs_sa : brand plan strip ?>

                <!-- ── Gas Used / Server Costs / Backup Plan — 3-column row.
                     Moved above Storage. Gas Used now reads the real
                     vendor-app-manager gdc_gas_ledger total for this site
                     (gs_hosting_compute_gas_real_data() - same real query
                     the Hosting → Compute Gas sub-tab's own breakdown uses),
                     rather than the honest-placeholder it used to be before
                     that ledger/billing system existed.
                     Server Costs pulls the real vendor-app-manager 'server'
                     plan-attach products: whichever real server-subgroup
                     product is attached to this membership, else the
                     cheapest available real server tier ("From $X") - same
                     gs_hosting_server_price() source the Servers sub-tab's
                     own Upgrade flow uses. Backup Plan is real WP Ultimo
                     plan(s) under the 'backups' plan-attach type
                     (gdc_register_backups_plan_product(),
                     gdc_plan_attach_types()), sits last. ── -->
                <!-- ── Blockchain Compute Gas — bespoke "crypto ledger" hero,
                     NOT the shared gs_hosting_render_analytics_hero() other
                     sub-tabs (Media/Codebase/Tables/Backups) use - this one
                     gets its own richer treatment (gradient hero, glow accents,
                     color-coded stat cards) matching the visual language
                     already established for the real Compute Gas sub-tab's
                     own hero (.gs-compute-gas__hero in dashboard-hosting.php)
                     since this IS that same subject matter surfaced here on
                     the membership card. Data is unchanged from before:
                     gs_hosting_compute_gas_real_data() for consumption/
                     balance/invoices, gs_hosting_gas_earned_summary() for
                     real Gas Station device-owner earnings (station_user_id
                     on gdc_gas_ledger, paid out in real DGEN via
                     gdc_gas_credit_gcp_payee()), gs_hosting_server_price()
                     for Server Costs. ── -->
                <?php ob_start(); // the Compute Gas card is shown at the top of the Compute Gas tab ?>
                <div class="gs-blk gs-blk--gas">
                    <?php
                    $gs_gas_data   = function_exists( 'gend_society_hosting_compute_gas_real_data' ) ? gend_society_hosting_compute_gas_real_data() : array();
                    $gs_gas_earned = function_exists( 'gend_society_hosting_gas_earned_summary' ) ? gend_society_hosting_gas_earned_summary( get_current_user_id() ) : array();

                    $gs_gas_pending_payment = null;
                    foreach ( (array) ( $gs_gas_data['payments'] ?? array() ) as $gs_gp ) {
                        if ( ( $gs_gp['status'] ?? '' ) === 'pending' && ! empty( $gs_gp['pay_url'] ) ) {
                            $gs_gas_pending_payment = $gs_gp;
                            break;
                        }
                    }

                    $gs_server_price_membership = function_exists( 'gend_society_dashboard_get_membership' ) ? gend_society_dashboard_get_membership() : null;
                    $gs_server_price = function_exists( 'gend_society_hosting_server_price' ) ? gend_society_hosting_server_price( $gs_server_price_membership ) : array( 'current' => null, 'starting' => null );
                    $gs_server_count_label = '';
                    if ( ! empty( $gs_server_price['current']['label'] ) ) {
                        $gs_server_price_label = $gs_server_price['current']['label'] . ( ! empty( $gs_server_price['current']['unit'] ) ? ' / ' . $gs_server_price['current']['unit'] : '' );
                        $gs_server_count       = (int) ( $gs_server_price['current']['count'] ?? 0 );
                        if ( $gs_server_count > 0 ) {
                            $gs_server_count_label = sprintf( /* translators: %d: Number of servers. */ _n( '%d server attached', '%d servers attached', $gs_server_count, 'gend-society' ), $gs_server_count );
                        }
                    } elseif ( ! empty( $gs_server_price['starting']['label'] ) ) {
                        $gs_server_price_label = sprintf( /* translators: %s: Starting price. */ __( 'From %s', 'gend-society' ), $gs_server_price['starting']['label'] );
                        $gs_server_count_label = __( 'No servers attached', 'gend-society' );
                    } else {
                        $gs_server_price_label = __( 'Not available yet', 'gend-society' );
                    }

                    // Real this-month-vs-last-month GAS consumption trend, off
                    // the same real gdc_gas_ledger table gs_gas_data totals
                    // all-time - see gs_hosting_gas_month_over_month().
                    $gs_bcg_mom = function_exists( 'gend_society_hosting_gas_month_over_month' ) ? gend_society_hosting_gas_month_over_month() : array( 'direction' => 'flat', 'change_label' => __( 'No usage yet', 'gend-society' ) );
                    $gs_bcg_mom_dir = (string) ( $gs_bcg_mom['direction'] ?? 'flat' );
                    $gs_bcg_mom_accent = array( 'up' => '#ef4444', 'down' => '#22c55e', 'new' => '#4eaaff', 'flat' => '#94a3b8' )[ $gs_bcg_mom_dir ] ?? '#94a3b8';
                    $gs_bcg_mom_icon   = array( 'up' => 'dashicons-arrow-up-alt', 'down' => 'dashicons-arrow-down-alt', 'new' => 'dashicons-chart-line', 'flat' => 'dashicons-minus' )[ $gs_bcg_mom_dir ] ?? 'dashicons-minus';

                    // Same capability gate + embed-url mechanism the Storage
                    // cards' own Upgrade buttons use (gs_hosting_render_storage_resource_cards()
                    // below already renders the shared upgrade modal + its
                    // document-scoped click handler on this page, so this
                    // button just needs the matching data-gs-upgrade-open
                    // attributes - no new modal/JS required).
                    $gs_server_can_upgrade = gend_society_membership_viewer_can_manage()
                        || is_super_admin() // site-admin check, not a hub signal (104 audit)
                        || ( function_exists( 'gend_society_group_tabs_user_has_access' ) && gend_society_group_tabs_user_has_access() );
                    $gs_server_upgrade_attrs = ( $gs_server_can_upgrade && function_exists( 'gend_society_hosting_resource_upgrade_data_attrs' ) )
                        ? gend_society_hosting_resource_upgrade_data_attrs( 'server' )
                        : '';
                    // Raw same-origin embed URL for the Gas Station "Add a
                    // Device" modal's always-on inline Server-tab iframe
                    // below (a separate, non-click-triggered widget, unlike
                    // the data-gs-upgrade-open button above) - empty on a
                    // cross-origin install, where that pane falls back to
                    // its existing "not available" message rather than
                    // trying to drive an always-on iframe through the
                    // click-triggered proxy/picker flow.
                    $gs_server_same_origin = function_exists( 'gend_society_oauth_is_hub_site' ) ? gend_society_oauth_is_hub_site() : true;
                    $gs_server_embed_url = ( $gs_server_can_upgrade && $gs_server_same_origin && function_exists( 'gdc_plan_attach_resource_embed_url' ) )
                        ? gdc_plan_attach_resource_embed_url( 'server' )
                        : '';

                    $gs_bcg_next_bill = $gs_gas_pending_payment
                        ? __( 'Ready to pay', 'gend-society' )
                        : ( ! empty( $dates['renews'] ) ? $dates['renews'] : __( 'Not scheduled', 'gend-society' ) );
                    // Phase 109-29: on standalone every value above comes from GET /install/{id}/gas (the data helpers
                    // in dashboard-hosting.php branch on the runtime); Next Bill is the gas billing run, not the
                    // membership renewal.
                    $gs_sa_gas      = $gs_sa && function_exists( 'gend_society_dashboard_standalone_gas' ) ? gend_society_dashboard_standalone_gas() : array( 'state' => '', 'payload' => null );
                    $gs_sa_gas_ok   = $gs_sa && is_array( $gs_sa_gas['payload'] );
                    $gs_sa_gas_note = $gs_sa && ! $gs_sa_gas_ok && function_exists( 'gend_society_hosting_standalone_gas_data' ) ? (string) gend_society_hosting_standalone_gas_data()['message'] : '';
                    $gs_sa_add_url  = $gs_sa && function_exists( 'gend_society_dashboard_standalone_action_url' ) ? gend_society_dashboard_standalone_action_url( 'add_server' ) : '';
                    if ( $gs_sa ) {
                        $gs_sa_billing    = $gs_sa_gas_ok && isset( $gs_sa_gas['payload']['billing'] ) && is_array( $gs_sa_gas['payload']['billing'] ) ? $gs_sa_gas['payload']['billing'] : array();
                        $gs_bcg_next_bill = $gs_gas_pending_payment
                            ? __( 'Ready to pay', 'gend-society' )
                            : ( ! empty( $gs_sa_billing['next_run'] ) ? (string) $gs_sa_billing['next_run'] : __( 'Not scheduled', 'gend-society' ) );
                    }
                    ?>
                    <?php
                    // Brand redesign 2026-11-24: "Compute gas" heading, then You owe / You earn.
                    $gs_mx_num = function ( $label ) {
                        $n = (float) preg_replace( '/[^0-9.\-]/', '', (string) $label );
                        $r = round( $n, 2 );
                        return number_format_i18n( $r, floor( $r ) == $r ? 0 : 2 );
                    };
                    $gs_mx_owe     = $gs_mx_num( $gs_gas_data['unbilled_gas_label'] ?? '0' );
                    $gs_mx_owe_cad = number_format_i18n( round( (float) preg_replace( '/[^0-9.\-]/', '', (string) ( $gs_gas_data['unbilled_gas_label'] ?? '0' ) ), 2 ), 2 );
                    $gs_mx_earn    = (string) ( $gs_gas_earned['total_earned_dgen_label'] ?? '0.00 DGEN' );
                    $gs_mx_earn_n  = trim( preg_replace( '/\s*DGEN\s*$/i', '', $gs_mx_earn ) );
                    ?>
                    <div class="gs-mx-sechead">
                        <div>
                            <h3 class="gs-mx-h"><?php echo wp_kses( __( 'Compute <em>gas</em>', 'gend-society' ), array( 'em' => array() ) ); ?></h3>
<?php if ( $gs_sa ) : ?>
                            <p class="gs-mx-p"><?php echo esc_html( $gs_sa_gas_ok ? __( 'Compute gas of your gend.me account. 1 GAS = $1 CAD.', 'gend-society' ) : $gs_sa_gas_note ); ?></p>
<?php else : ?>
                            <p class="gs-mx-p"><?php esc_html_e( 'What this app uses on the Blockchain Compute network, and what your devices earn. 1 GAS = $1 CAD.', 'gend-society' ); ?></p>
<?php endif; ?>
                        </div>
<?php if ( $gs_sa && ! $gs_sa_gas_ok ) : ?>
                        <div class="gs-bcg-actions" hidden>
<?php else : ?>
                        <div class="gs-bcg-actions">
<?php endif; ?>
                            <button type="button" class="gs-mx-btn" data-gs-gas-open="history"><span class="dashicons dashicons-backup"></span><?php esc_html_e( 'History', 'gend-society' ); ?></button>
<?php if ( $gs_sa && '' !== $gs_sa_add_url ) : ?>
                            <a class="gs-mx-btn" data-gs-popup href="<?php echo esc_url( $gs_sa_add_url ); ?>" target="_blank" rel="opener"><span class="dashicons dashicons-networking"></span><?php esc_html_e( 'Add server', 'gend-society' ); ?></a>
<?php endif; ?>
                        </div>
                    </div>
<?php if ( $gs_sa && ! $gs_sa_gas_ok ) : ?>
                    <div class="gs-mx-money" hidden>
<?php else : ?>
                    <div class="gs-mx-money">
<?php endif; ?>
                        <div class="gs-mx-money__card is-owe">
                            <div class="gs-mx-money__top"><span class="gs-mx-label"><?php esc_html_e( 'You owe', 'gend-society' ); ?></span><span><?php esc_html_e( 'Invoiced on the 1st for the month before', 'gend-society' ); ?></span></div>
                            <div class="gs-mx-money__big"><b><?php echo esc_html( $gs_mx_owe ); ?></b> GAS <small><?php echo esc_html( sprintf( /* translators: %s: amount in Canadian dollars. */ __( '($%s CAD)', 'gend-society' ), $gs_mx_owe_cad ) ); ?></small></div>
                            <?php if ( $gs_gas_pending_payment ) : ?>
<?php if ( $gs_sa ) : ?>
                                <a href="<?php echo esc_url( $gs_gas_pending_payment['pay_url'] ); ?>" class="gs-mx-btn gs-mx-btn--cta" data-gs-popup target="_blank" rel="opener">
<?php else : ?>
                                <a href="<?php echo esc_url( $gs_gas_pending_payment['pay_url'] ); ?>" class="gs-mx-btn gs-mx-btn--cta">
<?php endif; ?>
                                    <?php echo esc_html( sprintf( /* translators: %s: Amount due. */ __( 'Pay %s', 'gend-society' ), $gs_gas_pending_payment['total_label'] ) ); ?>
                                </a>
                            <?php endif; ?>
                            <div class="gs-mx-tiles">
                                <div class="gs-mx-tile"><span class="gs-mx-label"><?php esc_html_e( 'Next bill', 'gend-society' ); ?></span><b><?php echo esc_html( $gs_bcg_next_bill ); ?></b></div>
                                <div class="gs-mx-tile"><span class="gs-mx-label"><?php esc_html_e( 'vs last month', 'gend-society' ); ?></span><b><?php echo esc_html( $gs_bcg_mom['change_label'] ?? __( 'No usage yet', 'gend-society' ) ); ?></b></div>
                                <div class="gs-mx-tile"><span class="gs-mx-label"><?php esc_html_e( 'Saved', 'gend-society' ); ?></span><b><?php echo esc_html( $gs_mx_num( $gs_gas_earned['saved_label'] ?? '0' ) . ' GAS' ); ?></b><small><?php esc_html_e( 'by your own compute', 'gend-society' ); ?></small></div>
                            </div>
                        </div>
                        <div class="gs-mx-money__card is-earn">
                            <div class="gs-mx-money__top"><span class="gs-mx-label"><?php esc_html_e( 'You earn', 'gend-society' ); ?></span><span><?php esc_html_e( '70% of the gas for jobs your devices run', 'gend-society' ); ?></span></div>
                            <div class="gs-mx-money__big"><b><?php echo esc_html( $gs_mx_earn_n ); ?></b> DGEN</div>
                            <div class="gs-mx-tiles">
                                <div class="gs-mx-tile"><span class="gs-mx-label"><?php esc_html_e( 'Awaiting payment', 'gend-society' ); ?></span><b><?php echo esc_html( $gs_gas_earned['awaiting_label'] ?? '0.00 DGEN' ); ?></b></div>
                                <div class="gs-mx-tile"><span class="gs-mx-label"><?php esc_html_e( 'Paid out', 'gend-society' ); ?></span><b><?php echo esc_html( $gs_gas_earned['completed_label'] ?? '0.00 DGEN' ); ?></b></div>
                                <button type="button" class="gs-mx-tile gs-mx-tile--btn" data-gs-gas-open="devices"><span class="gs-mx-label"><?php esc_html_e( 'Devices', 'gend-society' ); ?></span><b><?php esc_html_e( 'View devices', 'gend-society' ); ?> &rsaquo;</b></button>
                            </div>
                        </div>
                    </div>
                </div>
                <?php $gs_blk_gas = ob_get_clean(); ?>

                <!-- ── Email hosting — the Backups card's markup + popup for the Emails plans (storage + sending),
                     placed above Backups (gend_society_render_email_plan_card()). ── -->
                <?php
                ob_start();
                gend_society_render_email_plan_card( array( 'context' => 'dashboard' ) );
                $gs_blk_email = ob_get_clean();
                ?>

                <!-- ── Backups — full-width bespoke hero (2-column: badge/
                     title/sub on the left, action buttons in their own
                     column on the right), placed BEFORE Storage below since
                     backup plans protect those containers. Usage stats live
                     on the real Hosting-tab Backups sub-tab's own hero
                     instead (gs_hosting_render_backups_section()) - this
                     summary card only needs plan status + actions. Backup
                     Plan pricing tiers are real WP Ultimo plan(s) under the
                     'backups' plan-attach type
                     (gdc_register_backups_plan_product(),
                     gdc_plan_attach_types()). ── -->
                <?php ob_start(); // the Backups card is shown at the top of Storage > Backups ?>
                <div class="gs-blk gs-blk--backups">
                    <?php
                    // Backup Plan pricing tiers — real WP Ultimo plan(s) under the
                    // 'backups' plan-attach type (gdc_register_backups_plan_product(),
                    // gdc_plan_attach_types()). Folded into this hero's cta row
                    // (Upgrade/Current Plan/Coming Soon) + a stats2 row (name+price)
                    // instead of a separate floating card below it.
                    $gs_backup_plans     = function_exists( 'gdc_plan_attach_get_plans' ) ? gdc_plan_attach_get_plans( 'backups' ) : array();

                    // Which backups-subgroup product (if any) is already attached to
                    // this membership - same get_all_products()/subgroup pattern
                    // gs_hosting_server_price() uses for Server Costs above, so an
                    // already-purchased tier reads as "Current Plan" rather than
                    // just another Upgrade button.
                    $gs_backup_membership = function_exists( 'gend_society_dashboard_get_membership' ) ? gend_society_dashboard_get_membership() : null;
                    // A membership can hold a backup STORAGE plan and a backup
                    // FREQUENCY add-on at the same time, so collect every
                    // backups-subgroup product, not just the first.
                    $gs_backup_current_names = array();
                    if ( $gs_backup_membership && is_object( $gs_backup_membership ) && method_exists( $gs_backup_membership, 'get_all_products' ) ) {
                        foreach ( (array) $gs_backup_membership->get_all_products() as $gs_bp_row ) {
                            $gs_bp_prod = is_array( $gs_bp_row ) && isset( $gs_bp_row['product'] ) ? $gs_bp_row['product'] : null;
                            if ( $gs_bp_prod && is_object( $gs_bp_prod ) && method_exists( $gs_bp_prod, 'get_subgroup' )
                                && strtolower( (string) $gs_bp_prod->get_subgroup() ) === 'backups' && method_exists( $gs_bp_prod, 'get_name' ) ) {
                                $gs_backup_current_names[] = (string) $gs_bp_prod->get_name();
                            }
                        }
                    }
                    // A web app (or gend.me's page for one): no hub-only lookups; gend.me reports its backups plan.
                    $gs_bk_remote = function_exists( 'gend_society_hosting_backups_remote_status' ) ? gend_society_hosting_backups_remote_status() : null;
                    if ( empty( $gs_backup_current_names ) && $gs_bk_remote ) {
                        $gs_backup_current_names = $gs_bk_remote['names'];
                        if ( empty( $gs_backup_current_names ) && $gs_bk_remote['has_plan'] ) {
                            $gs_backup_current_names = array( __( 'Backup Plan', 'gend-society' ) );
                        }
                    }
                    $gs_bk_has_plan     = ! empty( $gs_backup_current_names );
                    $gs_bk_current_name = implode( ' + ', $gs_backup_current_names );
                    // Phase 109-29 (D33): standalone reads GET /install/{id}/backups-status. A Connected install
                    // (hosted false) shows "After migration" and no dead buttons; a hosted record gets Choose a plan
                    // (popup), Backup now and Manage Backups.
                    $gs_sa_bk = $gs_sa && function_exists( 'gend_society_dashboard_standalone_backups_view' ) ? gend_society_dashboard_standalone_backups_view() : array();
                    ?>
                    <div class="gs-bk-hero">
                        <div class="gs-bk-main">
<?php if ( $gs_sa ) : ?>
                                <span class="gs-bk-badge is-neutral" data-gs-dash-backups-state="<?php echo esc_attr( (string) ( $gs_sa_bk['state'] ?? '' ) ); ?>"><span class="dashicons dashicons-backup"></span><?php echo esc_html( (string) ( $gs_sa_bk['badge'] ?? '' ) ); ?></span>
<?php else : ?>
                            <?php if ( empty( $gs_backup_plans ) && ! $gs_bk_remote ) : ?>
                                <span class="gs-bk-badge is-neutral"><span class="dashicons dashicons-backup"></span><?php esc_html_e( 'No Backup Plans Configured', 'gend-society' ); ?></span>
                            <?php elseif ( $gs_bk_has_plan ) : ?>
                                <span class="gs-bk-badge"><span class="dashicons dashicons-backup"></span><?php echo esc_html( sprintf( /* translators: %s: Backup plan name. */ __( 'Active: %s', 'gend-society' ), $gs_bk_current_name ) ); ?></span>
                            <?php else : ?>
                                <span class="gs-bk-badge is-warn"><span class="dashicons dashicons-backup"></span><?php esc_html_e( 'No Active Plan', 'gend-society' ); ?></span>
                            <?php endif; ?>
<?php endif; ?>
                            <h2 class="gs-bk-title"><?php esc_html_e( 'Backups', 'gend-society' ); ?></h2>
<?php if ( $gs_sa ) : ?>
                            <p class="gs-bk-sub"><?php echo esc_html( (string) ( $gs_sa_bk['text'] ?? '' ) ); ?></p>
<?php else : ?>
                            <p class="gs-bk-sub"><?php esc_html_e( 'Daily automatic snapshots plus on-demand backups, protecting the storage containers below.', 'gend-society' ); ?></p>
<?php endif; ?>
                        </div>
                        <div class="gs-bk-actions">
                            <?php
                            // ONE button opening the backups plan picker (storage
                            // tiers + frequency add-ons, current plan marked) -
                            // not one button per product.
                            $gs_bk_upgrade_attrs = ( ( ! empty( $gs_backup_plans ) || $gs_bk_remote ) && function_exists( 'gend_society_hosting_resource_upgrade_data_attrs' ) )
                                ? gend_society_hosting_resource_upgrade_data_attrs( 'backups' )
                                : '';
            // A web app (and gend.me's page for one): the two-set picker (storage + frequency) in a popup.
            $gs_bk_twoset = function_exists( 'gend_society_twoset_picker_enabled' ) && gend_society_twoset_picker_enabled() && ( ! empty( $gs_backup_plans ) || $gs_bk_remote );
            if ( $gs_bk_twoset ) {
                gend_society_twoset_picker_assets();
                if ( '' === $gs_bk_upgrade_attrs ) { $gs_bk_upgrade_attrs = 'data-resource-type="backups"'; }
            }
                            if ( $gs_bk_upgrade_attrs !== '' ) : ?>
                                <button type="button"
                                        class="gs-bk-btn gs-bk-btn--cta gs-upgrade-cta"<?php echo $gs_bk_twoset ? ' data-gs-twoset="backups"' : ''; ?>
                                        data-gs-upgrade-open
                                        data-resource="backups"
                                        data-resource-label="<?php esc_attr_e( 'Backups', 'gend-society' ); ?>"
                                        <?php echo $gs_bk_upgrade_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute string built by gs_hosting_resource_upgrade_data_attrs(); every value esc_attr()'d there. ?>>
                                    <span class="dashicons dashicons-money-alt"></span>
                                    <?php echo esc_html( $gs_bk_has_plan ? __( 'Change plan', 'gend-society' ) : __( 'Choose a plan', 'gend-society' ) ); ?>
                                </button>
                            <?php endif; ?>
<?php if ( $gs_sa ) : ?>
<?php if ( '' !== (string) ( $gs_sa_bk['choose_url'] ?? '' ) ) : ?>
                            <a class="gs-bk-btn gs-bk-btn--cta" data-gs-popup href="<?php echo esc_url( $gs_sa_bk['choose_url'] ); ?>" target="_blank" rel="opener"><span class="dashicons dashicons-money-alt"></span><?php echo esc_html( '' !== (string) ( $gs_sa_bk['plan'] ?? '' ) ? __( 'Change plan', 'gend-society' ) : __( 'Choose a plan', 'gend-society' ) ); ?></a>
<?php endif; ?>
<?php if ( ! empty( $gs_sa_bk['backup_now'] ) ) : ?>
                            <button type="button" class="gs-bk-btn" data-gs-mship="backup-now"><span class="dashicons dashicons-backup"></span><?php esc_html_e( 'Backup now', 'gend-society' ); ?></button>
<?php endif; ?>
<?php if ( ! empty( $gs_sa_bk['hosted'] ) ) : ?>
                            <button type="button" class="gs-bk-btn" data-gs-hosting-goto="backups"><span class="dashicons dashicons-list-view"></span><?php esc_html_e( 'Manage Backups', 'gend-society' ); ?></button>
<?php elseif ( '' !== (string) ( $gs_sa_bk['learn_url'] ?? '' ) ) : ?>
                            <a class="gs-bk-btn" href="<?php echo esc_url( $gs_sa_bk['learn_url'] ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-external"></span><?php echo esc_html( ! empty( $gs_sa_bk['moved'] ) ? __( 'Open your new site', 'gend-society' ) : __( 'Learn more', 'gend-society' ) ); ?></a>
<?php endif; ?>
<?php else : ?>
                            <button type="button" class="gs-bk-btn" data-gs-mship="backup-now"><span class="dashicons dashicons-backup"></span><?php esc_html_e( 'Backup now', 'gend-society' ); ?></button>
                            <button type="button" class="gs-bk-btn" data-gs-hosting-goto="backups"><span class="dashicons dashicons-list-view"></span><?php esc_html_e( 'Manage Backups', 'gend-society' ); ?></button>
<?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php $gs_blk_backups = ob_get_clean(); ?>

                <?php // Owner 2026-11-30: the Storage tab's Media / Database / Codebase usage cards were removed (they repeated
                      // the Media, Tables and Codebase sub-tabs below). ?>
            </div>

        </div>

        <!-- ── Tabs: Hosting / Feature Suite / Project Contracts ──
             Settings and User Access now live inside Hosting (Dashboard / User Access sub-tabs).
             Compute Gas also now lives inside Hosting (Hosting → Compute Gas sub-tab). -->
        <?php
        $gs_can_manage     = gend_society_membership_viewer_can_manage();
        $gs_can_list_users = current_user_can( 'list_users' );
        // Hosting is the first (default) tab, so saving App Settings / an application password
        // (redirect + flag) lands back on it; the User Access form (POST) returns to its
        // sub-tab, and the Permalinks save redirects with gs_section=permalinks.
        $gs_hosting_section = 'dashboard';
        if ( isset( $_GET['gs_section'] ) && 'permalinks' === $_GET['gs_section'] ) {
            $gs_hosting_section = 'permalinks';
        }
        // Feature Suite tab removed - Dashboards moved to Hosting -> Codebase,
        // User Access moved to Project Contracts -> User Access (its own
        // independent selector there, separate from pm-admin.js's own tabs).
        $gs_project_contracts_section = 'workspace';
        // Owner 2026-11-19: the Projects tab is removed from every membership popup and the wp-admin dashboard (the
        // group's own Projects page keeps the workspace). Its panel wrapper stays: it also holds the Gas popups.
        $gs_show_projects   = false;
        $gs_default_tab     = $gs_can_manage || ! $gs_show_projects ? 'app' : 'project-contracts';
        // ?gs_tab= deep link (e.g. a chatflow's "Open the sequence project" redirect lands on
        // ?gs_tab=project-contracts&pm_project=<id>, and pm-admin.js opens that project). App/Hosting stay
        // manager-only, exactly as their tab buttons are.
        $gs_tab_req = isset( $_GET['gs_tab'] ) ? sanitize_key( wp_unslash( $_GET['gs_tab'] ) ) : '';
        if ( ( $gs_show_projects && 'project-contracts' === $gs_tab_req ) || ( $gs_can_manage && in_array( $gs_tab_req, array( 'app', 'hosting', 'compute-gas' ), true ) ) ) {
            $gs_default_tab = $gs_tab_req;
        }
        if ( $gs_show_projects && isset( $_POST['gs_feature_access_nonce'] ) ) {
            // feature-access.php posts to itself (action=""); on reload, reopen
            // Project Contracts on its User Access panel instead of losing place.
            $gs_project_contracts_section = 'user-access';
            $gs_default_tab               = 'project-contracts';
        }
        // Front-end membership popup's "Open Full Hosting Tools" button loads
        // this page inside an iframe (?gdc_dash_embed=1, see
        // gs_dashboard_allow_embed_framing() in pages/dashboard.php) and wants
        // to land straight on the Hosting tab (Compute Gas/Servers/Storage/
        // Tables) instead of App - App's own Dashboard sub-view otherwise just
        // duplicates the popup's own hosting-grid summary cards.
        if ( $gs_can_manage && ! empty( $_GET['gdc_dash_embed'] ) ) {
            $gs_default_tab = 'hosting';
        }
        ?>
        <?php // 7-day trial: days left, Pay now and Change plan (the trial carries over to the new plan).
              if ( function_exists( 'gend_society_trial_banner_html' ) ) { echo gend_society_trial_banner_html(); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
        ?>
        <?php // Dashboards the plan includes but this site does not have yet: live progress while they are installed.
              if ( function_exists( 'gend_society_feature_setup_panel_html' ) ) { echo gend_society_feature_setup_panel_html(); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
        ?>
        <?php // Free plan: a banner to unlock the dashboards (each plan has an info button that opens Storage > Codebase > Dashboards).
              if ( function_exists( 'gend_society_unlock_banner_html' ) ) { echo gend_society_unlock_banner_html(); } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built. ?>
        <?php // Owner 2026-11-30: the App tab's three "Manage this web app" cards (Hosting and storage, Compute gas,
              // AI Web Builder tokens) were removed; Storage and Compute gas have their own top tabs. ?>
        <div class="gs-mship-tabs">
            <?php ob_start(); // Brand redesign: the tab bar is printed under the header (GS_MX_TABS slot). ?>
            <div class="gs-mship-tabs-nav" role="tablist">
                <?php if ( $gs_can_manage ) : ?>
                    <button type="button" class="gs-mship-tab-btn<?php echo 'app' === $gs_default_tab ? ' is-active' : ''; ?>" data-tab="app" role="tab"><span class="dashicons dashicons-admin-home gs-mship-tab-icon"></span><?php esc_html_e( 'App', 'gend-society' ); ?></button>
                    <button type="button" class="gs-mship-tab-btn<?php echo 'hosting' === $gs_default_tab ? ' is-active' : ''; ?>" data-tab="hosting" role="tab"><span class="dashicons dashicons-cloud gs-mship-tab-icon"></span><?php esc_html_e( 'Storage', 'gend-society' ); ?></button>
                    <button type="button" class="gs-mship-tab-btn<?php echo 'compute-gas' === $gs_default_tab ? ' is-active' : ''; ?>" data-tab="compute-gas" role="tab"><span class="dashicons dashicons-superhero gs-mship-tab-icon"></span><?php esc_html_e( 'Compute gas', 'gend-society' ); ?></button>
                    <!--GS_MX_ACCESS_TAB-->
                <?php endif; ?>
                <?php if ( $gs_show_projects ) : ?>
                <button type="button" class="gs-mship-tab-btn<?php echo $gs_default_tab === 'project-contracts' ? ' is-active' : ''; ?>" data-tab="project-contracts" role="tab"><span class="dashicons dashicons-portfolio gs-mship-tab-icon"></span><?php esc_html_e( 'Projects', 'gend-society' ); ?></button>
                <?php endif; ?>
                <?php // Domain + Backups removed from the top tab strip — both
                      // now live inside Hosting (Hosting → Domains / Backups).
                ?>
            </div>
            <?php $gs_mx_tabs = (string) ob_get_clean(); ?>

            <?php // Feature Suite tab removed - Plans is already covered by the
                  // Membership card's own Dashboard Plan Membership card at the
                  // top of the page, Dashboards moved to Hosting -> Codebase,
                  // and User Access moved to Project Contracts -> User Access.
            ?>

            <?php if ( $gs_can_manage ) : ?>
            <!-- App tab (Dashboard [App Settings on top] / Domains / Permalinks / Logs) -->
            <div class="gs-mship-tab-panel<?php echo 'app' === $gs_default_tab ? ' is-active' : ''; ?>" data-panel="app" role="tabpanel">
                <?php
                if ( function_exists( 'gend_society_render_hosting_tab' ) ) {
                    gend_society_render_hosting_tab( $payload, array(
                        'with_settings'    => true,
                        'with_permalinks'  => true,
                        'active_section'   => $gs_hosting_section,
                        'section_group'    => 'app',
                        'access_tab'       => true, // Owner 2026-11-30: Access is a top tab beside Compute gas, not an App sub-tab.
                    ) );
                }
                ?>
            </div>

            <?php
            // Access top tab (owner 2026-11-30): the group's Organization > Access settings, handed back by the App
            // console (access_tab) instead of drawn as its sub-tab. Only where that console found something to show.
            $gs_mx_access = isset( $GLOBALS['gend_society_app_access_html'] ) ? (string) $GLOBALS['gend_society_app_access_html'] : '';
            unset( $GLOBALS['gend_society_app_access_html'] );
            $gs_mx_tabs   = str_replace(
                '<!--GS_MX_ACCESS_TAB-->',
                '' !== $gs_mx_access ? '<button type="button" class="gs-mship-tab-btn" data-tab="access" role="tab"><span class="dashicons dashicons-lock gs-mship-tab-icon"></span>' . esc_html__( 'Access', 'gend-society' ) . '</button>' : '',
                $gs_mx_tabs
            );
            ?>
            <?php if ( '' !== $gs_mx_access ) : ?>
            <div class="gs-mship-tab-panel" data-panel="access" role="tabpanel">
                <div class="gs-mx-access"><?php echo $gs_mx_access; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by gend_society_render_hosting_tab() / the projects plugin. ?></div>
            </div>
            <?php endif; ?>

            <!-- Hosting tab (Compute Gas / Servers / Storage / Tables) -->
            <?php // One console serves two top-level tabs: Storage (Backups / Media / Codebase / Tables / Email) and Compute Gas.
                  // data-view says which; the tab buttons flip it (see the Tabs script) and CSS shows the matching top block + sub-tabs. ?>
            <div class="gs-mship-tab-panel<?php echo in_array( $gs_default_tab, array( 'hosting', 'compute-gas' ), true ) ? ' is-active' : ''; ?>" data-panel="hosting" data-view="<?php echo 'compute-gas' === $gs_default_tab ? 'gas' : 'storage'; ?>" role="tabpanel">
                <?php // Owner 2026-11-30: the Storage tab keeps its Rescan button (it was on the removed usage cards). ?>
                <style>.gs-mx-rescan{display:flex;flex-direction:row-reverse;align-items:center;justify-content:flex-start;gap:12px;flex-wrap:wrap;margin:0 0 14px}.gs-mx-rescan .gs-hosting__feedback:empty{display:none}.gs-mx-migrate{margin-top:14px;margin-bottom:14px}</style>
                <div class="gs-view gs-view--storage gs-mx-rescan">
                    <button type="button" class="gs-hosting__btn gs-mx-btn" data-gs-hosting="media-rescan"><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'Rescan', 'gend-society' ); ?></button>
                    <div class="gs-hosting__feedback" data-gs-hosting-feedback="media"></div>
                    <?php if ( function_exists( 'gend_society_hosting_rescan_script' ) ) { gend_society_hosting_rescan_script(); } ?>
                </div>
                <div class="gs-view gs-view--gas"><?php echo isset( $gs_blk_gas ) ? $gs_blk_gas : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered above. ?></div>
                <?php
                if ( function_exists( 'gend_society_render_hosting_tab' ) ) {
                    gend_society_render_hosting_tab( $payload, array(
                        'with_compute_gas' => true,
                        'section_group'    => 'hosting',
                        'active_section'   => 'compute-gas' === $gs_default_tab ? 'compute-gas' : 'backups',
                        'panel_top'        => array( 'backups' => isset( $gs_blk_backups ) ? $gs_blk_backups : '' ),
                        'panel_extra'      => array( 'email' => isset( $gs_blk_email ) ? $gs_blk_email : '' ),
                    ) );
                }
                ?>
            </div>

            <?php endif; ?>

            <!-- Project Contracts tab — this install's own Workspace/Projects dashboard: the
                 SAME render the front-end group tab uses at /groups/{slug}/projects/ (Consult /
                 Developers / Proposals / Projects / Sequences / Calendar / Applications / My Tasks),
                 for the BuddyPress group this install is paired to ($group['id'], from the
                 gdc_bp_group_id site meta — see gs_membership_payload_from_local()). Full render
                 (not the AJAX "light" mode), so every sub-tab matches the live group page exactly. -->
            <div class="gs-mship-tab-panel<?php echo $gs_default_tab === 'project-contracts' ? ' is-active' : ''; ?>" data-panel="project-contracts" role="tabpanel">
                <?php if ( $gs_show_projects ) : // Owner 2026-11-19: Projects removed; the Gas popups below stay. ?>
                <style>
                /* A legacy stylesheet (projects/assets/psoo-front.css) still loaded on this page
                   redefines .psoo-pm-panel with opacity/visibility instead of display:none, and
                   loads after pm-admin.css — so every sub-tab of the Workspace below (Consult /
                   Developers / Proposals / Projects / Sequences / Calendar / Applications / My
                   Tasks) stacks at full height simultaneously instead of only the active one
                   showing. Restore pm-admin.js's own .psoo-pm-panel--active class as the one
                   source of truth for this embed. */
                [data-panel="project-contracts"] .psoo-pm-panel:not(.psoo-pm-panel--active),
                [data-panel="project-contracts"] .psoo-pm-subpanel:not(.psoo-pm-panel--active),
                [data-panel="project-contracts"] .psoo-pm-tertiary-panel:not(.psoo-pm-panel--active) { display: none !important; }
                [data-panel="project-contracts"] .psoo-pm-panel.psoo-pm-panel--active { display: block !important; opacity: 1 !important; visibility: visible !important; transform: none !important; pointer-events: auto !important; }

                /* Restyle the Consult/Developers/Proposals/.../My Tasks tab row to match
                   the Hosting and Feature Suite tabs' own sidebar (.gs-hosting__sidebar /
                   .gs-hosting__nav), instead of psoo-front.css's rounded-pill/gradient look
                   (which loads after pm-admin.css and wins the cascade otherwise). */
                [data-panel="project-contracts"] .psoo-pm-wrap { display: flex !important; align-items: stretch !important; gap: 24px !important; min-height: 0 !important; background: transparent !important; }
                [data-panel="project-contracts"] .psoo-pm-tabs { flex: 0 0 220px !important; display: flex !important; flex-direction: column !important; justify-content: flex-start !important; align-self: flex-start !important; gap: 4px !important; padding: 0 16px 0 0 !important; margin: 0 !important; background: transparent !important; border-bottom: 0 !important; border-right: 1px solid rgba(255,255,255,0.08) !important; overflow: visible !important; position: sticky !important; top: 32px !important; }
                [data-panel="project-contracts"] .psoo-pm-tab { position: static !important; display: flex !important; align-items: center !important; gap: 10px !important; width: 100% !important; padding: 10px 14px !important; border-radius: 8px !important; background: transparent !important; border: 0 !important; color: var(--gs-muted, #94a3b8) !important; font-size: 0.9rem !important; font-weight: 600 !important; text-transform: none !important; letter-spacing: normal !important; backdrop-filter: none !important; box-shadow: none !important; transform: none !important; }
                [data-panel="project-contracts"] .psoo-pm-tab::after { content: none !important; }
                [data-panel="project-contracts"] .psoo-pm-tab:hover { background: rgba(255,255,255,0.04) !important; color: #fff !important; transform: none !important; box-shadow: none !important; }
                [data-panel="project-contracts"] .psoo-pm-tab.psoo-pm-tab--active,
                [data-panel="project-contracts"] .psoo-pm-tab.is-active { background: rgba(78,170,255,0.12) !important; color: #4eaaff !important; border: 0 !important; box-shadow: none !important; }
                [data-panel="project-contracts"] .psoo-pm-panels { flex: 1 1 auto !important; min-width: 0 !important; padding: 0 !important; }
                @media (max-width: 820px) {
                    [data-panel="project-contracts"] .psoo-pm-wrap { flex-direction: column !important; }
                    [data-panel="project-contracts"] .psoo-pm-tabs { position: static !important; flex: none !important; flex-direction: row !important; flex-wrap: wrap !important; border-right: 0 !important; border-bottom: 1px solid rgba(255,255,255,0.08) !important; padding: 0 0 12px !important; }
                }
            </style>

            <?php if ( 'project-contracts' === $gs_default_tab ) : ?>
            <?php echo gend_society_membership_projects_html( is_array( $group ?? null ) ? $group : array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the workspace escapes its own markup. ?>
            <?php else : ?>
            <!-- Loaded when the tab is first shown (gend_society_membership_projects_html): most of the dashboard's weight. -->
            <div class="gs-pc-lazy" data-gs-pc-lazy="1"><div class="gs-mship-empty"><?php esc_html_e( 'Loading projects…', 'gend-society' ); ?></div></div>
            <script>
            (function () {
                var box = document.querySelector('[data-gs-pc-lazy]');
                var panel = box && box.closest('[data-panel="project-contracts"]');
                if (!panel) { return; }
                var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
                var nonce = <?php echo wp_json_encode( wp_create_nonce( 'gs_membership_action' ) ); ?>;
                var started = false;
                function run(container) {
                    var list = [].slice.call(container.querySelectorAll('script'));
                    (function next() {
                        var old = list.shift(); if (!old) { return; }
                        var s = document.createElement('script');
                        [].slice.call(old.attributes).forEach(function (a) { s.setAttribute(a.name, a.value); });
                        if (old.src) { s.onload = s.onerror = next; s.src = old.src; old.parentNode.replaceChild(s, old); }
                        else { s.text = old.text; old.parentNode.replaceChild(s, old); next(); }
                    })();
                }
                function load() {
                    if (started || !panel.classList.contains('is-active')) { return; }
                    started = true;
                    var fd = new FormData(); fd.append('action', 'gend_society_membership_projects_html'); fd.append('nonce', nonce);
                    fetch(ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
                        if (!j || !j.success || !j.data) { throw new Error((j && j.data && j.data.message) || 'Could not load projects.'); }
                        box.innerHTML = j.data.html; run(box);
                    }).catch(function (e) { started = false; box.innerHTML = '<div class="gs-mship-empty"></div>'; box.firstChild.textContent = e.message || 'Could not load projects.'; });
                }
                new MutationObserver(load).observe(panel, { attributes: true, attributeFilter: ['class'] });
                load();
            })();
            </script>
            <?php endif; ?>

            <?php if ( $gs_can_list_users ) : ?>
            <!-- ── User Access, injected as a real sibling of Consult / Developers /
                 Proposals / Projects / ... rather than a separate outer wrapper.
                 $gs_pc_html above is a THIRD-PARTY plugin's own rendered string
                 (PSOO_Project_Manager_Group_Extension), so its .psoo-pm-tabs /
                 .psoo-pm-panels markup isn't something this file can safely
                 string-patch — instead this content is rendered here, off to
                 the side (hidden), and the script below moves it into that
                 same real list client-side once the DOM exists, reusing the
                 exact .psoo-pm-tab / .psoo-pm-panel / *--active classes that
                 system's own CSS (above) and click handling already key off. ── -->
            <div id="gs-pc-user-access-source" hidden>
                <span class="dashicons dashicons-admin-users"></span>
                <span><?php esc_html_e( 'User Access', 'gend-society' ); ?></span>
                <div data-gs-pc-user-access-body>
                    <?php
                    if ( defined( 'GEND_SOCIETY_DIR' ) && file_exists( GEND_SOCIETY_DIR . 'inc/pages/feature-access.php' ) ) {
                        ( static function () {
                            require GEND_SOCIETY_DIR . 'inc/pages/feature-access.php';
                        } )();
                    }
                    ?>
                </div>
            </div>
            <script>
            (function () {
                var pcRoot = document.querySelector('[data-panel="project-contracts"]');
                if (!pcRoot || pcRoot.dataset.pcUaInited === '1') return;
                var src = document.getElementById('gs-pc-user-access-source');
                var tabsList  = pcRoot.querySelector('.psoo-pm-tabs');
                var panelList = pcRoot.querySelector('.psoo-pm-panels');
                if (!src || !tabsList || !panelList) return; // group not linked / workspace didn't render — nothing to attach to
                pcRoot.dataset.pcUaInited = '1';

                var label = src.querySelector('span:nth-child(2)').textContent;
                var iconHtml = src.querySelector('.dashicons').outerHTML;
                var body = src.querySelector('[data-gs-pc-user-access-body]');
                var reopenOnUserAccess = <?php echo wp_json_encode( 'user-access' === $gs_project_contracts_section ); ?>;

                var tab = document.createElement('button');
                tab.type = 'button';
                tab.className = 'psoo-pm-tab';
                tab.setAttribute('data-gs-pc-user-access-tab', '1');
                tab.setAttribute('role', 'tab');
                tab.innerHTML = iconHtml + ' <span>' + label + '</span>';
                tabsList.appendChild(tab);

                var panel = document.createElement('div');
                panel.className = 'psoo-pm-panel';
                panel.setAttribute('data-gs-pc-user-access-panel', '1');
                panel.appendChild(body);
                panelList.appendChild(panel);
                src.remove();

                function activateUserAccess() {
                    tabsList.querySelectorAll('.psoo-pm-tab').forEach(function (t) {
                        t.classList.toggle('psoo-pm-tab--active', t === tab);
                        t.classList.toggle('is-active', t === tab);
                    });
                    panelList.querySelectorAll('.psoo-pm-panel').forEach(function (p) {
                        p.classList.toggle('psoo-pm-panel--active', p === panel);
                    });
                }
                tab.addEventListener('click', activateUserAccess);
                if (reopenOnUserAccess) { activateUserAccess(); }

                // Defensive: whichever REAL tab the operator clicks, make sure
                // this injected panel/tab step back down even if pm-admin.js's
                // own handler doesn't already sweep every .psoo-pm-panel (it
                // most likely does, via a live querySelectorAll, but this
                // costs nothing to also guarantee).
                tabsList.addEventListener('click', function (e) {
                    var clicked = e.target.closest('.psoo-pm-tab');
                    if (!clicked || clicked === tab) return;
                    tab.classList.remove('psoo-pm-tab--active', 'is-active');
                    panel.classList.remove('psoo-pm-panel--active');
                });
            })();
            </script>
            <?php endif; ?>
            <?php endif; // $gs_show_projects ?>

            <?php // Domain + Backups panels removed from the top tab strip.
                  // Equivalent UI lives at Hosting → Domains and Hosting → Backups.
                  // The AJAX endpoints (gs_membership_domain_*, gs_membership_backup_*)
                  // are still registered and used by the Hosting sub-panels.
            ?>

            <!-- ── Gas Used: History popup — real gdc_gas_ledger rows
                 (gs_hosting_gas_history_rows()), rendered server-side and
                 filtered client-side (used/earned/all), same pattern the
                 Backups/Logs filter rows already use elsewhere. ── -->
            <div class="gs-gas-modal" id="gs-gas-history-modal" hidden aria-hidden="true">
                <div class="gs-gas-modal__overlay" data-gs-gas-close></div>
                <div class="gs-gas-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="gs-gas-history-title">
                    <header class="gs-gas-modal__header">
                        <h3 id="gs-gas-history-title"><span class="dashicons dashicons-backup" style="color:#4eaaff;"></span><?php esc_html_e( 'GAS History', 'gend-society' ); ?></h3>
                        <button type="button" class="gs-gas-modal__close" data-gs-gas-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
                    </header>
                    <div class="gs-gas-modal__body">
                        <div class="gs-gas-history-filters" role="tablist">
                            <button type="button" class="gs-gas-filter is-active" data-gs-gas-filter="all"><?php esc_html_e( 'All', 'gend-society' ); ?></button>
                            <button type="button" class="gs-gas-filter" data-gs-gas-filter="used"><?php esc_html_e( 'Used', 'gend-society' ); ?></button>
                            <button type="button" class="gs-gas-filter" data-gs-gas-filter="earned"><?php esc_html_e( 'Earned', 'gend-society' ); ?></button>
                        </div>
                        <?php $gs_gas_history = function_exists( 'gend_society_hosting_gas_history_rows' ) ? gend_society_hosting_gas_history_rows( 100 ) : array(); ?>
                        <?php if ( empty( $gs_gas_history ) ) : ?>
                            <p style="color: var(--gs-muted, #94a3b8); font-style: italic; text-align: center; padding: 24px 0;"><?php esc_html_e( 'No GAS activity recorded yet.', 'gend-society' ); ?></p>
                        <?php else : ?>
                            <table class="gs-hosting__table" id="gs-gas-history-table">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e( 'Date', 'gend-society' ); ?></th>
                                        <th><?php esc_html_e( 'Type', 'gend-society' ); ?></th>
                                        <th><?php esc_html_e( 'Detail', 'gend-society' ); ?></th>
                                        <th style="text-align: right;"><?php esc_html_e( 'Amount', 'gend-society' ); ?></th>
                                        <th><?php esc_html_e( 'Status', 'gend-society' ); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ( $gs_gas_history as $gs_h ) : ?>
                                        <tr data-direction="<?php echo esc_attr( $gs_h['direction'] ); ?>">
                                            <td><?php echo esc_html( $gs_h['created_at'] ); ?></td>
                                            <td><span class="gs-hosting__pill <?php echo $gs_h['direction'] === 'earned' ? 'is-ok' : 'is-warn'; ?>"><?php echo esc_html( ucfirst( $gs_h['direction'] ) ); ?></span></td>
                                            <td><?php echo esc_html( $gs_h['label'] ); ?></td>
                                            <td style="text-align: right;"><?php echo esc_html( $gs_h['amount_label'] ); ?></td>
                                            <td><?php echo esc_html( ucfirst( $gs_h['status'] ) ); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ── Gas Used: Connected Devices popup — real devices via the
                 existing gs_compute_gas_devices AJAX action (already shipped
                 for the Compute Gas → Gas Stations sub-tab; reused here, not
                 duplicated). "Reconnect" isn't a real action a web page can
                 trigger on someone else's desktop app, so this is honestly
                 labeled "Refresh" (re-fetches the real device list). ── -->
            <div class="gs-gas-modal" id="gs-gas-devices-modal" hidden aria-hidden="true">
                <div class="gs-gas-modal__overlay" data-gs-gas-close></div>
                <div class="gs-gas-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="gs-gas-devices-title">
                    <header class="gs-gas-modal__header">
                        <h3 id="gs-gas-devices-title"><span class="dashicons dashicons-database-view" style="color:#4eaaff;"></span><?php esc_html_e( 'Gas Station', 'gend-society' ); ?></h3>
                        <button type="button" class="gs-gas-modal__close" data-gs-gas-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
                    </header>
                    <div class="gs-gas-modal__body">
                        <div id="gs-gas-devices-stats" class="gs-gas-devices-stats">
                            <p style="color: var(--gs-muted, #94a3b8); font-style: italic;"><?php esc_html_e( 'Loading devices…', 'gend-society' ); ?></p>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; margin: 4px 0 12px;">
                            <h4 style="margin: 0; color: #fff; font-size: 0.95rem;"><?php esc_html_e( 'Connection', 'gend-society' ); ?></h4>
                            <div style="display: flex; gap: 8px;">
                                <button type="button" class="gs-hosting__btn" id="gs-gas-devices-refresh" style="background: rgba(255,255,255,0.08); font-size: 0.75rem; padding: 6px 14px;"><?php esc_html_e( 'Refresh', 'gend-society' ); ?></button>
                                <button type="button" class="gs-hosting__btn gs-upgrade-cta" id="gs-gas-devices-add" style="background: linear-gradient(135deg, #22d3ee, #7dd3fc); color: #0b0e14; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; font-size: 0.75rem; padding: 6px 14px;"><?php esc_html_e( 'Add New', 'gend-society' ); ?></button>
                            </div>
                        </div>
                        <div id="gs-gas-devices-list"></div>
                    </div>
                </div>
            </div>

            <!-- ── Gas Used: Add New Device popup — 3 real tabs (Mobile /
                 Desktop / Server). Mobile + Desktop point at gend.me's own
                 real, already-published Gas Station landing pages
                 (gas_station_mobile_url / gas_station_desktop_url, the same
                 URLs the front-end group Gas Stations tab already uses -
                 group-app-tabs.php). The Mobile QR code is a real scannable
                 code (api.qrserver.com, no API key, standard free service)
                 encoding that same real URL - not a fabricated deep link,
                 since no real Expo project slug exists anywhere in this
                 codebase. Server reuses the exact real "Add Server" checkout
                 (gdc_plan_attach_resource_embed_url('server')) already wired
                 to the shared .gs-upgrade-modal elsewhere on this page,
                 rather than duplicating a second checkout flow. ── -->
            <div class="gs-gas-modal gs-mx-modal" id="gs-gas-add-device-modal" hidden aria-hidden="true">
                <div class="gs-gas-modal__overlay" data-gs-gas-close></div>
                <div class="gs-gas-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="gs-gas-add-device-title">
                    <header class="gs-gas-modal__header gs-mx-modal__head">
                        <div>
                            <h3 id="gs-gas-add-device-title" class="gs-mx-h"><?php echo wp_kses( __( 'Connect a <em>device</em>', 'gend-society' ), array( 'em' => array() ) ); ?></h3>
                            <p class="gs-mx-p"><?php esc_html_e( 'Run a Gas Station and earn 70% of the gas for the jobs it runs.', 'gend-society' ); ?></p>
                        </div>
                        <button type="button" class="gs-gas-modal__close" data-gs-gas-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
                    </header>
                    <div class="gs-gas-modal__body">
                        <div class="gs-mx-devtabs" role="tablist">
                            <button type="button" class="gs-gas-filter" data-gs-gas-device-tab="mobile" role="tab" aria-selected="false"><span class="dashicons dashicons-smartphone" aria-hidden="true"></span><span><b><?php esc_html_e( 'Phone', 'gend-society' ); ?></b><small><?php esc_html_e( 'iOS or Android', 'gend-society' ); ?></small></span></button>
                            <button type="button" class="gs-gas-filter is-active" data-gs-gas-device-tab="desktop" role="tab" aria-selected="true"><span class="dashicons dashicons-desktop" aria-hidden="true"></span><span><b><?php esc_html_e( 'Computer', 'gend-society' ); ?></b><small><?php esc_html_e( 'Runs while idle', 'gend-society' ); ?></small></span></button>
                            <button type="button" class="gs-gas-filter" data-gs-gas-device-tab="server" role="tab" aria-selected="false"><span class="dashicons dashicons-database" aria-hidden="true"></span><span><b><?php esc_html_e( 'Server', 'gend-society' ); ?></b><small><?php esc_html_e( 'Dedicated plan', 'gend-society' ); ?></small></span></button>
                        </div>

                        <div class="gs-mx-devpane gs-mx-devpane--qr" data-gs-gas-device-pane="mobile" hidden>
                            <div>
                                <ol class="gs-mx-steps">
                                    <li><?php echo wp_kses( __( 'Install <b>Expo Go</b> from the App Store or Google Play.', 'gend-society' ), array( 'b' => array() ) ); ?></li>
                                    <li><?php esc_html_e( 'Open Expo Go and scan this code.', 'gend-society' ); ?></li>
                                    <li><?php echo wp_kses( __( 'Sign in with this account and turn on <b>Gas Station mode</b>.', 'gend-society' ), array( 'b' => array() ) ); ?></li>
                                </ol>
                                <a class="gs-mx-link" href="https://gend.me/mobile-node-app/" target="_blank" rel="noopener"><?php esc_html_e( 'On your phone already? Open gend.me/mobile-node-app', 'gend-society' ); ?></a>
                            </div>
<?php if ( $gs_sa ) : ?>
                            <div class="gs-mx-qr gs-dash-sa-qr" data-gs-qr="<?php echo esc_attr( 'https://gend.me/mobile-node-app/' ); ?>" hidden></div>
<?php else : ?>
                            <?php // RUN-01: the third-party QR image (api.qrserver.com) only loads once the site is connected; the link always works. ?>
                            <?php if ( ! function_exists( 'gend_society_remote_allowed' ) || gend_society_remote_allowed( 'qr' ) ) : ?>
                            <div class="gs-mx-qr"><img src="<?php echo esc_url( 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=10&data=' . rawurlencode( 'https://gend.me/mobile-node-app/' ) ); ?>" alt="<?php esc_attr_e( 'Scan to open the gend.me mobile app', 'gend-society' ); ?>" width="200" height="200" loading="lazy"></div>
                            <?php endif; ?>
<?php endif; ?>
                        </div>

                        <div class="gs-mx-devpane" data-gs-gas-device-pane="desktop">
                            <ol class="gs-mx-steps">
                                <li><?php echo wp_kses( __( 'Download the <b>gend.me desktop app</b>.', 'gend-society' ), array( 'b' => array() ) ); ?></li>
                                <li><?php esc_html_e( 'Sign in with this account.', 'gend-society' ); ?></li>
                                <li><?php echo wp_kses( __( 'Turn on <b>Gas Station mode</b>. Your computer lends spare CPU and memory to the network only while it\'s idle.', 'gend-society' ), array( 'b' => array() ) ); ?></li>
                            </ol>
                            <div class="gs-mx-row">
                                <a href="https://gend.me/grow/downloads/gend-web-builder-desktop-app/" target="_blank" rel="noopener" class="gs-mx-btn gs-mx-btn--cta"><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e( 'Download for this computer', 'gend-society' ); ?></a>
                                <span class="gs-mx-muted"><?php esc_html_e( 'Windows · macOS · Linux', 'gend-society' ); ?></span>
                            </div>
                        </div>

                        <div class="gs-mx-devpane" data-gs-gas-device-pane="server" hidden>
                            <p class="gs-mx-lead"><?php esc_html_e( 'A dedicated server runs your own web apps with no gas for that compute, and earns gas on open-source AI jobs when it\'s free. It registers as a Gas Station automatically.', 'gend-society' ); ?></p>
<?php if ( $gs_sa && '' !== $gs_sa_add_url ) : ?>
                            <div class="gs-mx-offer"><span><?php esc_html_e( 'Server plans are chosen on gend.me.', 'gend-society' ); ?></span><a class="gs-mx-btn gs-mx-btn--cta" data-gs-popup href="<?php echo esc_url( $gs_sa_add_url ); ?>" target="_blank" rel="opener"><?php esc_html_e( 'Choose a server plan', 'gend-society' ); ?></a></div>
<?php elseif ( '' !== $gs_server_upgrade_attrs ) : ?>
                            <div class="gs-mx-offer">
                                <span><?php if ( ! empty( $gs_server_price['starting']['label'] ) ) : ?><?php esc_html_e( 'Server plans from', 'gend-society' ); ?> <b><?php echo esc_html( trim( preg_replace( '/\s+every\s+\S+$/i', '', (string) $gs_server_price['starting']['label'] ) ) ); ?></b> <?php esc_html_e( 'a month', 'gend-society' ); ?><?php else : ?><?php esc_html_e( 'Dedicated server plans', 'gend-society' ); ?><?php endif; ?></span>
                                <button type="button" class="gs-mx-btn gs-mx-btn--cta" data-gs-gas-close data-gs-upgrade-open data-resource="server" data-resource-label="<?php esc_attr_e( 'Server', 'gend-society' ); ?>" <?php echo $gs_server_upgrade_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by gend_society_hosting_resource_upgrade_data_attrs(); every value esc_attr()'d there. ?>><?php esc_html_e( 'Choose a server plan', 'gend-society' ); ?></button>
                            </div>
<?php else : ?>
                            <p class="gs-mx-muted"><?php esc_html_e( 'Server plans are not available for this account right now.', 'gend-society' ); ?></p>
<?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        var root = document.getElementById('gs-mship-root');
        if (!root) return;
        var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php', is_ssl() ? 'https' : 'http' ) ); ?>;
        var nonce = <?php echo wp_json_encode( wp_create_nonce( 'gs_membership_action' ) ); ?>;
        var memberUrl = <?php echo wp_json_encode( esc_url_raw( $gs_sa ? gend_society_dashboard_standalone_url( $membership_url ) : $membership_url ) ); ?>;

        function toast(msg, kind) {
            var el = document.createElement('div');
            el.className = 'gs-mship-toast' + (kind ? ' is-' + kind : '');
            el.textContent = msg;
            document.body.appendChild(el);
            requestAnimationFrame(function () { el.classList.add('is-visible'); });
            setTimeout(function () { el.classList.remove('is-visible'); setTimeout(function () { el.remove(); }, 300); }, 3500);
        }

        function ajaxAction(action, data, btn) {
            var fd = new FormData();
            fd.append('action', action);
            fd.append('nonce', nonce);
            Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
            if (btn) { btn.disabled = true; var orig = btn.textContent; btn.textContent = 'Working...'; }
            return fetch(ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (btn) { btn.disabled = false; btn.textContent = orig; }
                    if (!j || !j.success) { throw new Error((j && j.data && j.data.message) || 'Request failed'); }
                    return j.data;
                })
                .catch(function (e) {
                    if (btn) { btn.disabled = false; btn.textContent = orig; }
                    throw e;
                });
        }

        // Brand redesign 2026-11-24: Storage > Backups is one card. The usage ring, its stats and the latest backup
        // move into the Backups hero; the duplicate rows below it are hidden (their buttons already sit in the hero).
        (function () {
            var p = root.querySelector('.gs-hosting__panel[data-panel="backups"]');
            var hero = p ? p.querySelector('.gs-bk-hero') : null;
            var ah = p ? p.querySelector('.gs-hosting__analytics-hero') : null;
            if (!hero || !ah || hero.querySelector('.gs-hosting__analytics-ring')) { return; }
            var main = hero.querySelector('.gs-bk-main');
            var ring = ah.querySelector('.gs-hosting__analytics-ring');
            var extra = p.querySelector('.gs-bk-extra');
            var tiles = document.createElement('div');
            tiles.className = 'gs-mx-tiles gs-mx-bk-tiles';
            var latest = extra ? extra.querySelector('.gs-hosting__analytics-stat') : null;
            if (latest) { tiles.appendChild(latest); }
            ah.querySelectorAll('.gs-hosting__analytics-stat').forEach(function (s) { tiles.appendChild(s); });
            if (ring) { hero.insertBefore(ring, hero.firstChild); hero.classList.add('gs-mx-bk-merged'); }
            if (main) { main.appendChild(tiles); }
            var about = extra ? extra.querySelector('a[href]') : null;
            var acts = hero.querySelector('.gs-bk-actions');
            if (about && acts) { about.className = 'gs-mx-link'; about.removeAttribute('style'); acts.appendChild(about); }
            ah.style.display = 'none';
            if (extra) { extra.style.display = 'none'; }
        })();

        // "Manage this web app" row: open the matching tab and bring it into view.
        root.querySelectorAll('[data-gs-mg-tab]').forEach(function (b) {
            b.addEventListener('click', function () {
                var t = root.querySelector('.gs-mship-tab-btn[data-tab="' + b.getAttribute('data-gs-mg-tab') + '"]');
                if (!t) { return; }
                t.click();
                t.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });

        // Tabs
        root.querySelectorAll('.gs-mship-tab-btn').forEach(function (b) {
            b.addEventListener('click', function () {
                var tab = b.dataset.tab;
                var panelKey = tab === 'compute-gas' ? 'hosting' : tab;
                root.setAttribute('data-tab', tab);
                root.querySelectorAll('.gs-mship-tab-btn').forEach(function (x) { x.classList.toggle('is-active', x === b); x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
                root.querySelectorAll('.gs-mship-tab-panel').forEach(function (p) { p.classList.toggle('is-active', p.dataset.panel === panelKey); });
                if (panelKey === 'hosting') {
                    var hp = root.querySelector('.gs-mship-tab-panel[data-panel="hosting"]');
                    var hr = document.getElementById('gs-hosting-root-hosting');
                    if (hp) { hp.dataset.view = tab === 'compute-gas' ? 'gas' : 'storage'; }
                    if (hr) {
                        var wantNav = hr.querySelector(tab === 'compute-gas' ? '.gs-hosting__nav[data-section="compute-gas"]' : '.gs-hosting__nav.is-active');
                        var activeNav = hr.querySelector('.gs-hosting__nav.is-active');
                        if (tab === 'compute-gas') {
                            if (wantNav) { wantNav.click(); }
                        } else if (activeNav) {
                            if (activeNav.dataset.section === 'compute-gas') {
                                var firstNav = hr.querySelector('.gs-hosting__nav[data-section="backups"]');
                                if (firstNav) { firstNav.click(); }
                            }
                        }
                    }
                }
            });
        });

        // Jump-to-Hosting-sub-tab — used by "Manage Backups" on the Overview's
        // Backups hero AND the Storage cards' per-resource settings icons
        // (Media → media-library, Database → tables, Codebase → codebase).
        // Drives the SAME .gs-mship-tab-btn / .gs-hosting__nav click handlers
        // real users use (rather than reimplementing panel-switching here),
        // then scrolls once both are visible.
        root.querySelectorAll('[data-gs-hosting-goto]').forEach(function (b) {
            b.addEventListener('click', function () {
                var section = b.dataset.gsHostingGoto;
                if (!section) return;
                var hostingTabBtn = root.querySelector('.gs-mship-tab-btn[data-tab="hosting"]');
                if (hostingTabBtn) hostingTabBtn.click();
                var hostingRoot = document.getElementById('gs-hosting-root-hosting');
                if (!hostingRoot) return;
                var nav = hostingRoot.querySelector('.gs-hosting__nav[data-section="' + section + '"]');
                if (nav) nav.click();
                requestAnimationFrame(function () { hostingRoot.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
            });
        });

        // Compute Gas (now a Hosting sub-tab — see dashboard-hosting.php) — lazy-load the cost
        // breakdown via the existing gs_hosting_compute_gas AJAX action. Exposed on window so
        // dashboard-hosting.php's own script (a separate IIFE with its own sidebar click handler)
        // can trigger it the first time that sub-tab opens.
        function loadComputeGas() {
            var body = root.querySelector('[data-gs-compute-gas-body]');
            if (!body) return;
            body.innerHTML = '<div style="color: var(--gs-muted, #94a3b8); font-style: italic; padding: 18px; text-align: center;">Loading cost breakdown…</div>';
            var form = new URLSearchParams({ action: 'gend_society_hosting_compute_gas', nonce: nonce });
            fetch(ajax, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: form.toString() })
                .then(function(r){ return r.json(); })
                .then(function(resp){
                    if (resp && resp.success && resp.data) {
                        body.innerHTML = renderComputeGas(resp.data);
                        activateComputeGasAnimations(body);
                    } else {
                        body.innerHTML = '<p style="color:var(--gs-muted,#94a3b8); padding:14px;">' +
                            ((resp && resp.data && resp.data.message) || 'Compute Gas data unavailable.') + '</p>';
                    }
                })
                .catch(function(){
                    body.innerHTML = '<p style="color:#fca5a5; padding:14px;">Network error loading Compute Gas.</p>';
                });
        }

        // Real animated count-up - eased, respects prefers-reduced-motion
        // by just jumping straight to the final value.
        function gsCgAnimateCount(el, target, decimals, suffix) {
            var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (reduce || !target) { el.textContent = target.toFixed(decimals) + suffix; return; }
            var duration = 900;
            var startTime = null;
            function step(ts) {
                if (!startTime) startTime = ts;
                var progress = Math.min((ts - startTime) / duration, 1);
                var eased = 1 - Math.pow(1 - progress, 3);
                el.textContent = (target * eased).toFixed(decimals) + suffix;
                if (progress < 1) requestAnimationFrame(step);
            }
            requestAnimationFrame(step);
        }

        // Triggers the count-up numbers and the bar-fill width transitions -
        // separate pass after the HTML lands in the DOM, so the bars start
        // painted at width:0 and the CSS transition actually has something
        // to animate toward rather than snapping straight to their real pct.
        function activateComputeGasAnimations(body) {
            body.querySelectorAll('[data-gs-cg-count]').forEach(function(el) {
                var value = parseFloat(el.dataset.value) || 0;
                var decimals = parseInt(el.dataset.decimals, 10) || 0;
                gsCgAnimateCount(el, value, decimals, el.dataset.suffix || '');
            });
            requestAnimationFrame(function() {
                requestAnimationFrame(function() {
                    body.querySelectorAll('[data-gs-cg-bar]').forEach(function(el) {
                        el.style.width = (parseFloat(el.dataset.pct) || 0) + '%';
                    });
                });
            });
        }

        function renderComputeGas(d) {
            function esc(s){ return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){ return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]; }); }
            var period = esc(d.period || 'All time');
            var totalVal    = parseFloat(d.total_gas_label) || 0;
            var billedVal   = parseFloat(d.billed_gas_label) || 0;
            var unbilledVal = parseFloat(d.unbilled_gas_label) || 0;

            var html = '<div class="gs-compute-gas__stats">' +
                '<div class="gs-compute-gas__stat" style="animation-delay:.02s;">' +
                    '<div class="gs-compute-gas__stat-label">Total GAS Used</div>' +
                    '<div class="gs-compute-gas__stat-value" data-gs-cg-count data-value="' + totalVal + '" data-decimals="6" data-suffix=" GAS">0 GAS</div>' +
                    '<div style="color:var(--gs-muted,#94a3b8); font-size:.75rem; margin-top:4px;">' + period + '</div>' +
                '</div>' +
                '<div class="gs-compute-gas__stat" style="animation-delay:.10s;">' +
                    '<div class="gs-compute-gas__stat-label">Billed</div>' +
                    '<div class="gs-compute-gas__stat-value" data-gs-cg-count data-value="' + billedVal + '" data-decimals="6" data-suffix=" GAS">0 GAS</div>' +
                    '<div style="color:var(--gs-muted,#94a3b8); font-size:.75rem; margin-top:4px;">On real invoices</div>' +
                '</div>' +
                '<div class="gs-compute-gas__stat gs-compute-gas__stat--total" style="animation-delay:.18s;">' +
                    '<div class="gs-compute-gas__stat-label" style="color:#a5b4fc;">Pending</div>' +
                    '<div class="gs-compute-gas__stat-value" data-gs-cg-count data-value="' + unbilledVal + '" data-decimals="6" data-suffix=" GAS">0 GAS</div>' +
                    '<div style="color:#a5b4fc; font-size:.75rem; margin-top:4px;">Not yet invoiced</div>' +
                '</div>' +
            '</div>';

            if (Array.isArray(d.breakdown) && d.breakdown.length) {
                html += '<div class="gs-compute-gas__bars">';
                d.breakdown.forEach(function(b, i){
                    html += '<div class="gs-compute-gas__bar-row" style="animation-delay:' + (0.05 * i) + 's;">' +
                        '<div class="gs-compute-gas__bar-label" title="' + esc(b.label || '') + '">' + esc(b.task_id || '') + ' &middot; ' + esc(b.label || '') + '</div>' +
                        '<div class="gs-compute-gas__bar-track"><div class="gs-compute-gas__bar-fill" data-gs-cg-bar data-pct="' + (b.pct || 0) + '"></div></div>' +
                        '<div class="gs-compute-gas__bar-amount">' + esc(b.amount_label || '') + ' &middot; ' + esc(b.qty || 0) + 'x</div>' +
                    '</div>';
                });
                html += '</div>';
            } else {
                html += '<p style="color:var(--gs-muted, #94a3b8); font-style:italic; padding:14px 0; margin:0;">' +
                    (d.message ? esc(d.message) : 'No itemized breakdown available yet for this billing period.') +
                    '</p>';
            }

            if (Array.isArray(d.payments) && d.payments.length) {
                html += '<div class="gs-compute-gas__payments"><h4>GAS Usage Invoices</h4>';
                d.payments.forEach(function(p, i){
                    var isPending = p.status === 'pending';
                    var badgeClass = isPending ? 'gs-compute-gas__payment-badge--pending' : 'gs-compute-gas__payment-badge--completed';
                    html += '<div class="gs-compute-gas__payment-row" style="animation-delay:' + (0.05 * i) + 's;">' +
                        '<div>' +
                            '<span class="gs-compute-gas__payment-badge ' + badgeClass + '">' + esc(p.status || '') + '</span>' +
                            '&nbsp; <strong style="color:#fff;">' + esc(p.total_label || '') + '</strong>' +
                            '&nbsp; <span style="color:var(--gs-muted,#94a3b8); font-size:.8rem;">' + esc(p.date || '') + '</span>' +
                        '</div>' +
                        '<div class="gs-compute-gas__payment-links">' +
                            (p.pay_url ? '<a href="' + esc(p.pay_url) + '" target="_blank" rel="noopener">Pay Now</a>' : '') +
                            (p.invoice_url ? '<a href="' + esc(p.invoice_url) + '" target="_blank" rel="noopener">View Invoice</a>' : '') +
                        '</div>' +
                    '</div>';
                });
                html += '</div>';
            }

            return html;
        }
        window.gsLoadComputeGasBreakdown = loadComputeGas;
        root.addEventListener('click', function(e){
            if (e.target.closest('[data-gs-compute-gas="refresh"]')) {
                loadComputeGas();
            }
        });

        // Compute Gas admin subtabs and Gas Station device management. (Gas Station earnings are
        // queried here, in gs_render_membership_panel()'s own scope, rather than reusing the
        // $gs_admin_earnings gs_render_hosting_tab() computes for its own — now nested — Compute
        // Gas panel markup: that's a separate function call, and its locals don't survive the
        // return back into this one.)
        <?php
        global $wpdb;
        // Phase 109-29: no local gdc_gas_ledger on a standalone install (this query only logged a DB error there).
        if ( $gs_sa ) {
            $gs_mship_gas_earnings = array();
        } else {
        $gs_mship_gas_ledger   = $wpdb->base_prefix . 'gdc_gas_ledger';
        $gs_mship_gas_earnings = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT station_id, SUM(units) AS units, SUM(owner_amount) AS owner_amount, MAX(created_at) AS last_earned
             FROM %i WHERE station_id <> '' GROUP BY station_id ORDER BY owner_amount DESC",
                $gs_mship_gas_ledger
            ),
            ARRAY_A
        );
        }
        ?>
        var cgAdminTab = root.querySelector('[data-panel="compute-gas"]');
        var cgAdminDevices = cgAdminTab && cgAdminTab.querySelector('[data-gs-cg-admin-devices]');
        var cgAdminEditor = cgAdminTab && cgAdminTab.querySelector('[data-gs-cg-admin-editor]');
        var cgAdminAddPanel = cgAdminTab && cgAdminTab.querySelector('[data-gs-cg-admin-add-panel]');
        var cgAdminTitle = cgAdminTab && cgAdminTab.querySelector('[data-gs-cg-admin-editor-title]');
        var cgAdminStatus = cgAdminTab && cgAdminTab.querySelector('[data-gs-cg-admin-node-status]');
        var cgAdminDeviceId = '';
        var cgAdminGroupId = <?php echo (int) ( $group['id'] ?? 0 ); ?>;
        var cgAdminRestRoot = <?php echo wp_json_encode( esc_url_raw( rest_url( 'gend-cp/v1' ) ) ); ?>;
        var cgAdminRestNonce = <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>;
        var cgAdminEarnings = <?php echo wp_json_encode( array_map( function ( $row ) {
            return array(
                'station_id' => (string) ( $row['station_id'] ?? '' ),
                'units' => (float) ( $row['units'] ?? 0 ),
                'owner_amount' => (float) ( $row['owner_amount'] ?? 0 ),
                'last_earned' => (string) ( $row['last_earned'] ?? '' ),
            );
        }, (array) $gs_mship_gas_earnings ) ); ?>;
        function cgAdminEsc(value) {
            return String(value == null ? '' : value).replace(/[&<>"']/g, function(c) {
                return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'})[c];
            });
        }
        function loadCgAdminDevices() {
            if (!cgAdminDevices) return;
            var deviceForm = new URLSearchParams({ action: 'gend_society_compute_gas_devices', _ajax_nonce: nonce, group_id: String(cgAdminGroupId || '') });
            fetch(<?php echo wp_json_encode( esc_url_raw( admin_url( 'admin-ajax.php' ) ) ); ?>, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: deviceForm.toString()
            }).then(function(r) { if (!r.ok) throw new Error('request_failed'); return r.json(); })
            .then(function(payload) {
                var result = payload && payload.data ? payload.data : payload;
                var devices = Array.isArray(result) ? result : (Array.isArray(result.devices) ? result.devices : []);
                var names = {};
                devices.forEach(function(d) { var id = d.id != null ? d.id : d.device_id; names[String(id)] = d.label || d.name || id; });
                if (!cgAdminEarnings.length) {
                    cgAdminTab.querySelector('[data-gs-cg-admin-earnings]').innerHTML = '<p>No GAS fees have been recorded for connected devices yet.</p>';
                } else {
                    cgAdminTab.querySelector('[data-gs-cg-admin-earnings]').innerHTML = '<table class="gs-compute-gas__device-table"><thead><tr><th>Device</th><th>GAS units</th><th>Owner commission</th><th>Last earned</th></tr></thead><tbody>' +
                        cgAdminEarnings.map(function(row) { return '<tr><td><strong>' + cgAdminEsc(names[row.station_id] || row.station_id) + '</strong><br><code>' + cgAdminEsc(row.station_id) + '</code></td><td>' + cgAdminEsc(Number(row.units || 0).toLocaleString()) + '</td><td><strong>' + cgAdminEsc(Number(row.owner_amount || 0).toFixed(8)) + ' GAS</strong></td><td>' + cgAdminEsc(row.last_earned || '—') + '</td></tr>'; }).join('') +
                        '</tbody></table>';
                }
                if (!devices.length) { cgAdminDevices.innerHTML = '<p>No connected devices were found.</p>'; return; }
                cgAdminDevices.innerHTML = '<table class="gs-compute-gas__device-table"><thead><tr><th>Device</th><th>Type</th><th>Status</th><th>Last seen</th><th></th></tr></thead><tbody>' +
                    devices.map(function(d, i) {
                        var id = d.id != null ? d.id : d.device_id, label = d.label || d.name || d.device_id || d.id || ('Device ' + (i + 1));
                        var status = d.online === false || d.status === 'offline' ? 'Offline' : 'Connected';
                        return '<tr><td><strong>' + cgAdminEsc(label) + '</strong><br><code>' + cgAdminEsc(id) + '</code></td><td>' + cgAdminEsc(d.type || d.platform || 'device') + '</td><td>' + status + '</td><td>' + cgAdminEsc(d.last_seen || d.last_seen_at || d.updated_at || '—') + '</td><td><button type="button" class="gs-mship-action-btn gs-cg-admin-edit" data-id="' + cgAdminEsc(id) + '" data-label="' + cgAdminEsc(label) + '">Edit</button></td></tr>';
                    }).join('') + '</tbody></table>';
            }).catch(function() { cgAdminDevices.innerHTML = '<p>Connected devices could not be loaded.</p>'; });
        }
        root.querySelectorAll('[data-gs-cg-admin-tab]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var key = btn.getAttribute('data-gs-cg-admin-tab');
                root.querySelectorAll('[data-gs-cg-admin-tab]').forEach(function(b) { b.classList.toggle('is-active', b === btn); b.setAttribute('aria-selected', b === btn ? 'true' : 'false'); });
                root.querySelectorAll('[data-gs-cg-admin-panel]').forEach(function(p) { p.classList.toggle('is-active', p.getAttribute('data-gs-cg-admin-panel') === key); });
                if (key === 'gas-stations') loadCgAdminDevices();
                if (key === 'servers') {
                    var serverFrame = root.querySelector('[data-gs-hosting-servers-frame]');
                    if (serverFrame && serverFrame.dataset.src && serverFrame.getAttribute('src') === 'about:blank') {
                        serverFrame.src = serverFrame.dataset.src;
                    }
                }
            });
        });

        // Codebase sub-tabs — Dashboards / Code Packages / File Breakdown,
        // same simple show/hide pattern as the Compute Gas sub-tabs above
        // (no lazy-loaded AJAX data here, everything is already rendered
        // server-side, so no extra branch is needed beyond the toggle).
        root.querySelectorAll('[data-gs-codebase-tab]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var key = btn.getAttribute('data-gs-codebase-tab');
                root.querySelectorAll('[data-gs-codebase-tab]').forEach(function(b) { b.classList.toggle('is-active', b === btn); b.setAttribute('aria-selected', b === btn ? 'true' : 'false'); });
                root.querySelectorAll('[data-gs-codebase-panel]').forEach(function(p) { p.classList.toggle('is-active', p.getAttribute('data-gs-codebase-panel') === key); });
            });
        });
        root.addEventListener('click', function(e) {
            var add = e.target.closest && e.target.closest('[data-gs-cg-admin-add]');
            if (add && cgAdminAddPanel) { cgAdminAddPanel.hidden = !cgAdminAddPanel.hidden; return; }
            var connect = e.target.closest && e.target.closest('[data-gs-cg-connect-type]');
            var connectModal = cgAdminTab && cgAdminTab.querySelector('[data-gs-cg-connect-modal]');
            if (connect && connectModal) {
                var type = connect.getAttribute('data-gs-cg-connect-type');
                var labels = { server: 'Add a server', desktop: 'Add a desktop', mobile: 'Add a mobile device' };
                var copy = {
                    server: 'Install the GenD node package on your server, sign in with this account, and it will register here automatically.',
                    desktop: 'Install the GenD Desktop App, sign in with this account, and enable Gas Station mode to register this computer.',
                    mobile: 'Install the GenD mobile app, sign in with this account, and enable Gas Station mode to register your phone.'
                };
                cgAdminTab.querySelector('[data-gs-cg-connect-title]').textContent = labels[type] || 'Add a device';
                cgAdminTab.querySelector('[data-gs-cg-connect-copy]').textContent = copy[type] || '';
                connectModal.hidden = false;
                return;
            }
            if (e.target.closest && e.target.closest('[data-gs-cg-connect-close]') && connectModal) { connectModal.hidden = true; return; }
            var edit = e.target.closest && e.target.closest('.gs-cg-admin-edit');
            if (edit) { cgAdminDeviceId = edit.dataset.id || ''; cgAdminTitle.textContent = 'Run as a node — ' + (edit.dataset.label || cgAdminDeviceId); cgAdminEditor.hidden = false; return; }
            var node = e.target.closest && e.target.closest('[data-gs-cg-admin-node]');
            if (!node || !cgAdminDeviceId) return;
            node.disabled = true;
            fetch(cgAdminRestRoot + '/node/' + node.dataset.gsCgAdminNode, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'X-WP-Nonce': cgAdminRestNonce, 'Content-Type': 'application/json' },
                body: JSON.stringify({ device_id: cgAdminDeviceId })
            }).then(function(r) { if (!r.ok) throw new Error('node_request_failed'); return r.json(); })
                .then(function() { cgAdminStatus.textContent = ' Updated.'; })
                .catch(function() { cgAdminStatus.textContent = ' Could not update node participation.'; })
                .finally(function() { node.disabled = false; });
        });

        // Plan upgrade — native, on-page picker (no popup, no iframe: a
        // cross-origin iframe can't carry gend.me's session cookie, which
        // is why the old embedded checkout rendered blank). Selecting a
        // plan resolves the real checkout URL over the install-token REST
        // proxy, then does a normal top-level redirect to gend.me to
        // complete/confirm the price difference — gend.me renders that
        // page fully since it's a real, first-party navigation.
        // Now appears twice on this page (the top Membership card AND the
        // Feature Suite → Plans tab), so the picker is found relative to
        // each button's own parent rather than a single shared element id.
        // Bound document-wide, not just inside #gs-mship-root: the Hosting
        // sub-tab heroes (dashboard-hosting.php) carry the same button but
        // render outside this root, so they were silently never wired up.
        document.querySelectorAll('[data-gs-mship="upgrade-plan"]').forEach(function (btn) {
            var pickerId = btn.getAttribute('aria-controls');
            var picker = (pickerId && document.getElementById(pickerId)) || (btn.parentElement ? btn.parentElement.querySelector('.gs-plan-picker') : null);
            if (!picker) return;
            var loaded = false;
            // data-group="hosting" buttons ask the hub for that resource
            // type's hosting-group plans (data-resource, e.g. "database")
            // instead of the default dashboard-tier list - the hub's
            // plan-options route switches catalogs on ?resource=.
            var planParams = (btn.dataset.group === 'hosting' && btn.dataset.resource)
                ? { resource: btn.dataset.resource }
                : {};

            function renderPlans(plans) {
                picker.innerHTML = '';
                var grid = document.createElement('div');
                grid.className = 'gs-plan-picker__grid';
                (plans || []).forEach(function (p) {
                    var card = document.createElement('button');
                    card.type = 'button';
                    card.className = 'gs-plan-picker__card' + (p.is_current ? ' is-current' : '');
                    card.dataset.planId = p.id;
                    if (p.is_current) { card.disabled = true; }
                    var name = p.name || ('Plan #' + p.id);
                    // Thumbnail: the plan's image, else its initial.
                    var thumb = document.createElement('span');
                    thumb.className = 'gs-plan-picker__thumb';
                    thumb.setAttribute('aria-hidden', 'true');
                    if (p.image && /^https?:\/\//i.test(p.image)) {
                        thumb.style.backgroundImage = 'url("' + String(p.image).replace(/["\\\n]/g, '') + '")';
                    } else {
                        thumb.textContent = name.charAt(0).toUpperCase();
                    }
                    var body = document.createElement('span');
                    body.className = 'gs-plan-picker__body';
                    var title = document.createElement('span');
                    title.className = 'gs-plan-picker__title';
                    var left = document.createElement('span');
                    left.className = 'gs-plan-picker__card-name';
                    left.textContent = name;
                    title.appendChild(left);
                    if (planParams.resource === undefined) {
                        var info = document.createElement('span');
                        info.className = 'gs-plan-picker__info';
                        info.setAttribute('role', 'button');
                        info.setAttribute('tabindex', '0');
                        info.setAttribute('data-gs-goto-dashboards', '1');
                        info.setAttribute('aria-label', 'See what the ' + name + ' dashboard includes');
                        info.title = 'See what the dashboards include';
                        info.textContent = 'i';
                        title.appendChild(info);
                    }
                    body.appendChild(title);
                    if (p.description) {
                        var desc = document.createElement('span');
                        desc.className = 'gs-plan-picker__desc';
                        desc.textContent = p.description;
                        body.appendChild(desc);
                    }
                    // Price "$ 49.99 every month": the amount large, the period small under it.
                    var side = document.createElement('span');
                    side.className = 'gs-plan-picker__side';
                    var right = document.createElement('span');
                    var action = document.createElement('span');
                    if (p.is_current) {
                        right.className = 'gs-plan-picker__card-badge';
                        right.textContent = 'Current plan';
                    } else {
                        right.className = 'gs-plan-picker__card-price';
                        var label = String(p.price_label || '');
                        var m = label.match(/^(.*?\d[\d.,]*)\s+(.+)$/);
                        right.textContent = m ? m[1].replace(/\s+/g, '') : label;
                        if (m) {
                            var per = document.createElement('small');
                            per.textContent = m[2];
                            right.appendChild(per);
                        }
                        action.className = 'gs-plan-picker__cta';
                        action.textContent = 'Choose';
                    }
                    side.appendChild(right);
                    if (!p.is_current) { side.appendChild(action); }
                    card.appendChild(thumb);
                    card.appendChild(body);
                    card.appendChild(side);
                    card.addEventListener('click', function (ev) {
                        if (card.disabled || (ev.target && ev.target.closest && ev.target.closest('[data-gs-goto-dashboards]'))) return;
                        grid.querySelectorAll('.gs-plan-picker__card').forEach(function (c) { c.disabled = true; });
                        card.classList.add('is-busy');
                        var origText = action.textContent;
                        action.textContent = 'Working...';
                        ajaxAction('gend_society_membership_change_plan', { plan_id: p.id }).then(function (data) {
                            if (!data || !data.checkout_url) { throw new Error('No checkout URL returned.'); }
                            window.location.href = data.checkout_url;
                        }).catch(function (e) {
                            toast(e.message, 'error');
                            grid.querySelectorAll('.gs-plan-picker__card').forEach(function (c) { c.disabled = !!c.classList.contains('is-current'); });
                            card.classList.remove('is-busy');
                            action.textContent = origText;
                        });
                    });
                    grid.appendChild(card);
                });
                picker.appendChild(grid);
            }

            btn.addEventListener('click', function () {
                var opening = picker.hasAttribute('hidden');
                if (opening) {
                    picker.removeAttribute('hidden');
                    btn.setAttribute('aria-expanded', 'true');
                } else {
                    picker.setAttribute('hidden', '');
                    btn.setAttribute('aria-expanded', 'false');
                    return;
                }
                if (loaded) return;
                loaded = true;
                var status = document.createElement('div');
                status.className = 'gs-plan-picker__status';
                status.textContent = 'Loading plans...';
                picker.appendChild(status);
                ajaxAction('gend_society_membership_plan_options', planParams).then(function (data) {
                    if (!data || !data.plans || !data.plans.length) {
                        picker.innerHTML = '';
                        var empty = document.createElement('div');
                        empty.className = 'gs-plan-picker__status';
                        empty.textContent = 'No other plans are available right now.';
                        picker.appendChild(empty);
                        return;
                    }
                    renderPlans(data.plans);
                }).catch(function (e) {
                    loaded = false;
                    picker.innerHTML = '';
                    var err = document.createElement('div');
                    err.className = 'gs-plan-picker__status';
                    err.textContent = e.message || 'Could not load plans.';
                    picker.appendChild(err);
                });
            });
        });

        // A reload after a domain change must land on the Domains tab again (the hosting console remembers it for one load).
        function keepDomainsTabReload(ms) {
            try {
                var hr = document.querySelector('.gs-hosting');
                if (hr) { sessionStorage.setItem('gsHostingResume:' + hr.id, 'domains'); }
            } catch (e) {}
            setTimeout(function () { location.reload(); }, ms || 800);
        }

        // Add domain
        var addForm = root.querySelector('[data-gs-mship="add-domain"]');
        if (addForm) {
            addForm.addEventListener('submit', function (ev) {
                ev.preventDefault();
                var input = addForm.querySelector('input[name="domain"]');
                var domain = (input.value || '').trim().toLowerCase();
                if (!domain) return;
                ajaxAction('gend_society_membership_domain_add', { domain: domain }, addForm.querySelector('button'))
                    .then(function () { toast('Domain added.', 'success'); keepDomainsTabReload(800); })
                    .catch(function (e) { toast(e.message, 'error'); });
            });
        }

        // Verify / remove domain
        root.addEventListener('click', function (ev) {
            var b = ev.target.closest && ev.target.closest('[data-gs-mship]');
            if (!b) return;
            var act = b.dataset.gsMship;

            if (act === 'verify-domain') {
                var card = b.closest('.gs-dom');
                var out = card ? card.querySelector('[data-gs-dom-result]') : null;
                var say = function (cls, text) {
                    if (out) { out.className = 'gs-dom__result ' + cls; out.textContent = text; } else { toast(text, cls === 'is-err' ? 'error' : 'success'); }
                };
                say('is-busy', 'Checking your DNS records…');
                ajaxAction('gend_society_membership_domain_verify', { domain: b.dataset.domain }, b)
                    .then(function (d) {
                        var c = d.checks || {};
                        ['a', 'txt'].forEach(function (k) {
                            var el = card ? card.querySelector('[data-gs-chk="' + k + '"]') : null;
                            if (!el) { return; }
                            if (typeof c[k] === 'undefined') { el.textContent = ''; el.className = 'gs-dom__chk'; return; }
                            el.className = 'gs-dom__chk ' + (c[k] ? 'is-ok' : 'is-miss');
                            el.textContent = c[k] ? '\u2713 Found' : '\u2717 Not found yet';
                        });
                        var st = d.stage || '';
                        if (st === 'checking-dns' || st === 'failed' || st === '') {
                            var missing = [];
                            if (c.a === false) { missing.push('the A record'); }
                            if (c.txt === false) { missing.push('the TXT record'); }
                            say('is-warn', (missing.length ? 'We could not see ' + missing.join(' and ') + ' yet. ' : 'Your DNS records were not detected yet. ') + 'DNS changes can take a few minutes to reach us. We re-check every 5 minutes, or press Verify again.');
                            return;
                        }
                        if (st === 'checking-ssl-cert') { say('is-ok', 'DNS verified. Issuing the certificate (1-2 minutes).'); }
                        else if (st === 'done') { say('is-ok', 'Your domain is verified and secure.'); }
                        else if (st === 'done-without-ssl') { say('is-warn', 'Your domain works, but its certificate is not issued yet. Press Retry certificate in a minute.'); }
                        else { say('is-ok', 'Verified. Updating this page...'); }
                        keepDomainsTabReload(1600);
                    })
                    .catch(function (e) { say('is-err', (e && e.message) ? e.message : 'Could not verify this domain. Please try again.'); });
            } else if (act === 'remove-domain') {
                var doRemove = function () {
                    ajaxAction('gend_society_membership_domain_remove', { domain: b.dataset.domain }, b)
                        .then(function () { var cd = b.closest('.gs-dom'); if (cd) { cd.remove(); } toast('Domain removed.', 'success'); keepDomainsTabReload(900); })
                        .catch(function (e) { toast(e.message, 'error'); });
                };
                if (window.gsDialog) {
                    window.gsDialog.confirm('Visitors will no longer reach your site at ' + b.dataset.domain + '. This does not delete your site.', { title: 'Remove ' + b.dataset.domain + '?', ok: 'Remove domain', danger: true }).then(function (yes) { if (yes) { doRemove(); } });
                } else if (confirm('Remove ' + b.dataset.domain + '?')) {
                    doRemove();
                }
            } else if (act === 'backup-now') {
                ajaxAction('gend_society_membership_backup_now', {}, b)
                    .then(function () { toast('Backup started. Reload in ~2 minutes.', 'success'); })
                    .catch(function (e) { toast(e.message, 'error'); });
            } else if (act === 'restore-backup') {
                var rsMsg = 'This replaces your site\u2019s database with the backup from ' + (b.dataset.created || 'this snapshot') + '. Posts, orders, users and settings changed since then are lost. Media files are not changed. Take a backup first if you may need today\u2019s data.';
                var rsGo = function () {
                    ajaxAction('gend_society_membership_backup_restore', { backup_id: b.dataset.id }, b)
                        .then(function () { toast('Restore started. Site will rebuild in 1-3 minutes.', 'success'); })
                        .catch(function (e) { toast(e.message, 'error'); });
                };
                if (window.gsDialog) {
                    window.gsDialog.confirm(rsMsg, { title: 'Restore this backup?', ok: 'Restore', danger: true }).then(function (yes) { if (yes) { rsGo(); } });
                } else if (confirm(rsMsg)) {
                    rsGo();
                }
            }
        });
    })();
    </script>

    <script>
    (function () {
        var root = document.getElementById('gs-mship-root');
        if (!root) return;
        var ajax  = <?php echo wp_json_encode( admin_url( 'admin-ajax.php', is_ssl() ? 'https' : 'http' ) ); ?>;
        var groupId = <?php echo (int) ( $group['id'] ?? 0 ); ?>;

        var historyModal = document.getElementById('gs-gas-history-modal');
        var devicesModal = document.getElementById('gs-gas-devices-modal');
        var addDeviceModal = document.getElementById('gs-gas-add-device-modal');
        [ historyModal, devicesModal, addDeviceModal ].forEach(function (modal) {
            if (modal && modal.parentElement !== document.body) { document.body.appendChild(modal); }
        });

        function openGasModal(modal) {
            if (!modal) return;
            modal.removeAttribute('hidden');
            modal.classList.add('is-open');
        }
        function closeGasModals() {
            [ historyModal, devicesModal, addDeviceModal ].forEach(function (modal) {
                if (!modal) return;
                modal.classList.remove('is-open');
                modal.setAttribute('hidden', '');
            });
        }

        function escGasHtml(v) {
            return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
                return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c];
            });
        }

        var gasDevicesLoading = false;
        function loadGasDevices() {
            var statsEl = document.getElementById('gs-gas-devices-stats');
            var listEl  = document.getElementById('gs-gas-devices-list');
            if (!statsEl || !listEl || gasDevicesLoading) return;
            gasDevicesLoading = true;
            statsEl.innerHTML = '<p style="color: var(--gs-muted, #94a3b8); font-style: italic;">Loading devices…</p>';
            listEl.innerHTML = '';
            var form = new URLSearchParams({ action: 'gend_society_compute_gas_devices', _ajax_nonce: <?php echo wp_json_encode( wp_create_nonce( 'gs_membership_action' ) ); ?>, group_id: String(groupId || '') });
            fetch(ajax, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: form.toString()
            }).then(function (r) { return r.json(); }).then(function (payload) {
                var devices = (payload && payload.success && payload.data && Array.isArray(payload.data.devices)) ? payload.data.devices : [];
                renderGasDevices(devices);
            }).catch(function () {
                statsEl.innerHTML = '<p style="color:#fca5a5;">Connected devices could not be loaded.</p>';
            }).finally(function () { gasDevicesLoading = false; });
        }

        function renderGasDevices(devices) {
            var statsEl = document.getElementById('gs-gas-devices-stats');
            var listEl  = document.getElementById('gs-gas-devices-list');
            if (!statsEl || !listEl) return;

            var total = devices.length;
            var online = devices.filter(function (d) { return d.online !== false; }).length;
            var desktopDevices = devices.filter(function (d) { return d.type === 'desktop'; });
            var desktopOnline = desktopDevices.filter(function (d) { return d.online !== false; }).length;
            var integrations = [];
            devices.forEach(function (d) {
                (d.ai_integrations || []).forEach(function (i) {
                    if (i && i.available && i.displayName && integrations.indexOf(i.displayName) === -1) integrations.push(i.displayName);
                });
            });

            statsEl.innerHTML =
                '<div class="gs-gas-devices-stat"><div class="k">Desktop</div><div class="v">' + desktopOnline + ' / ' + desktopDevices.length + '</div><div class="hint">online now</div></div>' +
                '<div class="gs-gas-devices-stat"><div class="k">AI Integration</div><div class="v">' + (integrations.length ? escGasHtml(integrations.join(', ')) : 'None') + '</div><div class="hint">available on your devices</div></div>' +
                '<div class="gs-gas-devices-stat"><div class="k">Group Devices</div><div class="v">' + total + '</div><div class="hint">' + online + ' online now</div></div>';

            if (!total) {
                listEl.innerHTML = '<p style="color: var(--gs-muted, #94a3b8); font-style: italic; text-align:center; padding: 20px 0;">No connected devices yet. Install the GenD Desktop App or mobile app and sign in with this account.</p>';
                return;
            }

            listEl.innerHTML = devices.map(function (d) {
                var label = d.label || d.device_id || 'Device';
                var isOnline = d.online !== false;
                var models = (d.ai_integrations || []).filter(function (i) { return i && i.available; }).map(function (i) { return i.displayName; });
                var integText = models.length ? escGasHtml(models.join(', ')) : 'no AI integrations reported';
                var lastSeen = d.last_seen ? new Date(d.last_seen * 1000).toLocaleString() : '—';
                return '<div class="gs-gas-device-row">' +
                        '<div>' +
                            '<div class="gs-gas-device-name">' + escGasHtml(label) + '</div>' +
                            '<div class="gs-gas-device-meta">' + integText + '</div>' +
                            '<div class="gs-gas-device-meta">' + escGasHtml(d.type || 'device') + (d.app_version ? ' · v' + escGasHtml(d.app_version) : '') + ' · last seen ' + lastSeen + '</div>' +
                        '</div>' +
                        '<span class="gs-hosting__pill ' + (isOnline ? 'is-ok' : 'is-warn') + '">' + (isOnline ? 'ONLINE' : 'OFFLINE') + '</span>' +
                    '</div>';
            }).join('');
        }

        document.addEventListener('click', function (e) {
            var openBtn = e.target.closest && e.target.closest('[data-gs-gas-open]');
            if (openBtn) {
                var which = openBtn.getAttribute('data-gs-gas-open');
                if (which === 'history') { openGasModal(historyModal); }
                if (which === 'devices') { openGasModal(devicesModal); loadGasDevices(); }
                return;
            }
            if (e.target.closest && e.target.closest('[data-gs-gas-close]')) { closeGasModals(); return; }
            if (e.target.closest && e.target.closest('#gs-gas-devices-refresh')) { loadGasDevices(); return; }
            if (e.target.closest && e.target.closest('#gs-gas-devices-add')) { openGasModal(addDeviceModal); return; }
            var deviceTabBtn = e.target.closest && e.target.closest('[data-gs-gas-device-tab]');
            if (deviceTabBtn && addDeviceModal) {
                var tabKey = deviceTabBtn.getAttribute('data-gs-gas-device-tab');
                addDeviceModal.querySelectorAll('[data-gs-gas-device-tab]').forEach(function (b) {
                    b.classList.toggle('is-active', b === deviceTabBtn);
                    b.setAttribute('aria-selected', b === deviceTabBtn ? 'true' : 'false');
                });
                addDeviceModal.querySelectorAll('[data-gs-gas-device-pane]').forEach(function (p) {
                    p.hidden = p.getAttribute('data-gs-gas-device-pane') !== tabKey;
                });
                // Lazy-load the embedded server checkout only once it's
                // actually shown - same pattern as the real Hosting →
                // Servers sub-tab's own [data-gs-hosting-servers-frame].
                if (tabKey === 'server') {
                    var serverFrame = addDeviceModal.querySelector('[data-gs-gas-server-frame]');
                    if (serverFrame && serverFrame.dataset.src && serverFrame.getAttribute('src') === 'about:blank') {
                        serverFrame.src = serverFrame.dataset.src;
                    }
                }
                return;
            }
            var filterBtn = e.target.closest && e.target.closest('[data-gs-gas-filter]');
            if (filterBtn && historyModal) {
                var dir = filterBtn.getAttribute('data-gs-gas-filter');
                historyModal.querySelectorAll('[data-gs-gas-filter]').forEach(function (b) { b.classList.toggle('is-active', b === filterBtn); });
                historyModal.querySelectorAll('#gs-gas-history-table tbody tr').forEach(function (tr) {
                    tr.style.display = (dir === 'all' || tr.getAttribute('data-direction') === dir) ? '' : 'none';
                });
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && [ historyModal, devicesModal, addDeviceModal ].some(function (m) { return m && m.classList.contains('is-open'); })) {
                closeGasModals();
            }
        });
    })();
    </script>
    <?php
    // Brand redesign 2026-11-24: tab bar under the header, the active tab on the root, then the brand layer last.
    $gs_mx_html = (string) ob_get_clean();
    $gs_mx_html = str_replace(
        array( '<!--GS_MX_TABS-->', 'data-tab="GS_MX_DEFTAB"' ),
        array( isset( $gs_mx_tabs ) && '' !== trim( wp_strip_all_tags( $gs_mx_tabs ) ) ? '<div class="gs-mx-tabbar">' . $gs_mx_tabs . '</div>' : '', 'data-tab="' . esc_attr( isset( $gs_default_tab ) ? $gs_default_tab : 'app' ) . '"' ),
        $gs_mx_html
    );
    return $gs_mx_html . gend_society_membership_brand_css();
}

if ( ! function_exists( 'gend_society_membership_brand_css' ) ) {
    /**
     * The gend.me brand layer for the membership dashboard and its popups (assets/membership-brand.css), printed once
     * per page after the panel's own inline styles so it wins on order. Used on gend.me's popups and in wp-admin.
     *
     * @return string A <style> element, or '' once printed.
     */
    function gend_society_membership_brand_css(): string {
        static $done = false;
        if ( $done ) {
            return '';
        }
        $file = dirname( __DIR__ ) . '/assets/membership-brand.css';
        $css  = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin asset.
        if ( '' === $css ) {
            return '';
        }
        $done = true;
        return '<style id="gs-membership-brand-css">' . $css . '</style>';
    }
}

/**
 * Backwards-compat wrapper. The dashboard page used to call this
 * function with a $remote payload to render the old "Account Overview"
 * + App Management cards. It now produces the unified panel.
 *
 * @param array $remote /install/{id}/membership payload.
 * @return string
 */
function gend_society_get_remote_account_overview_html( array $remote ) {
    return gend_society_render_membership_panel( $remote );
}

// ────────────────────────────────────────────────────────────────────────
// Local payload builder for networked subsites
// ────────────────────────────────────────────────────────────────────────

/**
 * Build a /install/{id}/membership-shaped payload from a local WP
 * Ultimo membership object. Lets networked subsites (where WP Ultimo
 * is loaded and $membership is resolvable directly) render the same
 * unified panel without an HTTP roundtrip.
 *
 * Mirrors the shape of gdc_self_hosted_rest_membership's response.
 * Defensive: any unavailable field returns null/empty so the renderer
 * can fall through cleanly.
 *
 * @param mixed $membership WP_Ultimo\Models\Membership or compatible.
 * @return array|null
 */
/**
 * A BuddyPress group's avatar + cover photo URL, for the Integration Hub card.
 * BuddyPress groups (and their attachments) live on the network's root blog, which isn't
 * necessarily the current site (a subsite's own gdc_bp_group_id points at a group hosted on
 * the hub) — switches there and back, exactly like dashboard-overview.php's own group-avatar
 * lookup, so this works correctly regardless of which site is rendering the dashboard.
 *
 * @return array{avatar:string,cover:string}
 */
function gend_society_group_avatar_and_cover( $gid ) {
    $gid    = (int) $gid;
    $avatar = '';
    $cover  = '';
    if ( $gid <= 0 ) {
        return array( 'avatar' => $avatar, 'cover' => $cover );
    }
    $bp_root_id = function_exists( 'bp_get_root_blog_id' ) ? (int) bp_get_root_blog_id() : get_current_blog_id();
    $switched   = false;
    if ( is_multisite() && get_current_blog_id() !== $bp_root_id ) {
        switch_to_blog( $bp_root_id );
        $switched = true;
    }
    if ( function_exists( 'bp_core_fetch_avatar' ) ) {
        $avatar_url = bp_core_fetch_avatar( array(
            'item_id'       => $gid,
            'object'        => 'group',
            'type'          => 'full',
            'html'          => false,
            'force_default' => false,
        ) );
        if ( ! empty( $avatar_url ) && is_string( $avatar_url ) ) {
            $avatar = $avatar_url;
        }
    }
    if ( function_exists( 'bp_attachments_get_attachment' ) ) {
        $cover_url = bp_attachments_get_attachment( 'url', array( 'object_dir' => 'groups', 'item_id' => $gid ) );
        if ( ! empty( $cover_url ) && is_string( $cover_url ) ) {
            $cover = $cover_url;
        }
    }
    if ( $switched ) {
        restore_current_blog();
    }
    return array( 'avatar' => $avatar, 'cover' => $cover );
}

function gend_society_membership_payload_from_local( $membership ) {

    if ( ! $membership || ! is_object( $membership ) || ! method_exists( $membership, 'get_id' ) ) {
        return null;
    }

    // Pick the first site associated with this membership as the
    // primary install — same logic gend.me's listener uses.
    $site = null;
    if ( method_exists( $membership, 'get_sites' ) ) {
        $sites = (array) $membership->get_sites();
        $site = ! empty( $sites ) ? array_shift( $sites ) : null;
    }

    $fmt_date = function ( $s ) {
        if ( $s === '' || $s === '0000-00-00 00:00:00' || $s === null ) return '';
        $ts = strtotime( $s );
        if ( ! $ts ) return '';
        return wp_date( get_option( 'date_format' ) . ' g:i a', $ts );
    };

    // Plans — for hosting we pick the highest-priced product as the
    // main tier (multi-product memberships have main tier + storage
    // upgrades; the main tier almost always has the higher amount).
    $dash_plan = null;
    $host_plan = null;
    $all = method_exists( $membership, 'get_all_products' ) ? (array) $membership->get_all_products() : array();
    foreach ( $all as $row ) {
        $prod = is_array( $row ) && isset( $row['product'] ) ? $row['product'] : null;
        if ( ! $prod || ! is_object( $prod ) || ! method_exists( $prod, 'get_group' ) ) continue;
        $g = (string) $prod->get_group();
        if ( $g === 'dashboard' && ! $dash_plan ) $dash_plan = $prod;
        if ( $g === 'hosting' ) {
            if ( ! $host_plan ) {
                $host_plan = $prod;
            } elseif ( method_exists( $prod, 'get_amount' ) && method_exists( $host_plan, 'get_amount' ) && (float) $prod->get_amount() > (float) $host_plan->get_amount() ) {
                $host_plan = $prod;
            }
        }
    }
    if ( ! $dash_plan && method_exists( $membership, 'get_plan' ) ) {
        $dash_plan = $membership->get_plan();
    }

    $serialize_plan = function ( $plan ) use ( $membership ) {
        if ( ! $plan || ! is_object( $plan ) ) return null;
        $amount = 0.0;
        if ( method_exists( $membership, 'get_amount_for_product' ) ) {
            try { $amount = (float) $membership->get_amount_for_product( $plan ); } catch ( \Throwable $e ) {}
        }
        if ( $amount <= 0 && method_exists( $plan, 'get_amount' ) ) {
            $amount = (float) $plan->get_amount();
        }
        return array(
            'id'           => method_exists( $plan, 'get_id' )          ? (int) $plan->get_id()          : 0,
            'name'         => method_exists( $plan, 'get_name' )        ? (string) $plan->get_name()    : '',
            'slug'         => method_exists( $plan, 'get_slug' )        ? (string) $plan->get_slug()    : '',
            'description'  => method_exists( $plan, 'get_description' ) ? wp_strip_all_tags( (string) $plan->get_description() ) : '',
            'image'        => method_exists( $plan, 'get_featured_image' ) ? (string) $plan->get_featured_image( 'thumbnail' ) : '',
            'amount'       => $amount,
            'amount_label' => $amount > 0 && function_exists( 'wu_format_currency' ) ? wu_format_currency( $amount, method_exists( $plan, 'get_currency' ) ? (string) $plan->get_currency() : '' ) : '',
            'duration_unit'=> method_exists( $plan, 'get_duration_unit' ) ? (string) $plan->get_duration_unit() : 'month',
        );
    };

    // Customer
    $customer_payload = null;
    $customer = method_exists( $membership, 'get_customer' ) ? $membership->get_customer() : null;
    if ( $customer ) {
        $user_id  = method_exists( $customer, 'get_user_id' ) ? (int) $customer->get_user_id() : 0;
        $username = method_exists( $customer, 'get_username' ) ? (string) $customer->get_username() : '';
        $customer_payload = array(
            'user_id'  => $user_id,
            'username' => $username,
            'name'     => method_exists( $customer, 'get_display_name' ) ? (string) $customer->get_display_name() : $username,
            'email'    => method_exists( $customer, 'get_email_address' ) ? (string) $customer->get_email_address() : '',
            'avatar'   => function_exists( 'get_avatar_url' ) && method_exists( $customer, 'get_email_address' ) ? (string) get_avatar_url( $customer->get_email_address(), array( 'size' => 64 ) ) : '',
        );
    }

    // Group
    $group_payload = null;
    $gid = $site && method_exists( $site, 'get_meta' ) ? (int) $site->get_meta( 'gdc_bp_group_id', 0 ) : 0;
    if ( $gid > 0 ) {
        $g_name = sprintf( /* translators: %d: Group ID. */ __( 'Group #%d', 'gend-society' ), $gid );
        $g_slug = '';
        global $wpdb;
        $tbl = $wpdb->base_prefix . 'bp_groups';
        $row = $wpdb->get_row( $wpdb->prepare( "SELECT name, slug FROM {$tbl} WHERE id = %d", $gid ) );
        if ( $row ) {
            if ( ! empty( $row->name ) ) $g_name = (string) $row->name;
            if ( ! empty( $row->slug ) ) $g_slug = (string) $row->slug;
        }
        $art          = gend_society_group_avatar_and_cover( $gid );
        $group_payload = array(
            'id'             => $gid,
            'name'           => $g_name,
            'slug'           => $g_slug,
            'avatar'         => $art['avatar'],
            'cover'          => $art['cover'],
            'members_count'  => 0,
            'projects_count' => 0,
            'files_count'    => 0,
            'messages_count' => 0,
        );
    }

    // Status / billing / dates
    $billing_amount   = method_exists( $membership, 'get_amount' )        ? (float) $membership->get_amount()        : 0.0;
    $billing_currency = method_exists( $membership, 'get_currency' )      ? (string) $membership->get_currency()     : '';
    $billing_unit     = method_exists( $membership, 'get_duration_unit' ) ? (string) $membership->get_duration_unit() : 'month';
    $status           = method_exists( $membership, 'get_status' )        ? (string) $membership->get_status()       : '';

    $membership_id  = (int) $membership->get_id();
    $hub_url        = trailingslashit( (string) network_home_url( '/' ) );
    $membership_url = $membership_id > 0 ? $hub_url . 'my-account/membership/' . $membership_id . '/' : $hub_url . 'my-account/memberships/';

    $app_url = '';
    $app_title = '';
    if ( $site ) {
        if ( method_exists( $site, 'get_active_site_url' ) ) {
            try { $app_url = (string) $site->get_active_site_url(); } catch ( \Throwable $e ) {}
        }
        if ( method_exists( $site, 'get_title' ) ) $app_title = (string) $site->get_title();
    }

    return array(
        'install_id'     => $site && method_exists( $site, 'get_meta' ) ? (string) $site->get_meta( 'gdc_install_id', '' ) : '',
        'membership_id'  => $membership_id,
        'membership_url' => $membership_url,
        'embed_url'      => $membership_id > 0 ? add_query_arg( 'ui', 'embed', $membership_url ) : '',
        'hub_url'        => $hub_url,
        'app_url'        => $app_url,
        'app_title'      => $app_title,
        'status'         => $status,
        'status_label'   => function_exists( 'wu_get_membership_status_label' ) ? (string) wu_get_membership_status_label( $status ) : ucfirst( $status ),
        'billing'        => array(
            'amount'   => $billing_amount,
            'currency' => $billing_currency,
            'unit'     => $billing_unit,
            'label'    => $billing_amount > 0 && function_exists( 'wu_format_currency' ) ? wu_format_currency( $billing_amount, $billing_currency ) : '',
        ),
        'dates' => array(
            'created'   => method_exists( $membership, 'get_date_created' )    ? $fmt_date( (string) $membership->get_date_created() )    : '',
            'activated' => method_exists( $membership, 'get_date_activated' )  ? $fmt_date( (string) $membership->get_date_activated() )  : '',
            'expires'   => method_exists( $membership, 'get_date_expiration' ) ? $fmt_date( (string) $membership->get_date_expiration() ) : '',
            'renews'    => method_exists( $membership, 'get_date_renewed' )    ? $fmt_date( (string) $membership->get_date_renewed() )    : '',
        ),
        'migration' => array(
            'stage' => '',
            'index' => 0,
            'live'  => false,
            'steps' => array( 'prepare', 'export', 'provision', 'verify', 'live' ),
            // Phase 111-10: Preview keys so callers never hit a missing index.
            'preview'        => false,
            'preview_url'    => '',
            'migrated_to'    => '',
            'migrated_at'    => 0,
            'domain_cutover' => false,
            'delta'          => array( 'available' => false, 'state' => 'idle' ),
        ),
        'dashboard_plan' => $serialize_plan( $dash_plan ),
        'hosting_plan'   => $serialize_plan( $host_plan ),
        'customer'       => $customer_payload,
        'group'          => $group_payload,
        'orders'         => array(),
        'backups'        => array(),
        'domains'        => array(),
        'cache_seconds'  => 0,
    );
}

/**
 * Fallback payload for a site that's linked to a BuddyPress group but has no
 * WP Ultimo membership of its own — gend.me's own site is exactly this case:
 * it's the hub, not a customer install, so gs_dashboard_get_membership() never
 * returns one, and gs_remote_membership_get_cached() has nothing to fetch
 * either (there's no install_id/token pointing gend.me at itself). Without
 * this, the whole Hosting / Feature Suite / Project Contracts panel never
 * renders for it and the dashboard falls back to the plain admin-users list.
 *
 * Same group-id resolution gend-society's other blog↔group lookups and
 * Gend_CP_App_Identity::read_local_binding() (contracts-and-payments) use:
 * WP Ultimo site meta first, then the gdc_bp_group_id blog option every
 * provisioned site is stamped with, then blog metadata as a last resort.
 *
 * Same output shape as gs_membership_payload_from_local() minus the fields
 * that only make sense with a real membership (billing/dates/plans/customer/
 * status all stay empty — no membership badge is shown, which is the honest
 * state here, rather than claiming a plan/status that doesn't exist).
 *
 * @return array|null
 */
function gend_society_membership_payload_group_only() {
    $blog_id = get_current_blog_id();

    $gid = 0;
    if ( function_exists( 'wu_get_site' ) ) {
        try {
            $wu_site = wu_get_site( $blog_id );
            if ( $wu_site && method_exists( $wu_site, 'get_meta' ) ) $gid = (int) $wu_site->get_meta( 'gdc_bp_group_id', 0 );
        } catch ( \Throwable $e ) {}
    }
    if ( ! $gid ) {
        // get_blog_option() exists only on multisite; a single-site install reads its own option.
        $gid = (int) ( function_exists( 'get_blog_option' ) ? get_blog_option( $blog_id, 'gdc_bp_group_id', 0 ) : get_option( 'gdc_bp_group_id', 0 ) );
    }
    if ( ! $gid && function_exists( 'get_metadata' ) ) {
        $gid = (int) get_metadata( 'blog', $blog_id, 'gdc_bp_group_id', true );
    }
    if ( ! $gid ) {
        return null;
    }

    $g_name = sprintf( /* translators: %d: group id */ __( 'Group #%d', 'gend-society' ), $gid );
    $g_slug = '';
    global $wpdb;
    $tbl = $wpdb->base_prefix . 'bp_groups';
    $row = $wpdb->get_row( $wpdb->prepare( "SELECT name, slug FROM {$tbl} WHERE id = %d", $gid ) );
    if ( $row ) {
        if ( ! empty( $row->name ) ) $g_name = (string) $row->name;
        if ( ! empty( $row->slug ) ) $g_slug = (string) $row->slug;
    }

    return array(
        'install_id'     => '',
        'membership_id'  => 0,
        'membership_url' => '',
        'embed_url'      => '',
        'hub_url'        => trailingslashit( (string) network_home_url( '/' ) ),
        'app_url'        => home_url( '/' ),
        'app_title'      => (string) get_bloginfo( 'name' ),
        'status'         => '',
        'status_label'   => '',
        'billing'        => array( 'amount' => 0, 'currency' => '', 'unit' => '', 'label' => '' ),
        'dates'          => array( 'created' => '', 'activated' => '', 'expires' => '', 'renews' => '' ),
        'migration'      => array( 'stage' => '', 'index' => 0, 'live' => false, 'steps' => array(), 'preview' => false, 'preview_url' => '', 'migrated_to' => '', 'migrated_at' => 0, 'domain_cutover' => false, 'delta' => array( 'available' => false, 'state' => 'idle' ) ),
        'dashboard_plan' => null,
        'hosting_plan'   => null,
        'customer'       => null,
        'group'          => array_merge(
            array(
                'id'             => $gid,
                'name'           => $g_name,
                'slug'           => $g_slug,
                'avatar'         => '',
                'cover'          => '',
                'members_count'  => 0,
                'projects_count' => 0,
                'files_count'    => 0,
                'messages_count' => 0,
            ),
            gend_society_group_avatar_and_cover( $gid )
        ),
        'orders'         => array(),
        'backups'        => array(),
        'domains'        => array(),
        'cache_seconds'  => 0,
    );
}
