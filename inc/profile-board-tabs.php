<?php
/**
 * Projects → My Projects: "Calendar" and "My Connections" tabs to the right of My Tasks (own profile). The Calendar and
 * Connections top-nav items are gone (member-profile-header.php); their pages still exist and are framed here
 * chrome-stripped (?gdc_tab_only=1&gs_embed=calendar|connections — embed modes in profile-growth-apps.php), so all of
 * their features keep working unchanged. My Connections keeps the count badge the Connections nav item had, plus the
 * pending-request count, refreshed while the page is open.
 *
 * assets/profile-board-tabs.js appends the buttons + panels to the PM board (#psoo-pm-app, projects plugin); its
 * delegated tab handler (pm-admin.js PM.initTabs) switches them like the built-in tabs.
 *
 * @package gend-society
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Apps → My Projects badge (owner 2026-11-14): the web app memberships the member owns (the Memberships › Owned list;
 * token subscriptions are not apps) plus the app groups they are a member of (Memberships › Joined, without the
 * private workspace). Cached for a minute.
 */
function gend_society_apps_count( $user_id ) {
    $user_id = (int) $user_id;
    if ( $user_id < 1 ) return 0;
    $key    = 'gs_apps_count_' . $user_id;
    $cached = wp_cache_get( $key, 'gend_society' );
    if ( false !== $cached ) return (int) $cached;
    $owned = 0;
    if ( function_exists( 'wu_get_customer_by_user_id' ) ) {
        $customer = wu_get_customer_by_user_id( $user_id );
        if ( $customer && method_exists( $customer, 'get_memberships' ) ) {
            foreach ( (array) $customer->get_memberships() as $m ) {
                if ( function_exists( 'gdc_membership_is_app_membership' ) && ! gdc_membership_is_app_membership( $m ) ) continue;
                $owned++;
            }
        }
    }
    $joined = 0;
    if ( function_exists( 'groups_total_groups_for_user' ) ) {
        $joined = (int) groups_total_groups_for_user( $user_id );
        $ws     = (int) get_user_meta( $user_id, '_gend_personal_workspace_group', true );
        if ( $ws && function_exists( 'groups_is_user_member' ) && groups_is_user_member( $user_id, $ws ) ) $joined--;
    }
    $n = max( 0, $owned ) + max( 0, $joined );
    wp_cache_set( $key, $n, 'gend_society', MINUTE_IN_SECONDS );
    return $n;
}

function gend_society_board_tabs_counts( $user_id ) {
    $user_id = (int) $user_id;
    return array(
        // the real friendships (same number as the Invite card and the list), not BuddyPress's stored total_friend_count,
        // which drifts (34 vs 31 real for jordan, owner 2026-11-21)
        'friends'  => function_exists( 'friends_get_friend_user_ids' ) ? count( (array) friends_get_friend_user_ids( $user_id ) ) : 0,
        'requests' => function_exists( 'bp_friend_get_total_requests_count' ) ? (int) bp_friend_get_total_requests_count( $user_id ) : 0,
        'apps'     => gend_society_apps_count( $user_id ),
    );
}

add_action( 'wp_ajax_gend_society_board_counts', function () {
    check_ajax_referer( 'gs_board_tabs', 'nonce' );
    wp_send_json_success( gend_society_board_tabs_counts( get_current_user_id() ) );
} );

// Links to your own Connections pages (friend-request notifications and e-mails, menus: /members/<me>/friends/ and
// /friends/requests/) open Overview › My Connections instead of the bare BuddyPress screen (owner 2026-11-14). The
// framed page (gdc_tab_only) still marks the notifications read, as BuddyPress's screen does. Accept / reject links
// (/friends/requests/accept/…) and other members' Connections pages are untouched.
add_action( 'bp_screens', 'gend_society_connections_to_overview_tab', 1 );
function gend_society_connections_to_overview_tab() {
    if ( wp_doing_ajax() || 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) || ! empty( $_GET['gdc_tab_only'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( ! function_exists( 'bp_is_my_profile' ) || ! bp_is_my_profile() || ! function_exists( 'bp_is_user_friends' ) || ! bp_is_user_friends() ) return;
    if ( bp_action_variables() ) return;
    if ( function_exists( 'gend_society_hb_community' ) && gend_society_hb_community() ) return; // a web app's community keeps its own screen
    $action = (string) bp_current_action();
    if ( ! in_array( $action, array( '', 'my-friends', 'requests' ), true ) ) return;
    bp_core_redirect( trailingslashit( bp_displayed_user_domain() ) . ( 'requests' === $action ? '#connections-requests' : '#connections-friends' ) );
}

add_action( 'wp_enqueue_scripts', function () {
    if ( ! empty( $_GET['gdc_tab_only'] ) || ! function_exists( 'bp_is_user' ) || ! bp_is_user() || ! bp_is_my_profile() ) return;
    // Apps page (board tabs + My Projects count) and Overview (My Connections sub-tab, owner 2026-11-14).
    if ( ! function_exists( 'bp_current_component' ) || ! in_array( bp_current_component(), array( 'groups', 'overview' ), true ) ) return;
    $uid  = (int) bp_displayed_user_id();
    $home = trailingslashit( bp_displayed_user_domain() );
    $tabs = array();
    // Overview too (owner 2026-11-21): the profile's PJAX nav keeps the config of the page the script first loaded on.
    if ( function_exists( 'gend_society_calendar_profile_screen' ) ) {
        $tabs[] = array(
            'slug'  => 'gs-calendar',
            'label' => __( 'Calendar', 'gend-society' ),
            'icon'  => 'dashicons-calendar-alt',
            'src'   => add_query_arg( array( 'gdc_tab_only' => '1', 'gs_embed' => 'calendar' ), $home . 'member-calendar/' ),
        );
    }
    // My Connections is an Overview sub-tab now (member-profile-pages.php), no longer a board tab.
    $js = GEND_SOCIETY_DIR . 'assets/profile-board-tabs.js';
    wp_enqueue_script( 'gend-society-board-tabs', GEND_SOCIETY_URL . 'assets/profile-board-tabs.js', array(), GEND_SOCIETY_VERSION . '.' . @filemtime( $js ), true );
    wp_localize_script( 'gend-society-board-tabs', 'GS_BOARD_TABS', array(
        'tabs'   => $tabs,
        'counts' => gend_society_board_tabs_counts( $uid ),
        'ajax'   => admin_url( 'admin-ajax.php' ),
        'nonce'  => wp_create_nonce( 'gs_board_tabs' ),
        'origin' => untrailingslashit( home_url() ),
        'i18n'   => array(
            'requests' => __( 'pending requests', 'gend-society' ),
            'loading'  => __( 'Loading…', 'gend-society' ),
        ),
    ) );
}, 30 );

/**
 * My Connections search (embed only): the viewer's friends and other members matching a name, each with BuddyPress's
 * own friendship button. Read-only; only ever about the signed-in user (no user id is taken from the request).
 */
add_action( 'wp_ajax_gend_society_conn_search', function () {
    check_ajax_referer( 'gs_conn_search', 'nonce' );
    $me = get_current_user_id();
    if ( ! $me || ! class_exists( 'BP_User_Query' ) ) wp_send_json_error( array( 'message' => __( 'Search is unavailable.', 'gend-society' ) ), 400 );
    $q = isset( $_GET['q'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['q'] ) ) ) : '';
    if ( mb_strlen( $q ) < 2 || mb_strlen( $q ) > 64 ) wp_send_json_success( array( 'html' => '', 'friends' => 0, 'members' => 0 ) );

    $friend_ids = function_exists( 'friends_get_friend_user_ids' ) ? array_map( 'intval', (array) friends_get_friend_user_ids( $me ) ) : array();
    $friends    = array();
    if ( $friend_ids ) {
        $fq      = new BP_User_Query( array( 'include' => $friend_ids, 'search_terms' => $q, 'per_page' => 24, 'type' => 'alphabetical' ) );
        $friends = array_keys( (array) $fq->results );
    }
    $mq      = new BP_User_Query( array( 'exclude' => array_merge( $friend_ids, array( $me ) ), 'search_terms' => $q, 'per_page' => 12, 'type' => 'alphabetical' ) );
    $members = array_keys( (array) $mq->results );

    $card = static function ( $uid ) {
        $uid    = (int) $uid;
        $url    = function_exists( 'bp_members_get_user_url' ) ? bp_members_get_user_url( $uid ) : bp_core_get_user_domain( $uid );
        $name   = function_exists( 'bp_core_get_user_displayname' ) ? bp_core_get_user_displayname( $uid ) : get_the_author_meta( 'display_name', $uid );
        $avatar = function_exists( 'bp_core_fetch_avatar' ) ? bp_core_fetch_avatar( array( 'item_id' => $uid, 'type' => 'full', 'width' => 96, 'height' => 96, 'html' => false ) ) : get_avatar_url( $uid );
        $last   = function_exists( 'bp_get_last_activity' ) ? bp_get_last_activity( $uid ) : '';
        $btn    = function_exists( 'bp_get_add_friend_button' ) ? bp_get_add_friend_button( $uid ) : '';
        $msg    = '';
        if ( function_exists( 'bp_is_active' ) && bp_is_active( 'messages' ) && function_exists( 'friends_check_friendship' ) && friends_check_friendship( get_current_user_id(), $uid ) ) {
            $slug    = function_exists( 'bp_members_get_user_slug' ) ? bp_members_get_user_slug( $uid ) : bp_core_get_username( $uid );
            $compose = trailingslashit( bp_loggedin_user_domain() . bp_get_messages_slug() ) . 'compose/?r=' . rawurlencode( (string) $slug );
            // data-gs-chat-user: opens the bottom chat widget (handler in the embed head script); the href is the fallback.
            $msg     = '<a class="gs-conn-card__msg" href="' . esc_url( $compose ) . '" target="_top" data-gs-chat-user="' . (int) $uid . '" data-user-name="' . esc_attr( wp_strip_all_tags( (string) $name ) ) . '" data-user-avatar="' . esc_url( $avatar ) . '">' . esc_html__( 'Message', 'gend-society' ) . '</a>';
        }
        return '<li class="gs-conn-card">'
            . '<a class="gs-conn-card__avatar" href="' . esc_url( $url ) . '" target="_top"><img src="' . esc_url( $avatar ) . '" alt="" loading="lazy"></a>'
            . '<a class="gs-conn-card__name" href="' . esc_url( $url ) . '" target="_top">' . esc_html( $name ) . '</a>'
            . ( $last ? '<span class="gs-conn-card__meta">' . wp_kses_post( $last ) . '</span>' : '' )
            . '<div class="gs-conn-card__actions">' . $btn . $msg . '</div>'
            . '</li>';
    };
    $section = static function ( $title, $ids, $empty ) use ( $card ) {
        $out = '<section class="gs-conn-results__section"><h3 class="gs-conn-results__title">' . esc_html( $title ) . ' <span>' . count( $ids ) . '</span></h3>';
        $out .= $ids ? '<ul class="gs-conn-results__grid">' . implode( '', array_map( $card, $ids ) ) . '</ul>' : '<p class="gs-conn-results__empty">' . esc_html( $empty ) . '</p>';
        return $out . '</section>';
    };
    $html  = $section( __( 'Your connections', 'gend-society' ), $friends, __( 'None of your connections match.', 'gend-society' ) );
    $html .= $section( __( 'Members', 'gend-society' ), $members, __( 'No other members match.', 'gend-society' ) );
    wp_send_json_success( array( 'html' => $html, 'friends' => count( $friends ), 'members' => count( $members ) ) );
} );

/** My Connections (own profile): the shared invite card's template + assets. */
add_action( 'wp_footer', function () {
    if ( 'connections' !== ( function_exists( 'gend_society_embed_mode' ) ? gend_society_embed_mode() : '' ) ) return;
    if ( ! function_exists( 'bp_is_my_profile' ) || ! bp_is_my_profile() ) return;
    gend_society_invite_cta_assets();
    echo '<template id="gs-invite-cta-tpl">' . gend_society_invite_cta_html( get_current_user_id() ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}, 4 );

/** Overview page (own profile, My Connections sub-tab): the invite popup lives here, so the frame's card opens it centred on screen. */
add_action( 'wp_footer', function () {
    if ( ! empty( $_GET['gdc_tab_only'] ) || ! function_exists( 'bp_is_user' ) || ! bp_is_user() || ! bp_is_my_profile() ) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( ! function_exists( 'bp_current_component' ) || 'overview' !== bp_current_component() ) return;
    if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'friends' ) ) return;
    if ( function_exists( 'gend_society_invite_cta_assets' ) ) gend_society_invite_cta_assets();
}, 4 );

/** Requests (and other Connections sub-pages without the friends wrapper): the invite content for the popup. */
add_action( 'wp_footer', function () {
    if ( 'connections' !== ( function_exists( 'gend_society_embed_mode' ) ? gend_society_embed_mode() : '' ) ) return;
    if ( ! function_exists( 'bp_is_my_profile' ) || ! bp_is_my_profile() ) return;
    if ( ! ( function_exists( 'bp_is_current_action' ) && bp_is_current_action( 'requests' ) ) ) return; // the friends page prints its own invite panel
    echo '<div id="gs-conn-invite-src" hidden>';
    if ( shortcode_exists( 'affiliate_link' ) ) {
        if ( defined( 'AAS_PLUGIN_URL' ) ) {
            $css = WP_PLUGIN_DIR . '/sales-team/assets/dashboard-gend.css';
            wp_enqueue_style( 'aas-dashboard-gend', AAS_PLUGIN_URL . 'assets/dashboard-gend.css', array(), GEND_SOCIETY_VERSION . '.' . @filemtime( $css ) );
        }
        echo '<div class="aas-affiliate-dashboard gs-invite-tracking">' . do_shortcode( '[affiliate_link]' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    } elseif ( function_exists( 'gend_society_invite_render_panel' ) ) {
        gend_society_invite_render_panel();
    }
    echo '</div>';
}, 5 );

/** Inside the Connections / Calendar embeds. */
add_action( 'wp_head', function () {
    $mode = function_exists( 'gend_society_embed_mode' ) ? gend_society_embed_mode() : '';
    if ( 'connections' !== $mode && 'calendar' !== $mode ) return;
    $own = 'connections' === $mode && function_exists( 'bp_is_my_profile' ) && bp_is_my_profile();
    ?>
    <style id="gs-embed-<?php echo esc_attr( $mode ); ?>">
        <?php if ( 'connections' === $mode ) : ?>
        /* only the friends list: the old tab strip + Referrals / Sales Team panels stay hidden; Invite opens as a popup */
        .gs-member-friends-tabs, .gs-member-friends-panel:not([data-gs-panel="connections"]) { display: none !important; }
        .gs-member-friends-panel[data-gs-panel="connections"] { display: block !important; }
        /* no "Order By" filter (owner 2026-11-14) */
        body.gdc-tab-only :is(#subnav li.filter, #members-order-select, #members-friends-order-select, .youzify-members-filter) { display: none !important; }
        /* Friendships / Requests are chosen from the Connections strip on the profile (owner 2026-11-26): it clicks these links */
        body.gdc-tab-only #subnav { display: none !important; }
        /* Friendships list centred (Requests' #friend-list already is) */
        body.gdc-tab-only #youzify-members-list { display: flex !important; flex-wrap: wrap !important; justify-content: center !important; gap: 20px !important; grid-template-columns: none !important; margin: 0 auto !important; padding: 0 !important; float: none !important; }
        body.gdc-tab-only #youzify-members-list > li { flex: 0 1 300px !important; width: 300px !important; max-width: 100% !important; margin: 0 !important; float: none !important; }
        body.gdc-tab-only :is(#pag-top, #pag-bottom, .pagination) { text-align: center; float: none; }
        <?php if ( $own ) : ?>
        /* layout: list + Invite sidebar */
        .gs-conn-layout { display: grid; grid-template-columns: minmax(0, 1fr) 290px; gap: 24px; align-items: start; }
        .gs-conn-main { min-width: 0; }
        .gs-conn-side { position: sticky; top: 16px; }
        @media (max-width: 900px) { .gs-conn-layout { grid-template-columns: 1fr; } .gs-conn-side { position: static; order: -1; } }
        .gs-conn-cta { --cta-accent: var(--wp--preset--color--brand-primary, #b608c9); --cta-text: var(--wp--preset--color--contrast, #fff); --cta-muted: var(--wp--preset--color--accent-4, #8b949e);
            padding: 22px 20px; border-radius: 18px; color: var(--cta-text); font-family: var(--gs-font-body, Inter, system-ui, sans-serif);
            background: radial-gradient(120% 90% at 0% 0%, color-mix(in srgb, var(--cta-accent) 30%, transparent), transparent 60%), color-mix(in srgb, var(--cta-text) 3%, transparent);
            border: 1px solid color-mix(in srgb, var(--cta-accent) 40%, transparent); }
        .gs-conn-cta__icon { width: 44px; height: 44px; border-radius: 14px; display: grid; place-items: center; margin-bottom: 14px;
            background: color-mix(in srgb, var(--cta-accent) 22%, transparent); color: var(--cta-text); border: 1px solid color-mix(in srgb, var(--cta-accent) 45%, transparent); }
        .gs-conn-cta__icon svg { width: 22px; height: 22px; }
        .gs-conn-cta__kicker { display: block; font: 700 .66rem/1 var(--gs-font-mono, ui-monospace, monospace); letter-spacing: .18em; text-transform: uppercase; color: var(--cta-muted); margin-bottom: 8px; }
        .gs-conn-cta h3 { margin: 0 0 8px !important; font: 700 1.25rem/1.2 var(--gs-font-heading, var(--gs-font-body, Inter, sans-serif)) !important; color: var(--cta-text) !important; }
        .gs-conn-cta p { margin: 0 0 18px; font-size: .86rem; line-height: 1.55; color: var(--cta-muted); }
        .gs-conn-cta__btn { width: 100%; display: inline-flex; justify-content: center; align-items: center; gap: 8px; padding: 12px 18px; border: 0; border-radius: 999px; cursor: pointer;
            font: 800 .74rem/1 var(--gs-font-button, Inter, system-ui, sans-serif); letter-spacing: .14em; text-transform: uppercase;
            color: var(--cta-text); background: var(--cta-accent); box-shadow: 0 10px 28px -12px var(--cta-accent); transition: transform .15s ease, filter .15s ease; }
        .gs-conn-cta__btn:hover { transform: translateY(-1px); filter: brightness(1.1); }
        /* invite popup (absolute, not fixed: this frame is as tall as its content, so the parent scrolls to it) */
        .gs-conn-modal { position: absolute; inset: 0 0 auto 0; min-height: 100%; z-index: 100000; display: none; padding: 24px 16px 40px;
            background: color-mix(in srgb, var(--wp--preset--color--accent-5, #05070a) 82%, transparent); backdrop-filter: blur(6px); }
        .gs-conn-modal.is-open { display: block; }
        .gs-conn-modal__panel { position: relative; max-width: 1100px; margin: 0 auto; border-radius: 22px; padding: 18px 14px 8px;
            background: var(--wp--preset--color--base, #0b0e14); border: 1px solid color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 10%, transparent); box-shadow: 0 30px 80px -20px rgba(0,0,0,.7); }
        .gs-conn-modal__close { position: absolute; top: 12px; right: 12px; z-index: 2; width: 38px; height: 38px; border-radius: 50%; border: 1px solid color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 18%, transparent);
            background: color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 6%, transparent); color: var(--wp--preset--color--contrast, #fff); font-size: 22px; line-height: 1; cursor: pointer; }
        .gs-conn-modal .gs-member-friends-panel[data-gs-panel="invite"] { display: block !important; }
        /* search */
        .gs-conn-search { position: relative; max-width: 560px; margin: 4px auto 22px; }
        .gs-conn-search svg { position: absolute; left: 16px; top: 50%; width: 18px; height: 18px; transform: translateY(-50%); color: var(--wp--preset--color--accent-4, #8b949e); pointer-events: none; }
        body.gdc-tab-only .gs-conn-search input[type="search"] { width: 100% !important; height: 48px !important; padding: 0 44px 0 46px !important; border-radius: 999px !important; box-sizing: border-box;
            font: 400 .95rem var(--gs-font-body, Inter, system-ui, sans-serif) !important; color: var(--wp--preset--color--contrast, #fff) !important;
            background: color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 5%, transparent) !important; border: 1px solid color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 14%, transparent) !important; outline: none !important; }
        body.gdc-tab-only .gs-conn-search input[type="search"]:focus { border-color: var(--wp--preset--color--brand-primary, #b608c9) !important; box-shadow: 0 0 0 3px color-mix(in srgb, var(--wp--preset--color--brand-primary, #b608c9) 25%, transparent) !important; }
        .gs-conn-search__spin { position: absolute; right: 16px; top: 50%; width: 16px; height: 16px; margin-top: -8px; border-radius: 50%; border: 2px solid color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 20%, transparent); border-top-color: var(--wp--preset--color--brand-primary, #b608c9); animation: gsConnSpin .8s linear infinite; display: none; }
        .gs-conn-search.is-loading .gs-conn-search__spin { display: block; }
        @keyframes gsConnSpin { to { transform: rotate(360deg); } }
        body.gs-conn-searching :is(#youzify-members-list, #friend-list, #pag-top, #pag-bottom, .pagination, #message, #subnav li.filter) { display: none !important; }
        .gs-conn-results { display: none; }
        body.gs-conn-searching .gs-conn-results { display: block; }
        .gs-conn-results__section + .gs-conn-results__section { margin-top: 28px; }
        .gs-conn-results__title { margin: 0 0 14px !important; text-align: center; font: 700 .72rem/1 var(--gs-font-mono, ui-monospace, monospace) !important; letter-spacing: .16em !important; text-transform: uppercase; color: var(--wp--preset--color--accent-4, #8b949e) !important; }
        .gs-conn-results__title span { margin-left: 6px; padding: 2px 8px; border-radius: 99px; background: color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 8%, transparent); color: var(--wp--preset--color--contrast, #fff); }
        .gs-conn-results__empty { text-align: center; color: var(--wp--preset--color--accent-4, #8b949e); font-size: .88rem; margin: 0; }
        .gs-conn-results__grid { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; justify-content: center; gap: 18px; }
        .gs-conn-card { flex: 0 1 250px; display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 22px 16px 18px; border-radius: 16px; text-align: center;
            background: color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 3%, transparent); border: 1px solid color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 9%, transparent); }
        .gs-conn-card__avatar img { width: 84px; height: 84px; border-radius: 50%; object-fit: cover; border: 3px solid color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 12%, transparent); }
        .gs-conn-card__name { font: 700 1rem/1.25 var(--gs-font-body, Inter, system-ui, sans-serif); color: var(--wp--preset--color--contrast, #fff) !important; text-decoration: none !important; }
        .gs-conn-card__meta { font-size: .78rem; color: var(--wp--preset--color--accent-4, #8b949e); }
        .gs-conn-card__actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; margin-top: 6px; }
        .gs-conn-card__actions .friendship-button, .gs-conn-card__actions .generic-button { margin: 0 !important; float: none !important; }
        .gs-conn-card__actions a, .gs-conn-card__actions button { display: inline-flex; align-items: center; padding: 9px 16px !important; border-radius: 999px !important; text-decoration: none !important;
            font: 800 .7rem/1 var(--gs-font-button, Inter, system-ui, sans-serif) !important; letter-spacing: .12em; text-transform: uppercase;
            color: var(--wp--preset--color--contrast, #fff) !important; background: color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 7%, transparent) !important; border: 1px solid color-mix(in srgb, var(--wp--preset--color--contrast, #fff) 16%, transparent) !important; }
        .gs-conn-card__actions .add a, .gs-conn-card__actions a.add { background: var(--wp--preset--color--brand-primary, #b608c9) !important; border-color: transparent !important; }
        .gs-conn-card__actions .loading a { opacity: .55; pointer-events: none; }
        <?php endif; ?>
        <?php endif; ?>
        body.gdc-tab-only #buddypress { padding: 0 !important; }
        <?php if ( 'connections' === $mode ) : ?>
        /* Friendships / Requests switch in place: only the list below the sub-nav changes */
        .gs-conn-swapping > :not(#subnav):not(.gs-conn-search):not(.gs-conn-results) { opacity: .4; pointer-events: none; transition: opacity .15s ease; }
        <?php endif; ?>
    </style>
    <?php if ( $own ) : ?>
    <script>
    // My Connections: AJAX search (friends + members, with Connect buttons) and the "Invite your network" sidebar popup.
    document.addEventListener('DOMContentLoaded', function () {
        var CFG = <?php echo wp_json_encode( array(
            'ajax'  => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'gs_conn_search' ),
            'i18n'  => array(
                'placeholder' => __( 'Search your connections and members…', 'gend-society' ),
                'kicker'      => __( 'Grow your network', 'gend-society' ),
                'title'       => __( 'Invite your network', 'gend-society' ),
                'text'        => __( 'Share your invite link by email or social. When the people you invite join and buy, the commission flows back to you.', 'gend-society' ),
                'button'      => __( 'Invite your network', 'gend-society' ),
                'close'       => __( 'Close', 'gend-society' ),
                'error'       => __( 'Search failed. Please try again.', 'gend-society' ),
            ),
        ) ); ?>;
        var subnav = document.getElementById('subnav');
        if (!subnav) return;

        // ── layout: main column + sidebar ──
        var host = document.querySelector('.youzify-main-column') || document.getElementById('buddypress') || subnav.parentNode;
        var layout = document.createElement('div'); layout.className = 'gs-conn-layout';
        var main = document.createElement('div'); main.className = 'gs-conn-main';
        var side = document.createElement('aside'); side.className = 'gs-conn-side';
        while (host.firstChild) main.appendChild(host.firstChild);
        layout.appendChild(main); layout.appendChild(side); host.appendChild(layout);

        // ── Invite CTA + popup ──
        var invite = document.querySelector('.gs-member-friends-panel[data-gs-panel="invite"]') || document.getElementById('gs-conn-invite-src');
        if (invite) {
            invite.hidden = false;
            // The shared "Invite your network" card (gend_society_invite_cta_html, printed as #gs-invite-cta-tpl).
            var ctaTpl = document.getElementById('gs-invite-cta-tpl');
            if (ctaTpl) side.appendChild(ctaTpl.content.cloneNode(true));
            var modal = document.createElement('div');
            modal.className = 'gs-conn-modal';
            modal.setAttribute('role', 'dialog'); modal.setAttribute('aria-modal', 'true'); modal.setAttribute('aria-label', CFG.i18n.title);
            modal.innerHTML = '<div class="gs-conn-modal__panel"><button type="button" class="gs-conn-modal__close">&times;</button></div>';
            modal.querySelector('.gs-conn-modal__close').setAttribute('aria-label', CFG.i18n.close);
            modal.firstChild.appendChild(invite);
            document.body.appendChild(modal);
            var prevMin = '';
            function openInvite() {
                modal.classList.add('is-open');
                var panel = modal.firstChild;
                prevMin = document.body.style.minHeight;
                document.body.style.minHeight = (panel.offsetHeight + 80) + 'px'; // the frame grows to fit the popup
                try {
                    var fe = window.frameElement;
                    if (fe && window.parent !== window) {
                        var y = fe.getBoundingClientRect().top + window.parent.pageYOffset - 16;
                        window.parent.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
                    } else { window.scrollTo({ top: 0, behavior: 'smooth' }); }
                } catch (err) {}
                modal.querySelector('.gs-conn-modal__close').focus();
            }
            function closeInvite() { modal.classList.remove('is-open'); document.body.style.minHeight = prevMin; }
            // The card's button opens the email invite popup on the WHOLE page (centred on screen, owner 2026-11-14) when
            // this is the Overview › My Connections frame; standalone, it opens this page's own popup.
            window.gsInviteOpenLocal = function () {
                try { if (window.parent !== window && typeof window.parent.gsInviteOpenTop === 'function') { window.parent.gsInviteOpenTop(); return; } } catch (err) {}
                openInvite();
            };
            modal.addEventListener('click', function (e) { if (e.target === modal || e.target.closest('.gs-conn-modal__close')) closeInvite(); });
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('is-open')) closeInvite(); });

            // Sticky on desktop. This frame is as tall as its content, so the PARENT page scrolls and CSS sticky never
            // engages: follow the parent's scroll (same origin) and slide the card within the sidebar column instead.
            var cta = side.querySelector('.gs-invite-cta') || side.firstElementChild || side;
            var fe = null; try { fe = window.frameElement; } catch (err) {}
            var scroller = (fe && window.parent !== window) ? window.parent : window;
            var raf = 0;
            function stick() {
                raf = 0;
                var stacked = getComputedStyle(layout).gridTemplateColumns.split(' ').length < 2;
                cta.classList.toggle('is-compact', stacked);
                if (stacked) { cta.style.transform = ''; return; } // stacked (mobile)
                var visTop = fe ? -fe.getBoundingClientRect().top : window.pageYOffset; // frame px scrolled above the viewport
                var sideTop = side.getBoundingClientRect().top + window.pageYOffset;
                var max = Math.max(0, main.offsetHeight - cta.offsetHeight);
                var y = Math.min(max, Math.max(0, visTop + 24 - sideTop));
                cta.style.transform = y ? 'translateY(' + Math.round(y) + 'px)' : '';
            }
            function queue() { if (!raf) raf = (scroller.requestAnimationFrame || window.requestAnimationFrame)(stick); }
            side.style.position = 'static';
            side.style.alignSelf = 'stretch';
            cta.style.transition = 'transform .12s ease-out';
            cta.style.willChange = 'transform';
            try { scroller.addEventListener('scroll', queue, { passive: true }); scroller.addEventListener('resize', queue); } catch (err) {}
            window.addEventListener('resize', queue);
            if (window.ResizeObserver) new ResizeObserver(queue).observe(main);
            queue();
        } else {
            layout.style.gridTemplateColumns = '1fr';
        }

        // ── search ──
        var box = document.createElement('div'); box.className = 'gs-conn-search';
        box.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input type="search" autocomplete="off"><span class="gs-conn-search__spin" aria-hidden="true"></span>';
        var input = box.querySelector('input');
        input.placeholder = CFG.i18n.placeholder; input.setAttribute('aria-label', CFG.i18n.placeholder);
        var results = document.createElement('div'); results.className = 'gs-conn-results'; results.setAttribute('aria-live', 'polite');
        subnav.parentNode.insertBefore(box, subnav.nextSibling);
        box.parentNode.insertBefore(results, box.nextSibling);
        var timer = 0, seq = 0;
        function run() {
            var q = input.value.trim();
            if (q.length < 2) { document.body.classList.remove('gs-conn-searching'); results.innerHTML = ''; box.classList.remove('is-loading'); return; }
            var mine = ++seq;
            box.classList.add('is-loading');
            fetch(CFG.ajax + '?action=gend_society_conn_search&nonce=' + encodeURIComponent(CFG.nonce) + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (mine !== seq) return;
                    box.classList.remove('is-loading');
                    if (!j || !j.success) throw new Error();
                    results.innerHTML = j.data.html;
                    document.body.classList.add('gs-conn-searching');
                })
                .catch(function () { if (mine !== seq) return; box.classList.remove('is-loading'); results.textContent = CFG.i18n.error; document.body.classList.add('gs-conn-searching'); });
        }
        input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(run, 280); });
        input.addEventListener('keydown', function (e) { if (e.key === 'Escape') { input.value = ''; run(); } });

        // Connect / Cancel / Unfriend inside the results: BuddyPress's own addremove_friend action (the theme's handlers
        // only listen on the directory lists). Links without a nonce (e.g. "respond to request") navigate normally.
        results.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('.friendship-button a, a.friendship-button');
            if (!a) return;
            var href = a.getAttribute('href') || '', m = href.match(/[?&]_wpnonce=([^&#]+)/), id = (a.id || '').split('-')[1];
            if (!m || !id) return;
            e.preventDefault();
            // the <a> itself carries .friendship-button too; the wrapper is its parent <div>
            var wrap = a.parentElement;
            wrap.classList.add('loading');
            var body = new URLSearchParams({ action: 'addremove_friend', fid: id, _wpnonce: decodeURIComponent(m[1]) });
            fetch(CFG.ajax, { method: 'POST', credentials: 'same-origin', body: body })
                .then(function (r) { return r.text(); })
                .then(function (t) {
                    if (!t || t.trim() === '-1' || t.trim() === '0') throw new Error();
                    // BuddyPress answers with the new bare <a> (some versions: the whole wrapper div)
                    var tmp = document.createElement('div'); tmp.innerHTML = t;
                    var div = tmp.querySelector('div.friendship-button');
                    wrap.classList.remove('loading');
                    wrap.innerHTML = div ? div.innerHTML : tmp.innerHTML;
                })
                .catch(function () { location.href = a.href; });
        });
    });
    </script>
    <?php endif; ?>
    <script>
    // Links to other pages (member profiles, groups) open in the whole window; this tab's own sub-pages
    // (Friendships / Requests / Visitors, calendar views) stay in the frame.
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.target || a.hasAttribute('download')) return;
        var href = a.getAttribute('href') || '';
        if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) return;
        var u; try { u = new URL(a.href, location.href); } catch (err) { return; }
        var base = location.pathname.replace(/\/(requests|visitors|my-friends)\/?$/, '/');
        if (u.origin === location.origin && u.pathname.indexOf(base) === 0) {
            if (!u.searchParams.has('gdc_tab_only')) { u.searchParams.set('gdc_tab_only', '1'); u.searchParams.set('gs_embed', <?php echo wp_json_encode( $mode ); ?>); a.href = u.toString(); }
            return;
        }
        a.target = '_top';
    }, true);
    </script>
    <?php if ( 'connections' === $mode ) : ?>
    <script>
    (function () {
        // Message (friend cards + search results) opens the bottom chat widget (email-manager chat-widget.js,
        // emChatOpenUser) on the page around this frame, not the BuddyPress compose page (owner 2026-11-20).
        // No widget available: the link's compose page as before.
        function chatHost() {
            try { if (window.parent !== window && typeof window.parent.emChatOpenUser === 'function') return window.parent; } catch (err) {}
            return typeof window.emChatOpenUser === 'function' ? window : null;
        }
        window.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('a.youzify-send-message, a[data-gs-chat-user]');
            if (!a) return;
            // Youzify puts the user id on the wrapper (div#send-private-message-ID), not the link
            var wrapId = a.closest('[id^="send-private-message-"]');
            var id = parseInt(a.getAttribute('data-gs-chat-user') || (wrapId ? wrapId.id.replace(/^send-private-message-/, '') : (a.id || '').replace(/^private_message-/, '')), 10);
            var w = id > 0 ? chatHost() : null;
            if (!w) return;
            e.preventDefault(); e.stopImmediatePropagation();
            var card = a.closest('li');
            var nameEl = card && card.querySelector('.youzify-fullname, .gs-conn-card__name, .item-title a');
            var img = card && card.querySelector('.youzify-item-avatar img, .item-avatar img, .gs-conn-card__avatar img');
            w.emChatOpenUser({
                user_id: id,
                display_name: a.getAttribute('data-user-name') || (nameEl ? nameEl.textContent.trim() : ''),
                avatar_url: a.getAttribute('data-user-avatar') || (img ? (img.currentSrc || img.src) : '')
            });
        }, true);

        // Friendships / Requests: load just the list below the sub-nav instead of reloading the whole frame
        // (owner 2026-11-20). The search box, Invite sidebar and popup stay as they are. Any failure: normal navigation.
        // Each view takes ~1.5s to render on the server, so the other sub-tab is prefetched once this one is idle (and
        // again on hover); a click then swaps instantly from the cache.
        var busy = false, cache = {};
        function viewUrl(href) {
            var u; try { u = new URL(href, location.href); } catch (err) { return null; }
            if (u.origin !== location.origin || !/\/friends\/(my-friends\/|requests\/)?$/.test(u.pathname)) return null;
            u.searchParams.set('gdc_tab_only', '1'); u.searchParams.set('gs_embed', 'connections');
            return u;
        }
        function get(u) {
            var k = u.toString();
            if (!cache[k]) {
                cache[k] = fetch(k, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); });
                cache[k].catch(function () { delete cache[k]; });
            }
            return cache[k];
        }
        function prefetchOthers() {
            document.querySelectorAll('#subnav li:not(.current) a[href]').forEach(function (a) { var u = viewUrl(a.href); if (u) get(u); });
        }
        function idle(fn) { (window.requestIdleCallback || function (f) { return setTimeout(f, 400); })(fn, { timeout: 2000 }); }
        if (document.readyState === 'complete') idle(prefetchOthers); else window.addEventListener('load', function () { idle(prefetchOthers); });
        document.addEventListener('pointerover', function (e) {
            var a = e.target.closest && e.target.closest('#subnav a[href]');
            var u = a && viewUrl(a.href); if (u) get(u);
        }, { passive: true });
        function swap(u, a) {
            var subnav = document.getElementById('subnav');
            if (!subnav) { location.href = u.toString(); return; }
            if (busy) return;
            busy = true;
            var region = subnav.parentNode;
            region.classList.add('gs-conn-swapping');
            subnav.querySelectorAll('li').forEach(function (li) { var on = li.contains(a); li.classList.toggle('current', on); li.classList.toggle('selected', on); });
            var si = document.querySelector('.gs-conn-search input');
            if (si && si.value) { si.value = ''; si.dispatchEvent(new Event('input')); }
            document.body.classList.remove('gs-conn-searching');
            var cur = location.href;
            get(u)
                .then(function (html) {
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var nsub = doc.getElementById('subnav');
                    if (!nsub) throw new Error('no subnav');
                    // styles the other view prints that this page doesn't have yet (e.g. the Friendships wrapper CSS)
                    doc.querySelectorAll('style[id], link[rel="stylesheet"][href]').forEach(function (s) {
                        var have = s.id ? document.getElementById(s.id) : document.querySelector('link[rel="stylesheet"][href="' + CSS.escape(s.getAttribute('href')) + '"]');
                        if (!have) document.head.appendChild(document.importNode(s, true));
                    });
                    // drop the current list (everything after the sub-nav except the search box + results), add the new one
                    var n = subnav.nextSibling;
                    while (n) {
                        var next = n.nextSibling;
                        if (!(n.nodeType === 1 && (n.classList.contains('gs-conn-search') || n.classList.contains('gs-conn-results')))) n.parentNode.removeChild(n);
                        n = next;
                    }
                    var frag = document.createDocumentFragment();
                    for (var m = nsub.nextSibling; m; m = m.nextSibling) {
                        if (m.nodeType === 1 && m.tagName === 'SCRIPT') continue;
                        frag.appendChild(document.importNode(m, true));
                    }
                    region.appendChild(frag);
                    subnav.innerHTML = nsub.innerHTML;
                    ['my-friends', 'requests'].forEach(function (c) { document.body.classList.toggle(c, doc.body.classList.contains(c)); });
                    try { history.replaceState(null, '', u.toString()); } catch (err) {}
                    region.classList.remove('gs-conn-swapping');
                    busy = false;
                    // the view just shown and the one left may change (accepted requests etc.): refetch fresh copies
                    delete cache[u.toString()];
                    Object.keys(cache).forEach(function (k) { if (viewUrl(k) && viewUrl(k).pathname === (viewUrl(cur) || {}).pathname) delete cache[k]; });
                    idle(prefetchOthers);
                })
                .catch(function () { location.href = u.toString(); });
        }
        document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('#subnav a[href]');
            if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            var u = viewUrl(a.href);
            if (!u) return;
            e.preventDefault(); e.stopImmediatePropagation();
            var li = a.closest('li');
            if (li && li.classList.contains('current')) return;
            swap(u, a);
        }, true);
    })();
    </script>
    <?php endif; ?>
    <?php
}, 1001 );

// ─── "Invite your network" sidebar card (owner 2026-11-12) ──────────────────────────────────────────────────────────
// One card for My Connections and every Activity feed: the member's connections, live counts, their invite link with
// Copy, one-tap share, and the full invite popup. Own profile only (the link, counts and log are the viewer's own).

// My Connections list: every friend. BuddyPress's default "active" order leaves out anyone without a last-activity record
// (members auto-friended to their referrer who only sign in to their own web app, never loading a hub page: 11 of
// jordan's 31, owner 2026-11-21), so the list said "20" while the tab and card said 31. BuddyPress's 'newest' and
// 'random' read the same last-activity table; only 'alphabetical' lists from wp_users (spam/deleted still filtered).
add_filter( 'bp_after_has_members_parse_args', function ( $r ) {
    if ( 'connections' !== ( function_exists( 'gend_society_embed_mode' ) ? gend_society_embed_mode() : '' ) ) return $r;
    if ( ! function_exists( 'bp_is_user_friends' ) || ! bp_is_user_friends() || bp_is_current_action( 'requests' ) ) return $r;
    if ( empty( $r['type'] ) || in_array( $r['type'], array( 'active', 'newest', 'random' ), true ) ) $r['type'] = 'alphabetical';
    return $r;
}, 20 );

// The card's counts are cached 10 minutes: drop both members' cache when a friendship is made or removed.
foreach ( array( 'friends_friendship_accepted', 'friends_friendship_deleted' ) as $gs_hook ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loop variable at file scope; both hooks pass ( id, initiator, friend ).
    add_action( $gs_hook, function ( $friendship_id, $a = 0, $b = 0 ) {
        foreach ( array( (int) $a, (int) $b ) as $id ) if ( $id ) delete_transient( 'gs_invite_cta_' . $id );
    }, 10, 3 );
}

/** Counts behind the card (10-minute cache per member). */
function gend_society_invite_cta_data( $uid ) {
    $uid = (int) $uid;
    $key = 'gs_invite_cta_' . $uid;
    $d   = get_transient( $key );
    if ( ! is_array( $d ) ) {
        $friends = function_exists( 'friends_get_friend_user_ids' ) ? array_map( 'intval', (array) friends_get_friend_user_ids( $uid ) ) : array();
        $log     = get_user_meta( $uid, 'gend_society_invite_log', true );
        $log     = is_array( $log ) ? $log : array();
        $joined  = 0;
        foreach ( $log as $e ) {
            if ( ! empty( $e['registered_at'] ) ) $joined++;
        }
        $mk = function_exists( 'aas_umk' ) ? aas_umk( 'referrer_id' ) : 'referrer_id';
        $q  = new WP_User_Query( array( 'blog_id' => 0, 'meta_key' => $mk, 'meta_value' => (string) $uid, 'number' => 1, 'fields' => 'ID', 'count_total' => true ) );
        $d  = array(
            'friends' => count( $friends ),
            'faces'   => array_slice( $friends, 0, 5 ),
            'sent'    => count( $log ),
            'joined'  => max( $joined, (int) $q->get_total() ),
        );
        set_transient( $key, $d, 10 * MINUTE_IN_SECONDS );
    }
    return $d;
}

function gend_society_invite_cta_html( $uid ) {
    $uid  = (int) $uid;
    $d    = gend_society_invite_cta_data( $uid );
    $link = function_exists( 'gend_society_invite_get_affiliate_url' ) ? gend_society_invite_get_affiliate_url( $uid ) : add_query_arg( 'ref', $uid, home_url( '/' ) );
    $msg  = sprintf( /* translators: %s: site name */ __( 'Join me on %s', 'gend-society' ), get_bloginfo( 'name' ) );
    $share = array(
        'email'    => array( __( 'Email', 'gend-society' ), 'mailto:?subject=' . rawurlencode( $msg ) . '&body=' . rawurlencode( $msg . "\n\n" . $link ), '<path d="M4 6h16v12H4z"/><path d="m4 7 8 6 8-6"/>' ),
        'whatsapp' => array( 'WhatsApp', 'https://wa.me/?text=' . rawurlencode( $msg . ' ' . $link ), '<path d="M20 12a8 8 0 0 1-11.8 7L4 20l1.1-4.1A8 8 0 1 1 20 12z"/><path d="M9 9.5c.3 2.2 2.3 4.2 4.5 4.5l1-1.2 1.8.8c-.2 1.1-1 1.7-2 1.7A6 6 0 0 1 8.2 9.2c0-1 .6-1.8 1.7-2l.8 1.8z"/>' ),
        'x'        => array( 'X', 'https://twitter.com/intent/tweet?text=' . rawurlencode( $msg ) . '&url=' . rawurlencode( $link ), '<path d="M4 4l16 16M20 4 4 20"/>' ),
        'linkedin' => array( 'LinkedIn', 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode( $link ), '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 10v7M8 7v.01M12 17v-4a2 2 0 0 1 4 0v4M12 10v7"/>' ),
        'facebook' => array( 'Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $link ), '<path d="M15 3h-2.5A3.5 3.5 0 0 0 9 6.5V9H7v3h2v9h3v-9h2.5l.5-3h-3V6.8c0-.5.3-.8.8-.8H15z"/>' ),
    );
    ob_start();
    ?>
    <div class="gs-invite-cta" data-gs-invite-cta>
        <div class="gs-invite-cta__inner">
            <div class="gs-invite-cta__faces" aria-hidden="true">
                <?php foreach ( $d['faces'] as $fid ) :
                    $av = function_exists( 'bp_core_fetch_avatar' ) ? (string) bp_core_fetch_avatar( array( 'item_id' => $fid, 'object' => 'user', 'type' => 'thumb', 'html' => false ) ) : ''; ?>
                    <?php if ( $av ) : ?><img src="<?php echo esc_url( $av ); ?>" alt="" loading="lazy"><?php endif; ?>
                <?php endforeach; ?>
                <span class="gs-invite-cta__plus">+</span>
            </div>
            <span class="gs-invite-cta__kicker"><?php esc_html_e( 'Grow your network', 'gend-society' ); ?></span>
            <h3><?php esc_html_e( 'Invite your network', 'gend-society' ); ?></h3>
            <p class="gs-invite-cta__text"><?php esc_html_e( 'Share your invite link by email or social. When the people you invite join and buy, the commission flows back to you.', 'gend-society' ); ?></p>
            <div class="gs-invite-cta__stats">
                <div><b><?php echo (int) $d['friends']; ?></b><small><?php esc_html_e( 'Connections', 'gend-society' ); ?></small></div>
                <div><b><?php echo (int) $d['sent']; ?></b><small><?php esc_html_e( 'Invites sent', 'gend-society' ); ?></small></div>
                <div><b><?php echo (int) $d['joined']; ?></b><small><?php esc_html_e( 'Joined via you', 'gend-society' ); ?></small></div>
            </div>
            <label class="gs-invite-cta__linklabel" for="gs-invite-cta-link"><?php esc_html_e( 'Your invite link', 'gend-society' ); ?></label>
            <div class="gs-invite-cta__link">
                <input id="gs-invite-cta-link" type="text" readonly value="<?php echo esc_attr( $link ); ?>" data-gs-invite-link>
                <button type="button" data-gs-invite-copy data-done="<?php esc_attr_e( 'Copied', 'gend-society' ); ?>"><?php esc_html_e( 'Copy', 'gend-society' ); ?></button>
            </div>
            <div class="gs-invite-cta__share">
                <?php foreach ( $share as $k => $s ) : ?>
                <a class="is-<?php echo esc_attr( $k ); ?>" href="<?php echo esc_url( $s[1], array( 'http', 'https', 'mailto' ) ); ?>" target="_blank" rel="noopener" title="<?php echo esc_attr( sprintf( __( 'Share on %s', 'gend-society' ), $s[0] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Share on %s', 'gend-society' ), $s[0] ) ); ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?php echo $s[2]; // phpcs:ignore -- static SVG paths ?></svg></a>
                <?php endforeach; ?>
            </div>
            <button type="button" class="gs-invite-cta__open" data-gs-invite-open>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/></svg>
                <?php esc_html_e( 'Invite by email', 'gend-society' ); ?>
            </button>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/** Card CSS + behaviour (Copy, popup). Printed once per page. A page with its own invite popup sets window.gsInviteOpenLocal. */
function gend_society_invite_cta_assets() {
    static $done = false;
    if ( $done ) return;
    $done = true;
    $frame = add_query_arg( array( 'action' => 'gend_society_invite_frame', 'embedded' => 1 ), admin_url( 'admin-ajax.php' ) );
    ?>
    <style id="gs-invite-cta-css">
    .gs-invite-cta { position: relative; border-radius: 22px; padding: 1px; overflow: hidden; isolation: isolate; font-family: var(--gs-font-body, Inter, system-ui, sans-serif); color: #fff;
        box-shadow: 0 30px 70px -35px rgba(182,8,201,.65), 0 0 0 1px rgba(255,255,255,.04); animation: gsInvRise .6s cubic-bezier(.2,.9,.3,1) backwards; }
    .gs-invite-cta::before { content: ""; position: absolute; inset: -60%; z-index: -2; background: conic-gradient(from 0deg, #b608c9, #3b82f6, #22d3ee, #b608c9, #f472b6, #b608c9); animation: gsInvSpin 7s linear infinite; }
    .gs-invite-cta::after { content: ""; position: absolute; inset: 1px; z-index: -1; border-radius: 21px;
        background: radial-gradient(130% 80% at 0% 0%, rgba(182,8,201,.30), transparent 60%), radial-gradient(120% 80% at 100% 100%, rgba(34,211,238,.16), transparent 60%), #0b0e16; }
    .gs-invite-cta__inner { position: relative; padding: 22px 20px 20px; }
    .gs-invite-cta__faces { display: flex; align-items: center; margin: 0 0 16px; padding-left: 8px; }
    .gs-invite-cta__faces img, .gs-invite-cta__plus { width: 38px; height: 38px; border-radius: 50%; margin-left: -8px; border: 2px solid #0b0e16; object-fit: cover; transition: margin .25s ease, transform .25s ease; }
    .gs-invite-cta:hover .gs-invite-cta__faces img { margin-left: -2px; }
    .gs-invite-cta__plus { display: grid; place-items: center; font-weight: 800; font-size: 20px; color: #fff; background: linear-gradient(135deg, #b608c9, #3b82f6); box-shadow: 0 0 0 0 rgba(182,8,201,.6); animation: gsInvPulse 2.2s ease-out infinite; }
    .gs-invite-cta__kicker { display: inline-flex; align-items: center; gap: 8px; font: 700 .64rem/1 var(--gs-font-mono, ui-monospace, monospace); letter-spacing: .2em; text-transform: uppercase; color: #67e8f9; }
    .gs-invite-cta__kicker::before { content: ""; width: 18px; height: 2px; border-radius: 2px; background: linear-gradient(90deg, #b608c9, #22d3ee); }
    .gs-invite-cta h3 { margin: 10px 0 8px !important; color: #fff !important; font: 800 1.3rem/1.2 var(--gs-font-heading, var(--gs-font-body, Inter, sans-serif)) !important; letter-spacing: -.01em; }
    .gs-invite-cta__text { margin: 0 0 16px !important; color: #94a3b8 !important; font-size: .84rem !important; line-height: 1.55 !important; }
    .gs-invite-cta__stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px; margin: 0 0 16px; }
    .gs-invite-cta__stats div { padding: 10px 6px; border-radius: 14px; text-align: center; background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.07); }
    .gs-invite-cta__stats b { display: block; color: #fff; font-size: 1.15rem; font-weight: 800; line-height: 1.1; }
    .gs-invite-cta__stats small { display: block; margin-top: 3px; color: #94a3b8; font-size: .64rem; font-weight: 600; letter-spacing: .02em; }
    .gs-invite-cta__linklabel { display: block; margin: 0 0 6px; color: #cbd5e1; font-size: .72rem; font-weight: 700; }
    .gs-invite-cta__link { display: flex; align-items: center; gap: 6px; padding: 5px 5px 5px 12px; border-radius: 999px; background: rgba(5,7,12,.7); border: 1px solid rgba(255,255,255,.1); }
    .gs-invite-cta__link input { flex: 1; min-width: 0; height: 30px !important; margin: 0 !important; padding: 0 !important; border: 0 !important; background: transparent !important; color: #e2e8f0 !important; font: 500 .78rem/30px ui-monospace, 'JetBrains Mono', monospace !important; box-shadow: none !important; outline: none !important; text-overflow: ellipsis; }
    .gs-invite-cta__link button { flex: 0 0 auto; height: 30px; padding: 0 14px; border: 0; border-radius: 999px; cursor: pointer; color: #fff; background: rgba(255,255,255,.1); font: 800 .68rem/1 Inter, system-ui, sans-serif; letter-spacing: .1em; text-transform: uppercase; transition: background .2s; }
    .gs-invite-cta__link button:hover { background: rgba(255,255,255,.18); }
    .gs-invite-cta__link button.is-done { background: #10b981; }
    .gs-invite-cta__share { display: flex; justify-content: space-between; gap: 6px; margin: 14px 0 16px; }
    .gs-invite-cta__share a { flex: 1; display: grid; place-items: center; height: 40px; border-radius: 12px; color: #cbd5e1 !important; text-decoration: none !important; background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.08); transition: transform .18s ease, background .18s ease, color .18s ease, border-color .18s ease; }
    .gs-invite-cta__share a svg { width: 18px; height: 18px; }
    .gs-invite-cta__share a:hover { transform: translateY(-2px); color: #fff !important; }
    .gs-invite-cta__share a.is-email:hover { background: rgba(244,114,182,.18); border-color: rgba(244,114,182,.5); }
    .gs-invite-cta__share a.is-whatsapp:hover { background: rgba(37,211,102,.18); border-color: rgba(37,211,102,.5); }
    .gs-invite-cta__share a.is-x:hover { background: rgba(255,255,255,.14); border-color: rgba(255,255,255,.35); }
    .gs-invite-cta__share a.is-linkedin:hover { background: rgba(10,102,194,.25); border-color: rgba(10,102,194,.6); }
    .gs-invite-cta__share a.is-facebook:hover { background: rgba(24,119,242,.22); border-color: rgba(24,119,242,.6); }
    .gs-invite-cta__open { position: relative; overflow: hidden; width: 100%; display: inline-flex; justify-content: center; align-items: center; gap: 9px; height: 46px; padding: 0 18px; border: 0; border-radius: 999px; cursor: pointer;
        color: #fff; background: linear-gradient(135deg, #b608c9, #3b82f6); font: 800 .74rem/1 var(--gs-font-button, Inter, system-ui, sans-serif); letter-spacing: .12em; text-transform: uppercase;
        box-shadow: 0 14px 30px -12px rgba(182,8,201,.9); transition: transform .18s ease, box-shadow .18s ease; }
    .gs-invite-cta__open svg { width: 17px; height: 17px; }
    .gs-invite-cta__open::after { content: ""; position: absolute; top: 0; left: -60%; width: 40%; height: 100%; background: linear-gradient(100deg, transparent, rgba(255,255,255,.35), transparent); transform: skewX(-20deg); animation: gsInvShine 3.6s ease-in-out infinite; }
    .gs-invite-cta__open:hover { transform: translateY(-2px); box-shadow: 0 20px 38px -12px rgba(182,8,201,1); }
    @keyframes gsInvSpin { to { transform: rotate(360deg); } }
    @keyframes gsInvPulse { 0% { box-shadow: 0 0 0 0 rgba(182,8,201,.6); } 70% { box-shadow: 0 0 0 12px rgba(182,8,201,0); } 100% { box-shadow: 0 0 0 0 rgba(182,8,201,0); } }
    @keyframes gsInvShine { 0%, 55% { left: -60%; } 85%, 100% { left: 130%; } }
    @keyframes gsInvRise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
    @media (prefers-reduced-motion: reduce) { .gs-invite-cta, .gs-invite-cta::before, .gs-invite-cta__plus, .gs-invite-cta__open::after { animation: none !important; } }
    /* stacked (tablet / phone): a compact banner above the feed */
    .gs-invite-cta.is-compact .gs-invite-cta__text, .gs-invite-cta.is-compact .gs-invite-cta__faces { display: none; }
    .gs-invite-cta.is-compact .gs-invite-cta__inner { padding: 16px; }
    .gs-invite-cta.is-compact h3 { margin-top: 6px !important; font-size: 1.1rem !important; }
    @media (max-width: 600px) { .gs-invite-cta.is-compact .gs-invite-cta__stats { display: none; } .gs-invite-cta__share a { height: 38px; } }
    /* popup with the full invite panel (frames that scroll themselves: fixed works) */
    .gs-invite-pop { position: fixed; inset: 0; z-index: 100000; display: none; align-items: center; justify-content: center; padding: 2.5vh 12px; padding: 2.5dvh 12px; overflow-y: auto; background: rgba(3,5,10,.78); backdrop-filter: blur(8px); }
    .gs-invite-pop.is-open { display: flex; }
    .gs-invite-pop__panel { position: relative; width: 100%; max-width: 1100px; margin: auto 0; /* centred on screen; tall panels still scroll from the top */ box-sizing: border-box; padding: 24px 26px 8px; border-radius: 22px; overflow: hidden; background: linear-gradient(160deg, #11162a, #0b0e18); border: 1px solid rgba(182,8,201,.35); color: #e2e8f0; box-shadow: 0 40px 100px -30px rgba(0,0,0,.8); animation: gsInvRise .35s ease both; }
    /* 95% of the screen height (owner 2026-11-20): header row on top, the invite frame fills the rest */
    .gs-invite-pop__panel { display: flex; flex-direction: column; height: 95vh; height: 95dvh; margin: 0; }
    .gs-invite-pop__panel iframe { display: block; flex: 1 1 auto; width: 100%; height: auto; min-height: 0; border: 0; background: transparent; }
    .gs-invite-pop__close { flex: 0 0 auto; width: 38px; height: 38px; border-radius: 50%; border: 1px solid rgba(255,255,255,.18); background: rgba(255,255,255,.08); color: #fff; font-size: 22px; line-height: 1; cursor: pointer; }
    /* Header row: title · New invites / Sent invites tabs · close (owner 2026-11-20) */
    .gs-invite-pop__head { flex: 0 0 auto; display: flex; align-items: center; gap: 18px; margin: 0 0 14px; }
    .gs-invite-pop__titles { flex: 0 0 auto; min-width: 0; }
    .gs-invite-pop__eyebrow { margin: 0 !important; font: 800 .68rem/1.2 Inter, system-ui, sans-serif; letter-spacing: .16em; text-transform: uppercase; color: #cc1ee1; }
    .gs-invite-pop__titles > h3 { margin: 4px 0 0 !important; padding: 0 !important; border: 0 !important; font: 700 1.3rem/1.25 Inter, system-ui, sans-serif !important; color: #f8fafc !important; letter-spacing: 0 !important; text-transform: none !important; white-space: nowrap; }
    .gs-invite-pop__tabs { flex: 1 1 auto; max-width: 560px; margin: 0 auto; display: flex; gap: 8px; padding: 6px; border-radius: 16px; background: rgba(0,0,0,.45); border: 1px solid rgba(255,255,255,.1); }
    .gs-invite-pop__tab { all: unset; box-sizing: border-box; flex: 1 1 0; display: inline-flex; align-items: center; justify-content: center; gap: 8px; cursor: pointer; padding: 11px 14px; border-radius: 999px;
        border: 1px solid rgba(255,255,255,.12); background: rgba(255,255,255,.035); color: #94a3b8; font: 800 .72rem/1 Inter, system-ui, sans-serif; letter-spacing: .08em; text-transform: uppercase; }
    .gs-invite-pop__tab.is-active { background: rgba(182,8,201,.14); border-color: rgba(182,8,201,.5); color: #fff; box-shadow: 0 0 16px rgba(182,8,201,.22); }
    .gs-invite-pop__tab:focus-visible { outline: 2px solid #cc1ee1; outline-offset: 2px; }
    .gs-invite-pop__n { min-width: 20px; padding: 2px 7px; border-radius: 999px; background: rgba(255,255,255,.12); font-size: .68rem; text-align: center; }
    /* narrow: title + close on the first line, tabs full width below */
    @media (max-width: 760px) { .gs-invite-pop__head { flex-wrap: wrap; gap: 12px; } .gs-invite-pop__titles { flex: 1 1 auto; } .gs-invite-pop__tabs { order: 3; flex-basis: 100%; max-width: none; } }
    @media (max-width: 600px) { .gs-invite-pop__panel { padding: 18px 14px 6px; } .gs-invite-pop__tab { padding: 12px 8px; font-size: .68rem; } }
    </style>
    <script id="gs-invite-cta-js">
    (function () {
        if (window.gsInviteCta) return; window.gsInviteCta = 1;
        var FRAME = <?php echo wp_json_encode( $frame ); ?>;
        var POP = <?php
            $gs_pop_d = is_user_logged_in() ? gend_society_invite_cta_data( get_current_user_id() ) : array( 'sent' => 0 );
            echo wp_json_encode( array(
                'eyebrow' => __( 'Grow your network', 'gend-society' ),
                'title'   => __( 'Email invites', 'gend-society' ),
                'new'     => __( 'New invites', 'gend-society' ),
                'sent'    => __( 'Sent invites', 'gend-society' ),
                'close'   => __( 'Close', 'gend-society' ),
                'n'       => (int) $gs_pop_d['sent'],
            ) ); ?>;
        function copy(btn) {
            var cta = btn.closest('[data-gs-invite-cta]'), input = cta && cta.querySelector('[data-gs-invite-link]');
            if (!input) return;
            var done = function () { var t = btn.textContent; btn.textContent = btn.getAttribute('data-done') || 'Copied'; btn.classList.add('is-done'); setTimeout(function () { btn.textContent = t; btn.classList.remove('is-done'); }, 1800); };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(input.value).then(done, function () { input.select(); try { document.execCommand('copy'); done(); } catch (e) {} }); }
            else { input.select(); try { document.execCommand('copy'); done(); } catch (e) {} }
        }
        var pop = null;
        function open() {
            if (typeof window.gsInviteOpenLocal === 'function') { window.gsInviteOpenLocal(); return; }
            openPop();
        }
        // Fixed, viewport-centred popup with the invite panel (opens on its Email tab). Framed pages call it on the
        // parent (window.parent.gsInviteOpenTop) so it centres on the screen, not the frame.
        function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
        // The embedded panel hides its own hero + tabs, so the popup carries them: New invites (Email) / Sent invites
        // (Invitations), driven by gsInviteTab messages like the Commissions "Invite by email" popup.
        function setTab(tab) {
            pop.querySelectorAll('.gs-invite-pop__tab').forEach(function (b) { var on = b.getAttribute('data-tab') === tab; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
            var f = pop.querySelector('iframe');
            try { f.contentWindow.postMessage({ gsInviteTab: tab }, location.origin); } catch (err) {}
        }
        function openPop() {
            if (!pop) {
                pop = document.createElement('div'); pop.className = 'gs-invite-pop'; pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-modal', 'true'); pop.setAttribute('aria-label', POP.title);
                // Header row (owner 2026-11-20): title · New / Sent invites tabs · close.
                pop.innerHTML = '<div class="gs-invite-pop__panel"><div class="gs-invite-pop__head">' +
                    '<div class="gs-invite-pop__titles"><p class="gs-invite-pop__eyebrow">' + esc(POP.eyebrow) + '</p><h3>' + esc(POP.title) + '</h3></div>' +
                    '<div class="gs-invite-pop__tabs" role="tablist">' +
                    '<button type="button" class="gs-invite-pop__tab is-active" role="tab" aria-selected="true" data-tab="email">' + esc(POP.new) + '</button>' +
                    '<button type="button" class="gs-invite-pop__tab" role="tab" aria-selected="false" data-tab="invitations">' + esc(POP.sent) + (POP.n ? ' <span class="gs-invite-pop__n">' + POP.n + '</span>' : '') + '</button>' +
                    '</div><button type="button" class="gs-invite-pop__close" aria-label="' + esc(POP.close) + '">&times;</button>' +
                    '</div><iframe title="' + esc(POP.title) + '"></iframe></div>';
                document.body.appendChild(pop);
                pop.addEventListener('click', function (e) {
                    if (e.target === pop || e.target.closest('.gs-invite-pop__close')) { pop.classList.remove('is-open'); return; }
                    var t = e.target.closest('.gs-invite-pop__tab'); if (t) setTab(t.getAttribute('data-tab'));
                });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && pop.classList.contains('is-open')) pop.classList.remove('is-open'); });
            }
            var f = pop.querySelector('iframe');
            if (!f.getAttribute('src')) f.src = FRAME; // the panel opens on its Email tab
            else setTab('email');
            pop.classList.add('is-open');
            pop.querySelector('.gs-invite-pop__close').focus();
        }
        window.gsInviteOpenTop = openPop;
        document.addEventListener('click', function (e) {
            var c = e.target.closest && e.target.closest('[data-gs-invite-copy]'); if (c) { e.preventDefault(); copy(c); return; }
            var o = e.target.closest && e.target.closest('[data-gs-invite-open]'); if (o) { e.preventDefault(); open(); return; }
            var l = e.target.closest && e.target.closest('[data-gs-invite-link]'); if (l) l.select();
            var s = e.target.closest && e.target.closest('.gs-invite-cta__share a'); if (s && s.protocol !== 'mailto:') { e.preventDefault(); window.open(s.href, '_blank', 'noopener,width=640,height=600'); }
        });
    })();
    </script>
    <?php
}
