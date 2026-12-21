<?php
/**
 * Member Profile Pages
 *
 * Registers a per-user `gdc_profile_page` CPT. One post is auto-created per
 * user (on registration and lazily for existing users). On the BuddyPress
 * member Activity/home tab the rendered post content is injected above the
 * activity stream. The profile owner sees an "Edit My Profile Page" button
 * that links to the WP-admin block editor for their post.
 *
 * Permission model: the `user_has_cap` filter grants each user the minimum
 * set of CPT capabilities to view and edit only their own profile page post.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ─── CPT Registration ─────────────────────────────────────────────────────────

add_action( 'init', 'gend_society_register_profile_page_cpt' );
function gend_society_register_profile_page_cpt() {
    register_post_type( 'gdc_profile_page', [
        'label'              => 'Profile Pages',
        'labels'             => [
            'name'               => 'Profile Pages',
            'singular_name'      => 'Profile Page',
            'edit_item'          => 'Edit Profile Page',
            'view_item'          => 'View Profile Page',
            'search_items'       => 'Search Profile Pages',
            'not_found'          => 'No profile pages found.',
            'not_found_in_trash' => 'No profile pages found in trash.',
        ],
        'description'        => 'One editable page per member, shown on their BuddyPress profile.',
        'public'             => false,
        'publicly_queryable' => false,
        'show_ui'            => true,
        'show_in_menu'       => false,   // hidden from admin menu sidebar
        'show_in_rest'       => true,    // REQUIRED for Gutenberg block editor
        'rest_base'          => 'gdc-profile-page',
        'supports'           => [ 'title', 'editor', 'revisions', 'custom-fields' ],
        'capability_type'    => 'gdc_profile_page',
        'map_meta_cap'       => true,
        'rewrite'            => false,
    ] );
}

// ─── Minimal block editor mode (strips WP admin bar + back button) ───────────
// Activated by ?gdc_embed=1 on post.php — used when the editor opens inside our
// frontend iframe overlay so the user sees only the Gutenberg editing surface.

// ── Performance: dequeue non-Gutenberg admin scripts/styles in embed mode ─────
// Many plugins (WooCommerce, etc.) enqueue heavy assets on every admin page.
// In embed mode we only need Gutenberg; strip everything else.
add_action( 'admin_enqueue_scripts', 'gend_society_embed_strip_admin_scripts', 9999 );
function gend_society_embed_strip_admin_scripts() {
    if ( empty( $_GET['gdc_embed'] ) ) return;
    $post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
    if ( ! $post_id || get_post_type( $post_id ) !== 'gdc_profile_page' ) return;

    global $wp_scripts, $wp_styles;
    
    if ( isset( $wp_scripts->registered ) ) {
        foreach ( $wp_scripts->registered as $handle => $script ) {
            if ( strpos( $handle, 'elementor' ) !== false || strpos( $handle, 'woocommerce' ) !== false || strpos( $handle, 'youzify' ) !== false || strpos( $handle, 'wc-' ) === 0 ) {
                wp_dequeue_script( $handle );
            }
        }
    }
    
    if ( isset( $wp_styles->registered ) ) {
        foreach ( $wp_styles->registered as $handle => $style ) {
            if ( strpos( $handle, 'elementor' ) !== false || strpos( $handle, 'woocommerce' ) !== false || strpos( $handle, 'youzify' ) !== false || strpos( $handle, 'wc-' ) === 0 ) {
                wp_dequeue_style( $handle );
            }
        }
    }

    $remove_scripts = [
        'buddypress-admin', 'jquery-ui-sortable-min', 'wp-color-picker-alpha',
    ];

    foreach ( $remove_scripts as $h ) wp_dequeue_script( $h );
}

// ── Performance: slow down Heartbeat in embed mode — no need for frequent pings
add_filter( 'heartbeat_settings', 'gend_society_embed_heartbeat_settings' );
function gend_society_embed_heartbeat_settings( $settings ) {
    if ( ! empty( $_GET['gdc_embed'] ) ) {
        $settings['interval'] = 120; // default 60 s → 120 s
    }
    return $settings;
}

// Remove X-Frame-Options header so the block editor can load inside our iframe.
// Must run at priority 1 (before send_frame_options_header fires at priority 10).
add_action( 'admin_init', 'gend_society_allow_embed_framing', 1 );
function gend_society_allow_embed_framing() {
    if ( empty( $_GET['gdc_embed'] ) ) return;
    $post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
    if ( ! $post_id || get_post_type( $post_id ) !== 'gdc_profile_page' ) return;
    remove_action( 'admin_init', 'send_frame_options_header' );
    @header_remove( 'X-Frame-Options' );
}

add_action( 'admin_head', 'gend_society_minimal_block_editor_css' );
function gend_society_minimal_block_editor_css() {
    if ( empty( $_GET['gdc_embed'] ) ) return;
    $post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
    if ( ! $post_id || get_post_type( $post_id ) !== 'gdc_profile_page' ) return;
    if ( ! current_user_can( 'edit_post', $post_id ) ) return;
    ?>
    <style id="gdc-embed-editor">
        /* Rely on WP's own is-fullscreen-mode CSS for sidebar/adminbar hiding.
           We just suppress the back button and noisy notices. */
        .edit-post-header__back,
        .editor-header__back,
        .edit-post-fullscreen-mode-close  { display: none !important; }
        .components-notice-list,
        #wpbody-content > .notice,
        #wpbody-content > .error          { display: none !important; }

        /* Force hide the WP admin bar and custom headers in the embed */
        #wpadminbar { display: none !important; height: 0 !important; overflow: hidden !important; }
        html.wp-toolbar { padding-top: 0 !important; margin-top: 0 !important; }
        body { margin-top: 0 !important; padding-top: 0 !important; }

        /* gend-society/assets/admin-script.js injects a custom 3D header
           (#main-3d-header) at the top of <body> on every wp-admin load with
           Digital Business / Build with LEO / Contract Wallet / Projects /
           Tasks / Sales / My Apps / Dashboard / Visit Site links. It's
           irrelevant inside the page-builder iframe — hide it. */
        #main-3d-header,
        .header-anchor-wrap { display: none !important; }

        /* admin-style.css reserves 56px at the top for the (now-hidden) header
           via --gs-header-h on #wpbody, the editor skeleton, the sidebar, the
           publish panel, etc. Collapse the variable to 0 in embed mode so all
           the var() references in admin-style.css naturally resolve to zero.
           Don't hard-code top/height on individual editor elements — admin-
           style.css is using CALCULATED values (top: var(--gs-header-h);
           height: calc(100vh - var(--gs-header-h))) so they correct
           themselves once the variable is 0. */
        :root, html, body { --gs-header-h: 0px !important; }
        #wpbody { padding-top: 0 !important; }
    <script>
    /* Apply is-fullscreen-mode as early as possible so WP's own CSS
       hides the sidebar and admin bar before the page paints. */
    document.addEventListener('DOMContentLoaded', function () {
        document.body.classList.add('is-fullscreen-mode');
    });
    </script>
    <?php
}

// Activate WP's native fullscreen mode via wp.data so the Gutenberg editor
// fills the iframe and hides the sidebar/admin-bar using WP's own CSS.
add_action( 'admin_footer', 'gend_society_embed_fullscreen_js' );
function gend_society_embed_fullscreen_js() {
    if ( empty( $_GET['gdc_embed'] ) ) return;
    $post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0;
    if ( ! $post_id || get_post_type( $post_id ) !== 'gdc_profile_page' ) return;
    ?>
    <script id="gdc-embed-fullscreen">
    (function () {
        // Immediately stamp the body class so WP's own CSS kicks in at paint time
        document.body.classList.add('is-fullscreen-mode');

        // Also push the preference into Gutenberg's store so it doesn't revert.
        // wp.data may not be ready yet — poll until it is.
        function activate() {
            try {
                if ( window.wp && window.wp.data ) {
                    // WP 6.2+ uses core/preferences; older uses core/edit-post
                    var prefs = window.wp.data.dispatch('core/preferences');
                    if ( prefs && prefs.set ) {
                        prefs.set('core/edit-post', 'fullscreenMode', true);
                    }
                    var editPost = window.wp.data.dispatch('core/edit-post');
                    if ( editPost && editPost.toggleFeature ) {
                        var sel = window.wp.data.select('core/edit-post');
                        if ( sel && !sel.isFeatureActive('fullscreenMode') ) {
                            editPost.toggleFeature('fullscreenMode');
                        }
                    }
                    document.body.classList.add('is-fullscreen-mode');
                    return true;
                }
            } catch(e) {}
            return false;
        }

        if ( !activate() ) {
            var n = 0;
            var t = setInterval(function () {
                if ( activate() || ++n > 40 ) clearInterval(t);
            }, 150);
        }

        // Intercept "View Site" button — reload the parent profile page instead
        // of opening the site root in a new tab.
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.gs-btn-site');
            if ( !btn ) return;
            e.preventDefault();
            if ( window.parent && window.parent !== window ) {
                window.parent.location.reload();
            }
        });
    }());
    </script>
    <?php
}

// ─── Capability filter ────────────────────────────────────────────────────────
// Grants each user the CPT-specific primitive caps for their own post.
// We detect a gdc_profile_page cap request by checking if any required
// primitive cap contains the string 'gdc_profile_page'.

add_filter( 'user_has_cap', 'gend_society_profile_page_user_caps', 10, 4 );
function gend_society_profile_page_user_caps( $allcaps, $caps, $args, $user ) {
    if ( ! ( $user instanceof WP_User ) || ! $user->ID ) {
        return $allcaps;
    }

    // Quick exit: only act when a cap relates to our CPT.
    // is_string() guards against null in $caps (PHP 8.x TypeError safety).
    $needs_profile_cap = false;
    foreach ( $caps as $cap ) {
        if ( is_string( $cap ) && strpos( $cap, 'gdc_profile_page' ) !== false ) {
            $needs_profile_cap = true;
            break;
        }
    }
    if ( ! $needs_profile_cap ) return $allcaps;

    $user_id = (int) $user->ID;
    $post_id = isset( $args[2] ) ? (int) $args[2] : 0;

    // Cache the user's own profile page ID to avoid repeated meta queries
    // (this filter fires many times per page load).
    static $id_cache = [];
    if ( ! array_key_exists( $user_id, $id_cache ) ) {
        $id_cache[ $user_id ] = (int) get_user_meta( $user_id, '_gend_society_profile_page_id', true );
    }
    $own_page_id = $id_cache[ $user_id ];

    if ( ! $own_page_id ) return $allcaps;

    // Grant the cap if:
    //  • Checking a specific post AND it is this user's own profile page post
    //  • OR checking a general CPT-level cap (no specific post, e.g. REST API checks)
    if ( ! $post_id || $post_id === $own_page_id ) {
        foreach ( $caps as $cap ) {
            if ( is_string( $cap ) ) {
                $allcaps[ $cap ] = true;
            }
        }
    }

    return $allcaps;
}

// ─── Rendered-content cache invalidation ──────────────────────────────────────
// Bust the cached HTML when the user saves their profile page post.

add_action( 'save_post', 'gend_society_bust_profile_page_render_cache', 10, 2 );
function gend_society_bust_profile_page_render_cache( $post_id, $post ) {
    if ( ! $post instanceof WP_Post ) return;
    if ( $post->post_type !== 'gdc_profile_page' ) return;
    delete_transient( 'gend_society_ppe_html_' . $post_id );
}

// ─── Auto-create a profile page for new users ─────────────────────────────────

/**
 * Is $post_id this member's profile page on the current site? A bare get_post()
 * also matched other posts with the same ID (e.g. a subsite ID stored by mistake).
 */
function gend_society_is_own_profile_page( $post_id, $user_id ) {
    $post = $post_id ? get_post( (int) $post_id ) : null;
    return $post && 'gdc_profile_page' === $post->post_type && (int) $post->post_author === (int) $user_id
        && ! in_array( $post->post_status, [ 'trash', 'auto-draft' ], true );
}

/** The member's existing profile page on this site: newest one with content, else newest. */
function gend_society_find_own_profile_page( $user_id ) {
    global $wpdb;
    $id = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'gdc_profile_page' AND post_author = %d AND post_status NOT IN ('trash','auto-draft','inherit')
         ORDER BY (TRIM(post_content) <> '') DESC, post_modified_gmt DESC, ID DESC LIMIT 1",
        (int) $user_id
    ) );
    return $id;
}

add_action( 'user_register', 'gend_society_create_user_profile_page', 20 );
function gend_society_create_user_profile_page( $user_id ) {
    // The pointer is network-wide user meta, so the page always lives on the main
    // site. Created from a subsite (a member's profile viewed on a web app), it used
    // to land in that subsite's table and overwrite the pointer, so the next main-site
    // view made yet another blank page.
    if ( is_multisite() && ! is_main_site() ) {
        switch_to_blog( get_main_site_id() );
        gend_society_create_user_profile_page( $user_id );
        restore_current_blog();
        return;
    }

    // Bail if the user already has a valid post
    $existing_id = (int) get_user_meta( $user_id, '_gend_society_profile_page_id', true );
    if ( gend_society_is_own_profile_page( $existing_id, $user_id ) ) return;

    // Re-point at a page they already have instead of starting a blank one.
    $found = gend_society_find_own_profile_page( $user_id );
    if ( $found ) {
        update_user_meta( $user_id, '_gend_society_profile_page_id', $found );
        return;
    }

    $user = get_user_by( 'id', $user_id );
    if ( ! $user ) return;

    $post_id = wp_insert_post( [
        'post_type'    => 'gdc_profile_page',
        'post_status'  => 'publish',
        'post_title'   => $user->display_name . "'s Profile",
        'post_author'  => $user_id,
        'post_content' => '',
        'meta_input'   => [ '_gdc_owner_user_id' => $user_id ],
    ] );

    if ( $post_id && ! is_wp_error( $post_id ) ) {
        update_user_meta( $user_id, '_gend_society_profile_page_id', $post_id );
    }
}

// ─── No batch migration — profile pages are created lazily on first profile view ─
// gdc_get_user_profile_page_id() creates the post on-demand for any user who
// doesn't have one yet.  Running wp_insert_post() in a batch on admin_init was
// triggering save_post hooks in third-party plugins and causing fatal errors.

// ─── Helper: get (or lazily create) a user's profile page post ID ─────────────

function gend_society_get_user_profile_page_id( $user_id ) {
    // The page lives on the main site; on a subsite its ID means nothing in this
    // site's posts table, so there is nothing to show (and nothing to create).
    if ( is_multisite() && ! is_main_site() ) {
        return 0;
    }

    $post_id = (int) get_user_meta( $user_id, '_gend_society_profile_page_id', true );

    if ( gend_society_is_own_profile_page( $post_id, $user_id ) ) {
        return $post_id;
    }

    // Create on-demand if missing (e.g. user pre-dates migration)
    gend_society_create_user_profile_page( $user_id );
    return (int) get_user_meta( $user_id, '_gend_society_profile_page_id', true );
}

// ─── BuddyPress: inject profile page embed on the member Overview/home tab ───

add_action( 'bp_before_member_home_content', 'gend_society_inject_profile_page_embed', 1 );
function gend_society_inject_profile_page_embed() {
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() ) return;

    // Only on Youzify's Overview tab — the default member profile landing page
    if ( ! bp_is_current_component( 'overview' ) ) return;

    $viewed_user_id = (int) bp_displayed_user_id();
    if ( ! $viewed_user_id ) return;

    // The Overview tab now hosts a sub-tab strip (formerly the Portfolio tabs):
    //   Cover · Resume · Social · Posts · Media · Playlists · Completed Contracts
    // Cover = the member's editable profile-node embed (gdc_render_cover_panel).
    $is_own_profile = ( (int) get_current_user_id() === $viewed_user_id );
    $has_playlists  = function_exists( 'bm_render_library_section' );

    // The Youzify Media gallery only renders on the real /media/ route, so we
    // surface it inside the Media panel via an iframe with ?gdc_tab_only=1
    // (chrome-stripped by gdc_tab_only_strip_chrome() further down this file).
    $media_slug = function_exists( 'gend_sn_profile_media_slug' ) ? gend_sn_profile_media_slug() : 'media';
    $media_url  = add_query_arg( 'gdc_tab_only', '1', trailingslashit( bp_displayed_user_domain() . $media_slug ) );
    // Print the tab CSS before the markup: the panels below are large, and CSS printed after them leaves the tab buttons unstyled until the parser reaches it.
    ob_start();
    gend_society_overview_tabs_assets();
    $gs_ov_assets = ob_get_clean();
    if ( preg_match( '#<style>.*?</style>#s', $gs_ov_assets, $gs_ov_m ) ) {
        echo $gs_ov_m[0];
        $gs_ov_assets = str_replace( $gs_ov_m[0], '', $gs_ov_assets );
    }
    ?>
    <div class="gs-overview-wrap<?php echo $is_own_profile ? '' : ' gs-overview-wrap--visitor'; ?>">
        <?php // Another member's profile: these tabs are the profile menu itself (header nav ov-* items), so the strip is hidden. ?>
        <div class="gs-overview-tabs" role="tablist"<?php echo $is_own_profile ? '' : ' hidden'; ?>>
            <button type="button" class="gs-overview-tab is-active" data-gs-ov-tab="cover" role="tab" aria-selected="true"><span class="gs-ov-ico"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg></span><?php esc_html_e( 'Cover', 'gend-society' ); ?></button>
            <button type="button" class="gs-overview-tab" data-gs-ov-tab="resume" role="tab" aria-selected="false"><span class="gs-ov-ico"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h4"/></svg></span><?php esc_html_e( 'Resume', 'gend-society' ); ?></button>
            <?php // Media → Portfolio (2026-10-16); Posts and Playlists are now Portfolio filters (inc/profile-portfolio-mosaic.php). ?>
            <button type="button" class="gs-overview-tab" data-gs-ov-tab="media" role="tab" aria-selected="false"><span class="gs-ov-ico"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7.5" height="7.5" rx="1.2"/><rect x="13.5" y="3" width="7.5" height="7.5" rx="1.2"/><rect x="3" y="13.5" width="7.5" height="7.5" rx="1.2"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.2"/></svg></span><?php esc_html_e( 'Portfolio', 'gend-society' ); ?></button>
            <?php
            // My Connections (owner 2026-11-14; was an Apps sub-tab): the friends screen framed chrome-stripped, left of
            // Applications, own profile only. Old /friends/ links redirect here (profile-board-tabs.php).
            $gs_ov_conn = ( $is_own_profile && function_exists( 'bp_is_active' ) && bp_is_active( 'friends' ) )
                ? add_query_arg( array( 'gdc_tab_only' => '1', 'gs_embed' => 'connections' ), trailingslashit( bp_displayed_user_domain() ) . bp_get_friends_slug() . '/' )
                : '';
            if ( $gs_ov_conn ) : ?>
            <button type="button" class="gs-overview-tab" data-gs-ov-tab="connections" data-gs-conn-tab role="tab" aria-selected="false"><span class="gs-ov-ico"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span><?php esc_html_e( 'Connections', 'gend-society' ); ?><span class="gs-board-counts" data-gs-board-count></span></button>
            <?php endif; ?>
            <?php
            // Social sub-tab: only admin@gend.me / jordan@gend.me on their own profile, while the networks approve the app
            // integrations (owner 2026-11-14; gend_social_sharing_allowed() in inc/profile-invite.php). Hidden for everyone else.
            // Owner 2026-11-26: between Connections and Applications.
            $gs_ov_social = $is_own_profile && function_exists( 'gend_social_sharing_allowed' ) && gend_social_sharing_allowed();
            if ( $gs_ov_social ) : ?>
            <button type="button" class="gs-overview-tab" data-gs-ov-tab="social" role="tab" aria-selected="false"><span class="gs-ov-ico"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.2 10.8 7.6-4.6M8.2 13.2l7.6 4.6"/></svg></span><?php esc_html_e( 'Social', 'gend-society' ); ?></button>
            <?php endif; ?>
            <?php // Applications (email-manager inc/member-applications.php): the member's own applications, last, own profile only. ?>
            <?php if ( $is_own_profile && function_exists( 'em_member_apps_content' ) ) : ?>
            <button type="button" class="gs-overview-tab" data-gs-ov-tab="applications" role="tab" aria-selected="false"><span class="gs-ov-ico"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2.5"/><path d="M9 3.5V5h6V3.5"/><path d="m8.5 12 2 2 4-4"/><path d="M8.5 17.5h7"/></svg></span><?php esc_html_e( 'Applications', 'gend-society' ); ?></button>
            <?php endif; ?>
        </div>

        <div class="gs-overview-panel is-active" data-gs-ov-panel="cover" role="tabpanel">
            <?php gend_society_render_cover_panel(); ?>
        </div>

        <div class="gs-overview-panel" data-gs-ov-panel="resume" role="tabpanel">
            <?php if ( function_exists( 'gend_society_render_resume_panel' ) ) gend_society_render_resume_panel( $viewed_user_id, $is_own_profile ); ?>
        </div>

        <?php if ( $gs_ov_social ) : ?>
        <div class="gs-overview-panel" data-gs-ov-panel="social" role="tabpanel">
            <?php if ( function_exists( 'gend_society_portfolio_render_schedule' ) ) gend_society_portfolio_render_schedule( $is_own_profile ); ?>
        </div>
        <?php endif; ?>

        <div class="gs-overview-panel" data-gs-ov-panel="media" role="tabpanel">
            <?php
            if ( function_exists( 'gend_society_render_portfolio_panel' ) ) {
                gend_society_render_portfolio_panel( $viewed_user_id, $is_own_profile );
            } else {
                echo '<iframe class="gs-overview-media-frame" src="' . esc_url( $media_url ) . '" title="' . esc_attr__( 'Media', 'gend-society' ) . '" loading="lazy"></iframe>';
            }
            ?>
        </div>

        <?php if ( $gs_ov_conn ) :
            // Owner 2026-11-26: Connections opens on Activity (the Apps › Activity feed, Personal first), then the
            // Friendships / Requests screens of the frame below (its own sub-nav is hidden; this strip drives it).
            $gs_conn_act = add_query_arg( array( 'gdc_tab_only' => '1', 'gs_act_native' => '1' ), trailingslashit( bp_displayed_user_domain() ) . 'activity/' ); // Personal (activity/just-me/ redirects here)
            ?>
        <div class="gs-overview-panel" data-gs-ov-panel="connections" role="tabpanel">
            <div class="gs-conn-sub" role="tablist" aria-label="<?php esc_attr_e( 'Connections', 'gend-society' ); ?>">
                <button type="button" class="gs-conn-subtab is-active" data-gs-conn-sub="activity" role="tab" aria-selected="true"><?php esc_html_e( 'Activity', 'gend-society' ); ?></button>
                <button type="button" class="gs-conn-subtab" data-gs-conn-sub="friends" role="tab" aria-selected="false"><?php esc_html_e( 'Friendships', 'gend-society' ); ?></button>
                <button type="button" class="gs-conn-subtab" data-gs-conn-sub="requests" role="tab" aria-selected="false"><?php esc_html_e( 'Requests', 'gend-society' ); ?></button>
            </div>
            <div class="gs-conn-pane is-active" data-gs-conn-pane="activity">
                <?php gend_society_render_act_native( $gs_conn_act, function_exists( 'gend_society_invite_cta_html' ) ); ?>
            </div>
            <div class="gs-conn-pane" data-gs-conn-pane="frame">
            <div class="gs-board-frame-wrap" data-gs-top-connections>
                <div class="gs-board-loading"><span></span><?php esc_html_e( 'Loading…', 'gend-society' ); ?></div>
                <iframe class="gs-board-frame" title="<?php esc_attr_e( 'Connections', 'gend-society' ); ?>" data-src="<?php echo esc_url( $gs_ov_conn ); ?>" data-src-requests="<?php echo esc_url( add_query_arg( array( 'gdc_tab_only' => '1', 'gs_embed' => 'connections' ), trailingslashit( bp_displayed_user_domain() ) . bp_get_friends_slug() . '/requests/' ) ); ?>"></iframe>
            </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ( $is_own_profile && function_exists( 'em_member_apps_content' ) ) : ?>
        <div class="gs-overview-panel" data-gs-ov-panel="applications" role="tabpanel">
            <?php em_member_apps_content(); ?>
        </div>
        <?php endif; ?>

    </div>
    <?php
    echo $gs_ov_assets;
}

/**
 * The member's activity feed mounted in a tab (owner 2026-11-20; shared 2026-11-26 by Apps › Activity and
 * Overview › Connections › Activity). Markup + CSS: gend_society_render_act_native(); script: window.gsActNativeMount
 * ( act, { tab, panel, strip, prefetch, onTop } ), printed once by gend_society_act_native_js().
 */
function gend_society_render_act_native( $gs_act_url, $gs_act_side ) {
    static $gs_act_css = false;
    if ( ! $gs_act_css ) {
        $gs_act_css = true;
        $gs_bps = gend_society_act_bps_subnav_css();
        if ( '' !== $gs_bps ) echo '<style id="gs-act-native-bps">' . $gs_bps . 'html body .gs-act-native[data-gs-activity] #subnav a{text-decoration:none !important}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS from a plugin file
        ?>
            <style id="gs-act-native-css">
            <?php echo gend_society_act_feed_css_native(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS ?>
            .gs-act-native { position: relative; padding: 18px; border-radius: 22px; border: 1px solid rgba(255,255,255,.09);
                background: radial-gradient(600px 300px at 0% 0%, rgba(182,8,201,.10), transparent 70%), radial-gradient(520px 280px at 100% 100%, rgba(0,210,255,.07), transparent 70%), rgba(7,9,14,.72);
                box-shadow: 0 30px 80px -40px rgba(0,0,0,.8); color: #cbd5e1; font-family: Inter, system-ui, -apple-system, 'Segoe UI', sans-serif; }
            .gs-act-native .gs-act-layout { display: grid; grid-template-columns: minmax(0, 1fr) 310px; gap: 24px; align-items: start; }
            .gs-act-native .gs-act-layout.no-side, .gs-act-native .gs-act-layout.is-stacked { grid-template-columns: minmax(0, 1fr); gap: 16px; }
            .gs-act-native .gs-act-layout.is-stacked .gs-act-side { position: static; order: -1; }
            .gs-act-native .gs-act-main { min-width: 0; }
            .gs-act-native .gs-act-side { position: sticky; top: calc(var(--gs-header-h, 64px) + 16px); }
            /* The Apps page hides BuddyPress's own groups sub-nav (body.groups.my-groups #subnav); the feed's filter bar must show. */
            html body .gs-act-native[data-gs-activity] #subnav.item-list-tabs { display: block !important; max-width: none !important; margin: 0 0 16px !important; }
            .gs-act-native .gs-act-top, .gs-act-native div.activity { transition: opacity .2s ease; }
            .gs-act-native.is-busy .gs-act-top, .gs-act-native.is-busy div.activity { opacity: .45; pointer-events: none; }
            .gs-act-native .gs-act-loading { display: flex; align-items: center; justify-content: center; gap: 10px; min-height: 240px; color: #94a3b8; font-size: .9rem; }
            .gs-act-native .gs-act-loading[hidden] { display: none; }
            .gs-act-native .gs-act-error { margin: 0 0 14px; padding: 14px 18px; border-radius: 16px; text-align: center; color: #fca5a5; background: rgba(248,81,73,.08); border: 1px solid rgba(248,81,73,.35); }
            html body .gs-act-native[data-gs-activity] li.gs-load-more { list-style: none; margin: 6px 0 0 !important; padding: 0 !important; background: transparent !important; border: 0 !important; box-shadow: none !important; text-align: center; }
            html body .gs-act-native[data-gs-activity] li.gs-load-more a { display: inline-flex !important; align-items: center; justify-content: center; gap: 8px; height: 42px; padding: 0 26px !important; border-radius: 999px !important;
                background: rgba(255,255,255,.05) !important; border: 1px solid rgba(255,255,255,.14) !important; color: #e2e8f0 !important; font-size: 12px !important; font-weight: 800 !important; letter-spacing: .1em; text-transform: uppercase; text-decoration: none !important; }
            html body .gs-act-native[data-gs-activity] li.gs-load-more a:hover { border-color: rgba(182,8,201,.5) !important; background: rgba(182,8,201,.12) !important; }
            html body .gs-act-native[data-gs-activity] li.gs-load-more.is-loading a { opacity: .6; pointer-events: none; }
            @media (max-width: 600px) { .gs-act-native { padding: 10px; border-radius: 16px; } }
            </style>
        <?php
    }
    ?>
            <div class="gs-profile-activity gs-act-native" data-gs-activity data-src="<?php echo esc_url( $gs_act_url ); ?>"
                 data-error="<?php esc_attr_e( 'The feed could not be loaded. Please try again.', 'gend-society' ); ?>">
                <div class="gs-act-layout<?php echo $gs_act_side ? '' : ' no-side'; ?>">
                    <div class="gs-act-main">
                        <div class="gs-act-loading" data-gs-act-loading>
                            <span class="gs-act-frame-spinner" aria-hidden="true"></span>
                            <?php esc_html_e( 'Loading activity…', 'gend-society' ); ?>
                        </div>
                        <div class="gs-act-top" data-gs-act-top></div>
                        <div class="activity" data-gs-act-stream aria-live="polite" aria-atomic="true" aria-relevant="all"></div>
                    </div>
                    <?php if ( $gs_act_side ) : ?>
                    <aside class="gs-act-side">
                        <?php
                        gend_society_invite_cta_assets();
                        echo gend_society_invite_cta_html( get_current_user_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside
                        ?>
                    </aside>
                    <?php endif; ?>
                </div>
            </div>
    <?php
}

/**
 * The feed (filter bar, posts, links, buttons) is styled by social-network assets/bp-screens.css under body.gend-bps
 * (BuddyPress screens only). The Overview is not one, and that body class would also restyle its forms, so those
 * main-content rules are copied here scoped to the feed container (owner 2026-11-26, Connections › Activity: the
 * Friends feed showed unstyled). Cached per file version.
 */
function gend_society_act_bps_subnav_css() {
    $file = WP_PLUGIN_DIR . '/social-network/assets/bp-screens.css';
    if ( ! is_readable( $file ) ) return '';
    $key = 'gs_act_bps2_' . md5( $file . '|' . filemtime( $file ) );
    $hit = get_transient( $key );
    if ( is_string( $hit ) ) return $hit;
    $css = preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $file ) );
    $from = 'body.gend-bps :is(.youzify-page-main-content, #item-body, .youzify-directory, .youzify-create-new-group-page)';
    $to   = 'html body .gs-act-native[data-gs-activity]:not(#gs-act-x)';
    $walk = function ( $css ) use ( &$walk, $from, $to ) {
        $out = '';
        $len = strlen( $css );
        $i   = 0;
        while ( $i < $len ) {
            $open = strpos( $css, '{', $i );
            if ( false === $open ) break;
            $sel = trim( substr( $css, $i, $open - $i ) );
            // Statements like @charset / @import end with ';' and have no block: drop them from the selector text.
            while ( 0 === strpos( $sel, '@' ) && false !== ( $semi = strpos( $sel, ';' ) ) ) $sel = trim( substr( $sel, $semi + 1 ) );
            if ( 0 === strpos( $sel, '@' ) ) {
                $depth = 1;
                $j     = $open + 1;
                while ( $j < $len && $depth > 0 ) { if ( '{' === $css[ $j ] ) $depth++; elseif ( '}' === $css[ $j ] ) $depth--; $j++; }
                if ( 0 === strpos( $sel, '@media' ) ) {
                    $inner = $walk( substr( $css, $open + 1, $j - $open - 2 ) );
                    if ( '' !== $inner ) $out .= $sel . '{' . $inner . '}';
                }
                $i = $j;
                continue;
            }
            $close = strpos( $css, '}', $open );
            if ( false === $close ) break;
            $body = substr( $css, $open + 1, $close - $open - 1 );
            $i    = $close + 1;
            if ( false === strpos( $sel, $from ) ) continue;
            $keep = array();
            // Split the selector list on top-level commas only (:is(a, b) lists stay whole).
            $parts = array();
            $depth = 0;
            $cur   = '';
            foreach ( str_split( str_replace( $from, $to, $sel ) ) as $ch ) {
                if ( '(' === $ch ) $depth++;
                if ( ')' === $ch ) $depth--;
                if ( ',' === $ch && 0 === $depth ) { $parts[] = $cur; $cur = ''; continue; }
                $cur .= $ch;
            }
            $parts[] = $cur;
            foreach ( $parts as $one ) {
                $one = trim( $one );
                if ( '' !== $one && false === strpos( $one, 'gend-bps' ) && false !== strpos( $one, '.gs-act-native' ) ) $keep[] = $one;
            }
            if ( $keep ) $out .= implode( ',', $keep ) . '{' . $body . '}';
        }
        return $out;
    };
    $res = $walk( $css );
    set_transient( $key, $res, DAY_IN_SECONDS );
    return $res;
}

function gend_society_act_native_js() {
    static $done = false;
    if ( $done ) return;
    $done = true;
    ?>
    <script id="gs-act-native-js">
    window.gsActNativeMount = function ( act, opts ) {
        opts = opts || {};
        if ( ! act || act.__gsAct ) return;
        act.__gsAct = 1;
            var $ = window.jQuery;
            var actTop = act.querySelector('[data-gs-act-top]');
            var actStream = act.querySelector('[data-gs-act-stream]');
            var actLoading = act.querySelector('[data-gs-act-loading]');
            var actLayout = act.querySelector('.gs-act-layout');
            var actCur = act.getAttribute('data-src');
            var actReq = 0, actBooted = false, actMounted = false;
            // Never copy the framed page's own helpers into the profile.
            var ACT_SKIP = { 'gdc-tab-only-strip': 1, 'gdc-tab-only-links': 1, 'gs-act-side-js': 1, 'gs-invite-cta-tpl': 1 };
            function actUrl( href, extra ) {
                var u = new URL( href, location.href );
                u.searchParams.set( 'gdc_tab_only', '1' );
                u.searchParams.set( 'gs_act_native', '1' );
                Object.keys( extra || {} ).forEach( function ( k ) { if ( extra[k] === null ) u.searchParams.delete( k ); else u.searchParams.set( k, extra[k] ); } );
                return u.toString();
            }
            function actFilter() { try { return new URL( actCur, location.href ).searchParams.get( 'gs_afilter' ); } catch ( e ) { return null; } }
            function srcBase( u ) { return String( u || '' ).split( '?' )[0].split( '#' )[0]; }
            function haveScript( src ) {
                var b = srcBase( src );
                return Array.prototype.some.call( document.scripts, function ( x ) { return x.src && srcBase( x.src ) === b; } );
            }
            // WordPress scripts are classic; this page also has an AMD loader, which makes UMD vendor files (at-who,
            // caret) register as modules instead of jQuery plugins. Hide define.amd while each one loads.
            function loadScript( src, id ) {
                return new Promise( function ( done ) {
                    var d = typeof window.define === 'function' ? window.define : null, amd = d ? d.amd : null, n = document.createElement( 'script' );
                    if ( id ) n.id = id;
                    n.src = src; n.async = false;
                    if ( d ) { try { d.amd = undefined; } catch ( e ) {} }
                    n.onload = n.onerror = function () { if ( d ) { try { d.amd = amd; } catch ( e ) {} } done(); };
                    document.head.appendChild( n );
                } );
            }
            // Styles + scripts the feed page has and this page lacks (by id / src), in document order.
            function actAssets( doc, regions ) {
                function inRegion( n ) { return regions.some( function ( r ) { return r && r.contains( n ); } ); }
                doc.querySelectorAll( 'link[rel="stylesheet"][id], style[id]' ).forEach( function ( n ) {
                    if ( ACT_SKIP[ n.id ] || inRegion( n ) || document.getElementById( n.id ) ) return;
                    document.head.appendChild( document.importNode( n, true ) );
                } );
                var list = [];
                doc.querySelectorAll( 'script' ).forEach( function ( n ) {
                    var type = ( n.getAttribute( 'type' ) || '' ).toLowerCase();
                    if ( type && type !== 'text/javascript' && type !== 'application/javascript' ) return;
                    if ( ( n.id && ( ACT_SKIP[ n.id ] || document.getElementById( n.id ) ) ) || inRegion( n ) ) return;
                    if ( n.src ) { if ( ! haveScript( n.src ) ) list.push( { src: n.src, id: n.id } ); }
                    else if ( n.id ) list.push( { text: n.textContent, id: n.id } );
                } );
                if ( ! list.length ) return Promise.resolve();
                // On the feed page jQuery ready callbacks ran after every footer script had loaded (the wall needs
                // viewportChecker, which comes later). Loading one by one would run each at once: queue them until all are in.
                var held = [], ready = $ && $.fn.ready;
                if ( ready ) $.fn.ready = function ( fn ) { if ( typeof fn === 'function' ) held.push( fn ); return this; };
                return list.reduce( function ( p, it ) {
                    return p.then( function () {
                        if ( it.src ) return loadScript( it.src, it.id );
                        var n = document.createElement( 'script' );
                        n.id = it.id; n.textContent = it.text;
                        try { document.head.appendChild( n ); } catch ( e ) {}
                    } );
                }, Promise.resolve() ).then( function () {
                    if ( ! ready ) return;
                    $.fn.ready = ready;
                    held.forEach( function ( fn ) { try { fn.call( document, $ ); } catch ( e ) { if ( window.console ) console.error( e ); } } );
                } );
            }
            // Scripts inside mounted content never run on their own (parsed elsewhere): recreate them in place.
            function runInline( root ) {
                root.querySelectorAll( 'script' ).forEach( function ( o ) {
                    var n = document.createElement( 'script' );
                    if ( o.src ) n.src = o.src; else n.textContent = o.textContent;
                    try { o.parentNode.replaceChild( n, o ); } catch ( e ) {}
                } );
            }
            // Load more is ours (BuddyPress / Youzify would page from this profile page's context).
            function markMore( root ) {
                root.querySelectorAll( 'li.load-more' ).forEach( function ( li ) { li.classList.remove( 'load-more' ); li.classList.add( 'gs-load-more' ); } );
                if ( window.Youzify && 'on' === window.Youzify.activity_autoloader && 'IntersectionObserver' in window ) {
                    root.querySelectorAll( 'li.gs-load-more' ).forEach( function ( li ) {
                        if ( li.__gsObs ) return;
                        li.__gsObs = 1;
                        var io = new IntersectionObserver( function ( en ) {
                            if ( en[0].isIntersecting ) { io.disconnect(); var a = li.querySelector( 'a[href]' ); if ( a ) actMore( li, a.href ); }
                        }, { rootMargin: '1200px 0px' } );
                        io.observe( li );
                    } );
                }
            }
            function initFeed( root, full ) {
                if ( ! $ ) return;
                var f = actFilter(), sel = root.querySelector( '#activity-filter-by' );
                if ( sel && f !== null ) sel.value = f;
                try { $( root ).find( 'form.ac-form' ).hide(); } catch ( e ) {}
                try { if ( $.fn.niceSelect ) $( root ).find( 'select:not([multiple])' ).each( function () { var nx = this.nextElementSibling; if ( ! ( nx && nx.classList && nx.classList.contains( 'nice-select' ) ) ) $( this ).niceSelect(); } ); } catch ( e ) {}
                try { if ( typeof window.youzify_autosize === 'function' ) window.youzify_autosize( $( root ).find( 'textarea' ) ); } catch ( e ) {}
                try { if ( $.fn.bp_mentions && window.bp && window.bp.mentions && window.bp.mentions.users ) $( root ).find( '.bp-suggestions' ).bp_mentions( window.bp.mentions.users ); } catch ( e ) {}
                try { if ( typeof $.youzify_init_wall_posts_effect === 'function' ) $.youzify_init_wall_posts_effect(); } catch ( e ) {}
                try { if ( typeof $.youzify_sliders_init === 'function' ) $.youzify_sliders_init(); } catch ( e ) {}
                try { if ( full && typeof window.bp_legacy_theme_hide_comments === 'function' ) window.bp_legacy_theme_hide_comments(); } catch ( e ) {}
            }
            function actError() {
                var p = act.querySelector( '.gs-act-error' );
                if ( ! p ) { p = document.createElement( 'p' ); p.className = 'gs-act-error'; p.setAttribute( 'role', 'alert' ); actTop.parentNode.insertBefore( p, actTop ); }
                p.textContent = act.getAttribute( 'data-error' ) || 'Error';
            }
            function actFetch( url ) {
                return fetch( url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'gs-act' } } )
                    .then( function ( r ) { if ( ! r.ok ) throw new Error( r.status ); return r.text(); } )
                    .then( function ( html ) { return new DOMParser().parseFromString( html, 'text/html' ); } );
            }
            // BuddyPress binds div.activity on page load; after a menu PJAX arrival it never saw this one: bind it once.
            function actEnsureBp() {
                if ( ! $ || ! $._data ) return Promise.resolve();
                var ev = $._data( actStream, 'events' );
                if ( ev && ev.click ) return Promise.resolve();
                var bp = document.querySelector( 'script[src*="/community/assets/js/buddypress"]' );
                if ( ! bp ) return Promise.resolve();
                return loadScript( bp.src + ( bp.src.indexOf( '?' ) < 0 ? '?' : '&' ) + 'gs_rebind=1' );
            }
            function actGo( url ) {
                var my = ++actReq;
                act.classList.add( 'is-busy' );
                var pre = actMounted ? Promise.resolve() : actEnsureBp();
                return pre.then( function () { return actFetch( url ); } ).then( function ( doc ) {
                    if ( my !== actReq ) return;
                    var sub = doc.querySelector( '#subnav' );
                    var col = doc.querySelector( '.youzify-main-column' ) || doc.querySelector( '.youzify-page-main-content' );
                    if ( ! col ) throw new Error( 'no feed' );
                    var feed = col.querySelector( 'div.activity' );
                    var assets = actAssets( doc, [ sub, col ] );
                    // Filter bar + hub chips + composer.
                    var frag = document.createDocumentFragment();
                    if ( sub ) frag.appendChild( document.importNode( sub, true ) );
                    Array.prototype.forEach.call( col.childNodes, function ( n ) { if ( n !== feed ) frag.appendChild( document.importNode( n, true ) ); } );
                    actTop.innerHTML = '';
                    actTop.appendChild( frag );
                    if ( opts.onTop ) { try { opts.onTop( actTop ); } catch ( e ) {} }
                    // Stream: keep this page's div.activity (+ the ul when both have one) so handlers bound to them survive.
                    var oldUl = actStream.querySelector( '#activity-stream' ), newUl = feed && feed.querySelector( '#activity-stream' );
                    if ( oldUl && newUl ) {
                        oldUl.className = newUl.className;
                        oldUl.innerHTML = '';
                        Array.prototype.forEach.call( newUl.childNodes, function ( n ) { oldUl.appendChild( document.importNode( n, true ) ); } );
                        Array.prototype.slice.call( actStream.childNodes ).forEach( function ( n ) { if ( n !== oldUl ) actStream.removeChild( n ); } );
                        Array.prototype.forEach.call( feed.childNodes, function ( n ) { if ( n !== newUl ) actStream.appendChild( document.importNode( n, true ) ); } );
                    } else {
                        actStream.innerHTML = '';
                        if ( feed ) Array.prototype.forEach.call( feed.childNodes, function ( n ) { actStream.appendChild( document.importNode( n, true ) ); } );
                    }
                    actCur = url;
                    markMore( actStream );
                    if ( actLoading ) actLoading.hidden = true;
                    var err = act.querySelector( '.gs-act-error' ); if ( err ) err.remove();
                    actMounted = true;
                    return assets.then( function () {
                        if ( my !== actReq ) return;
                        actBooted = true;
                        runInline( actTop ); runInline( actStream );
                        initFeed( actTop, false ); initFeed( actStream, true );
                    } );
                } ).catch( function () { if ( my === actReq ) { if ( actLoading ) actLoading.hidden = true; actError(); } } )
                  .then( function () { if ( my === actReq ) act.classList.remove( 'is-busy' ); } );
            }
            function actMore( li, href ) {
                if ( li.classList.contains( 'is-loading' ) ) return;
                li.classList.add( 'is-loading' );
                actFetch( actUrl( href ) ).then( function ( doc ) {
                    var ul = actStream.querySelector( '#activity-stream' ), nu = doc.querySelector( '#activity-stream' );
                    if ( ! ul || ! nu ) throw new Error( 'no feed' );
                    var box = document.createElement( 'ul' );
                    Array.prototype.forEach.call( nu.children, function ( n ) { box.appendChild( document.importNode( n, true ) ); } );
                    markMore( box );
                    var added = Array.prototype.slice.call( box.children );
                    added.forEach( function ( n ) { ul.appendChild( n ); runInline( n ); } );
                    li.remove();
                    if ( $ ) { try { $( added ).find( 'form.ac-form' ).hide(); if ( typeof $.youzify_init_wall_posts_effect === 'function' ) $.youzify_init_wall_posts_effect(); } catch ( e ) {} }
                } ).catch( function () { li.classList.remove( 'is-loading' ); } );
            }
            // On window, capturing: runs before the profile menu's PJAX link handler (document, capturing), which would
            // otherwise load these same-profile links as a whole new page.
            window.addEventListener( 'click', function ( e ) {
                if ( ! document.documentElement.contains( act ) ) return;
                var a = e.target && e.target.closest ? e.target.closest( 'a[href]' ) : null;
                if ( ! a || ! act.contains( a ) || e.button || e.metaKey || e.ctrlKey || e.shiftKey || a.target === '_blank' ) return;
                var more = a.closest( 'li.gs-load-more' );
                if ( more ) { e.preventDefault(); e.stopPropagation(); actMore( more, a.href ); return; }
                var nav = ( a.closest( '#subnav' ) && ! a.closest( '#activity-filter-select' ) ) || a.classList.contains( 'gs-hubchip' );
                if ( ! nav ) return;
                e.preventDefault(); e.stopPropagation();
                var f = actFilter();
                actGo( actUrl( a.href, f !== null ? { gs_afilter: f } : {} ) );
            }, true );
            function onShow( v ) { actGo( actUrl( actCur, { gs_afilter: v, acpage: null, offset_lower: null } ) ); }
            if ( $ ) $( act ).on( 'change', '#activity-filter-by', function () { onShow( this.value ); } );
            else act.addEventListener( 'change', function ( e ) { if ( e.target && e.target.id === 'activity-filter-by' ) onShow( e.target.value ); } );
            // Sidebar beside the feed when there is room, a compact card above it otherwise.
            function actFit() {
                if ( ! actLayout || actLayout.classList.contains( 'no-side' ) || ! act.clientWidth ) return;
                var st = act.clientWidth < 900, cta = act.querySelector( '.gs-invite-cta' );
                actLayout.classList.toggle( 'is-stacked', st );
                if ( cta ) cta.classList.toggle( 'is-compact', st );
            }
            if ( 'ResizeObserver' in window ) new ResizeObserver( actFit ).observe( act ); else window.addEventListener( 'resize', actFit );
            // Only once the whole page has loaded: the loader skips scripts this page already has, so it must see them
            // all (an idle callback can fire mid-parse), and BuddyPress's ready handlers must have bound div.activity.
            var actPageLoaded = document.readyState === 'complete';
            if ( ! actPageLoaded ) window.addEventListener( 'load', function () { actPageLoaded = true; if ( actWanted ) gsActBoot(); } );
            var actWanted = false;
            function gsActBoot() {
                actWanted = true;
                if ( ! actPageLoaded ) return;
                if ( ! actMounted && ! actReq ) actGo( actCur );
                actFit();
            }
            // Opening the tab lines the tab strip up under the site header.
            function gsActAlign() {
                var strip = opts.strip || act;
                var hh = parseInt( getComputedStyle( document.documentElement ).getPropertyValue( '--gs-header-h' ), 10 ) || 64;
                var y = strip.getBoundingClientRect().top + window.pageYOffset - hh - 8;
                if ( Math.abs( window.pageYOffset - y ) > 4 ) window.scrollTo( { top: Math.max( 0, y ), behavior: 'smooth' } );
            }
            if ( opts.tab ) opts.tab.addEventListener('click', function () { gsActBoot(); setTimeout( gsActAlign, 30 ); });
            if ( opts.panel && opts.panel.classList.contains('is-active') ) gsActBoot();
            act.gsActBoot = gsActBoot;
            if ( ! opts.prefetch ) return;
            // Prefetch during idle time after the page has loaded, so the feed is ready when the tab is opened.
            function actIdle() {
                if ( 'requestIdleCallback' in window ) window.requestIdleCallback( gsActBoot, { timeout: 6000 } );
                else window.setTimeout( gsActBoot, 3000 );
            }
            if ( actPageLoaded ) actIdle(); else window.addEventListener( 'load', actIdle );
        };
    </script>
    <?php
}

/**
 * Overview sub-tab CSS + tab-switch JS. Mirrors the former .gs-portfolio-*
 * tab styling/toggler and force-full-width approach used by the groups page.
 */
function gend_society_overview_tabs_assets() {
    gend_society_act_native_js();
    ?>
    <style>
    .gs-overview-wrap { width:100%; max-width:none; padding-top:18px; }
    .gs-overview-tabs { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:22px; border-bottom:1px solid rgba(255,255,255,0.08); padding-bottom:0; }
    .gs-overview-tab { background:transparent; border:0; border-bottom:2px solid transparent; padding:12px 22px; color:#64748b; font-family:"Inter",sans-serif; font-size:0.78rem; font-weight:700; letter-spacing:1.5px; text-transform:uppercase; cursor:pointer; transition:color 0.18s, border-color 0.18s; margin-bottom:-1px; }
    .gs-overview-tab:hover { color:rgba(255,255,255,0.75); }
    .gs-overview-tab.is-active { color:#b608c9; border-bottom-color:#b608c9; }
    /* Same look as the Projects + Contracts top tabs: centred glass pills with icon chips (desktop + tablet). */
    @media (min-width: 721px) {
        .gs-overview-tabs { justify-content:center; gap:12px; border-bottom:0; margin-bottom:30px; padding:30px 2px 4px; }
        .gs-overview-tab {
            display:inline-flex; align-items:center; gap:10px; position:relative; overflow:hidden; margin-bottom:0;
            background: linear-gradient(160deg, rgba(255,255,255,.05), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(12px) saturate(1.3); backdrop-filter: blur(12px) saturate(1.3);
            border:1px solid rgba(255,255,255,.12); border-radius:14px; padding:11px 22px;
            color:#94a3b8; font-size:.74rem; font-weight:800; letter-spacing:1.4px;
            transition: color .25s, border-color .25s, box-shadow .25s, transform .25s;
        }
        .gs-overview-tab:hover { color:#fff; transform:translateY(-2px); }
        .gs-overview-tab.is-active {
            color:#fff; border-color: rgba(0,210,255,.5);
            box-shadow: 0 14px 32px -16px rgba(0,210,255,.55), inset 0 0 0 1px rgba(0,210,255,.2);
        }
        .gs-overview-tab.is-active::before { content:""; position:absolute; left:0; right:0; top:0; height:2px; background: linear-gradient(90deg, transparent, #00d2ff, transparent); }
    }
    .gs-ov-ico { display:inline-grid; place-items:center; width:26px; height:26px; border-radius:8px; background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.1); transition: border-color .25s, color .25s, background .25s; }
    .gs-ov-ico svg { width:15px; height:15px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; filter: drop-shadow(0 0 4px currentColor); }
    .gs-overview-tab:hover .gs-ov-ico { border-color: rgba(0,210,255,.45); }
    .gs-overview-tab.is-active .gs-ov-ico { border-color: rgba(182,8,201,.6); background: rgba(182,8,201,.14); color:#f0abfc; }
    @media (max-width: 720px) { .gs-ov-ico { width:22px; height:22px; } .gs-overview-tab { display:inline-flex; align-items:center; gap:8px; } }
    /* Phones: center the Overview sub-tab strip */
    @media (max-width:720px) {
        .gs-overview-tabs { justify-content:center; }
    }
    .gs-overview-tabs[hidden] { display:none !important; }
    .gs-overview-panel { display:none; }
    .gs-overview-panel.is-active { display:block; }
    .gs-overview-tab .gs-board-counts { display:inline-flex; gap:4px; margin-left:6px; vertical-align:middle; }
    .gs-overview-tab .gs-board-counts:empty { display:none; }
    .gs-overview-panel[data-gs-ov-panel="connections"] .gs-board-frame-wrap { position:relative; min-height:420px; }
    .gs-overview-panel[data-gs-ov-panel="connections"] .gs-board-frame { display:block; width:100%; height:80vh; border:0; background:transparent; }
    /* Connections › Activity · Friendships · Requests (owner 2026-11-26). */
    .gs-conn-sub { display:flex; flex-wrap:wrap; justify-content:center; gap:8px; margin:0 0 18px; }
    .gs-conn-subtab { display:inline-flex; align-items:center; gap:8px; padding:9px 18px; border-radius:999px; cursor:pointer;
        border:1px solid rgba(255,255,255,.1); background:rgba(255,255,255,.03); color:#94a3b8;
        font:800 .7rem/1 "Inter", sans-serif; letter-spacing:1.3px; text-transform:uppercase; transition:color .2s, border-color .2s, background .2s; }
    .gs-conn-subtab:hover { color:#fff; }
    .gs-conn-subtab.is-active { color:#fff; border-color:rgba(182,8,201,.55); background:rgba(182,8,201,.14); box-shadow:0 10px 24px -14px rgba(182,8,201,.7); }
    .gs-conn-pane { display:none; }
    .gs-conn-pane.is-active { display:block; }
    .gs-overview-media-frame { display:block; width:100%; min-height:80vh; height:80vh; border:0; background:transparent; border-radius:12px; overflow:hidden; }
    /* Full-width on the overview tab so the strip + media iframe span the column. */
    body.overview .youzify-right-sidebar-layout,
    body.overview .youzify-left-sidebar-layout { display:block !important; grid-template-columns:1fr !important; grid-gap:0 !important; }
    body.overview .youzify-main-column,
    body.overview .youzify-main-column.grid-column { width:100% !important; max-width:none !important; flex:0 0 100% !important; }
    body.overview .youzify-profile-sidebar,
    body.overview .youzify-sidebar-column,
    body.overview .yz-sidebar-column { display:none !important; }
    </style>
    <script>
    (function () {
        var wrap = document.querySelector('.gs-overview-wrap');
        if (!wrap) return;

        var tabs   = wrap.querySelectorAll('.gs-overview-tab');
        var panels = wrap.querySelectorAll('.gs-overview-panel');
        // Another member's profile: the header nav items (data-gs-ov) are these tabs.
        var navLinks = document.querySelectorAll('.gdc-profile-nav [data-gs-ov]');
        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                var target = tab.getAttribute('data-gs-ov-tab');
                tabs.forEach(function (t) { t.classList.remove('is-active'); t.setAttribute('aria-selected','false'); });
                panels.forEach(function (p) { p.classList.remove('is-active'); });
                tab.classList.add('is-active'); tab.setAttribute('aria-selected','true');
                var p = wrap.querySelector('[data-gs-ov-panel="' + target + '"]');
                if (p) p.classList.add('is-active');
                navLinks.forEach(function (a) { a.classList.toggle('gdc-nav-item--active', a.getAttribute('data-gs-ov') === target); });
            });
        });
        // Connections › Activity (first) · Friendships · Requests (owner 2026-11-26). Friendships / Requests are the
        // screens of the framed friends page: its own sub-nav is hidden and this strip clicks its links (same origin).
        var connPanel = wrap.querySelector('[data-gs-ov-panel="connections"]');
        var connFrame = connPanel ? connPanel.querySelector('[data-gs-top-connections] iframe') : null;
        var connWant = '';
        function connFrameGo(which) {
            if (!connFrame) return;
            if (!connFrame.getAttribute('src')) { connFrame.setAttribute('src', which === 'requests' && connFrame.dataset.srcRequests ? connFrame.dataset.srcRequests : connFrame.dataset.src); return; }
            var d = null; try { d = connFrame.contentDocument; } catch (err) { d = null; }
            var links = d ? Array.prototype.slice.call(d.querySelectorAll('#subnav li a[href]')) : [];
            if (!links.length) { connWant = which; return; }
            var a = links.filter(function (x) { return which === 'requests' ? /\/requests\/?$/.test(x.getAttribute('href').split('?')[0]) : !/\/(requests|visitors)\/?$/.test(x.getAttribute('href').split('?')[0]); })[0];
            var li = a && a.closest('li');
            if (a && !(li && li.classList.contains('current'))) a.click();
        }
        if (connFrame) connFrame.addEventListener('load', function () { if (connWant) { var w = connWant; connWant = ''; connFrameGo(w); } });
        function connSub(which) {
            if (!connPanel) return;
            which = which === 'requests' || which === 'friends' ? which : 'activity';
            connPanel.querySelectorAll('[data-gs-conn-sub]').forEach(function (b) { var on = b.getAttribute('data-gs-conn-sub') === which; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
            connPanel.querySelectorAll('[data-gs-conn-pane]').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-gs-conn-pane') === (which === 'activity' ? 'activity' : 'frame')); });
            if (which === 'activity') { var act = connPanel.querySelector('[data-gs-activity]'); if (act && act.gsActBoot) act.gsActBoot(); }
            else connFrameGo(which);
        }
        if (connPanel) {
            connPanel.querySelectorAll('[data-gs-conn-sub]').forEach(function (b) {
                b.addEventListener('click', function () {
                    var w = b.getAttribute('data-gs-conn-sub');
                    connSub(w);
                    try { history.replaceState(null, '', '#connections' + (w === 'activity' ? '' : '-' + w)); } catch (err) {}
                });
            });
            if (window.gsActNativeMount) {
                var connTab = wrap.querySelector('.gs-overview-tab[data-gs-ov-tab="connections"]');
                window.gsActNativeMount(connPanel.querySelector('[data-gs-activity]'), {
                    panel: connPanel.classList.contains('is-active') ? connPanel : null,
                    strip: connPanel.querySelector('.gs-conn-sub'),
                    prefetch: false,
                    // Personal first: the feed opens on it, and it leads the filter bar.
                    onTop: function (top) {
                        var li = top.querySelector('#activity-just-me-personal-li');
                        if (li && li.parentNode && li.parentNode.firstElementChild !== li) li.parentNode.insertBefore(li, li.parentNode.firstElementChild);
                    }
                });
                if (connTab) connTab.addEventListener('click', function () {
                    var on = connPanel.querySelector('.gs-conn-subtab.is-active');
                    if (!on || on.getAttribute('data-gs-conn-sub') === 'activity') { var act = connPanel.querySelector('[data-gs-activity]'); if (act && act.gsActBoot) act.gsActBoot(); }
                });
            }
        }
        function openSub(key) {
            if (key === 'portfolio') key = 'media';
            if (key === 'connections-requests' || key === 'connections-friends' || key === 'connections-activity') { connSub(key.slice(12)); key = 'connections'; }
            var t = key && wrap.querySelector('.gs-overview-tab[data-gs-ov-tab="' + key + '"]');
            if (t) t.click();
            return !!t;
        }
        navLinks.forEach(function (a) {
            a.addEventListener('click', function (e) {
                var key = a.getAttribute('data-gs-ov');
                if (!openSub(key)) return;
                e.preventDefault();
                try { history.replaceState(null, '', '#' + (key === 'media' ? 'portfolio' : key)); } catch (err) {}
            });
        });

        // Deep-link: #resume / #contracts / #portfolio etc. opens that sub-tab on load.
        var hash = (window.location.hash || '').replace('#','');
        if (hash) openSub(hash);
        window.addEventListener('hashchange', function () { openSub((window.location.hash || '').replace('#','')); });

        // Force full width by expanding every ancestor up to <body> — bypasses
        // guessing which Youzify/theme class constrains the overview column.
        function forceWidth () {
            var node = wrap.parentElement, depth = 0;
            while (node && node !== document.body && depth < 30) {
                node.style.setProperty('max-width', 'none', 'important');
                node.style.setProperty('width',     '100%', 'important');
                node = node.parentElement; depth++;
            }
            document.querySelectorAll('.youzify-profile-sidebar, .youzify-sidebar-column, .yz-sidebar-column, #secondary')
                .forEach(function (s) { s.remove(); });
        }
        forceWidth();
        setTimeout(forceWidth, 0);
        setTimeout(forceWidth, 300);
        window.addEventListener('load', forceWidth);
    }());
    </script>
    <?php
}

/**
 * Cover panel — the member's editable profile-node embed. This was formerly the
 * entire Overview tab body; extracted verbatim so it can render inside the
 * Overview sub-tab strip as the first ("Cover") panel.
 */
function gend_society_render_cover_panel() {
    $viewed_user_id = (int) bp_displayed_user_id();
    if ( ! $viewed_user_id ) return;

    $post_id = gend_society_get_user_profile_page_id( $viewed_user_id );
    if ( ! $post_id ) return;

    $current_user_id = (int) get_current_user_id();
    $is_own_profile  = ( $current_user_id > 0 && $current_user_id === $viewed_user_id );
    $can_edit        = $is_own_profile && current_user_can( 'edit_post', $post_id );

    $post        = get_post( $post_id );
    $raw_content = $post ? $post->post_content : '';
    $has_content = ! empty( trim( $raw_content ) );

    // Cache the rendered HTML to skip do_blocks() + the_content on repeat views.
    // Busted by gdc_bust_profile_page_render_cache() on save_post.
    if ( $has_content ) {
        $cache_key = 'gend_society_ppe_html_' . $post_id;
        $rendered  = get_transient( $cache_key );
        if ( false === $rendered ) {
            $rendered = apply_filters( 'the_content', do_blocks( $raw_content ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
            set_transient( $cache_key, $rendered, HOUR_IN_SECONDS );
        }
    } else {
        $rendered = '';
    }
    // GenD Builder pages: the cached HTML skips render_block, so load the builder runtime (animations, effects) here.
    if ( $rendered && false !== strpos( $rendered, 'data-gsb' ) && function_exists( 'gend_builder_maybe_enqueue_runtime' ) ) {
        gend_builder_maybe_enqueue_runtime( $rendered, array() );
    }

    // gdc_embed=1 tells our admin_head hook to strip the WP admin bar + back button
    $edit_url = admin_url( 'post.php?post=' . $post_id . '&action=edit&gdc_embed=1' );
    ?>
    <section class="profile-init-bridge" id="gdc-profile-page-embed">
        <div class="profile-canvas-frame">

            <?php if ( $can_edit ) : ?>
            <button type="button" class="edit-profile-node gdc-ppe-edit-btn"
                    data-edit-url="<?php echo esc_url( $edit_url ); ?>">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                </svg>
                Edit your cover page
            </button>
            <?php endif; ?>

            <?php if ( $has_content ) : ?>

                <div class="gdc-ppe-content">
                    <?php echo $rendered; ?>
                </div>

            <?php elseif ( $is_own_profile ) : ?>

                <div class="init-icon-wrap">
                    <svg width="60" height="60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                        <line x1="3" y1="9" x2="21" y2="9"/>
                        <line x1="9" y1="21" x2="9" y2="9"/>
                    </svg>
                </div>
                <div class="init-text">
                    <h2>Your cover page is empty. It is the first thing visitors see on your profile.</h2>
                </div>
                <button type="button" class="init-button gdc-ppe-edit-btn"
                        data-edit-url="<?php echo esc_url( $edit_url ); ?>">
                    Build your cover page
                </button>

            <?php else : ?>

                <div class="init-icon-wrap">
                    <svg width="60" height="60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                        <line x1="3" y1="9" x2="21" y2="9"/>
                        <line x1="9" y1="21" x2="9" y2="9"/>
                    </svg>
                </div>
                <div class="init-text init-text--uninitialized">
                    <h2>This member has not built a cover page yet.</h2>
                </div>

            <?php endif; ?>

        </div>
    </section>

    <?php if ( $can_edit ) : ?>
    <!-- Full-screen editor overlay — loaded lazily when the edit button is clicked -->
    <div class="gdc-ppe-modal" id="gdc-ppe-modal" aria-modal="true" role="dialog" aria-label="Profile Page Editor" hidden>

        <!-- Thin branded bar (always visible, sits above iframe) -->
        <div class="gdc-ppe-modal-bar">
            <span class="gdc-ppe-modal-title">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                </svg>
                Profile Page Editor
            </span>
            <button type="button" class="gdc-ppe-modal-done" id="gdc-ppe-done">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="20 6 9 17 4 12"/>
                </svg>
                Done
            </button>
        </div>

        <!-- Loading screen — shown while the iframe is fetching the block editor -->
        <div class="gdc-ppe-loading" id="gdc-ppe-loading">
            <div class="gdc-ppe-loading-ring">
                <svg viewBox="0 0 60 60" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="30" cy="30" r="26" stroke="rgba(255,255,255,0.08)" stroke-width="4"/>
                    <circle class="gdc-ppe-arc" cx="30" cy="30" r="26" stroke="url(#gdc-grad)" stroke-width="4" stroke-linecap="round" stroke-dasharray="50 113"/>
                    <defs>
                        <linearGradient id="gdc-grad" x1="0" y1="0" x2="60" y2="60" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#2e7dff"/>
                            <stop offset="100%" stop-color="#8b5cf6"/>
                        </linearGradient>
                    </defs>
                </svg>
            </div>
            <p class="gdc-ppe-loading-title">We are setting up your Profile Page Builder</p>
            <p class="gdc-ppe-loading-sub">This only takes a moment&hellip;</p>
        </div>

        <!-- The actual editor — preloaded immediately in the background so it's
             ready (or nearly ready) the moment the user clicks Edit. -->
        <iframe class="gdc-ppe-frame" id="gdc-ppe-frame"
                data-src="<?php echo esc_url( $edit_url ); ?>"
                title="Profile Page Editor" allowfullscreen></iframe>
    </div>

    <script>
    (function () {
        var modal      = document.getElementById('gdc-ppe-modal');
        var frame      = document.getElementById('gdc-ppe-frame');
        var loading    = document.getElementById('gdc-ppe-loading');
        var doneBtn    = document.getElementById('gdc-ppe-done');
        var profileUrl = window.location.href;
        var editorReady = false;

        // ── Move modal to <body> so it escapes any CSS stacking context
        //    created by transforms/animations on ancestor elements.
        document.body.appendChild(modal);

        // Members have no wp-admin access: start the scoped editing session (cookie) first, then
        // load the editor. If the request fails, load it anyway (admins don't need the session).
        function loadEditor() { if (!frame.src) frame.src = frame.getAttribute('data-src'); }
        var sess = new FormData();
        sess.append('action', 'gend_society_profile_editor');
        sess.append('nonce', <?php echo wp_json_encode( wp_create_nonce( 'gs_profile_editor' ) ); ?>);
        fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: sess, credentials: 'same-origin' })
            .then(loadEditor, loadEditor);

        // Track when the preloaded iframe finishes loading.
        // If the modal is already open at that point, dismiss the loading screen.
        frame.addEventListener('load', function () {
            editorReady = true;
            if (!modal.hidden) {
                loading.classList.add('gdc-ppe-loading--done');
            }
        });

        function openEditor() {
            if (editorReady) {
                // Editor already loaded in background — show immediately.
                loading.classList.add('gdc-ppe-loading--done');
            } else {
                // Still loading — show the animated loading screen.
                loading.classList.remove('gdc-ppe-loading--done');
            }
            modal.hidden = false;
            document.body.style.overflow = 'hidden';
        }

        function closeEditor() {
            modal.hidden = true;
            document.body.style.overflow = '';
            // Refresh the cover in place and restart the editor frame, so reopening is instant and
            // never shows the stale hidden editor (navigating to the same URL does nothing when it has a #hash).
            editorReady = false;
            frame.src = frame.getAttribute('data-src');
            fetch(profileUrl.split('#')[0], { credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.text(); })
                .then(function (html) {
                    var next = new DOMParser().parseFromString(html, 'text/html').querySelector('#gdc-profile-page-embed .profile-canvas-frame');
                    var cur  = document.querySelector('#gdc-profile-page-embed .profile-canvas-frame');
                    if (!next || !cur) throw new Error('no cover');
                    cur.innerHTML = next.innerHTML;
                })
                .catch(function () { window.location.reload(); });
        }

        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.gdc-ppe-edit-btn[data-edit-url]');
            if (btn) { e.preventDefault(); openEditor(); }
        });

        doneBtn.addEventListener('click', closeEditor);

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !modal.hidden) closeEditor();
        });
    }());
    </script>
    <?php endif; ?>
    <?php
}

// ─── Enqueue front-end styles ─────────────────────────────────────────────────

add_action( 'wp_enqueue_scripts', 'gend_society_enqueue_profile_page_styles' );
function gend_society_enqueue_profile_page_styles() {
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() ) return;

    // Register a virtual handle so we can attach inline CSS cleanly
    wp_register_style( 'gdc-profile-page', false, [], GEND_SOCIETY_VERSION );
    wp_enqueue_style( 'gdc-profile-page' );
    wp_add_inline_style( 'gdc-profile-page', gend_society_profile_page_css() );
}

function gend_society_profile_page_css() {
    return '
/* ── GDC Member Profile Page — Design Tokens ─────────────────────────── */
.profile-init-bridge {
    --terminal-blue:    #89C2E0;
    --terminal-magenta: #b608c9;
    --terminal-glass:   rgba(255,255,255,0.03);
    --terminal-border:  rgba(255,255,255,0.12);
    --obsidian:         #0b0e14;
}

/* ── Outer Section ────────────────────────────────────────────────────── */
.profile-init-bridge {
    background: var(--obsidian);
    padding: 60px 20px 100px;
    position: relative;
    z-index: 20;
    display: flex;
    justify-content: center;
}

/* ── Holographic Frame ────────────────────────────────────────────────── */
/* 1. Frame — 3D perspective flip entrance */
.profile-canvas-frame {
    max-width: 1200px;
    width: 100%;
    min-height: 400px;
    background: var(--terminal-glass);
    border: 1px solid var(--terminal-border);
    border-radius: 40px;
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    backdrop-filter: blur(25px);
    -webkit-backdrop-filter: blur(25px);
    box-shadow: 0 40px 100px rgba(0,0,0,0.6);
    overflow: hidden;
    opacity: 0;
    transform: perspective(2000px) rotateX(10deg) translateY(40px);
    animation: profileTerminalReady 1s cubic-bezier(0.16,1,0.3,1) forwards 0.5s;
}
@keyframes profileTerminalReady {
    to { opacity: 1; transform: perspective(2000px) rotateX(0deg) translateY(0); }
}

/* Ambient scan grid overlay */
.profile-canvas-frame::before {
    content: "";
    position: absolute;
    inset: 0;
    background-image:
        linear-gradient(rgba(137,194,224,0.05) 1px, transparent 1px),
        linear-gradient(90deg, rgba(137,194,224,0.05) 1px, transparent 1px);
    background-size: 30px 30px;
    mask-image: radial-gradient(circle at center, black, transparent 80%);
    -webkit-mask-image: radial-gradient(circle at center, black, transparent 80%);
    pointer-events: none;
}

/* ── 2. Edit Node — slides in from the right ──────────────────────────── */
.edit-profile-node {
    position: absolute;
    top: 30px;
    right: 40px;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    /* Owner 11-25 #3: a solid dark pill, so it stays readable on light or white member cover pages too
       (the old faint white text + hairline border vanished on light backgrounds). */
    color: #fff;
    background: rgba(11,14,20,0.78);
    -webkit-backdrop-filter: blur(8px);
    backdrop-filter: blur(8px);
    box-shadow: 0 6px 18px rgba(0,0,0,0.28);
    cursor: pointer;
    font-size: 0.7rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 1px;
    border: 1px solid rgba(255,255,255,0.22);
    padding: 8px 15px;
    border-radius: 10px;
    z-index: 10;
    transition: color 0.3s, border-color 0.3s, background 0.3s;
    opacity: 0;
    transform: translateX(20px);
    animation: nodeSlideIn 0.6s cubic-bezier(0.22,1,0.36,1) forwards 1.1s;
}
@keyframes nodeSlideIn {
    to { opacity: 1; transform: none; }
}
.edit-profile-node:hover {
    color: #fff;
    border-color: var(--terminal-magenta);
    background: rgba(60,8,70,0.9);
}
.edit-profile-node svg { flex-shrink: 0; }

/* ── 3. Icon — scales + fades in, then breathes ──────────────────────── */
.init-icon-wrap {
    color: var(--terminal-blue);
    margin-bottom: 20px;
    filter: drop-shadow(0 0 15px var(--terminal-blue));
    opacity: 0;
    transform: scale(0.7);
    animation:
        iconPhase   0.7s cubic-bezier(0.22,1,0.36,1) forwards 1.0s,
        pulseGhost  3s ease-in-out infinite 2.2s;
}
@keyframes iconPhase {
    to { opacity: 0.7; transform: scale(1); }
}
@keyframes pulseGhost {
    0%,100% { opacity: 0.4; transform: scale(1); }
    50%     { opacity: 1;   transform: scale(1.1); }
}

/* ── 4. Heading — slides up from below ───────────────────────────────── */
.init-text {
    opacity: 0;
    transform: translateY(16px);
    animation: textReveal 0.7s cubic-bezier(0.22,1,0.36,1) forwards 1.15s;
}
@keyframes textReveal {
    to { opacity: 1; transform: none; }
}
.init-text h2 {
    font-family: "Inter", sans-serif;
    color: #fff;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: 2px;
    font-size: 1.2rem;
    margin-bottom: 30px;
    text-align: center;
}
.init-text--uninitialized h2 {
    color: rgba(255,255,255,0.35);
}

/* ── 5. CTA Button — scales up from below ────────────────────────────── */
.init-button {
    background: transparent;
    border: 1px solid var(--terminal-blue);
    color: var(--terminal-blue) !important;
    padding: 18px 45px;
    border-radius: 100px;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: 3px;
    font-size: 0.85rem;
    cursor: pointer;
    position: relative;
    overflow: hidden;
    transition: color 0.4s cubic-bezier(0.175,0.885,0.32,1.275),
                transform 0.4s cubic-bezier(0.175,0.885,0.32,1.275),
                box-shadow 0.4s;
    opacity: 0;
    transform: scale(0.9) translateY(10px);
    animation: buttonActivate 0.7s cubic-bezier(0.22,1,0.36,1) forwards 1.3s;
}
@keyframes buttonActivate {
    to { opacity: 1; transform: none; }
}
.init-button::after {
    content: "";
    position: absolute;
    inset: 0;
    background: var(--terminal-blue);
    opacity: 0;
    transition: opacity 0.3s;
    z-index: -1;
}
.init-button:hover {
    color: var(--obsidian) !important;
    transform: scale(1.05) translateY(-5px);
    box-shadow: 0 0 30px var(--terminal-blue);
}
.init-button:hover::after { opacity: 1; }

/* ── 6. Rendered Content — fades + slides up (has-content state) ─────── */
.gdc-ppe-content {
    /* Extra top padding so the absolutely-positioned "Edit Profile Node"
       button (top:30px) clears the first heading instead of overlapping it. */
    padding: 92px 48px 40px;
    width: 100%;
    box-sizing: border-box;
    color: rgba(255,255,255,0.86);
    line-height: 1.72;
    overflow-wrap: break-word;
    opacity: 0;
    transform: translateY(20px);
    animation: contentReveal 0.8s cubic-bezier(0.22,1,0.36,1) forwards 0.9s;
}
@keyframes contentReveal {
    to { opacity: 1; transform: none; }
}

/* Block content typography */
.gdc-ppe-content h1,
.gdc-ppe-content h2,
.gdc-ppe-content h3,
.gdc-ppe-content h4 { color: rgba(255,255,255,0.92); margin-top: 0; }
.gdc-ppe-content p   { color: rgba(255,255,255,0.78); margin-bottom: 1em; }
.gdc-ppe-content a   { color: #89C2E0; text-decoration: underline; text-underline-offset: 3px; }
.gdc-ppe-content a:hover { color: #b0d4ff; }
.gdc-ppe-content img,
.gdc-ppe-content .wp-block-image img { max-width: 100%; border-radius: 10px; }
.gdc-ppe-content ul,
.gdc-ppe-content ol  { color: rgba(255,255,255,0.78); padding-left: 1.4em; }
.gdc-ppe-content blockquote {
    border-left: 3px solid rgba(137,194,224,0.5);
    margin-left: 0; padding-left: 16px;
    color: rgba(255,255,255,0.55); font-style: italic;
}
.gdc-ppe-content hr { border: none; border-top: 1px solid rgba(255,255,255,0.08); margin: 20px 0; }
.gdc-ppe-content pre,
.gdc-ppe-content code { background: rgba(0,0,0,0.35); border-radius: 6px; font-size: 0.88em; color: #89C2E0; }
.gdc-ppe-content pre  { padding: 14px 18px; overflow-x: auto; }
.gdc-ppe-content code { padding: 2px 6px; }

/* ── Full-screen editor overlay ───────────────────────────────────────── */
.gdc-ppe-modal {
    position: fixed;
    inset: 0;
    z-index: 2147483640; /* just under the gend.me chat (2147483647), so the chat bar stays usable while editing */
    display: flex;
    flex-direction: column;
    background: #0d0d1a;
    overflow: hidden;
}
.gdc-ppe-modal[hidden] { display: none; }

/* Thin branded "done" bar — fixed height at top, iframe + loading fill the rest */
.gdc-ppe-modal-bar {
    position: relative;
    z-index: 20;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    height: 44px;
    padding: 0 16px;
    background: rgba(10,10,24,0.98);
    border-bottom: 1px solid rgba(255,255,255,0.07);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
}
.gdc-ppe-modal-title {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: rgba(255,255,255,0.55);
    font-size: 12.5px;
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}
.gdc-ppe-modal-done {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 18px;
    background: rgba(46,125,255,0.15);
    border: 1px solid rgba(46,125,255,0.40);
    border-radius: 30px;
    color: #7ab8ff;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: background 0.2s, color 0.2s, transform 0.15s;
}
.gdc-ppe-modal-done:hover {
    background: rgba(46,125,255,0.28);
    color: #b0d4ff;
    transform: translateY(-1px);
}

/* Loading screen — overlays the iframe slot while the editor boots */
.gdc-ppe-loading {
    position: absolute;
    inset: 44px 0 0 0; /* below the bar */
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 20px;
    background: #0d0d1a;
    z-index: 10;
    transition: opacity 0.4s ease;
    pointer-events: none;
}
.gdc-ppe-loading--done {
    opacity: 0;
}
.gdc-ppe-loading-ring {
    width: 64px;
    height: 64px;
    animation: gdcSpin 1.4s linear infinite;
}
@keyframes gdcSpin {
    to { transform: rotate(360deg); }
}
.gdc-ppe-arc {
    transform-origin: 30px 30px;
    animation: gdcArcPulse 1.4s ease-in-out infinite;
}
@keyframes gdcArcPulse {
    0%   { stroke-dasharray: 15 148; stroke-dashoffset: 0; }
    50%  { stroke-dasharray: 100 63; stroke-dashoffset: -40; }
    100% { stroke-dasharray: 15 148; stroke-dashoffset: -163; }
}
.gdc-ppe-loading-title {
    margin: 0 !important;
    color: #ffffff !important;
    font-family: -apple-system, BlinkMacSystemFont, sans-serif !important;
    font-size: 16px !important;
    font-weight: 700 !important;
    letter-spacing: 0.01em !important;
    text-shadow: 0 0 24px rgba(46,125,255,0.6) !important;
}
.gdc-ppe-loading-sub {
    margin: 0 !important;
    color: rgba(255,255,255,0.55) !important;
    font-family: -apple-system, BlinkMacSystemFont, sans-serif !important;
    font-size: 13px !important;
    font-weight: 400 !important;
}

/* The editor iframe fills all remaining space behind the loading overlay */
.gdc-ppe-frame {
    position: absolute;
    inset: 44px 0 0 0; /* below the bar */
    width: 100%;
    height: calc(100% - 44px);
    border: none;
    display: block;
    background: #fff;
}
';
}

// ─── BuddyPress Wallet Profile Tab ──────────────────────────────────────────

add_action( 'bp_setup_nav', 'gend_society_add_wallet_profile_tab', 100 );
function gend_society_add_wallet_profile_tab() {
    if ( ! function_exists( 'bp_core_new_nav_item' ) ) {
        return;
    }
    
    bp_core_new_nav_item( [
        'name'                    => __( 'Wallet', 'gend-society' ),
        'slug'                    => 'member-wallet',
        'screen_function'         => 'gend_society_wallet_profile_screen',
        'position'                => 35,
        'item_css_id'             => 'wallet',
        'show_for_displayed_user' => true,
    ] );

    // Remove any other tab named "Wallet" to prevent duplicates
    // This handles cases where myCred or Youzify might have registered a similar tab.
    $primary_nav = buddypress()->members->nav->get_primary();
    foreach ( $primary_nav as $nav_item ) {
        if ( $nav_item['slug'] !== 'member-wallet' && ( strpos( strtolower( $nav_item['name'] ), 'wallet' ) !== false ) ) {
            bp_core_remove_nav_item( $nav_item['slug'] );
        }
    }
}

function gend_society_wallet_profile_screen() {
    add_action( 'bp_template_title', '__return_empty_string' );
    add_action( 'bp_template_content', 'gend_society_wallet_profile_screen_content' );
    bp_core_load_template( 'members/single/plugins' );
}

// ── "Invest" profile tab — the wallet's Fund content on its own nav item,
// placed right after Connections (position 33, between Connections and Wallet=35).
add_action( 'bp_setup_nav', 'gend_society_add_invest_profile_tab', 101 );
function gend_society_add_invest_profile_tab() {
    if ( ! function_exists( 'bp_core_new_nav_item' ) ) {
        return;
    }
    bp_core_new_nav_item( [
        'name'                    => __( 'Commissions', 'gend-society' ),
        'slug'                    => 'invest',
        'screen_function'         => 'gend_society_invest_profile_screen',
        'position'                => 33,
        'item_css_id'             => 'invest',
        'show_for_displayed_user' => true,
    ] );
}

function gend_society_invest_profile_screen() {
    add_action( 'bp_template_title', '__return_empty_string' );
    add_action( 'bp_template_content', 'gend_society_invest_profile_screen_content' );
    bp_core_load_template( 'members/single/plugins' );
}

/**
 * Currency Hold tab — the DGEN Accelerator (yDGEN) from the member's view:
 * holdings, claimable yield, return %, and the auto-facilitated yield summary
 * (earned this month / last payout / lifetime / next payout). Rendered via the
 * contracts-and-payments yDGEN display classes.
 */
function gend_society_render_currency_hold( $uid ) {
    $uid = (int) $uid;
    if ( ! class_exists( 'Gend_CP_yDGEN_Display' ) ) {
        return '<div class="gci-placeholder"><h3>' . esc_html__( 'Currency Hold', 'gend-society' ) . '</h3><p>' . esc_html__( 'The DGEN Accelerator is not available.', 'gend-society' ) . '</p></div>';
    }
    $dgen = function_exists( 'mycred_get_users_balance' ) ? (float) mycred_get_users_balance( $uid, 'transact' ) : 0.0;
    $out  = '<div class="gci-currency-hold">';
    // Intro — explains the accelerator so the tab reads clearly even before any
    // yield has accrued.
    $out .= '<div class="gci-hold-intro">'
        . '<div class="gci-hold-intro__head"><span class="gci-hold-badge">' . esc_html__( 'DGEN Accelerator · Active', 'gend-society' ) . '</span></div>'
        . '<h3>' . esc_html__( 'Your DGEN is working for you', 'gend-society' ) . '</h3>'
        . '<p>' . esc_html__( 'Held DGEN automatically earns yield through the network treasury. The currency-holding exchanges are facilitated for you, and your interest accrues and pays out without any action needed.', 'gend-society' ) . '</p>'
        . '<div class="gci-hold-balance"><span class="gci-hold-balance__label">' . esc_html__( 'Currently holding', 'gend-society' ) . '</span><span class="gci-hold-balance__value">' . esc_html( number_format_i18n( $dgen, 2 ) ) . ' <small>DGEN</small></span></div>'
        . '</div>';
    $out .= Gend_CP_yDGEN_Display::render_card( $uid );
    if ( class_exists( 'Gend_CP_yDGEN_Return_Display' ) ) {
        $out .= Gend_CP_yDGEN_Return_Display::render_return( $uid );
        ob_start();
        Gend_CP_yDGEN_Return_Display::render_yield_summary( $uid );
        $out .= ob_get_clean();
    }
    $out .= gend_society_render_currency_hold_optin( $uid );
    $out .= gend_society_render_currency_hold_allocation( $uid );
    $out .= gend_society_render_currency_hold_horizons();
    $out .= '</div>';
    return $out;
}

/**
 * Currency Hold › Auto Investor opt-in card. Reads member's active opt-in from
 * Gend_CP_Strategy_Opt_In and renders a toggle form that posts to our
 * admin-post handler. Members can opt into "best" mode (auto-track champion).
 */
function gend_society_render_currency_hold_optin( $uid ) {
    if ( ! class_exists( 'Gend_CP_Strategy_Opt_In' ) ) return '';
    $uid = (int) $uid;
    if ( ! $uid ) return '';

    $active        = Gend_CP_Strategy_Opt_In::get_active_opt_in( $uid );
    $opted_in      = is_array( $active );
    $mode          = $opted_in ? (string) ( $active['mode'] ?? 'best' ) : '';
    $strategy_id   = $opted_in ? (int) ( $active['strategy_post_id'] ?? 0 ) : 0;
    $strategy_name = '';
    if ( $strategy_id > 0 ) {
        $post = get_post( $strategy_id );
        if ( $post ) $strategy_name = $post->post_title;
    }

    $action_url = esc_url( admin_url( 'admin-post.php' ) );
    $nonce      = wp_create_nonce( 'gci_currency_hold_toggle_' . $uid );

    $out = '<div class="gci-ch-optin gci-ch-optin--' . ( $opted_in ? 'on' : 'off' ) . '">'
        . '<div class="gci-ch-optin__head">'
        . '<span class="gci-ch-optin__badge">' . esc_html__( 'Automatic Investor', 'gend-society' ) . '</span>'
        . '<span class="gci-ch-optin__state">' . ( $opted_in ? esc_html__( 'ON', 'gend-society' ) : esc_html__( 'OFF', 'gend-society' ) ) . '</span>'
        . '</div>'
        . '<h3 class="gci-ch-optin__title">' . esc_html__( 'Let AI manage your held DGEN', 'gend-society' ) . '</h3>'
        . '<p class="gci-ch-optin__desc">' . esc_html__( 'When enabled, your DGEN is automatically allocated to the current champion strategy: a conservative treasury portfolio (money market, T-bills, and short-term yield venues) chosen and rebalanced by the network to maximize CAD-denominated return.', 'gend-society' ) . '</p>';

    if ( $opted_in ) {
        $out .= '<div class="gci-ch-optin__status">'
            . '<div class="gci-ch-optin__row"><span>' . esc_html__( 'Mode', 'gend-society' ) . '</span><strong>' . esc_html( ucfirst( $mode ) ) . '</strong></div>';
        if ( $strategy_name ) {
            $out .= '<div class="gci-ch-optin__row"><span>' . esc_html__( 'Strategy', 'gend-society' ) . '</span><strong>' . esc_html( $strategy_name ) . '</strong></div>';
        }
        if ( ! empty( $active['opted_in_at_ts'] ) ) {
            $out .= '<div class="gci-ch-optin__row"><span>' . esc_html__( 'Since', 'gend-society' ) . '</span><strong>' . esc_html( gmdate( 'M j, Y', (int) $active['opted_in_at_ts'] ) ) . '</strong></div>';
        }
        $out .= '</div>';
        $out .= '<form class="gci-ch-optin__form" method="post" action="' . $action_url . '">'
            . '<input type="hidden" name="action" value="gend_society_currency_hold_toggle">'
            . '<input type="hidden" name="mode" value="opt_out">'
            . '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '">'
            . '<button type="submit" class="gci-ch-optin__btn gci-ch-optin__btn--off">' . esc_html__( 'Turn OFF Auto Investor', 'gend-society' ) . '</button>'
            . '</form>';
    } else {
        $out .= '<form class="gci-ch-optin__form" method="post" action="' . $action_url . '">'
            . '<input type="hidden" name="action" value="gend_society_currency_hold_toggle">'
            . '<input type="hidden" name="mode" value="opt_in_best">'
            . '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '">'
            . '<button type="submit" class="gci-ch-optin__btn gci-ch-optin__btn--on">' . esc_html__( 'Turn ON Auto Investor', 'gend-society' ) . '</button>'
            . '</form>';
    }
    $out .= '</div>';
    return $out;
}

/**
 * Currency Hold › Allocation display. Reads the current champion strategy's
 * venue-weight vector and renders each pool as a labeled pill with its
 * percentage. v1 is read-only — member custom weights are gated on backend
 * routing infrastructure not yet shipped.
 */
function gend_society_render_currency_hold_allocation( $uid ) {
    if ( ! class_exists( 'Gend_CP_Champion_Strategy' ) ) return '';
    $current = Gend_CP_Champion_Strategy::current();
    $weights = isset( $current['weights'] ) && is_array( $current['weights'] ) ? $current['weights'] : array();
    if ( empty( $weights ) ) return '';

    $venue_labels = array(
        'questrade_money_market' => __( 'Questrade Money Market (CAD)', 'gend-society' ),
        'aave_usdc'              => __( 'AAVE USDC Yield', 'gend-society' ),
        'dsr_dai'                => __( 'MakerDAO DSR (DAI)', 'gend-society' ),
        'ibkr_treasury'          => __( 'IBKR Treasury Bills', 'gend-society' ),
        'lightning_channel'      => __( 'Lightning Channel Liquidity', 'gend-society' ),
    );

    $pills = '';
    foreach ( $weights as $venue => $w ) {
        $pct   = (float) $w * 100.0;
        $label = isset( $venue_labels[ $venue ] ) ? $venue_labels[ $venue ] : ucwords( str_replace( '_', ' ', (string) $venue ) );
        $pills .= '<div class="gci-ch-pool-pill">'
            . '<span class="gci-ch-pool-pill__label">' . esc_html( $label ) . '</span>'
            . '<span class="gci-ch-pool-pill__pct">' . esc_html( rtrim( rtrim( number_format( $pct, 2 ), '0' ), '.' ) ) . '%</span>'
            . '<div class="gci-ch-pool-pill__bar"><span style="width:' . esc_attr( number_format( $pct, 4, '.', '' ) ) . '%"></span></div>'
            . '</div>';
    }

    $is_gen0 = ! empty( $current['is_gen0'] );
    $strategy_tag = $is_gen0
        ? __( 'Gen-0 default', 'gend-society' )
        : sprintf( __( 'Champion #%s', 'gend-society' ), (string) ( $current['post_id'] ?? '' ) );

    $out = '<section class="gci-ch-alloc">'
        . '<header class="gci-ch-alloc__head"><h3>' . esc_html__( 'Currency Allocation', 'gend-society' ) . '</h3>'
        . '<span class="gci-ch-alloc__strategy">' . esc_html( $strategy_tag ) . '</span>'
        . '</header>'
        . '<p class="gci-ch-alloc__desc">' . esc_html__( 'Your DGEN is currently held across these connected currency pools. Your earnings are the CAD-denominated value change plus yield from each pool, weighted by these percentages.', 'gend-society' ) . '</p>'
        . '<div class="gci-ch-pool-list">' . $pills . '</div>'
        . '<p class="gci-ch-alloc__note">' . esc_html__( 'Custom per-currency weights (member-controlled allocation) are shipping in a future release. Today, you can either take the champion allocation shown above or opt into a specific published strategy from the group admin surface.', 'gend-society' ) . '</p>'
        . '</section>';
    return $out;
}

/**
 * Currency Hold › Historical returns table. Renders the champion strategy's
 * annualized return compounded across 7 horizons (1M, 6M, 1Y, 3Y, 5Y, 10Y,
 * 20Y). Every row is clearly labeled as SIMULATED at the strategy's
 * annualized rate — long horizons cannot reflect live performance since the
 * strategy has not existed that long.
 */
function gend_society_render_currency_hold_horizons() {
    if ( ! class_exists( 'Gend_CP_Champion_Strategy' ) ) return '';
    $current = Gend_CP_Champion_Strategy::current();

    $annual = null;
    if ( ! empty( $current['return'] ) ) {
        $annual = (float) $current['return'];
    } elseif ( ! empty( $current['post_id'] ) ) {
        $meta = get_post_meta( (int) $current['post_id'], Gend_CP_Champion_Strategy::META_RETURN, true );
        if ( $meta !== '' && $meta !== null ) $annual = (float) $meta;
    }
    if ( $annual === null ) {
        $annual = 0.045; // 4.5% reference — CAD money-market 10-year average
    }
    if ( $annual > 1.0 ) $annual = $annual / 100.0; // normalise if stored as percentage

    $horizons = array(
        array( 'label' => __( '1 Month', 'gend-society' ),   'years' => 1 / 12 ),
        array( 'label' => __( '6 Months', 'gend-society' ),  'years' => 0.5 ),
        array( 'label' => __( '1 Year', 'gend-society' ),    'years' => 1 ),
        array( 'label' => __( '3 Years', 'gend-society' ),   'years' => 3 ),
        array( 'label' => __( '5 Years', 'gend-society' ),   'years' => 5 ),
        array( 'label' => __( '10 Years', 'gend-society' ),  'years' => 10 ),
        array( 'label' => __( '20 Years', 'gend-society' ),  'years' => 20 ),
    );

    $rows = '';
    foreach ( $horizons as $h ) {
        $cumulative = pow( 1.0 + $annual, $h['years'] ) - 1.0;
        $rows .= '<tr>'
            . '<td class="gci-ch-hz__label">' . esc_html( $h['label'] ) . '</td>'
            . '<td class="gci-ch-hz__ann">' . esc_html( number_format( $annual * 100.0, 2 ) ) . '%</td>'
            . '<td class="gci-ch-hz__cum"><strong>' . esc_html( number_format( $cumulative * 100.0, 2 ) ) . '%</strong></td>'
            . '<td class="gci-ch-hz__example">$' . esc_html( number_format( 1000.0 * ( 1.0 + $cumulative ), 2 ) ) . '</td>'
            . '</tr>';
    }

    $out = '<section class="gci-ch-hz">'
        . '<header class="gci-ch-hz__head"><h3>' . esc_html__( 'Historical Strategy Returns', 'gend-society' ) . '</h3>'
        . '<span class="gci-ch-hz__pill">' . esc_html__( 'Simulated at strategy annualized rate', 'gend-society' ) . '</span></header>'
        . '<p class="gci-ch-hz__desc">' . esc_html__( 'What the current champion strategy would return over each holding period, compounded from its annualized rate. Long horizons are hypothetical projections. The strategy has not been live that long. Actual returns depend on continued execution at similar rates.', 'gend-society' ) . '</p>'
        . '<table class="gci-ch-hz__table">'
        . '<thead><tr>'
        . '<th>' . esc_html__( 'Horizon', 'gend-society' ) . '</th>'
        . '<th>' . esc_html__( 'Annualized', 'gend-society' ) . '</th>'
        . '<th>' . esc_html__( 'Cumulative', 'gend-society' ) . '</th>'
        . '<th>' . esc_html__( '$1,000 becomes', 'gend-society' ) . '</th>'
        . '</tr></thead>'
        . '<tbody>' . $rows . '</tbody>'
        . '</table>'
        . '</section>';
    return $out;
}

/**
 * admin-post handler for Currency Hold Auto Investor opt-in/out toggle.
 */
function gend_society_currency_hold_toggle_handler() {
    if ( ! is_user_logged_in() ) { auth_redirect(); exit; }
    $uid = (int) get_current_user_id();
    if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['_wpnonce'] ), 'gci_currency_hold_toggle_' . $uid ) ) {
        wp_die( esc_html__( 'Invalid request.', 'gend-society' ) );
    }
    if ( ! class_exists( 'Gend_CP_Strategy_Opt_In' ) ) {
        wp_die( esc_html__( 'The Automatic Investor is not available.', 'gend-society' ) );
    }
    $mode    = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
    $referer = wp_get_referer() ?: home_url( '/' );
    if ( $mode === 'opt_in_best' ) {
        Gend_CP_Strategy_Opt_In::opt_in( $uid, 'best', null );
        wp_safe_redirect( add_query_arg( 'gci_ch', 'in', $referer ) );
    } elseif ( $mode === 'opt_out' ) {
        Gend_CP_Strategy_Opt_In::opt_out( $uid );
        wp_safe_redirect( add_query_arg( 'gci_ch', 'out', $referer ) );
    } else {
        wp_safe_redirect( $referer );
    }
    exit;
}
add_action( 'admin_post_gend_society_currency_hold_toggle', 'gend_society_currency_hold_toggle_handler' );

/**
 * AJAX handler for the Auto Investor opt-in toggle. Same input contract as the
 * admin-post fallback (nonce + mode) but returns JSON with the rebuilt opt-in
 * card HTML so the client can replace it in-place without a full page reload
 * (which would kick the user back to the default Fund sub-tab).
 */
function gend_society_currency_hold_toggle_ajax_handler() {
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( array( 'message' => 'not_logged_in' ), 401 );
    }
    $uid = (int) get_current_user_id();
    check_ajax_referer( 'gci_currency_hold_toggle_' . $uid, '_wpnonce' );
    if ( ! class_exists( 'Gend_CP_Strategy_Opt_In' ) ) {
        wp_send_json_error( array( 'message' => 'unavailable' ), 500 );
    }
    $mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
    if ( $mode === 'opt_in_best' ) {
        Gend_CP_Strategy_Opt_In::opt_in( $uid, 'best', null );
    } elseif ( $mode === 'opt_out' ) {
        Gend_CP_Strategy_Opt_In::opt_out( $uid );
    } else {
        wp_send_json_error( array( 'message' => 'bad_mode' ), 400 );
    }
    wp_send_json_success( array( 'html' => gend_society_render_currency_hold_optin( $uid ) ) );
}
add_action( 'wp_ajax_gend_society_currency_hold_toggle', 'gend_society_currency_hold_toggle_ajax_handler' );

/**
 * Growth Investments tab — a marketplace list of OPEN growth-investment funding
 * requests across every web app (group) that has put one out to market.
 */
function gend_society_render_growth_market() {
    if ( ! class_exists( 'PSOO_Funding_Requests' ) || ! function_exists( 'groups_get_groupmeta' ) ) {
        return '<div class="gci-placeholder"><h3>' . esc_html__( 'Growth Investments', 'gend-society' ) . '</h3><p>' . esc_html__( 'Unavailable.', 'gend-society' ) . '</p></div>';
    }
    global $wpdb;
    $gmeta = ( function_exists( 'buddypress' ) && isset( buddypress()->groups->table_name_groupmeta ) )
        ? buddypress()->groups->table_name_groupmeta
        : $wpdb->prefix . 'bp_groups_groupmeta';
    $group_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT group_id FROM {$gmeta} WHERE meta_key = %s", PSOO_Funding_Requests::META_KEY ) ); // phpcs:ignore

    $cards = '';
    foreach ( (array) $group_ids as $gid ) {
        $gid = (int) $gid;
        foreach ( PSOO_Funding_Requests::get_open( $gid ) as $req ) {
            if ( ( $req['type'] ?? '' ) !== 'growth_investment' ) {
                continue;
            }
            $req   = PSOO_Funding_Requests::hydrate( $gid, $req );
            $group = function_exists( 'groups_get_group' ) ? groups_get_group( $gid ) : null;
            $name  = ( $group && ! empty( $group->name ) ) ? $group->name : ( '#' . $gid );
            $url   = ( $group && function_exists( 'bp_get_group_permalink' ) ) ? bp_get_group_permalink( $group ) : '';
            $pct   = (float) ( $req['payload']['commission_pct'] ?? 0 );

            $cards .= '<div class="gci-growth-card">'
                . '<div class="gci-growth-card__head"><span class="gci-growth-badge">' . esc_html__( 'Growth', 'gend-society' ) . '</span>'
                . '<span class="gci-growth-app">' . esc_html( $name ) . '</span></div>'
                . '<h4 class="gci-growth-title">' . esc_html( (string) ( $req['title'] ?? '' ) ) . '</h4>';
            if ( ! empty( $req['summary'] ) ) {
                $cards .= '<p class="gci-growth-summary">' . esc_html( wp_trim_words( wp_strip_all_tags( (string) $req['summary'] ), 28, '…' ) ) . '</p>';
            }
            $cards .= '<div class="gci-growth-meta">'
                . '<span>' . esc_html( sprintf( __( 'Commission %s%%', 'gend-society' ), rtrim( rtrim( number_format( $pct, 2 ), '0' ), '.' ) ) ) . '</span>'
                . '<span>' . esc_html( sprintf( __( '%s DGEN raised', 'gend-society' ), number_format_i18n( (float) ( $req['raised_dgen'] ?? 0 ), 2 ) ) ) . '</span>'
                . '</div>';
            if ( $url ) {
                $cards .= '<a class="gci-growth-link" href="' . esc_url( $url ) . '">' . esc_html__( 'View contract →', 'gend-society' ) . '</a>';
            }
            $cards .= '</div>';
        }
    }
    if ( $cards === '' ) {
        return '<div class="gci-placeholder"><h3>' . esc_html__( 'Growth Investments', 'gend-society' ) . '</h3><p>' . esc_html__( 'No growth investment contracts on the market yet.', 'gend-society' ) . '</p></div>';
    }
    return '<div class="gci-growth-grid">' . $cards . '</div>';
}

/**
 * Project Investments tab — a marketplace list of OPEN project_plan funding
 * requests across every web app (group). Each card shows title, summary, and a
 * live progress bar (raised / goal DGEN, funded_pct). Investor CTA links to the
 * connected web app's group where the invest flow is wired.
 */
function gend_society_render_project_market() {
    if ( ! class_exists( 'PSOO_Funding_Requests' ) || ! function_exists( 'groups_get_groupmeta' ) ) {
        return '<div class="gci-placeholder"><h3>' . esc_html__( 'Project Investments', 'gend-society' ) . '</h3><p>' . esc_html__( 'Unavailable.', 'gend-society' ) . '</p></div>';
    }
    global $wpdb;
    $gmeta = ( function_exists( 'buddypress' ) && isset( buddypress()->groups->table_name_groupmeta ) )
        ? buddypress()->groups->table_name_groupmeta
        : $wpdb->prefix . 'bp_groups_groupmeta';
    $group_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT group_id FROM {$gmeta} WHERE meta_key = %s", PSOO_Funding_Requests::META_KEY ) ); // phpcs:ignore

    $cards = '';
    foreach ( (array) $group_ids as $gid ) {
        $gid = (int) $gid;
        foreach ( PSOO_Funding_Requests::get_open( $gid ) as $req ) {
            if ( ( $req['type'] ?? '' ) !== 'project_plan' ) {
                continue;
            }
            $req    = PSOO_Funding_Requests::hydrate( $gid, $req );
            $group  = function_exists( 'groups_get_group' ) ? groups_get_group( $gid ) : null;
            $name   = ( $group && ! empty( $group->name ) ) ? $group->name : ( '#' . $gid );
            $url    = ( $group && function_exists( 'bp_get_group_permalink' ) ) ? bp_get_group_permalink( $group ) : '';
            $goal   = (float) ( $req['goal_dgen'] ?? 0 );
            $raised = (float) ( $req['raised_dgen'] ?? 0 );
            $pct    = (float) ( $req['funded_pct'] ?? 0 );
            $pct    = max( 0.0, min( 100.0, $pct ) );

            $cards .= '<div class="gci-project-card">'
                . '<div class="gci-project-card__head"><span class="gci-project-badge">' . esc_html__( 'Project', 'gend-society' ) . '</span>'
                . '<span class="gci-project-app">' . esc_html( $name ) . '</span></div>'
                . '<h4 class="gci-project-title">' . esc_html( (string) ( $req['title'] ?? '' ) ) . '</h4>';
            if ( ! empty( $req['summary'] ) ) {
                $cards .= '<p class="gci-project-summary">' . esc_html( wp_trim_words( wp_strip_all_tags( (string) $req['summary'] ), 28, '…' ) ) . '</p>';
            }
            $cards .= '<div class="gci-project-progress" role="progressbar" aria-valuenow="' . esc_attr( (string) round( $pct ) ) . '" aria-valuemin="0" aria-valuemax="100">'
                . '<span class="gci-project-progress__bar" style="width:' . esc_attr( (string) $pct ) . '%"></span>'
                . '</div>'
                . '<div class="gci-project-meta">'
                . '<span>' . esc_html( sprintf( __( '%1$s / %2$s DGEN raised', 'gend-society' ), number_format_i18n( $raised, 2 ), number_format_i18n( $goal, 2 ) ) ) . '</span>'
                . '<span>' . esc_html( sprintf( __( '%s%% funded', 'gend-society' ), number_format_i18n( $pct, 1 ) ) ) . '</span>'
                . '</div>';
            if ( $url ) {
                $cards .= '<a class="gci-project-link" href="' . esc_url( $url ) . '">' . esc_html__( 'Back this project →', 'gend-society' ) . '</a>';
            }
            $cards .= '</div>';
        }
    }
    if ( $cards === '' ) {
        return '<div class="gci-placeholder"><h3>' . esc_html__( 'Project Investments', 'gend-society' ) . '</h3><p>' . esc_html__( 'No project investment contracts on the market yet.', 'gend-society' ) . '</p></div>';
    }
    return '<div class="gci-project-grid">' . $cards . '</div>';
}

/**
 * Marketing Fund Pool summary — one glass card per web-app pool this viewer has
 * funded. Shows member balance, total pool, share %, and CTA back to the group.
 * Rendered ABOVE the Growth marketplace on the Growth tab. Gated on
 * GS_MARKETING_FUND_POOL_PUBLIC; DOM-absent when off. No empty state.
 */
function gend_society_render_marketing_fund_pool_summary( $viewer_id ) {
    if ( ! defined( 'GS_MARKETING_FUND_POOL_PUBLIC' ) || ! GS_MARKETING_FUND_POOL_PUBLIC ) {
        return '';
    }
    if ( ! class_exists( 'Gend_CP_Marketing_Pool' ) ) {
        return '';
    }
    $viewer_id = (int) $viewer_id;
    if ( ! $viewer_id ) return '';

    global $wpdb;
    $tbl = Gend_CP_Marketing_Pool::ledger_table();
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT web_app_id, SUM(amount_dgen) AS member_balance FROM `{$tbl}`
          WHERE event_type = %s AND member_id = %d
          GROUP BY web_app_id
          HAVING member_balance > 0
          ORDER BY member_balance DESC",
        Gend_CP_Marketing_Pool::EVT_FUNDED,
        $viewer_id
    ) ); // phpcs:ignore
    if ( empty( $rows ) ) return '';

    $cards = '';
    foreach ( $rows as $r ) {
        $web_app_id = (int) $r->web_app_id;
        $member_bal = (float) $r->member_balance;

        $group_id = 0;
        if ( function_exists( 'groups_get_groups' ) ) {
            $q = groups_get_groups( array(
                'meta_query'      => array( array( 'key' => '_gend_cp_app_id', 'value' => (string) $web_app_id, 'compare' => '=' ) ),
                'show_hidden'     => true,
                'per_page'        => 1,
                'populate_extras' => false,
            ) );
            if ( ! empty( $q['groups'] ) ) {
                $group_id = (int) $q['groups'][0]->id;
            }
        }
        $group      = ( $group_id && function_exists( 'groups_get_group' ) ) ? groups_get_group( $group_id ) : null;
        $group_name = ( $group && ! empty( $group->name ) ) ? $group->name : ( 'Web app #' . $web_app_id );
        $group_url  = ( $group && function_exists( 'bp_get_group_permalink' ) ) ? bp_get_group_permalink( $group ) : '';

        $total_pool = (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT IFNULL(SUM(amount_dgen),0) FROM `{$tbl}`
              WHERE event_type = %s AND web_app_id = %d",
            Gend_CP_Marketing_Pool::EVT_FUNDED,
            $web_app_id
        ) ); // phpcs:ignore
        $share_pct = $total_pool > 0 ? ( $member_bal / $total_pool ) * 100.0 : 0.0;

        // Latest chain-anchor status for this member's most recent fund event.
        $latest_tx = $wpdb->get_var( $wpdb->prepare(
            "SELECT chain_tx_id FROM `{$tbl}`
              WHERE event_type = %s AND web_app_id = %d AND member_id = %d
              ORDER BY id DESC LIMIT 1",
            Gend_CP_Marketing_Pool::EVT_FUNDED,
            $web_app_id,
            $viewer_id
        ) ); // phpcs:ignore
        $chain_html = '';
        if ( is_string( $latest_tx ) && $latest_tx !== '' ) {
            $short      = substr( $latest_tx, 0, 10 );
            $chain_html = '<span class="gci-pool-chain gci-pool-chain--anchored" title="' . esc_attr( $latest_tx ) . '">' . esc_html__( 'Chain-anchored', 'gend-society' ) . ' <code>' . esc_html( $short ) . '…</code></span>';
        } else {
            $chain_html = '<span class="gci-pool-chain gci-pool-chain--pending">' . esc_html__( 'Pending chain anchor', 'gend-society' ) . '</span>';
        }

        $cards .= '<div class="gci-pool-card">'
            . '<div class="gci-pool-card__head"><span class="gci-pool-badge">' . esc_html__( 'Marketing Pool', 'gend-society' ) . '</span>'
            . '<span class="gci-pool-app">' . esc_html( $group_name ) . '</span></div>'
            . $chain_html
            . '<div class="gci-pool-stat">'
            . '<div class="gci-pool-stat__value">' . esc_html( number_format_i18n( $member_bal, 2 ) ) . ' <small>DGEN</small></div>'
            . '<div class="gci-pool-stat__label">' . esc_html__( 'Your balance', 'gend-society' ) . '</div>'
            . '</div>';
        if ( $total_pool > 0 ) {
            $cards .= '<div class="gci-pool-share">'
                . '<span class="gci-pool-share__label">' . esc_html__( 'Your share', 'gend-society' ) . '</span>'
                . '<span class="gci-pool-share__value">' . esc_html( number_format_i18n( $share_pct, 2 ) ) . '%</span>'
                . '</div>'
                . '<div class="gci-pool-meta">' . esc_html( sprintf( __( 'Pool total: %s DGEN', 'gend-society' ), number_format_i18n( $total_pool, 2 ) ) ) . '</div>';
        }
        if ( $group_url ) {
            $cards .= '<a class="gci-pool-link" href="' . esc_url( $group_url ) . '">' . esc_html__( 'Manage / invest more →', 'gend-society' ) . '</a>';
        }
        $cards .= '</div>';
    }

    $count = count( $rows );
    return '<section class="gci-pool-section">'
        . '<header class="gci-pool-header"><h3>' . esc_html__( 'Your Marketing Fund Pools', 'gend-society' ) . '</h3>'
        . '<span class="gci-pool-pill">' . esc_html( sprintf( _n( '%s active pool', '%s active pools', $count, 'gend-society' ), number_format_i18n( $count ) ) ) . '</span></header>'
        . '<div class="gci-pool-grid">' . $cards . '</div>'
        . '</section>';
}

/**
 * Setup mode — "Web Apps You Manage" quick-launch cards.
 *
 * When the viewer is a group admin of one or more BuddyPress groups that are
 * bound to a connected web app (groupmeta _gend_cp_app_id), render a section
 * that lists those web apps with quick-launch links to each contract-setup
 * surface. This is the DUAL AUDIENCE half of the Contracts screen — the other
 * sub-tabs are consumer-facing (invest / hold / browse); this section is
 * author-facing (create / manage / configure).
 *
 * Rendered above the tab strip so it's discoverable regardless of which
 * sub-tab is active. No-op when the viewer admins zero connected web apps.
 */
function gend_society_render_web_apps_you_manage( $viewer_id ) {
    if ( ! function_exists( 'groups_get_user_groups' ) || ! function_exists( 'groups_is_user_admin' ) || ! function_exists( 'groups_get_groupmeta' ) ) {
        return '';
    }
    $viewer_id = (int) $viewer_id;
    if ( ! $viewer_id ) return '';

    $user_groups = groups_get_user_groups( $viewer_id );
    $group_ids   = isset( $user_groups['groups'] ) ? array_map( 'intval', (array) $user_groups['groups'] ) : array();
    if ( empty( $group_ids ) ) return '';

    $cards = '';
    $count = 0;
    foreach ( $group_ids as $gid ) {
        if ( ! groups_is_user_admin( $viewer_id, $gid ) ) {
            continue;
        }
        $app_id = groups_get_groupmeta( $gid, '_gend_cp_app_id', true );
        if ( ! $app_id ) {
            continue;
        }
        $group = function_exists( 'groups_get_group' ) ? groups_get_group( $gid ) : null;
        if ( ! $group ) continue;
        $name        = ! empty( $group->name ) ? $group->name : ( '#' . $gid );
        $group_url   = function_exists( 'bp_get_group_permalink' ) ? bp_get_group_permalink( $group ) : '';
        $plan_url    = $group_url ? trailingslashit( $group_url . 'business-plan' ) : '';
        $manage_url  = $group_url ? trailingslashit( $group_url . 'admin' ) : '';
        $count++;

        $cards .= '<div class="gci-webapp-card">'
            . '<div class="gci-webapp-card__head">'
            . '<span class="gci-webapp-badge">' . esc_html__( 'Your web app', 'gend-society' ) . '</span>'
            . '<span class="gci-webapp-app-id"><code>#' . esc_html( (string) $app_id ) . '</code></span>'
            . '</div>'
            . '<h4 class="gci-webapp-title">' . esc_html( $name ) . '</h4>'
            . '<p class="gci-webapp-summary">' . esc_html__( 'Post funding requests, configure funnels, submit to marketing pools, and manage task contracts for this web app.', 'gend-society' ) . '</p>'
            . '<div class="gci-webapp-actions">';
        if ( $plan_url ) {
            $cards .= '<a class="gci-webapp-action gci-webapp-action--primary" href="' . esc_url( $plan_url ) . '">' . esc_html__( 'Post funding request', 'gend-society' ) . '</a>';
        }
        if ( $manage_url ) {
            $cards .= '<a class="gci-webapp-action" href="' . esc_url( $manage_url ) . '">' . esc_html__( 'Group admin', 'gend-society' ) . '</a>';
        }
        if ( $group_url ) {
            $cards .= '<a class="gci-webapp-action" href="' . esc_url( $group_url ) . '">' . esc_html__( 'Open web app', 'gend-society' ) . '</a>';
        }
        $cards .= '</div></div>';
    }

    if ( $count === 0 ) return '';

    return '<section class="gci-webapp-section">'
        . '<header class="gci-webapp-header"><h3>' . esc_html__( 'Web Apps You Manage', 'gend-society' ) . '</h3>'
        . '<span class="gci-webapp-pill">' . esc_html( sprintf( _n( '%s web app', '%s web apps', $count, 'gend-society' ), number_format_i18n( $count ) ) ) . '</span></header>'
        . '<div class="gci-webapp-grid">' . $cards . '</div>'
        . '</section>';
}

function gend_society_invest_profile_screen_content() {
    if ( ! bp_is_my_profile() ) {
        echo '<p>' . esc_html__( 'This is private.', 'gend-society' ) . '</p>';
        return;
    }
    // Wallet CSS/JS are already enqueued on profile pages by
    // gdc_enqueue_profile_header_styles(). We render the wallet and scope it down
    // to ONLY the Fund panel — its inline JS auto-loads (loadStats/loadAdmin).
    ?>
    <style>
        /* ── Show only the Fund dashboard ── */
        .gend-invest-screen .gend-wallet__tabs,
        .gend-invest-screen .wallet-dashboard-section,
        .gend-invest-screen #wallet-dashboard-nexus,
        .gend-invest-screen #gwp-overview,
        .gend-invest-screen #gwp-exchange,
        .gend-invest-screen #gwp-transfer,
        .gend-invest-screen #gwp-spend,
        .gend-invest-screen #gwp-withdraw,
        .gend-invest-screen #gwp-history { display: none !important; }
        .gend-invest-screen #gwp-fund { display: block !important; }
        .gend-invest-screen .gend-wallet { background: none !important; border: 0 !important; padding: 0 !important; max-width: none !important; }

        /* ══ Glassmorphic futurist dashboard ══════════════════════════════════ */
        .gend-invest-screen { --gi-accent: #00d2ff; --gi-accent2: #89C2E0; }
        /* Frosted-glass panels */
        .gend-invest-screen .gend-fund-col,
        .gend-invest-screen .gend-wallet__table-wrap,
        .gend-invest-screen #gend-fund-admin,
        .gend-invest-screen .gend-fund-card {
            background: linear-gradient(160deg, rgba(255,255,255,.06), rgba(255,255,255,.015)) !important;
            -webkit-backdrop-filter: blur(16px) saturate(1.3);
                    backdrop-filter: blur(16px) saturate(1.3);
            border: 1px solid rgba(255,255,255,.12) !important;
            border-radius: 18px !important;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7) !important;
        }
        .gend-invest-screen .gend-wallet__table-wrap { overflow: hidden; }
        /* Glass stat tiles + neon top rail + hover lift */
        .gend-invest-screen .gend-wallet__stat {
            background: linear-gradient(160deg, rgba(255,255,255,.05), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,.1);
            border-radius: 14px; padding: 14px 16px;
            position: relative; overflow: hidden;
            transition: transform .35s cubic-bezier(.22,1,.36,1), box-shadow .35s ease, border-color .35s ease;
        }
        .gend-invest-screen .gend-wallet__stat::before {
            content: ""; position: absolute; left: 0; top: 0; height: 2px; width: 100%;
            background: linear-gradient(90deg, transparent, var(--gi-accent), transparent); opacity: .55;
        }
        .gend-invest-screen .gend-wallet__stat:hover {
            transform: translateY(-3px); border-color: rgba(0,210,255,.4);
            box-shadow: 0 16px 36px -18px rgba(0,210,255,.5);
        }
        .gend-invest-screen .gend-wallet__stat-value { color: #fff; }
        /* Glass cards hover lift */
        .gend-invest-screen .gend-fund-card { transition: transform .4s cubic-bezier(.22,1,.36,1), box-shadow .4s ease, border-color .4s ease; }
        .gend-invest-screen .gend-fund-card:hover {
            transform: translateY(-5px); border-color: rgba(0,210,255,.4) !important;
            box-shadow: 0 26px 55px -24px rgba(0,210,255,.45) !important;
        }
        .gend-invest-screen .gend-wallet__table th { color: var(--gi-accent2); }

        /* ══ Staggered cinematic entrance (reveal on scroll) ══════════════════ */
        .gend-invest-screen .gi-reveal {
            opacity: 0; transform: translateY(32px) scale(.985); filter: blur(6px);
            transition: opacity .8s cubic-bezier(.16,1,.3,1), transform .8s cubic-bezier(.16,1,.3,1), filter .8s ease;
            will-change: opacity, transform;
        }
        .gend-invest-screen .gi-reveal.gi-in { opacity: 1; transform: none; filter: none; }
        /* cascade siblings within their container */
        .gend-invest-screen .gi-reveal:nth-child(1){transition-delay:.04s}
        .gend-invest-screen .gi-reveal:nth-child(2){transition-delay:.10s}
        .gend-invest-screen .gi-reveal:nth-child(3){transition-delay:.16s}
        .gend-invest-screen .gi-reveal:nth-child(4){transition-delay:.22s}
        .gend-invest-screen .gi-reveal:nth-child(5){transition-delay:.28s}
        .gend-invest-screen .gi-reveal:nth-child(6){transition-delay:.34s}
        .gend-invest-screen .gi-reveal:nth-child(7){transition-delay:.40s}
        .gend-invest-screen .gi-reveal:nth-child(8){transition-delay:.46s}
        @media (prefers-reduced-motion: reduce) {
            .gend-invest-screen .gi-reveal { opacity: 1 !important; transform: none !important; filter: none !important; transition: none !important; }
        }

        /* ── Glass tabs (Network Profit Share | Completed Contracts) ── */
        .gci-tabs { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:26px; }
        .gci-tab {
            background: linear-gradient(160deg, rgba(255,255,255,.05), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(12px) saturate(1.3); backdrop-filter: blur(12px) saturate(1.3);
            border: 1px solid rgba(255,255,255,.12); border-radius: 14px;
            padding: 13px 24px; color:#94a3b8; font-family:"Inter",sans-serif;
            font-size:.74rem; font-weight:800; letter-spacing:1.4px; text-transform:uppercase;
            cursor:pointer; position:relative; overflow:hidden;
            transition: color .25s, border-color .25s, box-shadow .25s, transform .25s;
        }
        .gci-tab:hover { color:#fff; transform:translateY(-2px); }
        .gci-tab.is-active {
            color:#fff; border-color: rgba(0,210,255,.5);
            box-shadow: 0 14px 32px -16px rgba(0,210,255,.55), inset 0 0 0 1px rgba(0,210,255,.2);
        }
        .gci-tab.is-active::before {
            content:""; position:absolute; left:0; right:0; top:0; height:2px;
            background: linear-gradient(90deg, transparent, #00d2ff, transparent);
        }
        .gci-panel { display:none !important; }
        @keyframes gciFade { from { opacity:0; transform:translateY(14px); } to { opacity:1; transform:none; } }
    </style>
    <div class="gend-invest-screen gend-contracts-tabbed">
        <?php
        // Persistent DGEN Top-Up bar — visible above every sub-tab so members can
        // buy DGEN at any time without leaving the Contracts screen. Uses the
        // existing Gend_CP_DGEN_Topup admin-post handler + nonce.
        $topup_uid = (int) bp_displayed_user_id();
        $topup_bal = function_exists( 'mycred_get_users_balance' ) ? (float) mycred_get_users_balance( $topup_uid, 'transact' ) : 0.0;
        ?>
        <?php // The DGEN balance / top-up bar was removed from this screen (2026-10-15). ?>
        <?php // "Web Apps You Manage", Currency Hold and Completed Contracts were removed from this screen (2026-10-15). ?>
        <?php // autocomplete="off": browsers otherwise restore the last-picked tab on reload instead of Commissions. ?>
        <input type="radio" name="gci-tab" id="gci-tab-commissions" class="gci-radio" autocomplete="off" checked>
        <?php // The Growth Investments / Project Investments / Network Profit Share tabs and the tab strip were removed (2026-10-28): this screen is the Commissions content only. ?>
        <div class="gci-panel gci-panel--commissions" role="tabpanel">
            <?php echo shortcode_exists( 'affiliate_sales_dashboard' ) ? do_shortcode( '[affiliate_sales_dashboard]' ) : ''; // Sales Team commission dashboard ?>
        </div>
    </div>
    <?php
}

// CSS + JS for the Contracts screen, output from wp_footer (gated to the 'invest'
// component) so they are NOT stripped/neutralized by bp_template_content on this
// screen (the inline copies inside the screen content are not honored there).
// Tab switching is by INDEX so it survives even if data-attributes are altered.
add_action( 'wp_footer', 'gend_society_invest_footer_assets', 50 );
function gend_society_invest_footer_assets() {
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() ) return;
    if ( ! function_exists( 'bp_current_component' ) || bp_current_component() !== 'invest' ) return;
    ?>
    <style id="gci-assets">
        .gend-invest-screen .gend-wallet__tabs,
        .gend-invest-screen .wallet-dashboard-section,
        .gend-invest-screen #wallet-dashboard-nexus,
        .gend-invest-screen #gwp-overview,
        .gend-invest-screen #gwp-exchange,
        .gend-invest-screen #gwp-transfer,
        .gend-invest-screen #gwp-spend,
        .gend-invest-screen #gwp-withdraw,
        .gend-invest-screen #gwp-history { display: none !important; }
        .gend-invest-screen #gwp-fund { display: block !important; }
        .gend-invest-screen .gend-wallet { background: none !important; border: 0 !important; padding: 0 !important; max-width: none !important; }

        .gend-invest-screen { --gi-accent: #00d2ff; --gi-accent2: #89C2E0; }
        .gend-invest-screen .gend-fund-col,
        .gend-invest-screen .gend-wallet__table-wrap,
        .gend-invest-screen #gend-fund-admin,
        .gend-invest-screen .gend-fund-card {
            background: linear-gradient(160deg, rgba(255,255,255,.06), rgba(255,255,255,.015)) !important;
            -webkit-backdrop-filter: blur(16px) saturate(1.3); backdrop-filter: blur(16px) saturate(1.3);
            border: 1px solid rgba(255,255,255,.12) !important; border-radius: 18px !important;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7) !important;
        }
        .gend-invest-screen .gend-wallet__table-wrap { overflow: hidden; }
        .gend-invest-screen .gend-wallet__stat {
            background: linear-gradient(160deg, rgba(255,255,255,.05), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px);
            border: 1px solid rgba(255,255,255,.1); border-radius: 14px; padding: 14px 16px;
            position: relative; overflow: hidden;
            transition: transform .35s cubic-bezier(.22,1,.36,1), box-shadow .35s ease, border-color .35s ease;
        }
        .gend-invest-screen .gend-wallet__stat::before {
            content: ""; position: absolute; left: 0; top: 0; height: 2px; width: 100%;
            background: linear-gradient(90deg, transparent, var(--gi-accent), transparent); opacity: .55;
        }
        .gend-invest-screen .gend-wallet__stat:hover { transform: translateY(-3px); border-color: rgba(0,210,255,.4); box-shadow: 0 16px 36px -18px rgba(0,210,255,.5); }
        .gend-invest-screen .gend-wallet__stat-value { color: #fff; }
        .gend-invest-screen .gend-fund-card { transition: transform .4s cubic-bezier(.22,1,.36,1), box-shadow .4s ease, border-color .4s ease; }
        .gend-invest-screen .gend-fund-card:hover { transform: translateY(-5px); border-color: rgba(0,210,255,.4) !important; box-shadow: 0 26px 55px -24px rgba(0,210,255,.45) !important; }
        .gend-invest-screen .gend-wallet__table th { color: var(--gi-accent2); }

        .gend-invest-screen .gi-reveal { opacity: 0; transform: translateY(32px) scale(.985); filter: blur(6px); transition: opacity .8s cubic-bezier(.16,1,.3,1), transform .8s cubic-bezier(.16,1,.3,1), filter .8s ease; will-change: opacity, transform; }
        .gend-invest-screen .gi-reveal.gi-in { opacity: 1; transform: none; filter: none; }
        .gend-invest-screen .gi-reveal:nth-child(1){transition-delay:.04s}
        .gend-invest-screen .gi-reveal:nth-child(2){transition-delay:.10s}
        .gend-invest-screen .gi-reveal:nth-child(3){transition-delay:.16s}
        .gend-invest-screen .gi-reveal:nth-child(4){transition-delay:.22s}
        .gend-invest-screen .gi-reveal:nth-child(5){transition-delay:.28s}
        .gend-invest-screen .gi-reveal:nth-child(6){transition-delay:.34s}
        @media (prefers-reduced-motion: reduce) { .gend-invest-screen .gi-reveal { opacity: 1 !important; transform: none !important; filter: none !important; transition: none !important; } }

        /* CSS-ONLY radio tabs — switching needs no JS (JS only force-checks the radio as insurance). */
        .gend-contracts-tabbed { padding-top: 34px; }
        .gend-invest-screen .gci-radio { position:absolute; width:1px; height:1px; opacity:0; clip:rect(0 0 0 0); }
        .gci-tabs { display:flex; flex-wrap:wrap; justify-content:center; gap:12px; margin-bottom:30px; padding: 4px 2px; }
        /* Commissions dashboard: centre each top tab's header copy (Sales Team, Payments & Analytics) above its sub tabs */
        .gend-invest-screen .aas-dashboard-panel > .aas-panel-header-section .aas-phs-card { text-align: center !important; }
        .gend-invest-screen .aas-dashboard-panel > .aas-panel-header-section .aas-phs-card p { margin-left: auto !important; margin-right: auto !important; }
        .gend-invest-screen .aas-dashboard-panel > .aas-panel-header-section .aas-phs-badge { margin-left: auto; margin-right: auto; }
        .gend-invest-screen .aas-dashboard-panel > .aas-panel-header-section .aas-phs-footer { display: flex !important; flex-wrap: wrap; justify-content: center !important; gap: 8px 18px; }
        .gci-tab {
            display:inline-flex; align-items:center;
            background: linear-gradient(160deg, rgba(255,255,255,.05), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(12px) saturate(1.3); backdrop-filter: blur(12px) saturate(1.3);
            border: 1px solid rgba(255,255,255,.12); border-radius: 14px; padding: 13px 24px;
            color:#94a3b8; font-family:"Inter",sans-serif; font-size:.74rem; font-weight:800;
            letter-spacing:1.4px; text-transform:uppercase; cursor:pointer; position:relative; overflow:hidden;
            transition: color .25s, border-color .25s, box-shadow .25s, transform .25s; user-select:none;
        }
        .gci-tab:hover { color:#fff; transform:translateY(-2px); }
        .gci-tab { gap: 10px; }
        .gci-tab-ico { display:inline-grid; place-items:center; width:26px; height:26px; border-radius:8px; background: rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.1); transition: border-color .25s, background .25s, color .25s; }
        .gci-tab-ico svg { width:15px; height:15px; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; filter: drop-shadow(0 0 4px currentColor); }
        .gci-tab:hover .gci-tab-ico { border-color: rgba(0,210,255,.45); }
        .gci-panel { display:none !important; }
        /* active panel via :checked ~ sibling */
        #gci-tab-commissions:checked ~ .gci-panel--commissions,
        #gci-tab-fund:checked      ~ .gci-panel--fund,
        #gci-tab-tasks:checked     ~ .gci-panel--tasks,
        #gci-tab-hold:checked      ~ .gci-panel--hold,
        #gci-tab-growth:checked    ~ .gci-panel--growth,
        #gci-tab-projects:checked  ~ .gci-panel--projects,
        #gci-tab-completed:checked ~ .gci-panel--completed { display:block !important; animation: gciFade .45s cubic-bezier(.16,1,.3,1); }
        /* active tab look via :checked ~ label */
        #gci-tab-commissions:checked ~ .gci-tabs label[for="gci-tab-commissions"],
        #gci-tab-fund:checked      ~ .gci-tabs label[for="gci-tab-fund"],
        #gci-tab-tasks:checked     ~ .gci-tabs label[for="gci-tab-tasks"],
        #gci-tab-hold:checked      ~ .gci-tabs label[for="gci-tab-hold"],
        #gci-tab-growth:checked    ~ .gci-tabs label[for="gci-tab-growth"],
        #gci-tab-projects:checked  ~ .gci-tabs label[for="gci-tab-projects"],
        #gci-tab-completed:checked ~ .gci-tabs label[for="gci-tab-completed"] {
            color:#fff; border-color: rgba(0,210,255,.5);
            box-shadow: 0 14px 32px -16px rgba(0,210,255,.55), inset 0 0 0 1px rgba(0,210,255,.2);
        }
        #gci-tab-commissions:checked ~ .gci-tabs label[for="gci-tab-commissions"]::before,
        #gci-tab-fund:checked      ~ .gci-tabs label[for="gci-tab-fund"]::before,
        #gci-tab-tasks:checked     ~ .gci-tabs label[for="gci-tab-tasks"]::before,
        #gci-tab-hold:checked      ~ .gci-tabs label[for="gci-tab-hold"]::before,
        #gci-tab-growth:checked    ~ .gci-tabs label[for="gci-tab-growth"]::before,
        #gci-tab-projects:checked  ~ .gci-tabs label[for="gci-tab-projects"]::before,
        #gci-tab-completed:checked ~ .gci-tabs label[for="gci-tab-completed"]::before {
            content:""; position:absolute; left:0; right:0; top:0; height:2px; background: linear-gradient(90deg, transparent, #00d2ff, transparent);
        }
        @keyframes gciFade { from { opacity:0; transform:translateY(14px); } to { opacity:1; transform:none; } }
        /* Placeholder panels for the not-yet-built tabs */
        .gci-placeholder { padding:60px 30px; text-align:center; border-radius:18px;
            background: linear-gradient(160deg, rgba(255,255,255,.05), rgba(255,255,255,.015));
            border:1px solid rgba(255,255,255,.12); }
        .gci-placeholder h3 { margin:0 0 8px; font-size:1.3rem; font-weight:800; color:#fff; }
        .gci-placeholder p { margin:0; color:#94a3b8; letter-spacing:1px; text-transform:uppercase; font-size:.72rem; }

        /* ── Growth Investments marketplace cards ── */
        .gci-growth-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(300px,1fr)); gap:18px; }
        .gci-growth-card {
            display:flex; flex-direction:column; gap:10px; padding:22px;
            background: linear-gradient(160deg, rgba(255,255,255,.06), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(16px) saturate(1.3); backdrop-filter: blur(16px) saturate(1.3);
            border:1px solid rgba(255,255,255,.12); border-radius:18px;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7);
            transition: transform .35s cubic-bezier(.22,1,.36,1), border-color .35s, box-shadow .35s;
        }
        .gci-growth-card:hover { transform:translateY(-4px); border-color:rgba(0,210,255,.4); box-shadow:0 26px 55px -24px rgba(0,210,255,.45); }
        .gci-growth-card__head { display:flex; align-items:center; gap:10px; }
        .gci-growth-badge { font-size:.62rem; font-weight:800; letter-spacing:1.4px; text-transform:uppercase; color:#0b0e14; background:linear-gradient(135deg,#00d2ff,#89C2E0); padding:4px 10px; border-radius:999px; }
        .gci-growth-app { font-size:.72rem; color:#94a3b8; letter-spacing:.5px; }
        .gci-growth-title { margin:0; font-size:1.05rem; font-weight:800; color:#fff; }
        .gci-growth-summary { margin:0; font-size:.85rem; line-height:1.5; color:#94a3b8; }
        .gci-growth-meta { display:flex; flex-wrap:wrap; gap:6px 16px; font-size:.74rem; color:#cbd5e1; font-family:monospace; }
        .gci-growth-link { margin-top:6px; align-self:flex-start; color:#00d2ff; font-weight:700; font-size:.8rem; text-decoration:none; }
        .gci-growth-link:hover { text-decoration:underline; }

        /* ── Project Investments marketplace cards ── */
        .gci-project-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(300px,1fr)); gap:18px; }
        .gci-project-card {
            display:flex; flex-direction:column; gap:10px; padding:22px;
            background: linear-gradient(160deg, rgba(255,255,255,.06), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(16px) saturate(1.3); backdrop-filter: blur(16px) saturate(1.3);
            border:1px solid rgba(255,255,255,.12); border-radius:18px;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7);
            transition: transform .35s cubic-bezier(.22,1,.36,1), border-color .35s, box-shadow .35s;
        }
        .gci-project-card:hover { transform:translateY(-4px); border-color:rgba(137,194,224,.55); box-shadow:0 26px 55px -24px rgba(137,194,224,.5); }
        .gci-project-card__head { display:flex; align-items:center; gap:10px; }
        .gci-project-badge { font-size:.62rem; font-weight:800; letter-spacing:1.4px; text-transform:uppercase; color:#0b0e14; background:linear-gradient(135deg,#89C2E0,#a4f0c8); padding:4px 10px; border-radius:999px; }
        .gci-project-app { font-size:.72rem; color:#94a3b8; letter-spacing:.5px; }
        .gci-project-title { margin:0; font-size:1.05rem; font-weight:800; color:#fff; }
        .gci-project-summary { margin:0; font-size:.85rem; line-height:1.5; color:#94a3b8; }
        .gci-project-progress { position:relative; height:8px; border-radius:999px; background:rgba(255,255,255,.06); overflow:hidden; border:1px solid rgba(255,255,255,.08); }
        .gci-project-progress__bar { position:absolute; inset:0 auto 0 0; background:linear-gradient(90deg,#89C2E0,#a4f0c8); border-radius:999px; box-shadow:0 0 12px rgba(164,240,200,.55); transition:width .8s cubic-bezier(.22,1,.36,1); }
        .gci-project-meta { display:flex; flex-wrap:wrap; gap:6px 16px; font-size:.74rem; color:#cbd5e1; font-family:monospace; }
        .gci-project-link { margin-top:6px; align-self:flex-start; color:#a4f0c8; font-weight:700; font-size:.8rem; text-decoration:none; }
        .gci-project-link:hover { text-decoration:underline; }

        /* ── Marketing Fund Pool member-balance cards (Growth tab, above marketplace) ── */
        .gci-pool-section { margin-bottom:28px; }
        .gci-pool-header { display:flex; align-items:center; gap:14px; margin-bottom:16px; }
        .gci-pool-header h3 { color:#fff; font-size:1.05rem; font-weight:800; margin:0; letter-spacing:.5px; }
        .gci-pool-pill { background:rgba(255,190,60,.12); border:1px solid rgba(255,190,60,.35); color:#ffd688; font-size:.7rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; padding:5px 12px; border-radius:100px; }
        .gci-pool-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:16px; }
        .gci-pool-card {
            display:flex; flex-direction:column; gap:12px; padding:22px;
            background: linear-gradient(160deg, rgba(255,190,60,.06), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(16px) saturate(1.3); backdrop-filter: blur(16px) saturate(1.3);
            border:1px solid rgba(255,190,60,.22); border-radius:18px;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7);
            transition: transform .35s cubic-bezier(.22,1,.36,1), border-color .35s, box-shadow .35s;
        }
        .gci-pool-card:hover { transform:translateY(-4px); border-color:rgba(255,190,60,.55); box-shadow:0 26px 55px -24px rgba(255,190,60,.45); }
        .gci-pool-card__head { display:flex; align-items:center; gap:10px; }
        .gci-pool-badge { font-size:.62rem; font-weight:800; letter-spacing:1.4px; text-transform:uppercase; color:#0b0e14; background:linear-gradient(135deg,#ffbe3c,#ff8a3c); padding:4px 10px; border-radius:999px; }
        .gci-pool-app { font-size:.72rem; color:#94a3b8; letter-spacing:.5px; }
        .gci-pool-stat__value { font-size:1.75rem; font-weight:800; color:#ffd688; }
        .gci-pool-stat__value small { font-size:.8rem; color:#94a3b8; font-weight:600; }
        .gci-pool-stat__label { font-size:.66rem; letter-spacing:1.4px; text-transform:uppercase; color:#94a3b8; }
        .gci-pool-share { display:flex; align-items:baseline; justify-content:space-between; padding-top:8px; border-top:1px solid rgba(255,255,255,.08); }
        .gci-pool-share__label { font-size:.7rem; color:#94a3b8; letter-spacing:.5px; }
        .gci-pool-share__value { font-size:1rem; font-weight:700; color:#fff; }
        .gci-pool-meta { font-size:.72rem; color:#94a3b8; font-family:monospace; }
        .gci-pool-link { margin-top:6px; align-self:flex-start; color:#ffd688; font-weight:700; font-size:.8rem; text-decoration:none; }
        .gci-pool-link:hover { text-decoration:underline; }
        .gci-pool-chain { align-self:flex-start; font-size:.68rem; padding:3px 10px; border-radius:999px; letter-spacing:.5px; font-weight:700; }
        .gci-pool-chain code { font-family:monospace; font-size:.65rem; margin-left:4px; opacity:.85; }
        .gci-pool-chain--anchored { background:rgba(0,210,255,.12); border:1px solid rgba(0,210,255,.35); color:#00d2ff; }
        .gci-pool-chain--pending { background:rgba(255,190,60,.12); border:1px solid rgba(255,190,60,.35); color:#ffd688; }

        /* ── Persistent DGEN Top-Up bar (always at top of Contracts screen) ── */
        .gci-topup-bar {
            display:flex; align-items:center; gap:20px; padding:16px 20px; margin-bottom:22px; flex-wrap:wrap;
            background: linear-gradient(160deg, rgba(0,255,136,.07), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(16px) saturate(1.3); backdrop-filter: blur(16px) saturate(1.3);
            border:1px solid rgba(0,255,136,.22); border-radius:16px;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7);
        }
        .gci-topup-info { display:flex; flex-direction:column; gap:2px; margin-right:auto; }
        .gci-topup-label { font-size:.66rem; letter-spacing:1.4px; text-transform:uppercase; color:#94a3b8; }
        .gci-topup-value { font-size:1.5rem; font-weight:800; color:#00ff88; letter-spacing:.5px; }
        .gci-topup-value small { font-size:.75rem; color:#94a3b8; font-weight:600; margin-left:4px; }
        .gci-topup-form { display:flex; gap:10px; align-items:center; }
        .gci-topup-input {
            padding:11px 14px; border-radius:10px; border:1px solid rgba(255,255,255,.15);
            background:rgba(11,14,20,.5); color:#fff; font-family:monospace; font-size:.95rem; width:140px;
            transition:border-color .25s, box-shadow .25s;
        }
        .gci-topup-input::placeholder { color:#64748b; }
        .gci-topup-input:focus { outline:0; border-color:rgba(0,255,136,.55); box-shadow:0 0 0 3px rgba(0,255,136,.15); }
        .gci-topup-btn {
            padding:11px 22px; border-radius:10px; border:0;
            background: linear-gradient(135deg, #00d2ff, #00ff88); color:#0b0e14;
            font-weight:800; font-size:.75rem; letter-spacing:1px; text-transform:uppercase;
            cursor:pointer; transition:transform .2s, box-shadow .2s;
        }
        .gci-topup-btn:hover { transform:translateY(-2px); box-shadow:0 14px 30px -14px rgba(0,255,136,.6); }

        /* ── "Web Apps You Manage" setup-mode cards (dual audience: authoring surface) ── */
        .gci-webapp-section { margin-bottom:26px; }
        .gci-webapp-header { display:flex; align-items:center; gap:14px; margin-bottom:16px; }
        .gci-webapp-header h3 { color:#fff; font-size:1.05rem; font-weight:800; margin:0; letter-spacing:.5px; }
        .gci-webapp-pill { background:rgba(204,30,225,.14); border:1px solid rgba(204,30,225,.4); color:#e879ff; font-size:.7rem; font-weight:700; letter-spacing:1px; text-transform:uppercase; padding:5px 12px; border-radius:100px; }
        .gci-webapp-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(320px,1fr)); gap:16px; }
        .gci-webapp-card {
            display:flex; flex-direction:column; gap:10px; padding:22px;
            background: linear-gradient(160deg, rgba(204,30,225,.07), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(16px) saturate(1.3); backdrop-filter: blur(16px) saturate(1.3);
            border:1px solid rgba(204,30,225,.28); border-radius:18px;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7);
            transition: transform .35s cubic-bezier(.22,1,.36,1), border-color .35s, box-shadow .35s;
        }
        .gci-webapp-card:hover { transform:translateY(-4px); border-color:rgba(204,30,225,.55); box-shadow:0 26px 55px -24px rgba(204,30,225,.45); }
        .gci-webapp-card__head { display:flex; align-items:center; gap:10px; justify-content:space-between; }
        .gci-webapp-badge { font-size:.62rem; font-weight:800; letter-spacing:1.4px; text-transform:uppercase; color:#0b0e14; background:linear-gradient(135deg,#cc1ee1,#e879ff); padding:4px 10px; border-radius:999px; }
        .gci-webapp-app-id { font-size:.7rem; color:#94a3b8; }
        .gci-webapp-app-id code { font-family:monospace; color:#e879ff; background:rgba(255,255,255,.04); padding:2px 6px; border-radius:6px; }
        .gci-webapp-title { margin:0; font-size:1.1rem; font-weight:800; color:#fff; }
        .gci-webapp-summary { margin:0; font-size:.82rem; line-height:1.5; color:#94a3b8; }
        .gci-webapp-actions { display:flex; flex-wrap:wrap; gap:8px; margin-top:6px; }
        .gci-webapp-action {
            padding:8px 14px; border-radius:10px; font-size:.72rem; font-weight:700; letter-spacing:.5px; text-transform:uppercase; text-decoration:none;
            background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.12); color:#cbd5e1;
            transition:transform .2s, border-color .2s, background .2s, color .2s;
        }
        .gci-webapp-action:hover { transform:translateY(-1px); border-color:rgba(232,121,255,.55); color:#fff; background:rgba(204,30,225,.15); }
        .gci-webapp-action--primary {
            background:linear-gradient(135deg,#cc1ee1,#e879ff); border-color:transparent; color:#fff;
            box-shadow:0 10px 22px -12px rgba(204,30,225,.55);
        }
        .gci-webapp-action--primary:hover { color:#fff; background:linear-gradient(135deg,#e879ff,#cc1ee1); border-color:transparent; }

        /* ── Currency Hold intro ── */
        .gci-hold-intro {
            padding:26px 28px; margin-bottom:22px; border-radius:18px;
            background: linear-gradient(160deg, rgba(0,210,255,.08), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(16px) saturate(1.3); backdrop-filter: blur(16px) saturate(1.3);
            border:1px solid rgba(0,210,255,.2);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7);
        }
        .gci-hold-badge { display:inline-block; font-size:.62rem; font-weight:800; letter-spacing:1.6px; text-transform:uppercase; color:#0b0e14; background:linear-gradient(135deg,#00d2ff,#00ff88); padding:5px 12px; border-radius:999px; }
        .gci-hold-intro h3 { margin:12px 0 6px; font-size:1.4rem; font-weight:800; color:#fff; }
        .gci-hold-intro p { margin:0 0 16px; color:#cbd5e1; line-height:1.55; font-size:.9rem; max-width:680px; }
        .gci-hold-balance { display:flex; flex-direction:column; gap:2px; }
        .gci-hold-balance__label { font-size:.66rem; letter-spacing:1.4px; text-transform:uppercase; color:#94a3b8; }
        .gci-hold-balance__value { font-size:2rem; font-weight:800; color:#00ff88; }
        .gci-hold-balance__value small { font-size:.9rem; color:#94a3b8; font-weight:600; }

        /* ── Currency Hold › Auto Investor opt-in card ── */
        .gci-ch-optin { position:relative; padding:26px 28px; margin:26px 0; border-radius:20px; overflow:hidden;
            background: linear-gradient(160deg, rgba(0,210,255,.05), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(16px) saturate(1.3); backdrop-filter: blur(16px) saturate(1.3);
            border:1px solid rgba(255,255,255,.1);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7);
        }
        .gci-ch-optin--on {
            border-color: rgba(0,255,136,.35);
            background: linear-gradient(160deg, rgba(0,255,136,.07), rgba(255,255,255,.015));
        }
        .gci-ch-optin__head { display:flex; align-items:center; gap:12px; margin-bottom:14px; }
        .gci-ch-optin__badge { font-size:.62rem; font-weight:800; letter-spacing:1.4px; text-transform:uppercase; color:#0b0e14; background:linear-gradient(135deg,#00d2ff,#89C2E0); padding:4px 12px; border-radius:999px; }
        .gci-ch-optin--on .gci-ch-optin__badge { background:linear-gradient(135deg,#00ff88,#00d2ff); }
        .gci-ch-optin__state { font-size:.7rem; font-weight:800; letter-spacing:2px; padding:4px 10px; border-radius:999px; }
        .gci-ch-optin--on .gci-ch-optin__state { color:#00ff88; background:rgba(0,255,136,.12); border:1px solid rgba(0,255,136,.35); }
        .gci-ch-optin--off .gci-ch-optin__state { color:#94a3b8; background:rgba(255,255,255,.04); border:1px solid rgba(255,255,255,.1); }
        .gci-ch-optin__title { margin:0 0 8px; font-size:1.35rem; font-weight:800; color:#fff; }
        .gci-ch-optin__desc { margin:0 0 18px; font-size:.9rem; line-height:1.55; color:#cbd5e1; max-width:680px; }
        .gci-ch-optin__status { display:flex; flex-wrap:wrap; gap:14px 26px; margin-bottom:16px; padding:14px 18px; border-radius:12px; background:rgba(11,14,20,.35); border:1px solid rgba(255,255,255,.08); }
        .gci-ch-optin__row { display:flex; flex-direction:column; gap:2px; }
        .gci-ch-optin__row span { font-size:.66rem; letter-spacing:1.4px; text-transform:uppercase; color:#94a3b8; }
        .gci-ch-optin__row strong { font-size:.95rem; font-weight:700; color:#fff; }
        .gci-ch-optin__btn { padding:12px 26px; border-radius:12px; border:0; font-weight:800; font-size:.78rem; letter-spacing:1px; text-transform:uppercase; cursor:pointer; transition:transform .2s, box-shadow .2s; }
        .gci-ch-optin__btn--on { background:linear-gradient(135deg,#00d2ff,#00ff88); color:#0b0e14; }
        .gci-ch-optin__btn--on:hover { transform:translateY(-2px); box-shadow:0 16px 32px -14px rgba(0,255,136,.55); }
        .gci-ch-optin__btn--off { background:rgba(255,80,80,.12); color:#ff8080; border:1px solid rgba(255,80,80,.35); }
        .gci-ch-optin__btn--off:hover { transform:translateY(-2px); box-shadow:0 12px 26px -14px rgba(255,80,80,.4); background:rgba(255,80,80,.18); }
        .gci-ch-optin--busy { opacity:.7; pointer-events:none; transition:opacity .2s; }
        .gci-ch-optin--busy .gci-ch-optin__btn { cursor:wait; }

        /* ── Currency Hold › Allocation display ── */
        .gci-ch-alloc { padding:24px 28px; margin:22px 0; border-radius:20px;
            background: linear-gradient(160deg, rgba(255,255,255,.05), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(16px) saturate(1.3); backdrop-filter: blur(16px) saturate(1.3);
            border:1px solid rgba(255,255,255,.1);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7);
        }
        .gci-ch-alloc__head { display:flex; align-items:center; gap:14px; margin-bottom:12px; }
        .gci-ch-alloc__head h3 { margin:0; font-size:1.15rem; font-weight:800; color:#fff; }
        .gci-ch-alloc__strategy { font-size:.68rem; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; color:#89C2E0; padding:4px 10px; border-radius:999px; background:rgba(137,194,224,.1); border:1px solid rgba(137,194,224,.3); }
        .gci-ch-alloc__desc { margin:0 0 16px; font-size:.85rem; line-height:1.55; color:#cbd5e1; }
        .gci-ch-pool-list { display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:12px; margin-bottom:14px; }
        .gci-ch-pool-pill { display:flex; flex-direction:column; gap:6px; padding:14px 16px; border-radius:14px; background:rgba(11,14,20,.4); border:1px solid rgba(255,255,255,.08); }
        .gci-ch-pool-pill__label { font-size:.82rem; font-weight:700; color:#f8fafc; }
        .gci-ch-pool-pill__pct { font-size:.68rem; font-family:monospace; color:#89C2E0; font-weight:700; letter-spacing:.5px; }
        .gci-ch-pool-pill__bar { position:relative; height:6px; border-radius:999px; overflow:hidden; background:rgba(255,255,255,.06); }
        .gci-ch-pool-pill__bar span { position:absolute; inset:0 auto 0 0; border-radius:999px; background:linear-gradient(90deg,#00d2ff,#89C2E0); box-shadow:0 0 12px rgba(0,210,255,.45); transition:width .8s cubic-bezier(.22,1,.36,1); }
        .gci-ch-alloc__note { margin:0; font-size:.75rem; color:#94a3b8; line-height:1.5; padding-top:12px; border-top:1px solid rgba(255,255,255,.06); }

        /* ── Currency Hold › Historical returns table ── */
        .gci-ch-hz { padding:24px 28px; margin:22px 0 0; border-radius:20px;
            background: linear-gradient(160deg, rgba(0,255,136,.06), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(16px) saturate(1.3); backdrop-filter: blur(16px) saturate(1.3);
            border:1px solid rgba(0,255,136,.22);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.07), 0 22px 50px -28px rgba(0,0,0,.7);
        }
        .gci-ch-hz__head { display:flex; align-items:center; gap:14px; margin-bottom:10px; flex-wrap:wrap; }
        .gci-ch-hz__head h3 { margin:0; font-size:1.15rem; font-weight:800; color:#fff; }
        .gci-ch-hz__pill { font-size:.66rem; font-weight:700; letter-spacing:1.4px; text-transform:uppercase; padding:4px 12px; border-radius:999px; color:#00ff88; background:rgba(0,255,136,.1); border:1px solid rgba(0,255,136,.32); }
        .gci-ch-hz__desc { margin:0 0 16px; font-size:.85rem; line-height:1.55; color:#cbd5e1; max-width:820px; }
        .gci-ch-hz__table { width:100%; border-collapse:collapse; font-family:"Inter",sans-serif; }

        /* ══ Youzify-override reset (beats body table { background:#cc0000 !important } from Youzify_Styling scheme-color) ══
           Higher specificity via extra type selector `html body.buddypress` + inline
           !important so nothing bleeds through from Youzify_Styling defaults. */
        html body.buddypress .gci-ch-hz__table,
        html body.buddypress .gci-ch-hz__table thead,
        html body.buddypress .gci-ch-hz__table tbody,
        html body.buddypress .gci-ch-hz__table tr,
        html body.buddypress .gci-ch-hz__table th,
        html body.buddypress .gci-ch-hz__table td {
            background: transparent !important;
            border: 0 !important;
            color: inherit !important;
            font-family: "Inter", sans-serif !important;
        }
        html body.buddypress .gci-ch-hz__table thead th {
            text-align:left !important; font-size:.65rem !important; letter-spacing:1.4px !important;
            text-transform:uppercase !important; color:#89C2E0 !important; font-weight:700 !important;
            padding:12px 14px !important; border-bottom:1px solid rgba(255,255,255,.1) !important;
            background: rgba(0,255,136,.06) !important;
        }
        html body.buddypress .gci-ch-hz__table tbody td {
            padding:14px !important; border-bottom:1px solid rgba(255,255,255,.06) !important;
            color:#cbd5e1 !important; font-size:.92rem !important;
        }
        html body.buddypress .gci-ch-hz__table tbody tr:last-child td { border-bottom:0 !important; }
        html body.buddypress .gci-ch-hz__table tbody tr:hover td { background:rgba(255,255,255,.03) !important; }
        html body.buddypress .gci-ch-hz__label { color:#f8fafc !important; font-weight:700 !important; }
        html body.buddypress .gci-ch-hz__ann { color:#94a3b8 !important; font-family:monospace !important; }
        html body.buddypress .gci-ch-hz__cum strong { color:#00ff88 !important; font-weight:800 !important; font-family:monospace !important; }
        html body.buddypress .gci-ch-hz__example { color:#89C2E0 !important; font-family:monospace !important; font-weight:700 !important; }

        /* Youzify also emits scheme-color on inputs + form buttons — force our tokens. */
        html body.buddypress .gci-ch-optin__btn,
        html body.buddypress .gci-topup-btn,
        html body.buddypress .gci-webapp-action {
            font-family: "Inter", sans-serif !important;
        }
        html body.buddypress .gci-topup-input {
            background:rgba(11,14,20,.5) !important; color:#fff !important;
            border:1px solid rgba(255,255,255,.15) !important;
        }
        /* Youzify tends to override form input focus rings with #cc0000 — keep ours. */
        html body.buddypress .gci-topup-input:focus {
            border-color:rgba(0,255,136,.55) !important;
            box-shadow:0 0 0 3px rgba(0,255,136,.15) !important;
            outline: 0 !important;
        }
    </style>
    <?php
    // The yDGEN (Currency Hold) display uses contracts-and-payments styling.
    $ydgen_css = WP_CONTENT_DIR . '/plugins/contracts-and-payments/assets/css/ydgen-return.css';
    if ( file_exists( $ydgen_css ) ) {
        echo '<link rel="stylesheet" href="' . esc_url( content_url( '/plugins/contracts-and-payments/assets/css/ydgen-return.css' ) ) . '?v=' . GEND_SOCIETY_VERSION . '.' . filemtime( $ydgen_css ) . '">';
    }
    ?>
    <script id="gci-js">
    (function () {
        // Robust switching: find panels by descendant query (works even if the
        // 184KB wallet's markup nests them so they're not radio siblings) and set
        // display with inline !important (beats the stylesheet's display:none).
        function gciApply(root) {
            var checked = root.querySelector('.gci-radio:checked') || root.querySelector('.gci-radio');
            if (!checked || !checked.id) return;
            var key = checked.id.replace('gci-tab-', '');
            var panels = root.querySelectorAll('.gci-panel');
            for (var i = 0; i < panels.length; i++) {
                var on = (' ' + panels[i].className + ' ').indexOf(' gci-panel--' + key + ' ') !== -1
                         || panels[i].className.indexOf('gci-panel--' + key) !== -1;
                panels[i].style.setProperty('display', on ? 'block' : 'none', 'important');
            }
        }

        // AJAX opt-in / opt-out for the Auto Investor. Prevents the plain form
        // POST → redirect that would drop the user back onto the default Fund
        // sub-tab. Server returns the freshly-rendered opt-in card HTML so we
        // replace the DOM node in place without touching any other section.
        if (!window.__gciOptinBound) {
            window.__gciOptinBound = true;
            var GCI_AJAX_URL = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
            document.addEventListener('submit', function (e) {
                var form = e.target;
                if (!form || !form.classList || !form.classList.contains('gci-ch-optin__form')) return;
                e.preventDefault();
                var card = form.closest('.gci-ch-optin');
                var btn  = form.querySelector('button[type="submit"]');
                if (btn) { btn.disabled = true; btn.dataset.origLabel = btn.textContent; btn.textContent = '…'; }
                if (card) card.classList.add('gci-ch-optin--busy');
                var fd = new FormData(form);
                // Preserve action=gend_society_currency_hold_toggle so wp_ajax_ routes here.
                fetch(GCI_AJAX_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (res) {
                        if (res && res.success && res.data && res.data.html) {
                            if (card && card.parentNode) {
                                var tmp = document.createElement('div');
                                tmp.innerHTML = res.data.html.trim();
                                var fresh = tmp.firstElementChild;
                                if (fresh) card.parentNode.replaceChild(fresh, card);
                            }
                        } else if (btn) {
                            btn.disabled = false;
                            if (btn.dataset.origLabel) btn.textContent = btn.dataset.origLabel;
                            if (card) card.classList.remove('gci-ch-optin--busy');
                        }
                    })
                    .catch(function () {
                        if (btn) {
                            btn.disabled = false;
                            if (btn.dataset.origLabel) btn.textContent = btn.dataset.origLabel;
                        }
                        if (card) card.classList.remove('gci-ch-optin--busy');
                    });
            });
        }

        function gciInit() {
            var roots = document.querySelectorAll('.gend-contracts-tabbed');
            for (var i = 0; i < roots.length; i++) {
                (function (root) {
                    if (root.__gciBound) return;
                    root.__gciBound = true;
                    var radios = root.querySelectorAll('.gci-radio');
                    for (var j = 0; j < radios.length; j++) {
                        radios[j].addEventListener('change', function () { gciApply(root); });
                    }
                    root.addEventListener('click', function (e) {
                        var label = (e.target && e.target.closest) ? e.target.closest('label.gci-tab[for]') : null;
                        if (!label) return;
                        var radio = document.getElementById(label.getAttribute('for'));
                        if (radio) { radio.checked = true; }
                        gciApply(root);
                    });
                    gciApply(root);
                })(roots[i]);
            }
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', gciInit);
        else gciInit();

        function initReveal() {
            var screen = document.querySelector('.gend-contracts-tabbed');
            if (!screen || screen.dataset.giInit) return;
            screen.dataset.giInit = '1';
            var SEL = '.gw-hero, .gend-fund-col, .gend-wallet__stat, .gend-fund-tabs, .gend-fund-subtabs,' +
                      '.gend-fund-panel, .gend-fund-card, .gend-wallet__table-wrap, #gend-fund-admin,' +
                      '.gdc-contracts-sales, .gdc-contracts-sales-item, .psoo-wd-panel, .psoo-pm-orders, .psoo-wd-task-table-wrap';
            var io = ('IntersectionObserver' in window) ? new IntersectionObserver(function (ents) {
                ents.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('gi-in'); io.unobserve(en.target); } });
            }, { threshold: 0.06 }) : null;
            function tag() {
                // Include elements that ship with gi-reveal hard-coded in the
                // markup (e.g. .gci-topup-bar) — the old class-based skip left
                // them unobserved, so they NEVER got .gi-in and sat invisible
                // (the "blank space at the top" on the mobile Contracts tab).
                // De-dupe via data-gi-obs instead.
                screen.querySelectorAll(SEL + ', .gi-reveal').forEach(function (el) {
                    if (el.dataset.giObs) return;
                    el.dataset.giObs = '1';
                    el.classList.add('gi-reveal');
                    if (io) io.observe(el); else el.classList.add('gi-in');
                });
            }
            tag();
            if (window.MutationObserver) new MutationObserver(tag).observe(screen, { childList: true, subtree: true });
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initReveal);
        else initReveal();
    }());
    /* Full width: collapse the Youzify 72%/28% grid and drop the sidebar column. The wallet panel that used to do this
       on this screen (reward-programs [gend_wallet] unwrap script) was removed with the other top tabs (2026-10-28). */
    (function () {
        var screen = document.querySelector('.gend-contracts-tabbed');
        if (!screen) return;
        function forceWidth() {
            var node = screen.parentElement, depth = 0;
            while (node && node !== document.body && depth < 30) {
                node.style.setProperty('max-width', 'none', 'important');
                node.style.setProperty('width', '100%', 'important');
                if (/youzify-(right|left)-sidebar-layout/.test(node.className)) {
                    node.style.setProperty('display', 'block', 'important');
                    node.style.setProperty('grid-template-columns', '1fr', 'important');
                    node.style.setProperty('gap', '0', 'important');
                }
                Array.prototype.forEach.call(node.children, function (c) {
                    if (c === screen || (c.contains && c.contains(screen))) return;
                    if (c.classList && (c.classList.contains('youzify-sidebar-column') || c.classList.contains('youzify-profile-sidebar') || c.classList.contains('yz-sidebar-column') || c.classList.contains('youzify-widgets-area') || c.id === 'secondary')) {
                        c.style.setProperty('display', 'none', 'important');
                    }
                });
                node = node.parentElement; depth++;
            }
        }
        forceWidth();
        setTimeout(forceWidth, 300);
        window.addEventListener('load', forceWidth);
    }());
    </script>
    <?php
}

function gend_society_wallet_profile_screen_content() {
    // Only show if it is the current user's profile
    if ( ! bp_is_my_profile() ) {
        echo '<p>' . esc_html__( 'This wallet is private.', 'gend-society' ) . '</p>';
        return;
    }

    // Force full width and hide sidebar for the wallet tab.
    // Scoped to .member-wallet body class which BP adds automatically for this component slug.
    echo '<style>
        /* ── Wallet tab: hide sidebar, make main column full width ───────── */
        /* The actual two-column constraint is on .youzify-right-sidebar-layout
           (display:grid; grid-template-columns: calc(72% - 35px) 28%). Without
           collapsing that grid first, the .youzify-main-column width:100% below
           is just 100% of its 72% grid cell, not the row. */
        .member-wallet .youzify-right-sidebar-layout,
        .member-wallet .youzify-left-sidebar-layout {
            display: block !important;
            grid-template-columns: 1fr !important;
            grid-gap: 0 !important;
        }
        .member-wallet .youzify-sidebar-column,
        .member-wallet .youzify-sidebar,
        .member-wallet .yz-sidebar-column,
        .member-wallet .youzify-profile-sidebar,
        .member-wallet #secondary {
            display: none !important;
        }
        .member-wallet .youzify-page-main-content {
            max-width: none !important;
            width: 100% !important;
        }

        .member-wallet .youzify-main-column,
        .member-wallet .youzify-content,
        .member-wallet .yz-main-column,
        .member-wallet #primary {
            width: 100% !important;
            flex: 0 0 100% !important;
            max-width: 100% !important;
            border: none !important;
            background: transparent !important;
            padding: 0 !important;
            margin: 0 !important;
            box-shadow: none !important;
        }

        /* Strip every Youzify wrapper so the wallet shortcode renders edge-to-edge */
        .member-wallet .youzify-main-column-inner,
        .member-wallet .youzify-widget,
        .member-wallet .yz-widget,
        .member-wallet .youzify-widget-head,
        .member-wallet .youzify-widget-content,
        .member-wallet .youzify-inner-content,
        .member-wallet .youzify-page-main-content,
        .member-wallet .youzify-profile-main-content {
            width: 100% !important;
            max-width: 100% !important;
            padding: 0 !important;
            margin: 0 !important;
            border: none !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            background: transparent !important;
            overflow: visible !important;
        }

        /* Hide the Youzify/BP injected page title above the content */
        .member-wallet .youzify-page-title,
        .member-wallet .bp-page-title,
        .member-wallet .entry-title { display: none !important; }

        /* ── Strip the entire Youzify member-profile shell so the wallet tab is a
              standalone dashboard: cover photo, avatar header, and profile nav are
              siblings of the content (not ancestors), so the shortcode JS cannot
              reach them — kill them here. */
        .member-wallet #youzify-profile-header,
        .member-wallet .youzify-profile-header,
        .member-wallet #youzify-header,
        .member-wallet .youzify-header,
        .member-wallet .yz-header,
        .member-wallet #item-header,
        .member-wallet #item-header-cover-image,
        .member-wallet .youzify-header-cover,
        .member-wallet .youzify-cover-image,
        .member-wallet .youzify-cover-content,
        .member-wallet .youzify-cover-area,
        .member-wallet #youzify-profile-navmenu,
        .member-wallet .youzify-profile-navmenu,
        .member-wallet .youzify-navbar,
        .member-wallet .youzify-header-nav,
        .member-wallet #object-nav,
        .member-wallet #item-nav { display: none !important; }

        /* Drop the Youzify shell background/padding on this tab too. */
        .member-wallet #youzify,
        .member-wallet #youzify-bp,
        .member-wallet .youzify,
        .member-wallet .youzify-content {
            background: transparent !important;
            box-shadow: none !important;
            border: 0 !important;
            padding: 0 !important;
            margin: 0 !important;
        }

        /* gend_wallet shortcode outer wrapper */
        .gend-wallet {
            width: 100% !important;
            max-width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            box-sizing: border-box !important;
        }
    </style>';
    
    // Direct CSS injection as a fallback to ensure styling is applied even if enqueue fails
    $gs_wallet_css     = WP_PLUGIN_DIR . '/reward-programs/assets/frontend-wallet.css';
    $gs_wallet_css_ver = GEND_SOCIETY_VERSION . '.' . ( file_exists( $gs_wallet_css ) ? filemtime( $gs_wallet_css ) : '0' );
    $css_url = add_query_arg( 'ver', $gs_wallet_css_ver, plugins_url( 'reward-programs/assets/frontend-wallet.css' ) );
    echo '<link rel="stylesheet" id="gend-wallet-frontend-profile-css" href="' . esc_url( $css_url ) . '" type="text/css" media="all" />';
    
    // The store my-account wallet uses the gend_wallet shortcode.
    // Sometimes plugins inject nested shortcodes (like elementor-template) into its filters.
    // We will render it and parse any nested shortcodes (fixing typographical quotes if present).
    $wallet_content = do_shortcode( '[gend_wallet]' );
    
    // If it's still blank, try to see if mycred is initialized
    if ( empty( trim( $wallet_content ) ) ) {
        if ( ! function_exists( 'mycred_get_types' ) ) {
            $wallet_content = '<p>Error: myCred is not active.</p>';
        } else {
            $wallet_content = '<p>Error: Wallet content is empty. Check if point types are configured.</p>';
        }
    }

    $wallet_content = str_replace( ['”', '“', '″'], '"', $wallet_content );

    echo do_shortcode( $wallet_content );

    // Guarantee the .member-wallet body class is present so the CSS above applies,
    // even if a theme/Youzify body_class path drops it. This screen only renders on
    // the wallet tab, so adding the class here is correctly scoped.
    echo '<script>(function(){var b=document.body;if(b){b.classList.add("member-wallet","gend-wallet-fullbleed");}})();</script>';
}

// Make the .member-wallet body class authoritative server-side for the wallet tab.
add_filter( 'body_class', 'gend_society_wallet_body_class' );
function gend_society_wallet_body_class( $classes ) {
    if ( function_exists( 'bp_is_user' ) && bp_is_user()
         && function_exists( 'bp_current_component' ) && bp_current_component() === 'member-wallet' ) {
        $classes[] = 'member-wallet';
        $classes[] = 'gend-wallet-fullbleed';
    }
    return $classes;
}

// ─── Member Profile Groups Page — Tabbed Interface ───────────────────────────
//
// Wraps the standard BP groups list in a two-tab layout:
//   Tab 1 "Groups"   → existing groups-loop content (unchanged)
//   Tab 2 "Projects" → psoo_project_manager_groups shortcode (PM dashboard)
//
// Hooks: bp_before_member_groups_content / bp_after_member_groups_content
// (defined in bp-legacy members/single/groups.php, case 'my-groups').

add_action( 'bp_before_member_groups_content', 'gend_society_member_groups_tabs_open', 1 );
add_action( 'bp_after_member_groups_content',  'gend_society_member_groups_tabs_close', 99 );

/**
 * Render one page of a member's BP activity as glass cards. Used by the
 * App Projects → Activity panel (initial server render) and by the
 * gs_profile_activity_page admin-ajax handler (Load More). Returns the
 * number of items rendered.
 */
function gend_society_render_profile_activity_items( $user_id, $page = 1, $per_page = 20 ) {
    if ( ! function_exists( 'bp_has_activities' ) ) {
        return 0;
    }
    $count = 0;
    if ( bp_has_activities( array(
        'user_id'     => (int) $user_id,
        'per_page'    => (int) $per_page,
        'page'        => (int) $page,
        'show_hidden' => get_current_user_id() === (int) $user_id,
    ) ) ) {
        while ( bp_activities() ) {
            bp_the_activity();
            $count++;
            ?>
            <div class="gs-act-item">
                <div class="gs-act-avatar">
                    <a href="<?php bp_activity_user_link(); ?>"><?php bp_activity_avatar( 'type=thumb&width=44&height=44' ); ?></a>
                </div>
                <div class="gs-act-body">
                    <div class="gs-act-action"><?php bp_activity_action(); ?></div>
                    <?php if ( function_exists( 'bp_activity_has_content' ) && bp_activity_has_content() ) : ?>
                        <div class="gs-act-content"><?php bp_activity_content_body(); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php
        }
    }
    return $count;
}

/**
 * Load More for the native profile activity feed. Public activity is
 * viewable by anyone (nopriv included); hidden activity only for the
 * member themselves (show_hidden gate inside the renderer).
 */
function gend_society_profile_activity_page_ajax() {
    check_ajax_referer( 'gs_profile_activity', 'nonce' );
    $user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
    $page    = isset( $_POST['page'] ) ? max( 1, absint( $_POST['page'] ) ) : 1;
    if ( ! $user_id ) {
        wp_send_json_error();
    }
    ob_start();
    $count = gend_society_render_profile_activity_items( $user_id, $page, 20 );
    wp_send_json_success( array(
        'html'  => ob_get_clean(),
        'count' => $count,
        'more'  => $count >= 20,
    ) );
}
add_action( 'wp_ajax_gend_society_profile_activity_page', 'gend_society_profile_activity_page_ajax' );
add_action( 'wp_ajax_nopriv_gend_society_profile_activity_page', 'gend_society_profile_activity_page_ajax' );

function gend_society_member_groups_tabs_open() {
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() ) {
        return;
    }

    // Memberships tab is only meaningful on the viewer's OWN profile —
    // gdc_render_account_memberships_endpoint() reads wu_get_current_customer()
    // (the logged-in user), not the displayed user, so showing it on others'
    // profiles would leak the viewer's own memberships across pages.
    $gs_show_memberships = function_exists( 'bp_is_my_profile' ) && bp_is_my_profile()
        && function_exists( 'gdc_render_account_memberships_endpoint' );
    ?>
    <style id="gs-member-groups-tabs-css">
    /* ── Member profile groups tab interface ─────────────────────────────── */
    .gs-member-groups-wrap { width: 100%; }

    .gs-member-groups-tabs {
        display: flex;
        gap: 12px;
        margin-bottom: 24px;
        border-bottom: 1px solid rgba(255,255,255,0.1);
        padding-bottom: 0;
    }
    .gs-member-groups-tab {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 12px 18px;
        background: transparent;
        border: none;
        border-bottom: 2px solid transparent;
        color: #64748b;
        font-family: "Inter", sans-serif;
        font-size: 0.78rem;
        font-weight: 700;
        letter-spacing: 1.5px;
        text-transform: uppercase;
        cursor: pointer;
        transition: color 0.2s, border-color 0.2s;
        margin-bottom: -1px;
    }
    .gs-member-groups-tab:hover {
        color: rgba(255,255,255,0.85);
    }
    .gs-member-groups-tab.is-active {
        color: #b608c9;
        border-bottom-color: #b608c9;
    }
    a.gs-member-groups-tab { text-decoration: none !important; }

    /* ── Mobile: one unified pill menu, every tab visible ─────────────────
       The desktop underline strip overflows a phone (clipped after the 2nd
       tab). On ≤720px it becomes the same glass pill tray as the rest of
       the profile — two enclosed buttons per row, wrapping so Memberships /
       Groups / My Projects / Activity / Invitations are ALL visible. The
       BP subnav row (Memberships / Invitations links) duplicates this tray,
       so its nav items are hidden here; the Order By filter stays. */
    @media (max-width: 720px) {
        .gs-member-groups-tabs {
            flex-wrap: wrap;
            gap: 8px;
            border-bottom: 0;
            padding: 10px;
            margin-bottom: 18px;
            background: rgba(0,0,0,0.45);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 16px;
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }
        .gs-member-groups-tab {
            flex: 1 1 calc(50% - 4px);
            min-width: calc(50% - 4px);
            justify-content: center;
            margin-bottom: 0;
            padding: 11px 8px;
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 999px;
            background: rgba(255,255,255,0.035);
            color: #94a3b8;
            font-size: 0.64rem;
            letter-spacing: 0.7px;
            white-space: nowrap;
            transition: background 0.25s ease, border-color 0.25s ease,
                        color 0.25s ease, box-shadow 0.25s ease;
        }
        .gs-member-groups-tab:active { transform: scale(0.97); }
        .gs-member-groups-tab.is-active {
            background: rgba(182,8,201,0.14);
            border-color: rgba(182,8,201,0.5);
            border-bottom-color: rgba(182,8,201,0.5);
            color: #fff;
            box-shadow:
                0 0 16px rgba(182,8,201,0.22),
                inset 0 0 12px rgba(182,8,201,0.08);
        }
        /* The BP subnav bar duplicates this tray (its nav links moved into
           the pills above), and with only the Order By filter left it read
           as a stray dropdown — remove the entire bar on phones. */
        body.groups.my-groups #subnav.item-list-tabs { display: none !important; }

    }

    /* Board tabs promoted into the top row (owner 2026-12-01): the board's own row is hidden. */
    .gs-member-groups-wrap.gs-pm-promoted .gs-member-groups-panel[data-gs-panel="projects"] nav.psoo-pm-tabs,
    .gs-member-groups-wrap.gs-pm-promoted .gs-member-groups-panel[data-gs-panel="projects"] .gs-pm-menu-toggle { display: none !important; }
    .gs-member-groups-tab.gs-pm-top-tab .gs-tab-icon .dashicons { width: 18px; height: 18px; font-size: 18px; line-height: 1; }

    /* ── My Projects: collapsible PM dashboard menu on phones ─────────────
       The PM dashboard nav (nav.psoo-pm-tabs — Consult / Developers /
       Proposals / Projects / My Tasks / …) stacks ~350px of buttons on a
       phone. It collapses behind a single open/close toggle showing the
       active section; opening reveals the full menu as a glass tray and
       picking an item closes it again. Desktop keeps the full tab row. */
    .gs-pm-menu-toggle { display: none; }
    @media (max-width: 720px) {
        .gs-member-groups-panel[data-gs-panel="projects"] .gs-pm-menu-toggle {
            display: flex;
            width: 100%;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 13px 16px;
            margin: 0 0 12px;
            background: rgba(0,0,0,0.45);
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 14px;
            color: #fff;
            font-family: "Inter", sans-serif;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            cursor: pointer;
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }
        .gs-member-groups-panel[data-gs-panel="projects"] .gs-pm-menu-toggle .gs-pm-menu-caret {
            transition: transform 0.25s ease;
            font-size: 0.8rem;
        }
        .gs-member-groups-panel[data-gs-panel="projects"] .gs-pm-menu-toggle.is-open .gs-pm-menu-caret {
            transform: rotate(180deg);
        }
        .gs-member-groups-panel[data-gs-panel="projects"] nav.psoo-pm-tabs {
            display: none !important;
        }
        .gs-member-groups-panel[data-gs-panel="projects"] nav.psoo-pm-tabs.gs-pm-menu-open {
            display: flex !important;
            flex-direction: column !important;
            gap: 8px !important;
            padding: 10px !important;
            margin: 0 0 14px !important;
            background: rgba(0,0,0,0.45) !important;
            border: 1px solid rgba(255,255,255,0.1) !important;
            border-radius: 16px !important;
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }
        .gs-member-groups-panel[data-gs-panel="projects"] nav.psoo-pm-tabs.gs-pm-menu-open .psoo-pm-tab {
            width: 100% !important;
            justify-content: flex-start !important;
            padding: 11px 14px !important;
            border: 1px solid rgba(255,255,255,0.12) !important;
            border-radius: 999px !important;
            background: rgba(255,255,255,0.035) !important;
            color: #94a3b8 !important;
            font-size: 0.68rem !important;
            font-weight: 800 !important;
            letter-spacing: 0.7px !important;
            text-transform: uppercase !important;
        }
        .gs-member-groups-panel[data-gs-panel="projects"] nav.psoo-pm-tabs.gs-pm-menu-open .psoo-pm-tab--active {
            background: rgba(182,8,201,0.14) !important;
            border-color: rgba(182,8,201,0.5) !important;
            color: #fff !important;
            box-shadow:
                0 0 16px rgba(182,8,201,0.22),
                inset 0 0 12px rgba(182,8,201,0.08) !important;
        }
    }

    /* Memberships panel on stacked (single-column) widths — the component
       collapses to one column at ≤960px and pins the Launch App image CTA
       ABOVE the list via order:-1. Flip that: list first, launch button
       below. A JS mover (gsFixMembershipOrder below) also reorders the DOM
       itself so no cascade/breakpoint quirk can override this. */
    @media (max-width: 960px) {
        .gs-member-groups-panel[data-gs-panel="memberships"] .gdc-memberships-layout {
            display: flex !important;
            flex-direction: column !important;
        }
        .gs-member-groups-panel[data-gs-panel="memberships"] .gdc-memberships-main {
            order: 1 !important;
            width: 100% !important;
            max-width: 100% !important;
        }
        .gs-member-groups-panel[data-gs-panel="memberships"] .gdc-memberships-sidebar {
            order: 2 !important;
            width: 100% !important;
            max-width: 100% !important;
            margin-top: 16px !important;
            position: static !important;
        }
        /* The component fades these in with a load-time entrance animation
           that STARTS at opacity 0 — if the animation does not run (e.g.
           content arrived via the PJAX swap), they stay invisible. On
           stacked widths, guarantee visibility instead of the flourish. */
        .gs-member-groups-panel[data-gs-panel="memberships"] .gdc-launch-cta,
        .gs-member-groups-panel[data-gs-panel="memberships"] .gdc-memberships-banner,
        .gs-member-groups-panel[data-gs-panel="memberships"] .gdc-mig-slim,
        .gs-member-groups-panel[data-gs-panel="memberships"] .shop_table,
        .gs-member-groups-panel[data-gs-panel="memberships"] .shop_table tbody tr {
            opacity: 1 !important;
            animation: none !important;
        }
    }

    /* ── Futuristic icon chip on each tab ─────────────────────────────────
       Matches the primary-nav + subnav chip style: glass plate, currentColor
       SVG with glow, magenta-glow on active, blue lift on hover. Each chip
       powers on with a stagger using --gs-tab-i. */
    .gs-tab-icon {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
        border-radius: 8px;
        background: rgba(255,255,255,0.025);
        border: 1px solid rgba(255,255,255,0.09);
        color: currentColor;
        flex-shrink: 0;
        transition:
            color 0.25s ease,
            background 0.25s ease,
            border-color 0.25s ease,
            transform 0.25s cubic-bezier(0.22,1,0.36,1),
            box-shadow 0.25s ease;
        opacity: 0;
        transform: scale(0.5) rotate(-10deg);
        animation: gsTabIconPower 0.5s cubic-bezier(0.34,1.56,0.64,1) forwards;
        animation-delay: calc(0.15s + var(--gs-tab-i, 0) * 0.07s);
    }
    .gs-tab-icon svg {
        width: 14px;
        height: 14px;
        display: block;
        filter: drop-shadow(0 0 4px currentColor);
        opacity: 0.92;
    }
    @keyframes gsTabIconPower {
        to { opacity: 1; transform: none; }
    }
    /* Scan-line sweep on power-on */
    .gs-tab-icon::before {
        content: "";
        position: absolute;
        inset: 0;
        border-radius: inherit;
        background: linear-gradient(115deg,
            transparent 0%,
            transparent 35%,
            rgba(137,194,224,0.35) 50%,
            transparent 65%,
            transparent 100%);
        background-size: 220% 100%;
        background-position: 220% 0;
        pointer-events: none;
        opacity: 0;
        animation: gsTabIconScan 0.9s ease-out forwards;
        animation-delay: calc(0.35s + var(--gs-tab-i, 0) * 0.07s);
    }
    @keyframes gsTabIconScan {
        0%   { opacity: 0;   background-position:  220% 0; }
        20%  { opacity: 0.85; }
        100% { opacity: 0;   background-position: -120% 0; }
    }
    /* Hover lift — blue */
    .gs-member-groups-tab:hover .gs-tab-icon {
        color: #89C2E0;
        border-color: rgba(137,194,224,0.45);
        background: rgba(137,194,224,0.08);
        transform: translateY(-1px);
        box-shadow: 0 0 12px rgba(137,194,224,0.22);
    }
    /* Active — magenta glow + beacon */
    .gs-member-groups-tab.is-active .gs-tab-icon {
        color: #b608c9;
        background: rgba(182,8,201,0.12);
        border-color: rgba(182,8,201,0.45);
        box-shadow:
            0 0 16px rgba(182,8,201,0.32),
            inset 0 0 6px rgba(182,8,201,0.20);
    }
    .gs-member-groups-tab.is-active .gs-tab-icon::after {
        content: "";
        position: absolute;
        top: 3px;
        right: 3px;
        width: 4px;
        height: 4px;
        border-radius: 50%;
        background: #b608c9;
        box-shadow: 0 0 6px #b608c9;
        animation: gsTabBeacon 1.6s ease-in-out infinite;
    }
    @keyframes gsTabBeacon {
        0%, 100% { opacity: 0.35; transform: scale(0.8); }
        50%      { opacity: 1;    transform: scale(1.15); }
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-tab-icon,
        .gs-tab-icon::before,
        .gs-tab-icon::after {
            animation: none !important;
            opacity: 1 !important;
            transform: none !important;
        }
    }

    /* Activity panel — native glass-card feed (the old iframe embed was
       slow and leaked the backend header chrome). */
    .gs-profile-activity__list { display: flex; flex-direction: column; gap: 12px; }
    .gs-act-frame-shell {
        position: relative; overflow: hidden;
        border-radius: 22px; border: 1px solid rgba(255,255,255,.09);
        background: radial-gradient(600px 300px at 0% 0%, rgba(182,8,201,.10), transparent 70%), radial-gradient(520px 280px at 100% 100%, rgba(0,210,255,.07), transparent 70%), rgba(7,9,14,.72);
        box-shadow: 0 30px 80px -40px rgba(0,0,0,.8);
    }
    .gs-act-frame {
        width: 100%; border: 0; display: block;
        height: calc(100vh - var(--gs-header-h, 64px) - 96px);
        height: calc(100dvh - var(--gs-header-h, 64px) - 96px);
        min-height: 520px; max-height: 1400px;
        background: transparent;
        opacity: 0; transition: opacity .35s ease;
    }
    .gs-act-frame.is-ready { opacity: 1; }
    .gs-act-frame-loading {
        position: absolute; inset: 0; z-index: 1;
        display: flex; align-items: center; gap: 10px; justify-content: center;
        color: #94a3b8; font-size: 0.9rem;
    }
    @media (max-width: 720px) {
        .gs-act-frame-shell { border-radius: 16px; }
        .gs-act-frame { height: calc(100dvh - var(--gs-header-h, 56px) - 70px); min-height: 440px; }
    }
    .gs-act-frame-loading[hidden] { display: none; }
    .gs-act-frame-spinner {
        width: 18px; height: 18px; border-radius: 50%;
        border: 2px solid rgba(110,193,228,.25); border-top-color: #6ec1e4;
        animation: gsActFrameSpin .8s linear infinite;
    }
    @keyframes gsActFrameSpin { to { transform: rotate(360deg); } }
    .gs-act-item {
        display: flex; gap: 12px;
        padding: 14px 16px;
        background: rgba(11,14,20,0.5);
        border: 1px solid rgba(255,255,255,0.08);
        border-radius: 14px;
    }
    .gs-act-avatar img { width: 44px; height: 44px; border-radius: 12px; display: block; }
    .gs-act-body { flex: 1 1 auto; min-width: 0; }
    .gs-act-action { color: #cbd5e1; font-size: 0.86rem; line-height: 1.5; }
    .gs-act-action a { color: #89C2E0 !important; font-weight: 600; text-decoration: none !important; }
    .gs-act-action .time-since,
    .gs-act-action .activity-time-since { display: block; color: #64748b; font-size: 0.72rem; margin-top: 2px; }
    .gs-act-content {
        margin-top: 8px; color: #e2e8f0;
        font-size: 0.9rem; line-height: 1.55;
        overflow-wrap: anywhere;
    }
    .gs-act-content img, .gs-act-content video, .gs-act-content iframe {
        max-width: 100% !important; height: auto; border-radius: 10px;
    }
    .gs-act-empty { color: #94a3b8; padding: 18px; text-align: center; }
    .gs-act-more {
        display: block; width: 100%;
        margin-top: 14px; padding: 12px;
        border-radius: 999px;
        background: rgba(255,255,255,0.04);
        border: 1px solid rgba(255,255,255,0.14);
        color: #e2e8f0;
        font-size: 0.7rem; font-weight: 800; letter-spacing: 0.8px;
        text-transform: uppercase; cursor: pointer;
        transition: background 0.2s ease, border-color 0.2s ease;
    }
    .gs-act-more:hover { background: rgba(182,8,201,0.14); border-color: rgba(182,8,201,0.45); }
    .gs-act-more[hidden] { display: none; }
    .gs-act-more[disabled] { opacity: 0.5; cursor: wait; }
    .gs-member-groups-panel[data-gs-panel="activity"].is-active {
        padding: 0;
    }

    /* ── Pending hub invitations (top of the Hubs panel) ─────────────── */
    .gs-hub-invites {
        margin: 0 0 22px;
        padding: 16px;
        background: rgba(182,8,201,0.06);
        border: 1px solid rgba(182,8,201,0.3);
        border-radius: 16px;
    }
    .gs-hub-invites__head { display: flex; align-items: center; gap: 10px; margin: 0 0 12px; }
    .gs-hub-invites__head h3 { margin: 0; color: #fff; font-size: 1rem; font-weight: 800; letter-spacing: 0.5px; }
    .gs-hub-invites__pill {
        background: rgba(182,8,201,0.16);
        border: 1px solid rgba(182,8,201,0.4);
        color: #e879ff;
        font-size: 0.66rem; font-weight: 800; letter-spacing: 1px;
        text-transform: uppercase;
        padding: 4px 10px; border-radius: 999px;
    }
    .gs-hub-invite-card {
        display: flex; align-items: center; gap: 12px;
        padding: 12px 14px; margin-bottom: 10px;
        background: rgba(11,14,20,0.5);
        border: 1px solid rgba(255,255,255,0.08);
        border-radius: 12px;
    }
    .gs-hub-invite-card:last-child { margin-bottom: 0; }
    .gs-hub-invite-card__avatar img { width: 46px; height: 46px; border-radius: 12px; display: block; }
    .gs-hub-invite-card__meta { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
    .gs-hub-invite-card__meta a { color: #fff !important; font-weight: 700; text-decoration: none !important; }
    .gs-hub-invite-card__meta span { color: #94a3b8; font-size: 0.78rem; }
    .gs-hub-invite-card__actions { display: flex; gap: 8px; flex: 0 0 auto; }
    .gs-hub-invite-accept, .gs-hub-invite-reject {
        padding: 9px 16px; border-radius: 999px;
        font-size: 0.68rem; font-weight: 800; letter-spacing: 0.6px;
        text-transform: uppercase; text-decoration: none !important;
        transition: background 0.2s ease, box-shadow 0.2s ease;
    }
    .gs-hub-invite-accept { background: rgba(0,255,136,0.14); border: 1px solid rgba(0,255,136,0.45); color: #00ff88 !important; }
    .gs-hub-invite-accept:hover { background: rgba(0,255,136,0.24); box-shadow: 0 0 14px rgba(0,255,136,0.25); }
    .gs-hub-invite-reject { background: rgba(255,99,99,0.12); border: 1px solid rgba(255,99,99,0.4); color: #ff8a8a !important; }
    .gs-hub-invite-reject:hover { background: rgba(255,99,99,0.22); box-shadow: 0 0 14px rgba(255,99,99,0.2); }
    @media (max-width: 600px) {
        .gs-hub-invite-card { flex-wrap: wrap; }
        .gs-hub-invite-card__actions { flex: 1 1 100%; }
        .gs-hub-invite-accept, .gs-hub-invite-reject { flex: 1; text-align: center; }
    }

    .gs-member-groups-panel { display: none; }
    .gs-member-groups-panel.is-active { display: block; }

    /* ── Groups page: full-width main column, hide right sidebar ──────────────
       Confirmed DOM ancestor chain from browser console:
         #youzify > #youzify-bp.youzify > .youzify-content
           > <main>.youzify-page-main-content
             > .youzify-right-sidebar-layout         (display:grid 72%/28%)
               > .youzify-main-column.grid-column    (our wrap parent)

       All overrides are scoped to body.my-groups so other profile tabs
       (Portfolio, Connections, Activity, etc.) keep their normal layout.
       The .youzify-sidebar bare selector is intentionally NOT used — it's
       too broad and was blanking unrelated widgets. */
    body.my-groups .youzify-right-sidebar-layout,
    body.my-groups .youzify-left-sidebar-layout {
        display: block !important;
        grid-template-columns: 1fr !important;
        grid-gap: 0 !important;
    }
    body.my-groups .youzify-main-column,
    body.my-groups .youzify-main-column.grid-column {
        width: 100% !important;
        max-width: none !important;
        flex: 0 0 100% !important;
    }
    body.my-groups .gs-member-groups-wrap,
    body.my-groups .youzify-page-main-content,
    body.my-groups .youzify-content {
        max-width: none !important;
        width: 100% !important;
    }
    body.my-groups .youzify-profile-sidebar,
    body.my-groups .youzify-sidebar-column,
    body.my-groups .yz-sidebar-column {
        display: none !important;
    }

    /* ── Memberships panel: undo Youzify's .youzify table { background:#fff }
       and tbody{ text-align:center; color:#7c838a } overrides so the dark-
       glass .gdc-membership-card styling can show through. ── */
    .gs-member-groups-panel[data-gs-panel="memberships"] table,
    .gs-member-groups-panel[data-gs-panel="memberships"] table thead,
    .gs-member-groups-panel[data-gs-panel="memberships"] table tbody,
    .gs-member-groups-panel[data-gs-panel="memberships"] table tfoot,
    .gs-member-groups-panel[data-gs-panel="memberships"] table tbody tr,
    .gs-member-groups-panel[data-gs-panel="memberships"] table tbody td,
    .gs-member-groups-panel[data-gs-panel="memberships"] table thead tr,
    .gs-member-groups-panel[data-gs-panel="memberships"] table thead tr th,
    .gs-member-groups-panel[data-gs-panel="memberships"] table tfoot tr,
    .gs-member-groups-panel[data-gs-panel="memberships"] table tfoot tr th {
        background-color: transparent !important;
        background: transparent !important;
        border: none !important;
        text-align: inherit !important;
        color: inherit !important;
    }
    .gs-member-groups-panel[data-gs-panel="memberships"] table tbody td {
        padding: 0 !important;
    }

    /* ── Groups panel: dark-theme styling for the BP groups loop. The
       member-profile-header.php styles target body.youzify-profile, which
       this install doesn't add — so we restyle here, scoped to our panel. ── */
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] #groups-list,
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list {
        list-style: none !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list > li {
        list-style: none !important;
        background: rgba(255,255,255,0.03) !important;
        border: 1px solid rgba(255,255,255,0.08) !important;
        border-radius: 12px !important;
        padding: 16px 20px !important;
        margin: 0 0 12px 0 !important;
        display: flex !important;
        align-items: center !important;
        gap: 16px !important;
        color: #e2e8f0 !important;
    }
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list > li::marker {
        content: '' !important;
    }
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list > li:hover {
        background: rgba(255,255,255,0.05) !important;
        border-color: rgba(137,194,224,0.3) !important;
    }
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list .item-avatar img {
        width: 56px !important;
        height: 56px !important;
        border-radius: 12px !important;
        object-fit: cover !important;
    }
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list .item {
        flex: 1 1 auto !important;
        min-width: 0 !important;
    }
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list .item-title,
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list .item-title a {
        color: #f8fafc !important;
        font-weight: 600 !important;
        font-size: 1rem !important;
        text-decoration: none !important;
    }
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list .item-meta,
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list .item-desc,
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] ul.item-list .item .meta {
        color: #94a3b8 !important;
        font-size: 0.85rem !important;
    }
    :is(.gs-member-groups-panel, .gs-ms-joined)[data-gs-panel="groups"] .pagination {
        color: #cbd5e1 !important;
        padding: 12px 0 !important;
    }
    /* ── Top tabs styled like the Contracts top tabs (.gci-tab): centred glass pills (desktop + tablet) ── */
    @media (min-width: 721px) {
        .gs-member-groups-tabs { justify-content: center; gap: 12px; border-bottom: 0; margin-bottom: 30px; padding: 30px 2px 4px; flex-wrap: wrap; }
        .gs-member-groups-tab {
            position: relative; overflow: hidden; margin-bottom: 0;
            background: linear-gradient(160deg, rgba(255,255,255,.05), rgba(255,255,255,.015));
            -webkit-backdrop-filter: blur(12px) saturate(1.3); backdrop-filter: blur(12px) saturate(1.3);
            border: 1px solid rgba(255,255,255,.12); border-radius: 14px; padding: 11px 22px;
            color: #94a3b8; font-size: .74rem; font-weight: 800; letter-spacing: 1.4px;
            transition: color .25s, border-color .25s, box-shadow .25s, transform .25s;
        }
        .gs-member-groups-tab:hover { color: #fff; transform: translateY(-2px); }
        .gs-member-groups-tab.is-active {
            color: #fff; border-color: rgba(0,210,255,.5);
            box-shadow: 0 14px 32px -16px rgba(0,210,255,.55), inset 0 0 0 1px rgba(0,210,255,.2);
        }
        .gs-member-groups-tab.is-active::before {
            content: ""; position: absolute; left: 0; right: 0; top: 0; height: 2px;
            background: linear-gradient(90deg, transparent, #00d2ff, transparent);
        }
    }
    /* The BP subnav row (Memberships / Invitations / Order By) is gone: Memberships → Joined / Invitations replace it. */
    #subnav.item-list-tabs { display: none !important; }

    /* ── Memberships → Owned / Joined / Invitations ── */
    .gs-ms-tabs { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin: 0 0 22px; }
    .gs-ms-tab {
        display: inline-flex; align-items: center; gap: 8px; padding: 9px 18px; border-radius: 999px; cursor: pointer;
        border: 1px solid rgba(255,255,255,.1); background: rgba(255,255,255,.03); color: #94a3b8;
        font: 800 .7rem/1 "Inter", sans-serif; letter-spacing: 1.3px; text-transform: uppercase;
        transition: color .2s, border-color .2s, background .2s;
    }
    .gs-ms-tab svg { width: 15px; height: 15px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
    .gs-ms-tab:hover { color: #fff; }
    .gs-ms-tab.is-active { color: #fff; border-color: rgba(182,8,201,.55); background: rgba(182,8,201,.14); box-shadow: 0 10px 24px -14px rgba(182,8,201,.7); }
    .gs-ms-count { min-width: 18px; height: 18px; padding: 0 5px; border-radius: 999px; display: inline-grid; place-items: center; background: #e11d48; color: #fff; font-size: .66rem; letter-spacing: 0; }
    .gs-ms-panel { display: none; }
    .gs-ms-panel.is-active { display: block; animation: gciFade .4s cubic-bezier(.16,1,.3,1); }
    /* strip + Joined / Invitations live inside the membership-list column (moved there by the script after the groups panel) */
    .gdc-memberships-main > .gs-ms-tabs { justify-content: flex-start; margin: 0 0 18px; }
    .gs-ms-shell { display: block; }
    .gs-ms-empty { display: grid; justify-items: center; gap: 8px; }
    .gs-ms-empty strong { color: #fff; font-size: 1rem; }
    .gs-ms-empty__ico { display: grid; place-items: center; width: 52px; height: 52px; border-radius: 16px; color: #f0abfc; background: rgba(182,8,201,.12); border: 1px solid rgba(182,8,201,.35); }
    .gs-ms-empty__ico svg { width: 24px; height: 24px; }
    .gs-ms-empty { padding: 40px 24px; text-align: center; border-radius: 18px; color: #94a3b8; border: 1px dashed rgba(255,255,255,.12); background: rgba(255,255,255,.02); }
    @keyframes gciFade { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
    </style>

    <div class="gs-member-groups-wrap">

        <?php
        // Sub-tab order: My Projects (default active on own profile),
        // Memberships, Hubs (the BP groups list), Activity. Visitors on
        // someone else's profile default to Hubs — the My Projects PM
        // dashboard and Memberships are own-profile surfaces.
        // The Hubs tab was removed (2026-10-16): My Projects is the default for everyone. The Hubs panel below stays
        // in the markup (hidden) because the page's BuddyPress groups loop renders into it.
        $gs_default_panel = 'projects';
        // Memberships opens first on your own Apps page (owner 2026-11-14). Links into the project board (?tab=<board
        // tab>, ?pm_group=) still open My Projects; ?tab=invites / sequences are switched by the script further down.
        $gs_req_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( $gs_show_memberships && empty( $_GET['pm_group'] ) && ( '' === $gs_req_tab || in_array( $gs_req_tab, array( 'invites', 'sequences', 'gs-connections' ), true ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $gs_default_panel = 'memberships';
        }
        ?>
        <div class="gs-member-groups-tabs" role="tablist">
            <?php // Order (owner 2026-11-14): Memberships · Activity · My Projects (last). Memberships is the default panel on your own profile. ?>
            <?php if ( $gs_show_memberships ) : ?>
            <button type="button"
                    class="gs-member-groups-tab<?php echo 'memberships' === $gs_default_panel ? ' is-active' : ''; ?>"
                    data-gs-panel="memberships"
                    role="tab"
                    aria-selected="<?php echo 'memberships' === $gs_default_panel ? 'true' : 'false'; ?>">
                <span class="gs-tab-icon" aria-hidden="true"><?php echo function_exists('gend_society_get_profile_nav_icon') ? gend_society_get_profile_nav_icon('memberships') : ''; ?></span>
                <span class="gs-tab-label"><?php esc_html_e( 'Memberships', 'gend-society' ); ?></span>
            </button>
            <?php endif; ?>
            <button type="button"
                    class="gs-member-groups-tab"
                    data-gs-panel="activity"
                    role="tab"
                    aria-selected="false">
                <span class="gs-tab-icon" aria-hidden="true"><?php echo function_exists('gend_society_get_profile_nav_icon') ? gend_society_get_profile_nav_icon('overview') : ''; ?></span>
                <span class="gs-tab-label"><?php esc_html_e( 'Activity', 'gend-society' ); ?></span>
            </button>
            <?php
            // AI Assist tab removed (owner 2026-11-14). My Connections moved to Overview (owner 2026-11-14).
            $gs_top_extra = function_exists( 'bp_is_my_profile' ) && bp_is_my_profile();
            // My Projects, last; its badge = the count the top Apps tab used to carry: owned app memberships + app groups
            // joined (gend_society_apps_count(), refreshed every minute by assets/profile-board-tabs.js).
            $gs_apps_n = ( $gs_top_extra && function_exists( 'gend_society_apps_count' ) ) ? gend_society_apps_count( bp_displayed_user_id() ) : 0;
            ?>
            <button type="button"
                    class="gs-member-groups-tab<?php echo 'projects' === $gs_default_panel ? ' is-active' : ''; ?>"
                    data-gs-panel="projects"
                    role="tab"
                    aria-selected="<?php echo 'projects' === $gs_default_panel ? 'true' : 'false'; ?>">
                <span class="gs-tab-icon" aria-hidden="true"><?php echo function_exists('gend_society_get_profile_nav_icon') ? gend_society_get_profile_nav_icon('projects') : ''; ?></span>
                <span class="gs-tab-label"><?php esc_html_e( 'My Projects', 'gend-society' ); ?></span>
                <?php if ( $gs_top_extra ) : ?><span class="gs-apps-count" data-gs-apps-count title="<?php esc_attr_e( 'Apps you own + app groups you are in', 'gend-society' ); ?>"<?php echo $gs_apps_n ? '' : ' hidden'; ?>><?php echo $gs_apps_n > 99 ? '99+' : (int) $gs_apps_n; ?></span><?php endif; ?>
            </button>
        </div>

        <?php if ( $gs_show_memberships ) : ?>
        <div class="gs-member-groups-panel<?php echo 'memberships' === $gs_default_panel ? ' is-active' : ''; ?>" data-gs-panel="memberships" role="tabpanel">
            <?php
            // 2026-12-21 speed: when another tab opens first, a filter may print a placeholder instead and load this
            // panel when it is opened (gend.me: mu-plugins/gend-sales-workspace.php). gs:ms-loaded then re-runs the
            // panel's arrangement scripts below.
            $gs_ms_lazy = 'memberships' !== $gs_default_panel ? (string) apply_filters( 'gend_society_memberships_lazy', '', (int) bp_displayed_user_id() ) : '';
            echo '' !== $gs_ms_lazy ? $gs_ms_lazy : gend_society_member_memberships_inner(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built here / by the filter
            ?>
        </div>
        <?php endif; ?>

        <div class="gs-member-groups-panel<?php echo 'groups' === $gs_default_panel ? ' is-active' : ''; ?>" data-gs-panel="groups" role="tabpanel">
        <?php
        // The page's BuddyPress groups loop (the groups this member is in) renders into this panel; the inline script
        // after it moves the panel into Projects → Memberships → Joined. Pending invitations are rendered by
        // gend_society_member_hub_invites_html() into Memberships → Invitations.
}

/** Pending hub (BP group) invitations for the viewer's own profile — Projects → Memberships → Invitations. */
/**
 * Profile → Apps → Memberships: the panel's content (Owned / Joined / Invitations), for your own profile.
 * 2026-12-21: a function of its own so the panel can also be built when it is first opened.
 */
function gend_society_member_memberships_inner() {
    ob_start();
    ?>
            <?php
            // The shared customer-surface CSS (membership cards, subgroup tags,
            // domain-stage tags) only auto-enqueues on is_account_page(). On
            // the BP profile we have to inject it manually, otherwise the
            // membership card renders unstyled (faded text, broken layout).
            $gs_shared_css_path = WP_PLUGIN_DIR . '/vendor-app-manager/assets/css/gdc-customer-shared.css';
            $gs_shared_css_ver  = GEND_SOCIETY_VERSION . '.' . ( file_exists( $gs_shared_css_path ) ? filemtime( $gs_shared_css_path ) : '0' );
            $gs_shared_css      = add_query_arg( 'ver', $gs_shared_css_ver, plugins_url( 'vendor-app-manager/assets/css/gdc-customer-shared.css' ) );
            echo '<link rel="stylesheet" id="gdc-customer-shared-bp-profile" href="' . esc_url( $gs_shared_css ) . '" type="text/css" media="all" />';
            $gs_invites_html  = trim( gend_society_member_hub_invites_html() );   // whitespace-only when there are none
            $gs_invites_count = substr_count( $gs_invites_html, 'class="gs-hub-invite-card"' );
            $gs_ms_ico        = function ( $k ) { return function_exists( 'gend_society_get_profile_nav_icon' ) ? gend_society_get_profile_nav_icon( $k ) : ''; };
            ?>
            <div class="gs-ms-tabs" role="tablist">
                <button type="button" class="gs-ms-tab is-active" data-gs-ms="owned" role="tab" aria-selected="true"><?php echo $gs_ms_ico( 'memberships' ); // phpcs:ignore ?><?php esc_html_e( 'Owned', 'gend-society' ); ?></button>
                <button type="button" class="gs-ms-tab" data-gs-ms="joined" role="tab" aria-selected="false"><?php echo $gs_ms_ico( 'groups' ); // phpcs:ignore ?><?php esc_html_e( 'Joined', 'gend-society' ); ?></button>
                <button type="button" class="gs-ms-tab" data-gs-ms="invites" role="tab" aria-selected="false"><?php echo $gs_ms_ico( 'notifications' ); // phpcs:ignore ?><?php esc_html_e( 'Invitations', 'gend-society' ); ?><?php if ( $gs_invites_count ) : ?><span class="gs-ms-count"><?php echo (int) $gs_invites_count; ?></span><?php endif; ?></button>
            </div>
            <div class="gs-ms-panel is-active" data-gs-ms-panel="owned"><?php gdc_render_account_memberships_endpoint(); ?></div>
            <div class="gs-ms-panel" data-gs-ms-panel="joined"><?php echo function_exists( 'gend_society_joined_groups_panel' ) ? gend_society_joined_groups_panel() : ''; // phpcs:ignore -- group-header cards + AJAX search (profile-joined-groups.php) ?></div>
            <div class="gs-ms-panel" data-gs-ms-panel="invites">
                <?php
                if ( '' !== $gs_invites_html ) {
                    echo $gs_invites_html; // phpcs:ignore
                } else {
                    echo '<div class="gs-ms-empty"><span class="gs-ms-empty__ico" aria-hidden="true">' . $gs_ms_ico( 'notifications' ) . '</span>' // phpcs:ignore
                        . '<strong>' . esc_html__( 'No pending invitations', 'gend-society' ) . '</strong>'
                        . '<span>' . esc_html__( 'When a web app invites you to join, it will appear here to accept or decline.', 'gend-society' ) . '</span></div>';
                }
                ?>
            </div>
    <?php
    return ob_get_clean();
}

function gend_society_member_hub_invites_html() {
    ob_start();
        if ( function_exists( 'bp_is_my_profile' ) && bp_is_my_profile()
             && function_exists( 'bp_has_groups' )
             && bp_has_groups( array(
                    'type'     => 'invites',
                    'user_id'  => get_current_user_id(),
                    'per_page' => 20,
                ) ) ) :
        ?>
        <div class="gs-hub-invites">
            <div class="gs-hub-invites__head">
                <h3><?php esc_html_e( 'Invitations', 'gend-society' ); ?></h3>
                <span class="gs-hub-invites__pill"><?php esc_html_e( 'Pending', 'gend-society' ); ?></span>
            </div>
            <?php while ( bp_groups() ) : bp_the_group(); ?>
            <div class="gs-hub-invite-card">
                <div class="gs-hub-invite-card__avatar">
                    <a href="<?php bp_group_permalink(); ?>"><?php bp_group_avatar( 'type=thumb&width=52&height=52' ); ?></a>
                </div>
                <div class="gs-hub-invite-card__meta">
                    <strong><a href="<?php bp_group_permalink(); ?>"><?php bp_group_name(); ?></a></strong>
                    <span><?php esc_html_e( 'invited you to join this web app', 'gend-society' ); ?></span>
                </div>
                <div class="gs-hub-invite-card__actions">
                    <a class="gs-hub-invite-accept" href="<?php bp_group_accept_invite_link(); ?>"><?php esc_html_e( 'Accept', 'gend-society' ); ?></a>
                    <a class="gs-hub-invite-reject" href="<?php bp_group_reject_invite_link(); ?>"><?php esc_html_e( 'Decline', 'gend-society' ); ?></a>
                </div>
            </div>
            <?php endwhile; ?>
        </div>
        <?php endif; ?>
        <?php
    return ob_get_clean();
}

/**
 * The member's private workspace group (hidden BuddyPress group, member is its only admin), created on first need.
 * Created quietly: the postings "created a group" action and the content-campaign group-join unlock are not credited
 * for it, since it is not a real group launch. Group meta _gend_personal_workspace = owner id; user meta
 * _gend_personal_workspace_group = group id. Returns 0 when groups are unavailable.
 */
function gend_society_personal_workspace_group( $user_id ) {
    $user_id = (int) $user_id;
    if ( $user_id < 1 || ! function_exists( 'groups_create_group' ) ) return 0;
    $gid = (int) get_user_meta( $user_id, '_gend_personal_workspace_group', true );
    if ( $gid && function_exists( 'groups_get_group' ) ) {
        $g = groups_get_group( $gid );
        if ( ! empty( $g->id ) && groups_is_user_member( $user_id, $gid ) ) return $gid;
    }
    if ( ! wp_cache_add( 'gs_ws_lock_' . $user_id, 1, 'gend_society', 30 ) ) return 0; // another request is creating it
    $user = get_userdata( $user_id );
    if ( ! $user ) return 0;
    $quiet = array(
        array( 'groups_created_group', 'EM_Postings', 'hook_group' ),
        array( 'bp_groups_member_after_save', 'Gend_CC_Adapter_Gated', 'on_bp_group_member_added' ),
    );
    $removed = array();
    global $wp_filter;
    foreach ( $quiet as $q ) {
        if ( empty( $wp_filter[ $q[0] ] ) ) continue;
        foreach ( $wp_filter[ $q[0] ]->callbacks as $prio => $cbs ) {
            foreach ( $cbs as $cb ) {
                $f = $cb['function'];
                if ( is_array( $f ) && $f[1] === $q[2] && ( is_object( $f[0] ) ? $f[0] instanceof $q[1] : $f[0] === $q[1] ) ) {
                    remove_action( $q[0], $f, $prio );
                    $removed[] = array( $q[0], $f, $prio, $cb['accepted_args'] );
                }
            }
        }
    }
    /* translators: %s: member display name */
    $name = sprintf( __( "%s's Workspace", 'gend-society' ), $user->display_name );
    $gid  = (int) groups_create_group( array(
        'creator_id'   => $user_id,
        'name'         => $name,
        'description'  => __( 'Your private workspace for personal projects.', 'gend-society' ),
        'slug'         => groups_check_slug( sanitize_title( $user->user_nicename . '-workspace' ) ),
        'status'       => 'hidden',
        'enable_forum' => 0,
    ) );
    foreach ( $removed as $r ) {
        add_action( $r[0], $r[1], $r[2], $r[3] );
    }
    wp_cache_delete( 'gs_ws_lock_' . $user_id, 'gend_society' );
    if ( ! $gid ) return 0;
    groups_update_groupmeta( $gid, '_gend_personal_workspace', $user_id );
    groups_update_groupmeta( $gid, 'invite_status', 'admins' );
    update_user_meta( $user_id, '_gend_personal_workspace_group', $gid );
    return $gid;
}

function gend_society_member_groups_tabs_close() {
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() ) {
        return;
    }

    // Resolve a group_id so [psoo_pm_group_projects] renders correctly: the VIEWING member's most recently active
    // group (the board shows the viewer's own workspaces — see scope="profile"), else the displayed user's.
    $displayed_user_id = (int) bp_displayed_user_id();
    $group_id          = 0;
    $gs_board_user     = is_user_logged_in() ? get_current_user_id() : $displayed_user_id;

    if ( $gs_board_user > 0 && function_exists( 'groups_get_groups' ) ) {
        $result = groups_get_groups( [
            'user_id'             => $gs_board_user,
            'per_page'            => 1,
            'orderby'             => 'last_activity',
            'order'               => 'DESC',
            'show_hidden'         => true,
            'exclude_admins_mods' => false,
        ] );
        if ( ! empty( $result['groups'] ) ) {
            $group_id = (int) $result['groups'][0]->id;
        }
    }
    // Every member has a Projects dashboard (owner, 2026-11-12): on their own profile, a member in no group yet gets a
    // private workspace group of their own to hold personal projects.
    if ( ! $group_id && function_exists( 'bp_is_my_profile' ) && bp_is_my_profile() ) {
        $group_id = gend_society_personal_workspace_group( get_current_user_id() );
    }
    ?>
        </div><!-- /panel:groups -->
        <script>
        (function () {
          // 2026-12-21: also run when the panel arrives later (gs:ms-loaded); a second run finds nothing to do.
          function gsMsArrange() {
            // The strip and the Joined / Invitations panels go INTO the membership-list column, so switching only
            // changes that column (the Launch a Web App sidebar stays). The Owned panel becomes the always-visible
            // shell holding the layout, and the list column's original content becomes the "owned" panel.
            var outer = document.querySelector('.gs-ms-panel[data-gs-ms-panel="owned"]');
            var main = outer && outer.querySelector('.gdc-memberships-main');
            var strip = document.querySelector('.gs-ms-tabs');
            if (outer && main && strip) {
                var owned = document.createElement('div');
                owned.className = 'gs-ms-panel is-active';
                owned.setAttribute('data-gs-ms-panel', 'owned');
                while (main.firstChild) owned.appendChild(main.firstChild);
                main.appendChild(strip);
                main.appendChild(owned);
                ['joined', 'invites'].forEach(function (k) {
                    var pnl = document.querySelector('.gs-ms-panel[data-gs-ms-panel="' + k + '"]');
                    if (pnl) main.appendChild(pnl);
                });
                outer.className = 'gs-ms-shell';
                outer.removeAttribute('data-gs-ms-panel');
            }
            // The memberships section's background pans left as the page scrolls (image sized wider than the box).
            var sec = outer && outer.querySelector('.woocommerce-gdc-memberships');
            var bg = sec && getComputedStyle(sec).backgroundImage;
            var m = bg && /url\(["']?([^"')]+)["']?\)/.exec(bg);
            if (sec && m && !(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) {
                var img = new Image(), iw = 0, ih = 0, raf = 0;
                function pan() {
                    raf = 0;
                    if (!iw || !sec.offsetWidth) return;
                    var w = sec.offsetWidth, h = sec.offsetHeight;
                    var k = Math.max(h / ih, (w * 1.35) / iw);          // cover the height, 35% wider than the box
                    var dw = iw * k, dh = ih * k;
                    var r = sec.getBoundingClientRect();
                    var p = Math.min(1, Math.max(0, (innerHeight - r.top) / (innerHeight + r.height)));
                    sec.style.setProperty('background-size', Math.round(dw) + 'px ' + Math.round(dh) + 'px', 'important');
                    sec.style.setProperty('background-position', Math.round(-(dw - w) * p) + 'px center', 'important');
                }
                function kick() { if (!raf) raf = requestAnimationFrame(pan); }
                img.onload = function () { iw = img.naturalWidth; ih = img.naturalHeight; kick(); };
                img.src = m[1];
                addEventListener('scroll', kick, { passive: true });
                addEventListener('resize', kick);
                document.addEventListener('click', function () { setTimeout(kick, 60); });
            }
            // Launch a Web App sidebar: sticky in its column, centred vertically on screen. overflow:hidden on the
            // memberships section made it the sticky's scroll container (so it never stuck) — clip instead.
            var side = outer && outer.querySelector('.gdc-memberships-sidebar');
            if (side) {
                for (var an = side.parentElement; an && an !== document.body; an = an.parentElement) {
                    var acs = getComputedStyle(an);
                    if (/(hidden|auto|scroll)/.test(acs.overflowX + acs.overflowY)) an.style.setProperty('overflow', 'clip', 'important');
                    if (an.classList.contains('gs-member-groups-wrap')) break;
                }
                var centre = function () {
                    if (innerWidth <= 960) {   // stacked layout: the panel CSS makes it static there
                        side.style.removeProperty('top'); side.style.removeProperty('position'); side.style.removeProperty('align-self');
                        return;
                    }
                    if (!side.offsetHeight) return;
                    side.style.setProperty('position', 'sticky', 'important');
                    side.style.setProperty('align-self', 'start', 'important');
                    side.style.setProperty('top', Math.round(Math.max(90, (innerHeight - side.offsetHeight) / 2)) + 'px', 'important');
                };
                centre();
                addEventListener('resize', centre);
                document.addEventListener('click', function () { setTimeout(centre, 80); });
            }
          }
            gsMsArrange();
            document.addEventListener('gs:ms-loaded', gsMsArrange);
            document.addEventListener('click', function (e) {
                var t = e.target.closest && e.target.closest('.gs-ms-tab[data-gs-ms]');
                if (!t) return;
                var box = t.closest('.gs-member-groups-panel') || document;
                box.querySelectorAll('.gs-ms-tab').forEach(function (b) { var on = b === t; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
                box.querySelectorAll('.gs-ms-panel').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-gs-ms-panel') === t.getAttribute('data-gs-ms')); });
            });
        })();
        </script>

        <div class="gs-member-groups-panel<?php echo 'projects' === $gs_default_panel ? ' is-active' : ''; ?>" data-gs-panel="projects" role="tabpanel">
            <?php
            if ( $group_id && shortcode_exists( 'psoo_pm_group_projects' ) ) {
                // The native PM board in profile scope: the viewer's workspaces across their groups with a group
                // filter, no Calendar tab (projects plugin, shortcode-group-projects.php).
                echo do_shortcode( '[psoo_pm_group_projects group_id="' . $group_id . '" scope="profile"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } elseif ( shortcode_exists( 'psoo_pm_group_projects' ) ) {
                echo '<p class="psoo-pm-empty">' . esc_html__( 'Join a group to view your Projects dashboard here.', 'gend-society' ) . '</p>';
            } else {
                echo '<p class="psoo-pm-empty">' . esc_html__( 'Projects dashboard not available.', 'gend-society' ) . '</p>';
            }
            ?>
        </div><!-- /panel:projects -->

        <div class="gs-member-groups-panel" data-gs-panel="activity" role="tabpanel">
            <?php
            // The member's activity feed IN the tab (owner 2026-11-20: no iframe, one scrollbar). The feed page
            // (/activity/<filter>/?gdc_tab_only=1&gs_act_native=1) is fetched and its content mounted here; every filter,
            // hub chip, "Show" choice and Load more is fetched the same way and only the feed is swapped, so the page
            // never reloads. div.activity is in the page from the start because BuddyPress binds its comment /
            // favourite handlers to it on load.
            $gs_act_url = '';
            if ( $displayed_user_id > 0 ) {
                if ( function_exists( 'bp_members_get_user_url' ) ) {
                    $gs_act_url = bp_members_get_user_url( $displayed_user_id );
                } elseif ( function_exists( 'bp_core_get_user_domain' ) ) {
                    $gs_act_url = bp_core_get_user_domain( $displayed_user_id );
                }
                if ( $gs_act_url ) {
                    // Opens on the Web apps (groups) filter — the first one.
                    $gs_act_url = add_query_arg( array( 'gdc_tab_only' => '1', 'gs_act_native' => '1' ), trailingslashit( $gs_act_url ) . 'activity/groups/' );
                }
            }
            $gs_act_side = $gs_act_url && is_user_logged_in() && function_exists( 'bp_is_my_profile' ) && bp_is_my_profile() && function_exists( 'gend_society_invite_cta_html' );
            if ( $gs_act_url ) gend_society_render_act_native( $gs_act_url, $gs_act_side );
            ?>
        </div><!-- /panel:activity -->

        <script>
        // AI Assist (the board's Sequences panel) is removed from the Apps page (owner 2026-11-14): drop the board's
        // Sequences tab + panel so it doesn't reappear under My Projects.
        (function () {
            function moveSeq() {
                var app = document.getElementById('psoo-pm-app');
                if (!app) return false;
                var p = app.querySelector('.psoo-pm-panels > .psoo-pm-panel[data-panel="sequences"]');
                var t = app.querySelector('.psoo-pm-tabs > .psoo-pm-tab[data-tab="sequences"]');
                if (!p && !t) return false;
                var wasActive = p && p.classList.contains('psoo-pm-panel--active');
                if (p) p.remove();
                if (t) t.remove();
                if (wasActive) {
                    var first = app.querySelector('.psoo-pm-tabs > .psoo-pm-tab');
                    if (first) first.click();
                }
                return true;
            }
            function openFromUrl() {
                var tab = new URLSearchParams(location.search).get('tab');
                if (tab === 'invites') { // group invitation links: Projects › Memberships › Invitations
                    var mb = document.querySelector('.gs-member-groups-tab[data-gs-panel="memberships"]');
                    if (mb) setTimeout(function () {
                        mb.click();
                        var it = document.querySelector('.gs-ms-tab[data-gs-ms="invites"]');
                        if (it) it.click();
                    }, 0);
                    return;
                }
                if (tab === 'gs-connections') { // My Connections is an Overview sub-tab now (owner 2026-11-14)
                    location.replace(<?php echo wp_json_encode( trailingslashit( bp_displayed_user_domain() ) ); ?> + '#connections');
                    return;
                }
                // 2026-12-01 (owner: contract notifications landed with every tab closed): a board tab such as
                // ?tab=dash-developers (Contracts) or dash-consult (Sales) opens through its top-row button once the
                // board tabs are promoted (gsPromotePmTabs), else through My Projects and the board's own tab.
                if (tab && /^[a-z0-9_-]+$/i.test(tab)) {
                    var n = 0;
                    (function openBoardTab() {
                        var top = document.querySelector('.gs-member-groups-tab[data-gs-pm-tab="' + tab + '"]');
                        if (top) { if (!top.classList.contains('is-active')) top.click(); return; }
                        var sub = document.querySelector('.gs-member-groups-panel[data-gs-panel="projects"] nav.psoo-pm-tabs .psoo-pm-tab[data-tab="' + tab + '"]');
                        var mp = document.querySelector('.gs-member-groups-tab[data-gs-panel="projects"]:not([data-gs-pm-tab])');
                        if (sub && mp && n > 8) { mp.click(); setTimeout(function () { sub.click(); }, 60); return; }
                        if (++n < 40) setTimeout(openBoardTab, 250);
                    })();
                }
            }
            function boot() { moveSeq(); openFromUrl(); }
            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
            new MutationObserver(function () { var a = document.getElementById('psoo-pm-app'); if (a && a.querySelector('.psoo-pm-panel[data-panel="sequences"]')) moveSeq(); })
                .observe(document.documentElement, { childList: true, subtree: true });
        })();
        </script>
        <style>
        .gs-member-groups-tab .gs-board-counts { display: inline-flex; gap: 4px; margin-left: 6px; vertical-align: middle; }
        .gs-member-groups-tab .gs-board-counts:empty { display: none; }
        /* My Projects count (was on the top Apps tab): magenta outline pill like the top nav's count badge */
        .gs-member-groups-tab .gs-apps-count { min-width: 22px; height: 22px; padding: 0 7px; margin-left: 4px; box-sizing: border-box; border-radius: 999px; display: inline-grid; place-items: center;
            font: 800 .7rem/1 Inter, system-ui, sans-serif; letter-spacing: 0; color: #e879f9; background: rgba(182,8,201,.14); border: 1px solid rgba(182,8,201,.6); box-shadow: 0 0 10px rgba(182,8,201,.35); }
        .gs-member-groups-tab .gs-apps-count[hidden] { display: none; }
        </style>

    </div><!-- /.gs-member-groups-wrap -->

    <?php gend_society_act_native_js(); ?>
    <script>
    (function () {
        var wrap = document.currentScript ? document.currentScript.closest('.gs-member-groups-wrap') : null;
        if ( ! wrap ) {
            wrap = document.querySelector('.gs-member-groups-wrap');
        }
        if ( ! wrap ) return;

        var tabs   = wrap.querySelectorAll('.gs-member-groups-tab');
        var panels = wrap.querySelectorAll('.gs-member-groups-panel');

        tabs.forEach( function ( tab ) {
            tab.addEventListener( 'click', function () {
                var target = tab.getAttribute('data-gs-panel');
                // Link-style items (e.g. Invitations) navigate — on phones the
                // PJAX controller intercepts them; leave the panels alone.
                if ( ! target ) return;

                tabs.forEach( function ( t ) {
                    t.classList.remove('is-active');
                    t.setAttribute('aria-selected', 'false');
                } );
                panels.forEach( function ( p ) {
                    p.classList.remove('is-active');
                } );

                tab.classList.add('is-active');
                tab.setAttribute('aria-selected', 'true');

                var panel = wrap.querySelector('[data-gs-panel="' + target + '"].gs-member-groups-panel');
                if ( panel ) panel.classList.add('is-active');

                // Mobile: land at the top of the content after switching.
                if ( window.matchMedia && window.matchMedia('(max-width: 720px)').matches ) {
                    var y = wrap.getBoundingClientRect().top + window.pageYOffset - 12;
                    window.scrollTo( { top: Math.max( 0, y ), behavior: 'smooth' } );
                }
            } );
        } );

        // ── Memberships: physically move the Launch App sidebar BELOW the
        // list in the DOM on stacked widths, and force it visible. CSS
        // order/opacity rules exist too, but the DOM move is immune to any
        // stylesheet cascade or breakpoint disagreement on real devices.
        function gsFixMembershipOrder() {
            if ( ! window.matchMedia || ! window.matchMedia('(max-width: 960px)').matches ) return;
            var layout = wrap.querySelector('.gs-member-groups-panel[data-gs-panel="memberships"] .gdc-memberships-layout');
            if ( ! layout ) return;
            var side = layout.querySelector('.gdc-memberships-sidebar');
            var main = layout.querySelector('.gdc-memberships-main');
            if ( ! side || ! main ) return;
            if ( side.nextElementSibling || side.previousElementSibling !== main ) {
                layout.appendChild( side ); // last child = below the list
            }
            side.style.setProperty('opacity', '1', 'important');
            side.style.setProperty('position', 'static', 'important');
            var cta = side.querySelector('.gdc-launch-cta');
            if ( cta ) {
                cta.style.setProperty('opacity', '1', 'important');
                cta.style.setProperty('animation', 'none', 'important');
            }
        }
        gsFixMembershipOrder();
        document.addEventListener( 'gs:ms-loaded', gsFixMembershipOrder );
        setTimeout( gsFixMembershipOrder, 400 );
        setTimeout( gsFixMembershipOrder, 1500 );

        // ── My Projects: collapse the PM dashboard nav behind an open/close
        // toggle (phones only via CSS — the toggle is display:none on
        // desktop and the nav stays a normal tab row there).
        function gsPmMenuCollapse() {
            var panel = wrap.querySelector('.gs-member-groups-panel[data-gs-panel="projects"]');
            if ( ! panel ) return;
            var nav = panel.querySelector('nav.psoo-pm-tabs');
            if ( ! nav || nav.__gsCollapsed ) return;
            nav.__gsCollapsed = true;

            var toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'gs-pm-menu-toggle';
            toggle.setAttribute('aria-expanded', 'false');
            toggle.innerHTML = '<span class="gs-pm-menu-label"></span><span class="gs-pm-menu-caret" aria-hidden="true">&#9662;</span>';
            function paintLabel() {
                var active = nav.querySelector('.psoo-pm-tab--active');
                var name = active ? active.textContent.trim() : '';
                toggle.querySelector('.gs-pm-menu-label').textContent =
                    name ? 'Dashboard Menu · ' + name : 'Dashboard Menu';
            }
            paintLabel();
            nav.parentNode.insertBefore( toggle, nav );

            toggle.addEventListener('click', function () {
                var open = nav.classList.toggle('gs-pm-menu-open');
                toggle.classList.toggle('is-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
            nav.addEventListener('click', function ( e ) {
                if ( ! e.target.closest('.psoo-pm-tab') ) return;
                // Let the PM app switch tabs first, then close + relabel.
                setTimeout(function () {
                    paintLabel();
                    nav.classList.remove('gs-pm-menu-open');
                    toggle.classList.remove('is-open');
                    toggle.setAttribute('aria-expanded', 'false');
                }, 60);
            });
        }
        gsPmMenuCollapse();
        setTimeout( gsPmMenuCollapse, 600 );
        setTimeout( gsPmMenuCollapse, 2000 );

        // ── Board tabs in the top row (owner 2026-12-01): My Tasks, Workspace, Sales, Contracts, Calendar… replace the
        // My Projects tab. Each top button opens the projects panel (through the hidden My Projects button, so the
        // panel logic stays the same) and then the board's own tab (pm-admin.js switches it, as before). Tabs added
        // to the board later (Calendar, profile-board-tabs.js) appear too; the board's own tab row is hidden.
        function gsPromotePmTabs() {
            var panel = wrap.querySelector('.gs-member-groups-panel[data-gs-panel="projects"]');
            var mp    = wrap.querySelector('.gs-member-groups-tab[data-gs-panel="projects"]:not([data-gs-pm-tab])');
            var nav   = panel ? panel.querySelector('nav.psoo-pm-tabs') : null;
            if ( ! panel || ! mp || ! nav ) return;
            var row = mp.parentNode;
            wrap.classList.add('gs-pm-promoted');
            mp.style.setProperty('display', 'none', 'important'); // [hidden] loses to the tab's own display rule
            var badge = mp.querySelector('[data-gs-apps-count]');

            function top( slug ) { return row.querySelector('.gs-member-groups-tab[data-gs-pm-tab="' + slug + '"]'); }
            function paint() {
                var onProjects = panel.classList.contains('is-active');
                var cur = nav.querySelector('.psoo-pm-tab--active');
                var slug = cur ? cur.getAttribute('data-tab') : '';
                row.querySelectorAll('.gs-member-groups-tab[data-gs-pm-tab]').forEach(function ( b ) {
                    var on = onProjects && b.getAttribute('data-gs-pm-tab') === slug;
                    b.classList.toggle('is-active', on);
                    b.setAttribute('aria-selected', on ? 'true' : 'false');
                });
            }
            function sync() {
                nav.querySelectorAll('.psoo-pm-tab[data-tab]').forEach(function ( sub ) {
                    var slug = sub.getAttribute('data-tab');
                    if ( slug === 'gs-calendar' ) return; // a header icon now (between notifications and settings)
                    if ( top( slug ) ) return;
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'gs-member-groups-tab gs-pm-top-tab';
                    b.setAttribute('role', 'tab');
                    b.setAttribute('aria-selected', 'false');
                    b.setAttribute('data-gs-pm-tab', slug);
                    var ico = sub.querySelector('.dashicons');
                    b.innerHTML = '<span class="gs-tab-icon" aria-hidden="true">' + ( ico ? ico.outerHTML : '' ) + '</span><span class="gs-tab-label"></span>';
                    b.querySelector('.gs-tab-label').textContent = sub.textContent.replace(/\s+/g, ' ').trim();
                    b.addEventListener('click', function () {
                        if ( ! panel.classList.contains('is-active') ) mp.click();
                        var s = nav.querySelector('.psoo-pm-tab[data-tab="' + slug + '"]');
                        if ( s && ! s.classList.contains('psoo-pm-tab--active') ) s.click();
                        setTimeout( paint, 30 );
                    });
                    row.insertBefore( b, mp );
                });
                // The apps count that My Projects carried goes on Workspace.
                var ws = top('projects');
                if ( badge && ws && badge.parentNode !== ws ) ws.appendChild( badge );
                // Order (owner 2026-12-01): Sales · Contracts (when the member has them) · Memberships · Workspace ·
                // Activity · My Tasks · the rest.
                var byLabel = function ( l ) {
                    var hit = null;
                    row.querySelectorAll('.gs-pm-top-tab').forEach(function ( b ) {
                        var t = b.querySelector('.gs-tab-label');
                        if ( ! hit && t && t.textContent.trim().toLowerCase() === l ) hit = b;
                    });
                    return hit;
                };
                [ byLabel('sales'), byLabel('contracts'), row.querySelector('.gs-member-groups-tab[data-gs-panel="memberships"]'), ws,
                  row.querySelector('.gs-member-groups-tab[data-gs-panel="activity"]'), top('my-tasks') ]
                    .filter(Boolean).reverse().forEach(function ( el ) { row.insertBefore( el, row.firstChild ); });
                paint();
            }
            if ( row.__gsPmPromoted ) { sync(); return; }
            row.__gsPmPromoted = true;
            sync();
            new MutationObserver( sync ).observe( nav, { childList: true } );
            new MutationObserver( paint ).observe( nav, { subtree: true, attributes: true, attributeFilter: [ 'class' ] } );
            new MutationObserver( paint ).observe( panel, { attributes: true, attributeFilter: [ 'class' ] } );
        }
        gsPromotePmTabs();
        setTimeout( gsPromotePmTabs, 600 );
        setTimeout( gsPromotePmTabs, 2000 );

        // ── Activity feed, in the tab (2026-11-20): window.gsActNativeMount, printed by gend_society_act_native_js().
        if ( window.gsActNativeMount ) window.gsActNativeMount( wrap.querySelector('[data-gs-activity]'), {
            tab: wrap.querySelector('.gs-member-groups-tab[data-gs-panel="activity"]'),
            panel: wrap.querySelector('.gs-member-groups-panel[data-gs-panel="activity"]'),
            strip: ( tabs[0] && tabs[0].parentElement ) || null,
            prefetch: true
        } );

        // ── Brute-force full-width — walk up from our wrap to <body> and
        // force every ancestor to width:100% / max-width:none via inline
        // !important. Bypasses guessing which Youzify/theme/plugin class is
        // creating the constraint: every link in the actual ancestor chain
        // gets expanded.
        function gsForceWidthOnAncestors () {
            var node  = wrap.parentElement;
            var depth = 0;
            var report = [];
            while ( node && node !== document.body && depth < 30 ) {
                node.style.setProperty( 'max-width',     'none',     'important' );
                node.style.setProperty( 'width',         '100%',     'important' );
                node.style.setProperty( 'margin-left',   '0',        'important' );
                node.style.setProperty( 'margin-right',  '0',        'important' );
                node.style.setProperty( 'padding-left',  '0',        'important' );
                node.style.setProperty( 'padding-right', '0',        'important' );
                node.style.setProperty( 'flex',          '0 0 100%', 'important' );
                report.push(
                    '<' + node.tagName.toLowerCase() + '>'
                    + ( node.id ? '#' + node.id : '' )
                    + ( node.className ? '.' + String( node.className ).trim().split( /\s+/ ).join( '.' ) : '' )
                );
                node = node.parentElement;
                depth++;
            }
            // Sidebar siblings → just remove them. The bare .youzify-sidebar
            // class is intentionally NOT in this list — it matches widgets
            // inside the BP groups loop and was wiping out group cards.
            document.querySelectorAll(
                '.youzify-profile-sidebar, .youzify-sidebar-column, .yz-sidebar-column, #secondary'
            ).forEach( function ( s ) { s.remove(); } );
            // Our own wrap full-width too.
            wrap.style.setProperty( 'max-width', 'none', 'important' );
            wrap.style.setProperty( 'width',     '100%', 'important' );
            // One-time debug breadcrumb in the browser console.
            if ( ! window.__gsForceWidthLogged ) {
                window.__gsForceWidthLogged = true;
                console.log( '[gs-groups] body class:', document.body.className );
                console.log( '[gs-groups] forced full-width on ancestors:', report );
            }
        }

        gsForceWidthOnAncestors();
        setTimeout( gsForceWidthOnAncestors,    0 );
        setTimeout( gsForceWidthOnAncestors,  250 );
        setTimeout( gsForceWidthOnAncestors, 1000 );
        window.addEventListener( 'load',   gsForceWidthOnAncestors );
        window.addEventListener( 'resize', gsForceWidthOnAncestors );

        // Observe inline-style writes on every ancestor — revert any change.
        if ( window.MutationObserver ) {
            var anc = wrap.parentElement;
            var d   = 0;
            while ( anc && anc !== document.body && d < 30 ) {
                ( function ( el ) {
                    var obs = new MutationObserver( function () {
                        if ( el.style.maxWidth !== 'none' || el.style.width !== '100%' ) {
                            el.style.setProperty( 'max-width', 'none', 'important' );
                            el.style.setProperty( 'width',     '100%', 'important' );
                        }
                    } );
                    obs.observe( el, { attributes: true, attributeFilter: [ 'style' ] } );
                } )( anc );
                anc = anc.parentElement;
                d++;
            }
        }
    }());
    </script>
    <?php
}

// ─── ?gdc_tab_only=1 — strip page chrome when a member page is iframed ───────
// Used by the App Projects "Activity" tab: the panel iframes /activity/ with
// ?gdc_tab_only=1, and the page renders only the activity stream (no header,
// no profile nav, no footer, no cover). Keeps the iframe lightweight and
// avoids duplicate profile chrome inside a chrome-having parent.
add_filter( 'body_class', 'gend_society_tab_only_body_class' );
function gend_society_tab_only_body_class( $classes ) {
    if ( ! empty( $_GET['gdc_tab_only'] ) ) {
        $classes[] = 'gdc-tab-only';
    }
    return $classes;
}

add_action( 'wp_head', 'gend_society_tab_only_strip_chrome', 999 );
function gend_society_tab_only_strip_chrome() {
    if ( empty( $_GET['gdc_tab_only'] ) || gend_society_act_native_req() ) return;
    ?>
    <style id="gdc-tab-only-strip">
        body.gdc-tab-only #wpadminbar,
        body.gdc-tab-only .gdc-profile-uplink,
        body.gdc-tab-only #gdc-profile-nav,
        body.gdc-tab-only .gdc-profile-nav,
        body.gdc-tab-only #main-3d-header,
        body.gdc-tab-only .header-anchor-wrap,
        body.gdc-tab-only header.site-header,
        body.gdc-tab-only .site-header,
        body.gdc-tab-only #masthead,
        body.gdc-tab-only footer.site-footer,
        body.gdc-tab-only .site-footer,
        body.gdc-tab-only #colophon,
        body.gdc-tab-only .youzify-sidebar-column,
        body.gdc-tab-only .youzify-profile-sidebar,
        body.gdc-tab-only #youzify-profile-header,
        body.gdc-tab-only .youzify-profile-header,
        body.gdc-tab-only #youzify-profile-navmenu,
        body.gdc-tab-only .youzify-profile-navmenu,
        body.gdc-tab-only #item-header,
        body.gdc-tab-only #object-nav,
        body.gdc-tab-only aipa-widget {
            display: none !important;
        }
        body.gdc-tab-only,
        body.gdc-tab-only html,
        body.gdc-tab-only #page,
        body.gdc-tab-only #content,
        body.gdc-tab-only main,
        body.gdc-tab-only .youzify-content,
        body.gdc-tab-only .youzify-page-main-content,
        body.gdc-tab-only .youzify-main-column,
        body.gdc-tab-only .youzify-right-sidebar-layout {
            background: transparent !important;
            padding: 0 !important;
            margin: 0 !important;
            max-width: none !important;
            width: 100% !important;
            display: block !important;
            grid-template-columns: 1fr !important;
        }
        body.gdc-tab-only html { padding-top: 0 !important; margin-top: 0 !important; }
        body.gdc-tab-only #buddypress { padding: 12px 14px !important; }

<?php echo gend_society_act_feed_css(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS ?>
        /* ── Activity: invite sidebar layout + Integration Hubs chips / Post to (2026-11-12) ── */
        html body.gdc-tab-only.activity.gs-act-side-on #youzify,
        html body.gdc-tab-only.activity.gs-act-side-on #youzify-bp,
        html body.gdc-tab-only.activity.gs-act-side-on .youzify-content,
        html body.gdc-tab-only.activity.gs-act-side-on .youzify-page-main-content,
        html body.gdc-tab-only.activity.gs-act-side-on .youzify-right-sidebar-layout { overflow: visible !important; }
        html body.gdc-tab-only.activity.gs-act-side-on .youzify-page-main-content {
            max-width: 1180px !important; margin: 0 auto !important; padding: 18px 18px 40px !important; box-sizing: border-box !important; display: block !important;
        }
        html body.gdc-tab-only.activity.gs-act-side-on .gs-act-layout { display: grid; grid-template-columns: minmax(0, 1fr) 310px; gap: 24px; align-items: start; }
        html body.gdc-tab-only.activity.gs-act-side-on .gs-act-main { min-width: 0; }
        html body.gdc-tab-only.activity.gs-act-side-on .gs-act-side { position: sticky; top: 16px; }
        html body.gdc-tab-only.activity.gs-act-side-on .gs-act-main .youzify-main-column,
        html body.gdc-tab-only.activity.gs-act-side-on .gs-act-main #buddypress { max-width: none !important; margin: 0 !important; padding: 0 !important; }
        html body.gdc-tab-only.activity.gs-act-side-on .gs-act-main .youzify-right-sidebar-layout { display: block !important; width: auto !important; margin: 0 !important; padding: 0 !important; }
        html body.gdc-tab-only.activity.gs-act-side-on #subnav.item-list-tabs { max-width: none !important; margin: 0 0 16px !important; }
        @media (max-width: 1000px) {
            html body.gdc-tab-only.activity.gs-act-side-on .gs-act-layout { grid-template-columns: minmax(0, 1fr); gap: 16px; }
            html body.gdc-tab-only.activity.gs-act-side-on .gs-act-side { position: static; order: -1; }
        }
        @media (max-width: 600px) {
            html body.gdc-tab-only.activity.gs-act-side-on .youzify-page-main-content { padding: 10px 10px 30px !important; }
        }

    </style>
    <?php
}

/**
 * Activity feed styles (glass cards, filter bar, composer, hub chips). Written for the framed page
 * (html body.gdc-tab-only.activity); gend_society_act_feed_css_native() scopes the same rules to the Apps › Activity tab.
 */
function gend_society_act_feed_css() {
    return <<<'EOCSS'
        /* ── Activity feed (Projects → Activity frame), restyled 2026-11-12 ──
           A centred feed column of glass cards. Only activity-page markup matches (body.activity), so other
           gdc_tab_only surfaces (settings popup) are unaffected. `html body` out-specifies Youzify_Styling's
           `body .x` rules without depending on load order. */
        html:has(body.gdc-tab-only.activity) { scrollbar-gutter: stable; background: transparent !important; }
        html body.gdc-tab-only ::-webkit-scrollbar { width: 8px; height: 8px; }
        html body.gdc-tab-only ::-webkit-scrollbar-thumb { background: rgba(148,163,184,.28); border-radius: 999px; }
        html body.gdc-tab-only ::-webkit-scrollbar-track { background: transparent; }
        html body.gdc-tab-only.activity { font-family: Inter, system-ui, -apple-system, 'Segoe UI', sans-serif !important; color: #cbd5e1; }
        html body.gdc-tab-only.activity #youzify,
        html body.gdc-tab-only.activity #youzify-bp,
        html body.gdc-tab-only.activity .youzify-main-column { background: transparent !important; }
        html body.gdc-tab-only.activity #buddypress,
        html body.gdc-tab-only.activity .youzify-main-column {
            max-width: 800px !important; margin: 0 auto !important; padding: 18px 18px 40px !important; float: none !important; box-sizing: border-box !important;
        }
        html body.gdc-tab-only.activity .youzify-main-column #buddypress { padding: 0 !important; }

        /* Filter bar: segmented pills + "Show" select */
        html body.gdc-tab-only.activity #subnav.item-list-tabs {
            background: rgba(11,14,20,.6) !important; border: 1px solid rgba(255,255,255,.08) !important;
            border-radius: 18px !important; padding: 8px !important; margin: 18px auto 16px !important; max-width: 764px; box-shadow: none !important;
        }
        html body.gdc-tab-only.activity #subnav.item-list-tabs > ul {
            display: flex !important; flex-wrap: wrap; align-items: center; gap: 6px; margin: 0 !important; padding: 0 !important; float: none !important; width: 100%;
        }
        html body.gdc-tab-only.activity #subnav.item-list-tabs > ul > li { float: none !important; margin: 0 !important; padding: 0 !important; border: 0 !important; background: none !important; }
        html body.gdc-tab-only.activity #subnav.item-list-tabs > ul > li > a {
            display: inline-flex !important; align-items: center; height: 34px; padding: 0 14px !important; border-radius: 999px !important;
            font-size: 12px !important; font-weight: 700 !important; letter-spacing: .02em; text-transform: none !important;
            color: #94a3b8 !important; background: transparent !important; border: 1px solid transparent !important; transition: color .2s, background .2s, border-color .2s;
        }
        html body.gdc-tab-only.activity #subnav.item-list-tabs > ul > li > a:hover { color: #fff !important; background: rgba(255,255,255,.05) !important; }
        html body.gdc-tab-only.activity #subnav.item-list-tabs > ul > li.selected > a,
        html body.gdc-tab-only.activity #subnav.item-list-tabs > ul > li.current > a {
            color: #fff !important; background: linear-gradient(135deg, rgba(182,8,201,.55), rgba(59,130,246,.45)) !important; border-color: rgba(255,255,255,.14) !important;
            box-shadow: 0 8px 22px -10px rgba(182,8,201,.8);
        }
        html body.gdc-tab-only.activity #subnav #activity-filter-select { margin-left: auto !important; display: flex !important; align-items: center; gap: 8px; }
        html body.gdc-tab-only.activity #subnav #activity-filter-select label { color: #64748b !important; font-size: 12px !important; font-weight: 600; margin: 0 !important; }
        html body.gdc-tab-only.activity #subnav #activity-filter-select .nice-select,
        html body.gdc-tab-only.activity #subnav #activity-filter-select select {
            height: 34px !important; line-height: 32px !important; border-radius: 999px !important; padding: 0 30px 0 14px !important;
            background: rgba(255,255,255,.04) !important; border: 1px solid rgba(255,255,255,.1) !important; color: #e2e8f0 !important; font-size: 12px !important; float: none !important;
        }
        html body.gdc-tab-only.activity #subnav .nice-select .list {
            background: #0d1220 !important; border: 1px solid rgba(255,255,255,.1) !important; border-radius: 14px !important;
            box-shadow: 0 24px 60px rgba(0,0,0,.6) !important; right: 0; left: auto !important; max-height: 320px; overflow-y: auto; z-index: 50;
        }
        html body.gdc-tab-only.activity #subnav .nice-select .option { color: #cbd5e1 !important; font-size: 13px !important; line-height: 36px !important; min-height: 36px !important; }
        html body.gdc-tab-only.activity #subnav .nice-select .option:hover,
        html body.gdc-tab-only.activity #subnav .nice-select .option.focus,
        html body.gdc-tab-only.activity #subnav .nice-select .option.selected { background: rgba(182,8,201,.18) !important; color: #fff !important; }

        /* Composer */
        html body.gdc-tab-only.activity #youzify-wall-form.youzify-wall-form {
            background: rgba(11,14,20,.72) !important; border: 1px solid rgba(255,255,255,.09) !important; border-radius: 22px !important;
            box-shadow: 0 20px 50px -30px rgba(0,0,0,.8) !important; overflow: visible !important; margin: 0 0 18px !important;
        }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-options {
            display: flex !important; flex-wrap: wrap; gap: 6px; padding: 12px 14px !important; margin: 0 !important;
            background: transparent !important; border: 0 !important; border-bottom: 1px solid rgba(255,255,255,.07) !important;
        }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-opts-item { width: auto !important; min-width: 0 !important; max-width: none !important; flex: 0 0 auto !important; margin: 0 !important; padding: 0 !important; float: none !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-opts-item label.youzify-btn {
            display: inline-flex !important; align-items: center; gap: 6px; width: auto !important; min-width: 0 !important; height: 32px; margin: 0 !important; padding: 0 12px !important;
            border-radius: 999px !important; font-size: 12px !important; font-weight: 600 !important; text-transform: none !important;
            color: #94a3b8 !important; background: rgba(255,255,255,.04) !important; border: 1px solid rgba(255,255,255,.08) !important; box-shadow: none !important; cursor: pointer;
        }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-opts-item label.youzify-btn i { color: inherit !important; margin: 0 !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-opts-item label.youzify-btn:hover { color: #fff !important; border-color: rgba(255,255,255,.18) !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-opts-item input:checked + label.youzify-btn {
            color: #fff !important; background: linear-gradient(135deg, rgba(182,8,201,.5), rgba(59,130,246,.4)) !important; border-color: rgba(255,255,255,.16) !important;
        }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-content { display: flex; align-items: flex-start; gap: 12px; padding: 14px 16px !important; background: transparent !important; border: 0 !important; flex-wrap: wrap; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-author { flex: 0 0 auto; margin: 0 !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-author { position: static !important; width: 42px !important; height: 42px !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-author img { position: static !important; width: 42px !important; height: 42px !important; border-radius: 50% !important; margin: 0 !important; }
        html body.gdc-tab-only.activity #youzify-wall-form #whats-new { padding: 12px 14px !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-textarea,
        html body.gdc-tab-only.activity #youzify-wall-form.youzify-wall-form textarea {
            flex: 1 1 260px; min-height: 64px !important; padding: 12px 14px !important; margin: 0 !important;
            background: rgba(255,255,255,.035) !important; color: #f1f5f9 !important; font-size: 15px !important; line-height: 1.5 !important;
            border: 1px solid rgba(255,255,255,.08) !important; border-radius: 16px !important; box-shadow: none !important; resize: vertical;
        }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-textarea:focus { border-color: rgba(182,8,201,.5) !important; outline: none !important; box-shadow: 0 0 0 3px rgba(182,8,201,.15) !important; }
        html body.gdc-tab-only.activity #youzify-wall-form.youzify-wall-form ::placeholder { color: #64748b !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-custom-form input,
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-custom-form textarea {
            background: rgba(255,255,255,.035) !important; color: #f1f5f9 !important; border: 1px solid rgba(255,255,255,.08) !important; border-radius: 12px !important;
        }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-actions {
            display: flex !important; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
            padding: 10px 16px 14px !important; background: transparent !important; border: 0 !important; border-top: 1px solid rgba(255,255,255,.06) !important;
        }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-form-tools { display: flex !important; align-items: center; gap: 4px; background: transparent !important; float: none !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-privacy-tool .nice-select,
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-privacy-tool select {
            height: 36px !important; line-height: 34px !important; border-radius: 999px !important; padding: 0 30px 0 14px !important;
            background: rgba(255,255,255,.04) !important; border: 1px solid rgba(255,255,255,.1) !important; color: #e2e8f0 !important; font-size: 12.5px !important;
        }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-privacy-tool .nice-select .list { background: #0d1220 !important; border: 1px solid rgba(255,255,255,.1) !important; border-radius: 14px !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-privacy-tool .nice-select .option { color: #cbd5e1 !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-form-tool,
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-form-tools > * { color: #94a3b8 !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-posting-form-actions { display: flex !important; align-items: center; gap: 8px; margin-left: auto; float: none !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-posting-form-actions .nice-select,
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-posting-form-actions select {
            height: 36px !important; line-height: 34px !important; border-radius: 999px !important; background: rgba(255,255,255,.04) !important;
            border: 1px solid rgba(255,255,255,.1) !important; color: #e2e8f0 !important; font-size: 12px !important;
        }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-posting-form-actions .nice-select .list { background: #0d1220 !important; border: 1px solid rgba(255,255,255,.1) !important; border-radius: 14px !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-posting-form-actions .nice-select .option { color: #cbd5e1 !important; }
        html body.gdc-tab-only.activity #youzify-wall-form.youzify-wall-form input[type="submit"],
        html body.gdc-tab-only.activity #youzify-wall-form.youzify-wall-form button[type="submit"] {
            height: 38px !important; padding: 0 22px !important; border-radius: 999px !important; border: 0 !important;
            background: linear-gradient(135deg, #b608c9, #3b82f6) !important; color: #fff !important;
            font-size: 12px !important; font-weight: 800 !important; letter-spacing: .08em; text-transform: uppercase; box-shadow: 0 10px 26px -10px rgba(182,8,201,.8) !important; cursor: pointer;
        }
        html body.gdc-tab-only.activity #youzify-wall-form.youzify-wall-form input[type="submit"]:disabled { opacity: .55 !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .youzify-form-attachments { background: transparent !important; border-color: rgba(255,255,255,.08) !important; }

        /* Stream cards */
        html body.gdc-tab-only.activity #activity-stream { margin: 0 !important; padding: 0 !important; border: 0 !important; }
        html body.gdc-tab-only.activity #activity-stream > li.activity-item {
            list-style: none; margin: 0 0 14px !important; padding: 18px 20px 14px !important; overflow: visible !important;
            background: linear-gradient(160deg, rgba(255,255,255,.045), rgba(255,255,255,.012)), rgba(11,14,20,.7) !important;
            border: 1px solid rgba(255,255,255,.08) !important; border-radius: 22px !important; box-shadow: 0 18px 44px -30px rgba(0,0,0,.9) !important;
            transition: border-color .2s ease;
        }
        html body.gdc-tab-only.activity #activity-stream > li.activity-item:hover { border-color: rgba(255,255,255,.14) !important; }
        html body.gdc-tab-only.activity #activity-stream > li .activity-content { margin: 0 !important; padding: 0 !important; background: transparent !important; border: 0 !important; width: auto !important; }
        html body.gdc-tab-only.activity .activity-header { position: relative; display: flex !important; align-items: center; gap: 12px; margin: 0 0 12px !important; padding: 0 34px 0 0 !important; }
        html body.gdc-tab-only.activity .activity-header .activity-avatar { flex: 0 0 auto; width: 44px !important; height: 44px !important; margin: 0 !important; float: none !important; }
        html body.gdc-tab-only.activity .activity-header .activity-avatar img { width: 44px !important; height: 44px !important; border-radius: 50% !important; object-fit: cover; box-shadow: 0 0 0 2px rgba(255,255,255,.08); }
        html body.gdc-tab-only.activity .activity-head { flex: 1 1 auto; min-width: 0; margin: 0 !important; }
        html body.gdc-tab-only.activity .activity-head p { word-break: normal !important; overflow-wrap: anywhere; margin: 0 0 3px !important; color: #94a3b8 !important; font-size: 14px !important; line-height: 1.4 !important; }
        html body.gdc-tab-only.activity .activity-head p a { color: #f8fafc !important; font-weight: 700 !important; }
        html body.gdc-tab-only.activity .activity-head p a img.avatar { display: none !important; }
        html body.gdc-tab-only.activity .youzify-timestamp-area,
        html body.gdc-tab-only.activity .youzify-timestamp-area a,
        html body.gdc-tab-only.activity .activity-time-since,
        html body.gdc-tab-only.activity .time-since { color: #64748b !important; font-size: 11.5px !important; font-weight: 600 !important; text-transform: none !important; letter-spacing: 0 !important; }
        html body.gdc-tab-only.activity .youzify-show-item-tools {
            position: absolute !important; top: 0; right: 0; width: 30px; height: 30px; display: grid !important; place-items: center;
            border-radius: 50%; color: #64748b !important; cursor: pointer;
        }
        html body.gdc-tab-only.activity .youzify-show-item-tools:hover { background: rgba(255,255,255,.06); color: #fff !important; }
        html body.gdc-tab-only.activity .activity-inner,
        html body.gdc-tab-only.activity .activity-inner p { color: #e2e8f0 !important; font-size: 15px !important; line-height: 1.6 !important; background: transparent !important; }
        html body.gdc-tab-only.activity .activity-inner { margin: 0 0 12px !important; padding: 0 !important; }
        html body.gdc-tab-only.activity .activity-inner a { color: #67e8f9 !important; }
        html body.gdc-tab-only.activity .youzify-post-attachments { margin: 0 0 12px !important; }
        html body.gdc-tab-only.activity .youzify-post-attachments img,
        html body.gdc-tab-only.activity .activity-inner img { border-radius: 16px !important; max-width: 100%; height: auto; }
        html body.gdc-tab-only.activity .youzify-img-with-padding { padding: 0 !important; background: transparent !important; display: inline-block; max-width: 100%; }

        /* Embeds (group joined/created, blog posts, shared items) */
        html body.gdc-tab-only.activity .youzify-activity-embed { margin: 0 0 12px !important; }
        html body.gdc-tab-only.activity .youzify-wall-embed,
        html body.gdc-tab-only.activity .youzify-wall-embed-post,
        html body.gdc-tab-only.activity .youzify-activity-embed > div {
            position: relative; overflow: hidden !important; width: 100% !important; margin: 0 !important;
            background: rgba(5,7,12,.6) !important; border: 1px solid rgba(255,255,255,.08) !important; border-radius: 18px !important; box-shadow: none !important;
        }
        html body.gdc-tab-only.activity .youzify-wall-embed .youzify-cover { width: 100% !important; height: 140px !important; margin: 0 !important; overflow: hidden; background: linear-gradient(135deg, rgba(182,8,201,.35), rgba(59,130,246,.25)); }
        html body.gdc-tab-only.activity .youzify-wall-embed .youzify-cover picture,
        html body.gdc-tab-only.activity .youzify-wall-embed .youzify-cover img { display: block; width: 100% !important; height: 100% !important; max-width: none !important; object-fit: cover; }
        html body.gdc-tab-only.activity .youzify-wall-embed-group .youzify-embed-avatar,
        html body.gdc-tab-only.activity .youzify-wall-embed-user .youzify-embed-avatar {
            position: relative !important; display: block; width: 84px !important; height: 84px !important; margin: -42px 0 0 18px !important; padding: 0 !important;
            border-radius: 22px !important; overflow: hidden; border: 3px solid #0b0e14 !important; background: #0b0e14 !important; box-shadow: 0 10px 30px rgba(0,0,0,.5); top: auto !important; left: auto !important; transform: none !important;
        }
        html body.gdc-tab-only.activity .youzify-wall-embed .youzify-embed-avatar picture,
        html body.gdc-tab-only.activity .youzify-wall-embed .youzify-embed-avatar img { display: block; width: 100% !important; height: 100% !important; object-fit: cover; border-radius: 0 !important; }
        html body.gdc-tab-only.activity .youzify-wall-embed .youzify-embed-data {
            display: flex !important; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;
            width: auto !important; margin: 0 !important; padding: 10px 18px 16px !important; background: transparent !important; text-align: left !important;
        }
        html body.gdc-tab-only.activity .youzify-embed-head { width: auto !important; margin: 0 !important; text-align: left !important; }
        html body.gdc-tab-only.activity .youzify-embed-name { color: #fff !important; font-size: 16px !important; font-weight: 800 !important; }
        html body.gdc-tab-only.activity .youzify-embed-meta,
        html body.gdc-tab-only.activity .youzify-embed-meta * { color: #94a3b8 !important; font-size: 12.5px !important; }
        html body.gdc-tab-only.activity .youzify-embed-action a,
        html body.gdc-tab-only.activity .youzify-embed-action button {
            border-radius: 999px !important; background: rgba(255,255,255,.06) !important; border: 1px solid rgba(255,255,255,.12) !important; color: #fff !important; font-size: 12px !important;
        }
        html body.gdc-tab-only.activity .youzify-wall-embed-post .youzify-post-title a,
        html body.gdc-tab-only.activity .youzify-activity-embed a.youzify-post-title,
        html body.gdc-tab-only.activity .youzify-activity-embed h3 a { color: #fff !important; font-weight: 800 !important; }
        html body.gdc-tab-only.activity .youzify-activity-embed .youzify-post-meta,
        html body.gdc-tab-only.activity .youzify-activity-embed .youzify-post-meta * { color: #94a3b8 !important; }
        html body.gdc-tab-only.activity .youzify-activity-embed .youzify-read-more,
        html body.gdc-tab-only.activity .youzify-activity-embed .youzify-read-more * { color: #e2e8f0 !important; background: transparent !important; }

        /* Statistics + action bar */
        html body.gdc-tab-only.activity .youzify-activity-statistics {
            display: flex; align-items: center; gap: 14px; margin: 0 !important; padding: 0 0 10px !important;
            background: transparent !important; border: 0 !important; color: #64748b !important; font-size: 12px !important;
        }
        html body.gdc-tab-only.activity .youzify-activity-statistics:empty { display: none; }
        html body.gdc-tab-only.activity .youzify-activity-statistics a { color: #94a3b8 !important; }
        html body.gdc-tab-only.activity .activity-meta {
            display: flex !important; flex-wrap: wrap; align-items: center; gap: 6px; margin: 0 !important; padding: 10px 0 0 !important;
            background: transparent !important; border: 0 !important; border-top: 1px solid rgba(255,255,255,.07) !important;
        }
        html body.gdc-tab-only.activity .activity-meta a.button,
        html body.gdc-tab-only.activity .activity-meta .button,
        html body.gdc-tab-only.activity .activity-meta button {
            display: inline-flex !important; align-items: center; gap: 7px; height: 34px; margin: 0 !important; padding: 0 14px !important;
            border-radius: 999px !important; font-size: 12.5px !important; font-weight: 700 !important; text-transform: none !important; letter-spacing: 0 !important;
            color: #94a3b8 !important; background: transparent !important; border: 1px solid transparent !important; box-shadow: none !important; float: none !important;
            transition: color .15s, background .15s, border-color .15s;
        }
        html body.gdc-tab-only.activity .activity-meta a.button:hover,
        html body.gdc-tab-only.activity .activity-meta button:hover { color: #fff !important; background: rgba(255,255,255,.06) !important; border-color: rgba(255,255,255,.1) !important; }
        html body.gdc-tab-only.activity .activity-meta a.button i,
        html body.gdc-tab-only.activity .activity-meta a.button::before { color: inherit !important; }
        html body.gdc-tab-only.activity .activity-meta a.unfav,
        html body.gdc-tab-only.activity .activity-meta a.button.unfav { color: #f472b6 !important; }

        /* Comments */
        html body.gdc-tab-only.activity .activity-comments { margin: 0 !important; padding: 0 !important; background: transparent !important; border: 0 !important; }
        html body.gdc-tab-only.activity .activity-comments > ul { margin: 10px 0 0 !important; padding: 0 !important; border: 0 !important; background: transparent !important; }
        html body.gdc-tab-only.activity .activity-comments li {
            list-style: none; margin: 0 0 8px !important; padding: 10px 12px !important; border: 0 !important; border-radius: 16px !important; background: rgba(255,255,255,.035) !important;
        }
        html body.gdc-tab-only.activity .activity-comments li li { background: rgba(255,255,255,.025) !important; }
        html body.gdc-tab-only.activity .acomment-avatar img { width: 32px !important; height: 32px !important; border-radius: 50% !important; }
        html body.gdc-tab-only.activity .acomment-meta,
        html body.gdc-tab-only.activity .acomment-meta * { color: #64748b !important; font-size: 12px !important; }
        html body.gdc-tab-only.activity .acomment-meta a:first-child { color: #f8fafc !important; font-weight: 700 !important; font-size: 13px !important; }
        html body.gdc-tab-only.activity .acomment-content,
        html body.gdc-tab-only.activity .acomment-content p { color: #e2e8f0 !important; font-size: 14px !important; line-height: 1.55 !important; }
        html body.gdc-tab-only.activity .acomment-options a { color: #94a3b8 !important; font-size: 12px !important; }
        html body.gdc-tab-only.activity .ac-form { margin: 10px 0 0 !important; padding: 10px !important; border-radius: 16px !important; background: rgba(255,255,255,.03) !important; border: 1px solid rgba(255,255,255,.07) !important; }
        html body.gdc-tab-only.activity .ac-form .ac-reply-content { margin: 0 !important; padding: 0 !important; display: flex; gap: 8px; align-items: flex-end; flex-wrap: wrap; }
        html body.gdc-tab-only.activity .ac-form .ac-textarea { flex: 1 1 220px; margin: 0 !important; background: transparent !important; border: 0 !important; }
        html body.gdc-tab-only.activity .ac-form textarea,
        html body.gdc-tab-only.activity .ac-form .ac-input {
            width: 100% !important; min-height: 40px !important; padding: 10px 12px !important; background: rgba(5,7,12,.6) !important; color: #f1f5f9 !important;
            border: 1px solid rgba(255,255,255,.1) !important; border-radius: 12px !important; font-size: 14px !important;
        }
        html body.gdc-tab-only.activity .ac-form input[type="submit"] {
            height: 36px !important; padding: 0 16px !important; border: 0 !important; border-radius: 999px !important;
            background: linear-gradient(135deg, #b608c9, #3b82f6) !important; color: #fff !important; font-size: 12px !important; font-weight: 800 !important;
        }
        html body.gdc-tab-only.activity .ac-form .ac-reply-cancel,
        html body.gdc-tab-only.activity .ac-form a { color: #94a3b8 !important; font-size: 12px !important; }

        /* Load more + empty feed */
        html body.gdc-tab-only.activity li.load-more,
        html body.gdc-tab-only.activity li.load-newest {
            list-style: none; margin: 6px 0 0 !important; padding: 0 !important; background: transparent !important; border: 0 !important; box-shadow: none !important; text-align: center;
        }
        html body.gdc-tab-only.activity li.load-more a,
        html body.gdc-tab-only.activity li.load-newest a {
            display: inline-flex !important; align-items: center; justify-content: center; height: 42px; padding: 0 26px !important; border-radius: 999px !important;
            background: rgba(255,255,255,.05) !important; border: 1px solid rgba(255,255,255,.14) !important; color: #e2e8f0 !important;
            font-size: 12px !important; font-weight: 800 !important; letter-spacing: .1em; text-transform: uppercase; text-decoration: none !important;
        }
        html body.gdc-tab-only.activity li.load-more a:hover { border-color: rgba(182,8,201,.5) !important; background: rgba(182,8,201,.12) !important; }
        html body.gdc-tab-only.activity #message.info,
        html body.gdc-tab-only.activity .youzify-info-msg,
        html body.gdc-tab-only.activity div#message {
            margin: 6px 0 !important; padding: 28px 22px !important; border-radius: 22px !important; text-align: center;
            background: rgba(11,14,20,.6) !important; border: 1px dashed rgba(255,255,255,.14) !important; color: #94a3b8 !important; box-shadow: none !important;
        }
        html body.gdc-tab-only.activity div#message p { color: #94a3b8 !important; margin: 0 !important; }

        /* Item tools menu, reactions bar, dialogs */
        html body.gdc-tab-only.activity .youzify-item-tools,
        html body.gdc-tab-only.activity .youzify-item-tools-menu {
            background: #0d1220 !important; border: 1px solid rgba(255,255,255,.1) !important; border-radius: 14px !important; box-shadow: 0 24px 60px rgba(0,0,0,.6) !important;
        }
        html body.gdc-tab-only.activity .youzify-item-tools.youzify-activity-tools {
            display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 12px !important; padding: 8px !important; background: rgba(255,255,255,.035) !important; box-shadow: none !important;
        }
        html body.gdc-tab-only.activity .youzify-item-tools .youzify-item-tool {
            display: inline-flex !important; align-items: center; gap: 8px; margin: 0 !important; padding: 4px 12px 4px 4px !important; border-radius: 999px !important;
            color: #cbd5e1 !important; background: rgba(255,255,255,.04) !important; border: 1px solid rgba(255,255,255,.08) !important; cursor: pointer; float: none !important;
        }
        html body.gdc-tab-only.activity .youzify-item-tools .youzify-item-tool:hover { background: rgba(255,255,255,.08) !important; color: #fff !important; }
        html body.gdc-tab-only.activity .youzify-item-tools .youzify-tool-icon {
            display: grid !important; place-items: center; width: 26px !important; height: 26px !important; border-radius: 50% !important;
            background: rgba(255,255,255,.08) !important; color: #e2e8f0 !important; font-size: 12px !important; margin: 0 !important;
        }
        html body.gdc-tab-only.activity .youzify-item-tools .youzify-tool-icon i { color: inherit !important; font-size: 12px !important; }
        html body.gdc-tab-only.activity .youzify-item-tools .youzify-delete-tool .youzify-tool-icon,
        html body.gdc-tab-only.activity .youzify-item-tools [class*="delete"] .youzify-tool-icon { background: rgba(239,68,68,.18) !important; color: #fca5a5 !important; }
        html body.gdc-tab-only.activity .youzify-item-tools .youzify-tool-name { color: inherit !important; font-size: 12.5px !important; font-weight: 600 !important; margin: 0 !important; }
        html body.gdc-tab-only .yzpr-bar {
            background: rgba(13,18,32,.96) !important; border: 1px solid rgba(255,255,255,.12) !important; border-radius: 999px !important;
            box-shadow: 0 14px 40px rgba(0,0,0,.5), 0 0 16px rgba(182,8,201,.15) !important;
        }
        html body.gdc-tab-only .yzpr-bar-item { background: transparent !important; }
        html body.gdc-tab-only .yzpr-bar-item img { filter: none !important; }
        html body.gdc-tab-only.activity .youzify-dialog .youzify-dialog-box,
        html body.gdc-tab-only.activity .youzify-modal {
            background: #0d1220 !important; color: #e2e8f0 !important; border: 1px solid rgba(255,255,255,.1) !important; border-radius: 20px !important;
        }

        @media (max-width: 600px) {
            html body.gdc-tab-only.activity #buddypress,
            html body.gdc-tab-only.activity .youzify-main-column { padding: 10px 10px 30px !important; }
            html body.gdc-tab-only.activity .youzify-main-column #buddypress { padding: 0 !important; }
            html body.gdc-tab-only.activity #subnav.item-list-tabs { border-radius: 16px !important; padding: 6px !important; }
            html body.gdc-tab-only.activity #subnav.item-list-tabs > ul > li > a { height: 32px; padding: 0 11px !important; font-size: 11.5px !important; }
            html body.gdc-tab-only.activity #subnav #activity-filter-select { margin-left: 0 !important; width: 100%; }
            html body.gdc-tab-only.activity #subnav #activity-filter-select .nice-select { flex: 1; }
            html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-options { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
            html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-options::-webkit-scrollbar { display: none; }
            html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-opts-item { flex: 0 0 auto; }
            html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-textarea { font-size: 16px !important; }
            html body.gdc-tab-only.activity #youzify-wall-form .youzify-wall-actions { flex-direction: row !important; align-items: center !important; justify-content: flex-start !important; padding: 10px 12px 12px !important; }
            html body.gdc-tab-only.activity #youzify-wall-form .youzify-form-tools { flex: 1 1 auto; margin: 0 !important; padding: 0 !important; }
            html body.gdc-tab-only.activity #youzify-wall-form .youzify-posting-form-actions { width: 100%; margin: 0 !important; padding: 0 !important; }
            html body.gdc-tab-only.activity #youzify-wall-form .youzify-posting-form-actions input[type="submit"] { flex: 1; }
            html body.gdc-tab-only.activity #activity-stream > li.activity-item { padding: 14px 14px 10px !important; border-radius: 18px !important; }
            html body.gdc-tab-only.activity .activity-meta a.button { padding: 0 10px !important; height: 32px; }
            html body.gdc-tab-only.activity .youzify-wall-embed .youzify-cover { height: 110px !important; }
            html body.gdc-tab-only.activity .youzify-wall-embed-group .youzify-embed-avatar { width: 68px !important; height: 68px !important; margin-top: -34px !important; }
            html body.gdc-tab-only.activity .ac-form textarea { font-size: 16px !important; }
        }

        html body.gdc-tab-only.activity .gs-hubbar {
            display: flex; align-items: center; gap: 10px; margin: 0 0 14px; padding: 8px 10px; border-radius: 18px;
            background: rgba(11,14,20,.6); border: 1px solid rgba(255,255,255,.08);
        }
        html body.gdc-tab-only.activity .gs-hubbar__label { flex: 0 0 auto; padding-left: 6px; color: #64748b; font-size: 11px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; }
        html body.gdc-tab-only.activity .gs-hubbar__chips { display: flex; gap: 6px; min-width: 0; overflow-x: auto; padding: 2px; scrollbar-width: thin; }
        html body.gdc-tab-only.activity .gs-hubchip {
            flex: 0 0 auto; display: inline-flex; align-items: center; gap: 8px; max-width: 230px; height: 36px; padding: 0 14px 0 4px; border-radius: 999px;
            color: #cbd5e1 !important; text-decoration: none !important; background: rgba(255,255,255,.04); border: 1px solid rgba(255,255,255,.08);
            font-size: 12.5px; font-weight: 700; transition: color .15s, border-color .15s, background .15s;
        }
        html body.gdc-tab-only.activity .gs-hubchip img { width: 28px; height: 28px; border-radius: 50%; object-fit: cover; flex: 0 0 auto; }
        html body.gdc-tab-only.activity .gs-hubchip span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        html body.gdc-tab-only.activity .gs-hubchip__all { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: rgba(255,255,255,.08); flex: 0 0 auto; }
        html body.gdc-tab-only.activity .gs-hubchip__all svg { width: 15px; height: 15px; }
        html body.gdc-tab-only.activity .gs-hubchip em { font-style: normal; font-size: 11px; padding: 2px 7px; border-radius: 99px; background: rgba(255,255,255,.1); }
        html body.gdc-tab-only.activity .gs-hubchip:hover { color: #fff !important; border-color: rgba(255,255,255,.2); }
        html body.gdc-tab-only.activity .gs-hubchip.is-active { color: #fff !important; background: linear-gradient(135deg, rgba(182,8,201,.55), rgba(59,130,246,.45)); border-color: rgba(255,255,255,.16); box-shadow: 0 8px 22px -10px rgba(182,8,201,.8); }
        html body.gdc-tab-only.activity .gs-hubbar__empty {
            display: flex; flex-direction: column; gap: 4px; margin: 0 0 16px; padding: 22px; border-radius: 20px; text-align: center;
            background: rgba(11,14,20,.6); border: 1px dashed rgba(255,255,255,.14); color: #94a3b8; font-size: 13.5px;
        }
        html body.gdc-tab-only.activity .gs-hubbar__empty b { color: #fff; font-size: 15px; }
        html body.gdc-tab-only.activity #youzify-wall-form .gs-postto { display: flex !important; align-items: center; gap: 8px; margin: 0 !important; float: none !important; }
        html body.gdc-tab-only.activity #youzify-wall-form .gs-postto label { margin: 0 !important; color: #94a3b8 !important; font-size: 12px !important; font-weight: 700 !important; white-space: nowrap; }
        html body.gdc-tab-only.activity #youzify-wall-form .gs-postto select,
        html body.gdc-tab-only.activity #youzify-wall-form .gs-postto .nice-select {
            height: 36px !important; line-height: 34px !important; max-width: 220px; border-radius: 999px !important; padding: 0 30px 0 14px !important; float: none !important;
            background: rgba(182,8,201,.12) !important; border: 1px solid rgba(182,8,201,.4) !important; color: #fff !important; font-size: 12.5px !important; font-weight: 700 !important;
        }
        html body.gdc-tab-only.activity #youzify-wall-form .gs-postto .nice-select .current { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        html body.gdc-tab-only.activity #youzify-wall-form .gs-postto .nice-select .list { background: #0d1220 !important; border: 1px solid rgba(255,255,255,.1) !important; border-radius: 14px !important; max-height: 280px; overflow-y: auto; }
        html body.gdc-tab-only.activity #youzify-wall-form .gs-postto .nice-select .option { color: #cbd5e1 !important; }
        @media (max-width: 600px) {
            html body.gdc-tab-only.activity .gs-hubbar__label { display: none; }
            html body.gdc-tab-only.activity #youzify-wall-form .gs-postto { width: 100%; }
            html body.gdc-tab-only.activity #youzify-wall-form .gs-postto select,
            html body.gdc-tab-only.activity #youzify-wall-form .gs-postto .nice-select { flex: 1; max-width: none; }
        }
EOCSS;
}

/** The feed styles scoped to the native Activity tab (.gs-act-native on the profile's Apps page). */
function gend_society_act_feed_css_native() {
    $css = gend_society_act_feed_css();
    $css = preg_replace( '/^\s*html:has\(body\.gdc-tab-only\.activity\)[^\n]*\n/m', '', $css );
    return str_replace( array( 'html body.gdc-tab-only.activity ', 'html body.gdc-tab-only ' ), 'html body .gs-act-native[data-gs-activity] ', $css );
}

/** A request for the feed from the native Activity tab (?gdc_tab_only=1&gs_act_native=1): content only, no frame helpers. */
function gend_society_act_native_req() {
    return ! empty( $_GET['gdc_tab_only'] ) && ! empty( $_GET['gs_act_native'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

// "Show" filter from the native tab (?gs_afilter=), instead of BuddyPress's site-wide bp-activity-filter cookie.
add_filter( 'bp_after_has_activities_parse_args', function ( $r ) {
    if ( ! is_array( $r ) || empty( $_GET['gdc_tab_only'] ) || ! isset( $_GET['gs_afilter'] ) ) return $r; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $f = sanitize_text_field( wp_unslash( $_GET['gs_afilter'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( '' === $f || '-1' === $f ) {
        $r['action'] = false;
        $r['type']   = false;
        return $r;
    }
    if ( ! function_exists( 'bp_activity_get_actions_for_context' ) ) return $r;
    $want  = array_filter( array_map( 'trim', explode( ',', $f ) ) );
    $known = wp_list_pluck( bp_activity_get_actions_for_context(), 'key' );
    if ( ! $want || array_diff( $want, $known ) ) return $r;
    $r['action'] = implode( ',', $want );
    $r['type']   = $r['action'];
    return $r;
}, 5 );

// ─── Activity filters: "Groups" → "Integration Hubs", listed first ───────────────
add_action( 'bp_setup_nav', 'gend_society_activity_hubs_subnav', 1000 );
function gend_society_activity_hubs_subnav() {
    if ( ! function_exists( 'buddypress' ) || ! bp_is_active( 'activity' ) || ! bp_is_active( 'groups' ) ) return;
    $nav = buddypress()->members->nav ?? null;
    if ( ! $nav || ! method_exists( $nav, 'edit_nav' ) ) return;
    $slug = function_exists( 'bp_get_groups_slug' ) ? bp_get_groups_slug() : 'groups';
    $nav->edit_nav( array( 'name' => __( 'Web apps', 'gend-society' ), 'position' => 5 ), $slug, bp_get_activity_slug() );
}

// Inside the iframed feed / settings popup, links that stay in that section keep ?gdc_tab_only=1 (so the filters don't load
// the whole profile again inside the frame); every other link opens in the main window.
add_action( 'wp_footer', 'gend_society_tab_only_keep_links', 99 );
function gend_society_tab_only_keep_links() {
    if ( empty( $_GET['gdc_tab_only'] ) || gend_society_act_native_req() || ! function_exists( 'bp_is_user' ) || ! bp_is_user() ) return;
    $base = function_exists( 'bp_displayed_user_url' ) ? bp_displayed_user_url() : ( function_exists( 'bp_displayed_user_domain' ) ? bp_displayed_user_domain() : '' );
    if ( ! $base ) return;
    // Stay inside the frame for links within the section it shows (the activity feed, or the settings popup's tabs).
    $component = function_exists( 'bp_current_component' ) ? (string) bp_current_component() : '';
    $section   = ( $component && ! empty( buddypress()->{$component}->slug ) ) ? buddypress()->{$component}->slug : bp_get_activity_slug();
    $path      = wp_parse_url( trailingslashit( $base ) . $section . '/', PHP_URL_PATH );
    ?>
    <script id="gdc-tab-only-links">
    (function () {
        var keep = <?php echo wp_json_encode( (string) $path ); ?>;
        document.addEventListener('click', function (e) {
            var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
            if (!a || e.defaultPrevented || a.target === '_blank') return;
            var href = a.getAttribute('href') || '';
            if (href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) return;
            var u; try { u = new URL(a.href, location.href); } catch (err) { return; }
            if (u.origin === location.origin && u.pathname.indexOf(keep) === 0) {
                if (!u.searchParams.has('gdc_tab_only')) { u.searchParams.set('gdc_tab_only', '1'); a.href = u.toString(); }
                a.target = '_self';
            } else {
                a.target = '_top';
            }
        }, true);
    })();
    </script>
    <?php
}

// ─── ?gdc_tab_only=1 — server-side lightening ────────────────────────────────
// The CSS stripper above only HIDES the page chrome; everything still
// rendered and enqueued, which made the App Projects → Activity iframe load
// the full profile stack (custom header + balances, profile-page embed,
// frontend bar, mini-cart, BOTH chat widgets). Skip all of it at the source
// — the iframe shows only the feed, so none of it can ever be seen.
add_filter( 'show_admin_bar', function ( $show ) {
    return empty( $_GET['gdc_tab_only'] ) ? $show : false;
}, 60 );

add_action( 'wp', 'gend_society_tab_only_lighten', 1 );
function gend_society_tab_only_lighten() {
    if ( empty( $_GET['gdc_tab_only'] ) ) return;
    // Heavy per-request renders (each does its own queries).
    remove_action( 'youzify_profile_before_header', 'gend_society_render_profile_header', 1 );
    // Profile Styling (inc/profile-styling.php) swaps the header hook for its own renderer; drop that too, or the
    // full header (and its PJAX nav script, which hijacks the feed filters) renders inside the iframe.
    remove_action( 'youzify_profile_before_header', 'gend_society_ps_render_header', 1 );
    remove_action( 'bp_before_member_home_content', 'gend_society_inject_profile_page_embed', 1 );
    remove_action( 'wp_footer', 'gend_society_render_wallet_source', 5 );
    remove_action( 'wp_footer', 'gend_society_render_frontend_bar', 5 );
    remove_action( 'wp_footer', 'gend_society_inject_mini_cart', 20 );
    remove_action( 'wp_footer', 'gend_society_invest_footer_assets', 50 );
    // Chat widgets (LEO + email-manager) — dead weight inside an iframe;
    // the parent page already has both.
    remove_action( 'wp_footer', 'aipa_widget_render_footer', 99999 );
    remove_action( 'wp_enqueue_scripts', 'aipa_widget_register_scripts', 5 );
    remove_action( 'wp_enqueue_scripts', 'aipa_widget_load_assets', 10 );
    remove_action( 'wp_enqueue_scripts', 'em_chat_widget_enqueue', 20 );
    remove_action( 'wp_footer', 'em_chat_widget_mount', 50 );
    if ( class_exists( 'Gend_Society_AI_Widget' ) ) {
        remove_action( 'wp_footer', array( 'Gend_Society_AI_Widget', 'render_footer' ), 99999 );
        remove_action( 'wp_enqueue_scripts', array( 'Gend_Society_AI_Widget', 'enqueue' ), 5 );
    }
}

// Asset diet — same pattern as gdc_topup_embed_trim_assets but keeping the
// BuddyPress/Youzify stack the feed runs on. Runs twice: normal enqueue
// pass + right before footer prints (late block/render-time enqueues).
add_action( 'wp_enqueue_scripts', 'gend_society_tab_only_trim_assets', 9999 );
add_action( 'wp_print_footer_scripts', 'gend_society_tab_only_trim_assets', 1 );
function gend_society_tab_only_trim_assets() {
    if ( empty( $_GET['gdc_tab_only'] ) ) return;
    $kill = array( 'aipa-widget', 'leo-flow', 'leo-widget', 'gs-frontend-bar', 'gs-template-modal', 'gs-site-editor', 'gs-animation', 'em-chat', 'em-inbox', 'gdc-membership', 'membership-system', 'gdc-customer-shared', 'woocommerce', 'wc-', 'wc_', 'elementor', 'sourcebuster' );
    $keep = array( 'youzify', 'yz-', 'yzpr', 'bp-', 'buddypress', 'jquery', 'wp-', 'dashicons', 'admin-bar' );
    $hit  = function ( $h ) use ( $kill, $keep ) {
        $h = (string) $h;
        foreach ( $keep as $k ) { if ( strpos( $h, $k ) !== false ) return false; }
        foreach ( $kill as $k ) { if ( strpos( $h, $k ) === 0 ) return true; }
        return false;
    };
    global $wp_scripts, $wp_styles;
    if ( $wp_scripts && ! empty( $wp_scripts->registered ) ) {
        foreach ( array_keys( $wp_scripts->registered ) as $h ) { if ( $hit( $h ) ) wp_dequeue_script( $h ); }
    }
    if ( $wp_styles && ! empty( $wp_styles->registered ) ) {
        foreach ( array_keys( $wp_styles->registered ) as $h ) { if ( $hit( $h ) ) wp_dequeue_style( $h ); }
    }
}

// ─── Activity feed Share popup (gdc_tab_only iframe) ─────────────────────────
// Replaces the Youzify "Share" button behaviour on the iframed activity feed
// with the same share panel used by the chat widget's "＋ Invite new" popup —
// rendered in SHARE mode, so every tab's messaging is about sharing that
// activity post. The modal centers itself in the VISIBLE part of the
// auto-sized iframe by reading the parent viewport (same origin), instead of
// landing at the top of the feed.
add_action( 'wp_footer', 'gend_society_tab_only_share_modal', 20 );
function gend_society_tab_only_share_modal() {
    if ( empty( $_GET['gdc_tab_only'] ) || ! is_user_logged_in() ) return;
    if ( ! function_exists( 'bp_is_activity_component' ) || ! bp_is_activity_component() ) return;
    // 2026-11-14: Social Profiles ships one Share popup for every feed (share to a feed + this send panel inside it).
    if ( function_exists( 'gend_cm_share_assets' ) ) return;
    ?>
    <div class="gdc-act-share" data-gdc-share hidden>
        <div class="gdc-act-share__backdrop" data-gdc-share-close></div>
        <div class="gdc-act-share__modal" data-gdc-share-modal role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Share this post', 'gend-society' ); ?>">
            <button type="button" class="gdc-act-share__x" data-gdc-share-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
            <div class="gdc-act-share__body" data-gdc-share-body></div>
        </div>
    </div>
    <style id="gdc-act-share-css">
        .gdc-act-share { position: fixed; inset: 0; z-index: 999999; }
        .gdc-act-share[hidden] { display: none; }
        .gdc-act-share__backdrop {
            position: absolute; inset: 0;
            background: rgba(2,8,23,.8);
            backdrop-filter: blur(5px);
            -webkit-backdrop-filter: blur(5px);
        }
        .gdc-act-share__modal {
            position: absolute; left: 50%; top: 50%;
            transform: translate(-50%, -50%);
            width: min(1100px, 94vw);
            max-height: 86vh;
            overflow-y: auto;
            background: #0a1019;
            border: 1px solid rgba(110,193,228,.25);
            border-radius: 20px;
            box-shadow: 0 60px 160px rgba(0,0,0,.65), 0 0 30px rgba(182,8,201,.14);
            padding: 22px;
        }
        .gdc-act-share__modal::-webkit-scrollbar { width: 8px; }
        .gdc-act-share__modal::-webkit-scrollbar-thumb { background: rgba(110,193,228,.35); border-radius: 999px; }
        .gdc-act-share__x {
            position: sticky; top: 0; float: right; z-index: 3;
            width: 34px; height: 34px; border-radius: 999px;
            background: rgba(15,23,42,.9); color: #f1f5f9;
            border: 1px solid rgba(148,163,184,.3);
            font-size: 20px; line-height: 1; cursor: pointer;
        }
        .gdc-act-share__loading {
            display: flex; align-items: center; gap: 10px; justify-content: center;
            padding: 60px 0; color: #94a3b8;
        }
        .gdc-act-share__spin {
            width: 18px; height: 18px; border-radius: 50%;
            border: 2px solid rgba(110,193,228,.25); border-top-color: #6ec1e4;
            animation: gdcActShareSpin .8s linear infinite;
        }
        @keyframes gdcActShareSpin { to { transform: rotate(360deg); } }
    </style>
    <script id="gdc-act-share-js">
    (function () {
        var root  = document.querySelector('[data-gdc-share]');
        if ( ! root ) return;
        var modal = root.querySelector('[data-gdc-share-modal]');
        var body  = root.querySelector('[data-gdc-share-body]');
        var ajax  = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
        var permBase = <?php echo wp_json_encode( home_url( '/activity/p/' ) ); ?>;
        var loadedKey = '', centerTimer = null;

        // Center in the VISIBLE slice of this document. Inside the profile's
        // auto-sized iframe the iframe box IS the viewport, so plain
        // fixed-centering lands mid-document; read the parent viewport
        // (same origin) to find what the member can actually see.
        function center() {
            var topVis = 0, visH = window.innerHeight;
            try {
                if ( window.parent && window.parent !== window && window.frameElement ) {
                    var r   = window.frameElement.getBoundingClientRect();
                    var pvh = window.parent.innerHeight;
                    var visTop    = Math.max( r.top, 0 );
                    var visBottom = Math.min( r.top + r.height, pvh );
                    if ( visBottom > visTop ) {
                        topVis = visTop - r.top;      // doc-Y of visible top
                        visH   = visBottom - visTop;  // visible height
                    }
                }
            } catch ( e ) { /* cross-origin or sandbox — viewport fallback */ }
            modal.style.top = ( topVis + visH / 2 ) + 'px';
            modal.style.transform = 'translate(-50%, -50%)';
            modal.style.maxHeight = Math.max( 340, visH - 48 ) + 'px';
        }

        function openShare( url, title ) {
            root.hidden = false;
            center();
            if ( centerTimer ) clearInterval( centerTimer );
            centerTimer = setInterval( center, 400 );
            var key = url + '|' + title;
            if ( loadedKey === key ) return;
            loadedKey = key;
            body.innerHTML = '<div class="gdc-act-share__loading"><span class="gdc-act-share__spin"></span><?php echo esc_js( __( 'Loading share options…', 'gend-society' ) ); ?></div>';
            fetch( ajax + '?action=gend_society_invite_panel_fragment&share_url=' + encodeURIComponent( url ) + '&share_title=' + encodeURIComponent( title || '' ), { credentials: 'same-origin' } )
                .then( function ( r ) { return r.text(); } )
                .then( function ( html ) {
                    body.innerHTML = html;
                    // Re-execute the panel's inline bootstrap scripts — HTML
                    // set via innerHTML never runs them.
                    body.querySelectorAll('script').forEach( function ( s ) {
                        var n = document.createElement('script');
                        if ( s.src ) { n.src = s.src; } else { n.textContent = s.textContent; }
                        s.parentNode.replaceChild( n, s );
                    } );
                    center();
                } )
                .catch( function () {
                    loadedKey = '';
                    body.innerHTML = '<p style="color:#94a3b8;text-align:center;padding:40px 0;"><?php echo esc_js( __( 'Could not load share options. Close and try again.', 'gend-society' ) ); ?></p>';
                } );
        }
        function closeShare() {
            root.hidden = true;
            if ( centerTimer ) { clearInterval( centerTimer ); centerTimer = null; }
        }
        root.addEventListener('click', function ( e ) {
            if ( e.target && e.target.closest && e.target.closest('[data-gdc-share-close]') ) closeShare();
        });
        document.addEventListener('keydown', function ( e ) {
            if ( e.key === 'Escape' && ! root.hidden ) closeShare();
        });

        // Capture-phase interception beats Youzify's own .share-activity
        // handler, so its top-of-feed share UI never opens.
        document.addEventListener('click', function ( e ) {
            var btn = e.target && e.target.closest && e.target.closest('.share-activity');
            if ( ! btn ) return;
            e.preventDefault();
            e.stopPropagation();
            var li = btn.closest('li');
            var id = ( btn.id || '' ).replace( 'ashare-', '' );
            if ( ! id && li ) id = ( li.id || '' ).replace( 'activity-', '' );
            var url = id ? permBase + id + '/' : window.location.href.split('?')[0];
            var title = '';
            if ( li ) {
                var hd = li.querySelector('.activity-header');
                if ( hd ) {
                    title = ( hd.textContent || '' ).replace( /\s+/g, ' ' ).trim();
                    // Drop the trailing timestamp fragment if present.
                    title = title.replace( /\s*·.*$/, '' ).slice( 0, 110 );
                }
            }
            openShare( url, title );
        }, true );
    })();
    </script>
    <?php
}

// ─── Member Profile Friends Page — Tabbed Interface ──────────────────────────
//
// Wraps the standard BP friends list in a two-tab layout:
//   Tab 1 "My Connections" → existing friends-loop content (unchanged)
//   Tab 2 "Sales Team"     → earnings dashboard (aas_earnings_endpoint_content)
//
// Hooks: bp_before_member_body / bp_after_member_body (fired by Youzify get_tabs()
// directly, so guaranteed to fire regardless of which BP template stack is active).
// Guards: bp_is_user_friends() ensures we only wrap the friends/connections page.

add_action( 'bp_before_member_body', 'gend_society_member_friends_tabs_open', 1 );
add_action( 'bp_before_member_body', 'gend_society_member_friends_center_css', 2 );

/** Connections pages (Friendships, Requests): everything centred (owner 2026-11-06). */
function gend_society_member_friends_center_css() {
    if ( ! function_exists( 'bp_is_user_friends' ) || ! bp_is_user_friends() ) return;
    ?>
    <style id="gs-member-friends-center-css">
    body.friends .youzify-page-main-content #subnav.item-list-tabs > ul { display: flex !important; flex-wrap: wrap; justify-content: center !important; align-items: center; gap: 12px; float: none !important; }
    body.friends .youzify-page-main-content #subnav.item-list-tabs > ul > li { float: none !important; }
    body.friends .youzify-page-main-content #subnav.item-list-tabs > ul > li.last,
    body.friends .youzify-page-main-content #subnav.item-list-tabs > ul > li.filter { margin: 0 !important; flex-basis: 100%; display: flex; justify-content: center; align-items: center; gap: 10px; }
    body.friends #friend-list.item-list { display: flex !important; flex-wrap: wrap; justify-content: center !important; gap: 20px; grid-template-columns: none !important; margin-left: auto !important; margin-right: auto !important; }
    body.friends #friend-list.item-list > li { flex: 0 1 340px; max-width: 100%; margin: 0 !important; text-align: center; }
    body.friends #friend-list.item-list > li :is(.item-avatar, .item, .item-title, .item-meta) { text-align: center; margin-left: auto; margin-right: auto; float: none !important; }
    body.friends #friend-list.item-list > li .action { display: flex; justify-content: center; flex-wrap: wrap; gap: 12px; float: none !important; position: static !important; }
    body.friends :is(#pag-top, #pag-bottom, .pagination) { display: flex; flex-direction: column; align-items: center; text-align: center; float: none; }
    body.friends :is(#pag-top, #pag-bottom, .pagination) > * { float: none !important; }
    body.friends .youzify-main-column > #message, body.friends .youzify-main-column #message.info { text-align: center; }
    </style>
    <?php
}
add_action( 'bp_after_member_body',  'gend_society_member_friends_tabs_close', 99 );

function gend_society_member_friends_tabs_open() {
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() ) {
        return;
    }
    if ( ! function_exists( 'bp_is_user_friends' ) || ! bp_is_user_friends() ) {
        return;
    }
    // Only wrap the main friends list, not sub-pages like /requests/
    if ( function_exists( 'bp_is_current_action' ) && bp_is_current_action( 'requests' ) ) {
        return;
    }
    ?>
    <style id="gs-member-friends-tabs-css">
    /* ── Member profile connections tab interface ─────────────────────────── */
    .gs-member-friends-wrap { width: 100%; }

    .gs-member-friends-tabs {
        display: flex;
        justify-content: center;
        gap: 12px;
        margin-bottom: 24px;
        border-bottom: 1px solid rgba(255,255,255,0.1);
        padding-bottom: 0;
    }
    .gs-member-friends-tab {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 22px;
        background: transparent;
        border: none;
        border-bottom: 2px solid transparent;
        color: #64748b;
        font-family: "Inter", sans-serif;
        font-size: 0.78rem;
        font-weight: 700;
        letter-spacing: 1.5px;
        text-transform: uppercase;
        cursor: pointer;
        transition: color 0.2s, border-color 0.2s;
        margin-bottom: -1px;
    }
    .gs-member-friends-tab:hover {
        color: rgba(255,255,255,0.85);
    }
    .gs-member-friends-tab.is-active {
        color: #b608c9;
        border-bottom-color: #b608c9;
    }

    .gs-member-friends-panel { display: none; }
    .gs-member-friends-panel.is-active { display: block; }

    /* Reuse the same futuristic chip used on the App Projects page —
       the .gs-tab-icon rules live in member-profile-pages.php's groups
       tabs stylesheet. We just need hover + active state selectors
       scoped to the friends tabs (the chip class itself is identical). */
    .gs-member-friends-tab .gs-tab-icon {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 26px;
        height: 26px;
        border-radius: 8px;
        background: rgba(255,255,255,0.025);
        border: 1px solid rgba(255,255,255,0.09);
        color: currentColor;
        flex-shrink: 0;
        transition:
            color 0.25s ease,
            background 0.25s ease,
            border-color 0.25s ease,
            transform 0.25s cubic-bezier(0.22,1,0.36,1),
            box-shadow 0.25s ease;
        opacity: 0;
        transform: scale(0.5) rotate(-10deg);
        animation: gsTabIconPower 0.5s cubic-bezier(0.34,1.56,0.64,1) forwards;
        animation-delay: calc(0.15s + var(--gs-tab-i, 0) * 0.07s);
    }
    .gs-member-friends-tab .gs-tab-icon svg {
        width: 14px;
        height: 14px;
        display: block;
        filter: drop-shadow(0 0 4px currentColor);
        opacity: 0.92;
    }
    .gs-member-friends-tab:hover .gs-tab-icon {
        color: #89C2E0;
        border-color: rgba(137,194,224,0.45);
        background: rgba(137,194,224,0.08);
        transform: translateY(-1px);
        box-shadow: 0 0 12px rgba(137,194,224,0.22);
    }
    .gs-member-friends-tab.is-active .gs-tab-icon {
        color: #b608c9;
        background: rgba(182,8,201,0.12);
        border-color: rgba(182,8,201,0.45);
        box-shadow:
            0 0 16px rgba(182,8,201,0.32),
            inset 0 0 6px rgba(182,8,201,0.20);
    }
    .gs-member-friends-tab.is-active .gs-tab-icon::after {
        content: "";
        position: absolute;
        top: 3px;
        right: 3px;
        width: 4px;
        height: 4px;
        border-radius: 50%;
        background: #b608c9;
        box-shadow: 0 0 6px #b608c9;
        animation: gsTabBeacon 1.6s ease-in-out infinite;
    }

    /* Per-tab stagger — applies to both groups + friends strips */
    .gs-member-groups-tabs  .gs-member-groups-tab:nth-of-type(1)  .gs-tab-icon,
    .gs-member-friends-tabs .gs-member-friends-tab:nth-of-type(1) .gs-tab-icon { --gs-tab-i: 0; }
    .gs-member-groups-tabs  .gs-member-groups-tab:nth-of-type(2)  .gs-tab-icon,
    .gs-member-friends-tabs .gs-member-friends-tab:nth-of-type(2) .gs-tab-icon { --gs-tab-i: 1; }
    .gs-member-groups-tabs  .gs-member-groups-tab:nth-of-type(3)  .gs-tab-icon,
    .gs-member-friends-tabs .gs-member-friends-tab:nth-of-type(3) .gs-tab-icon { --gs-tab-i: 2; }
    .gs-member-groups-tabs  .gs-member-groups-tab:nth-of-type(4)  .gs-tab-icon,
    .gs-member-friends-tabs .gs-member-friends-tab:nth-of-type(4) .gs-tab-icon { --gs-tab-i: 3; }
    .gs-member-groups-tabs  .gs-member-groups-tab:nth-of-type(5)  .gs-tab-icon,
    .gs-member-friends-tabs .gs-member-friends-tab:nth-of-type(5) .gs-tab-icon { --gs-tab-i: 4; }

    /* Keyframes — also defined in the groups-tabs CSS block, but that block
       only loads on the App Projects page. Re-declare here so the friends
       page (which loads ONLY this stylesheet) animates its chips too.
       Duplicate definitions are harmless — same name, same content. */
    @keyframes gsTabIconPower {
        to { opacity: 1; transform: none; }
    }
    @keyframes gsTabBeacon {
        0%, 100% { opacity: 0.35; transform: scale(0.8); }
        50%      { opacity: 1;    transform: scale(1.15); }
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-member-friends-tab .gs-tab-icon,
        .gs-member-friends-tab .gs-tab-icon::after {
            animation: none !important;
            opacity: 1 !important;
            transform: none !important;
        }
    }

    /* ── Mobile: content tabs → enclosed pill buttons, all visible ──────
       The desktop underline strip (MY CONNECTIONS / REFERRAL SALES /
       SALES TEAM / INVITE) does not fit a phone and was clipping. On
       ≤720px it becomes a glass tray of fully-enclosed pill buttons,
       two per row, wrapping so every tab is always visible. */
    @media (max-width: 720px) {
        .gs-member-friends-tabs {
            flex-wrap: wrap;
            justify-content: center;
            gap: 8px;
            border-bottom: 0;
            padding: 10px;
            margin-bottom: 18px;
            background: rgba(0,0,0,0.45);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 16px;
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }
        .gs-member-friends-tab {
            flex: 0 1 auto;
            min-width: 0;
            justify-content: center;
            margin-bottom: 0;
            padding: 11px 18px;
            border: 1px solid rgba(255,255,255,0.12);
            border-radius: 999px;
            background: rgba(255,255,255,0.035);
            color: #94a3b8;
            font-size: 0.64rem;
            letter-spacing: 0.7px;
            white-space: nowrap;
            transition: background 0.25s ease, border-color 0.25s ease,
                        color 0.25s ease, box-shadow 0.25s ease;
        }
        .gs-member-friends-tab:active { transform: scale(0.97); }
        .gs-member-friends-tab.is-active {
            background: rgba(182,8,201,0.14);
            border-color: rgba(182,8,201,0.5);
            border-bottom-color: rgba(182,8,201,0.5);
            color: #fff;
            box-shadow:
                0 0 16px rgba(182,8,201,0.22),
                inset 0 0 12px rgba(182,8,201,0.08);
        }
    }

    /* ── Connections page: full-width main column, hide right sidebar.
       Scoped to body.my-friends so other profile tabs are unaffected. */
    body.my-friends .youzify-right-sidebar-layout,
    body.my-friends .youzify-left-sidebar-layout {
        display: block !important;
        grid-template-columns: 1fr !important;
        grid-gap: 0 !important;
    }
    body.my-friends .youzify-main-column,
    body.my-friends .youzify-main-column.grid-column {
        width: 100% !important;
        max-width: none !important;
        flex: 0 0 100% !important;
    }
    body.my-friends .gs-member-friends-wrap,
    body.my-friends .youzify-page-main-content,
    body.my-friends .youzify-content {
        max-width: none !important;
        width: 100% !important;
    }
    body.my-friends .youzify-profile-sidebar,
    body.my-friends .youzify-sidebar-column,
    body.my-friends .yz-sidebar-column {
        display: none !important;
    }

    /* ── Youzify table reset — youzify.css forces white bg, no borders, centered
       text on all .youzify table/td/th elements; restore AAS table styles here.
       Scope is the whole connections wrap so the AAS dashboard tables stay
       styled no matter which top-level panel they end up in (referral-sales /
       sales-team / payments — note JS relocates the latter two after render). */
    .gs-member-friends-wrap table {
        background-color: transparent !important;
        border: none !important;
        box-shadow: none !important;
        margin-bottom: 0 !important;
        border-collapse: collapse !important;
        border-spacing: 0 !important;
    }
    .gs-member-friends-wrap table thead tr,
    .gs-member-friends-wrap table tfoot tr {
        background-color: transparent !important;
        color: inherit !important;
        border-bottom: none !important;
    }
    .gs-member-friends-wrap table thead tr th,
    .gs-member-friends-wrap table tfoot tr th {
        border: none !important;
        color: rgba(226, 232, 240, 0.55) !important;
        font-size: 0.75rem !important;
        font-weight: 600 !important;
        line-height: 1.4 !important;
        padding: 0 22px 12px !important;
        text-align: left !important;
        letter-spacing: 0.24em !important;
        text-transform: uppercase !important;
        vertical-align: middle !important;
        background-color: transparent !important;
    }
    .gs-member-friends-wrap table tbody tr {
        text-align: left !important;
        border-bottom: none !important;
        background-color: transparent !important;
    }
    .gs-member-friends-wrap table tbody td {
        padding: clamp(14px, 2vw, 22px) !important;
        color: #e2e8f0 !important;
        border: none !important;
        border-top: 1px solid rgba(99, 102, 241, 0.35) !important;
        border-bottom: 1px solid rgba(22, 24, 38, 0.6) !important;
        background: rgba(11, 17, 34, 0.78) !important;
        font-size: inherit !important;
        font-weight: inherit !important;
        vertical-align: middle !important;
    }
    .gs-member-friends-wrap table tbody td:first-child {
        border-left: 1px solid rgba(99, 102, 241, 0.3) !important;
    }
    .gs-member-friends-wrap table tbody td:last-child {
        border-right: 1px solid rgba(99, 102, 241, 0.3) !important;
    }
    .gs-member-friends-wrap table tbody tr + tr td {
        border-top: 1px solid rgba(99, 102, 241, 0.35) !important;
    }
    .gs-member-friends-wrap table tbody td a,
    .gs-member-friends-wrap table tbody td a:hover {
        color: #89C2E0 !important;
        font-size: inherit !important;
        font-weight: inherit !important;
    }
    .gs-member-friends-wrap table tbody td:empty {
        display: table-cell !important;
    }
    </style>

    <div class="gs-member-friends-wrap">

        <div class="gs-member-friends-tabs" role="tablist">
            <button type="button"
                    class="gs-member-friends-tab is-active"
                    data-gs-panel="connections"
                    role="tab"
                    aria-selected="true">
                <span class="gs-tab-icon" aria-hidden="true"><?php echo function_exists('gend_society_get_profile_nav_icon') ? gend_society_get_profile_nav_icon('connections') : ''; ?></span>
                <span class="gs-tab-label"><?php esc_html_e( 'My Connections', 'gend-society' ); ?></span>
            </button>
            <button type="button"
                    class="gs-member-friends-tab"
                    data-gs-panel="invite"
                    role="tab"
                    aria-selected="false">
                <span class="gs-tab-icon" aria-hidden="true"><?php echo function_exists('gend_society_get_profile_nav_icon') ? gend_society_get_profile_nav_icon('invite') : ''; ?></span>
                <span class="gs-tab-label"><?php esc_html_e( 'Invite', 'gend-society' ); ?></span>
            </button>
        </div>

        <div class="gs-member-friends-panel is-active" data-gs-panel="connections" role="tabpanel">
    <?php
}

function gend_society_member_friends_tabs_close() {
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() ) {
        return;
    }
    if ( ! function_exists( 'bp_is_user_friends' ) || ! bp_is_user_friends() ) {
        return;
    }
    if ( function_exists( 'bp_is_current_action' ) && bp_is_current_action( 'requests' ) ) {
        return;
    }
    ?>
        </div><!-- /panel:connections -->

        <?php // Referrals + Sales Team panels removed 2026-11-06: both live under Commissions (Contracts) only. ?>
        <div class="gs-member-friends-panel" data-gs-panel="invite" role="tabpanel">
            <?php
            // Same content as Contracts → Commissions → Referrals → Tracking URLs (sales-team [affiliate_link]); the
            // email invite panel lives in its Email popup. Falls back to the plain invite panel.
            if ( shortcode_exists( 'affiliate_link' ) ) {
                if ( defined( 'AAS_PLUGIN_URL' ) ) {
                    $gs_dash_css = WP_PLUGIN_DIR . '/sales-team/assets/dashboard-gend.css';
                    wp_enqueue_style( 'aas-dashboard-gend', AAS_PLUGIN_URL . 'assets/dashboard-gend.css', array(), GEND_SOCIETY_VERSION . '.' . @filemtime( $gs_dash_css ) );
                }
                echo '<div class="aas-affiliate-dashboard gs-invite-tracking">' . do_shortcode( '[affiliate_link]' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            } elseif ( function_exists( 'gend_society_invite_render_panel' ) ) {
                gend_society_invite_render_panel();
            } else {
                echo '<p class="psoo-pm-empty">' . esc_html__( 'Invite UI not available.', 'gend-society' ) . '</p>';
            }
            ?>
        </div><!-- /panel:invite -->

    </div><!-- /.gs-member-friends-wrap -->

    <script>
    (function () {
        var wrap = document.currentScript ? document.currentScript.closest('.gs-member-friends-wrap') : null;
        if ( ! wrap ) {
            wrap = document.querySelector('.gs-member-friends-wrap');
        }
        if ( ! wrap ) return;

        var tabs   = wrap.querySelectorAll('.gs-member-friends-tab');
        var panels = wrap.querySelectorAll('.gs-member-friends-panel');

        tabs.forEach( function ( tab ) {
            tab.addEventListener( 'click', function () {
                var target = tab.getAttribute('data-gs-panel');

                tabs.forEach( function ( t ) {
                    t.classList.remove('is-active');
                    t.setAttribute('aria-selected', 'false');
                } );
                panels.forEach( function ( p ) {
                    p.classList.remove('is-active');
                } );

                tab.classList.add('is-active');
                tab.setAttribute('aria-selected', 'true');

                var panel = wrap.querySelector('[data-gs-panel="' + target + '"].gs-member-friends-panel');
                if ( panel ) panel.classList.add('is-active');

                // Mobile: after switching, land at the top of the content —
                // the tab tray with the fresh panel right below it — instead
                // of leaving the viewport wherever the previous panel ended.
                if ( window.matchMedia && window.matchMedia('(max-width: 720px)').matches ) {
                    var y = wrap.getBoundingClientRect().top + window.pageYOffset - 12;
                    window.scrollTo( { top: Math.max( 0, y ), behavior: 'smooth' } );
                }
            } );
        } );

    }());
    </script>
    <?php
}

// ─── Enqueue wallet assets for the BuddyPress profile wallet tab ──────────────
add_action( 'wp_enqueue_scripts', 'gend_society_enqueue_wallet_profile_assets', 20 );
function gend_society_enqueue_wallet_profile_assets() {
    // If we are on a BuddyPress profile and the URL contains member-wallet
    if ( function_exists( 'bp_is_user' ) && bp_is_user() && ( bp_is_current_component( 'member-wallet' ) || strpos( $_SERVER['REQUEST_URI'], '/member-wallet' ) !== false ) ) {
        // Enqueue the frontend wallet assets from reward-programs
        $url           = plugins_url( 'reward-programs/' );
        $gs_wallet_dir = WP_PLUGIN_DIR . '/reward-programs/assets/';
        $gs_wallet_css_ver = GEND_SOCIETY_VERSION . '.' . ( file_exists( $gs_wallet_dir . 'frontend-wallet.css' ) ? filemtime( $gs_wallet_dir . 'frontend-wallet.css' ) : '0' );
        $gs_wallet_js_ver  = GEND_SOCIETY_VERSION . '.' . ( file_exists( $gs_wallet_dir . 'frontend-wallet.js' ) ? filemtime( $gs_wallet_dir . 'frontend-wallet.js' ) : '0' );
        wp_enqueue_style( 'gend-wallet-frontend', $url . 'assets/frontend-wallet.css', [], $gs_wallet_css_ver );
        wp_enqueue_script( 'gend-wallet-frontend', $url . 'assets/frontend-wallet.js', [ 'jquery' ], $gs_wallet_js_ver, true );
        
        wp_localize_script( 'gend-wallet-frontend', 'GEND_WALLET', [
            'ajax'  => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'gend_wallet_nonce' ),
            'i18n'  => [
                'exchange_success'   => __( 'Exchange submitted successfully.', 'reward-programs' ),
                'exchange_error'     => __( 'Exchange failed. Please try again.', 'reward-programs' ),
                'transfer_success'   => __( 'Transfer submitted successfully.', 'reward-programs' ),
                'transfer_error'     => __( 'Transfer failed. Please try again.', 'reward-programs' ),
                'withdraw_success'   => __( 'Withdrawal request submitted.', 'reward-programs' ),
                'withdraw_error'     => __( 'Withdrawal request failed. Please try again.', 'reward-programs' ),
                'processing'         => __( 'Processing…', 'reward-programs' ),
                'user_not_found'     => __( 'Member not found.', 'reward-programs' ),
                'close'              => __( 'Close', 'reward-programs' ),
            ],
        ] );
    }
}

// ─── Activity → Integration Hubs (owner 2026-11-12) ─────────────────────────────────────────────────────────────────
// On the member's own Integration Hubs feed: a hub chip row that narrows the feed to one group (?gs_hub=<id>, "All my
// hubs" = every group they belong to), and the same composer as Personal with a "Post to" picker. The Youzify wall
// handler (social-network community/wall/class-youzify-form.php) already posts object=groups + item_id and refuses
// groups the poster is not a member of; the filter below only ever narrows to a group the viewer belongs to.

/** The member's hub groups, id => name (alphabetical, the private personal workspace left out). */
function gend_society_hub_feed_groups( $uid ) {
    static $memo = array();
    $uid = (int) $uid;
    if ( isset( $memo[ $uid ] ) ) return $memo[ $uid ];
    $out = array();
    if ( $uid > 0 && function_exists( 'groups_get_groups' ) ) {
        $ws = (int) get_user_meta( $uid, '_gend_personal_workspace_group', true );
        $r  = groups_get_groups( array( 'user_id' => $uid, 'per_page' => 200, 'page' => 1, 'type' => 'alphabetical', 'show_hidden' => true, 'update_meta_cache' => false ) );
        foreach ( (array) ( isset( $r['groups'] ) ? $r['groups'] : array() ) as $g ) {
            if ( $ws && (int) $g->id === $ws ) continue;
            $out[ (int) $g->id ] = html_entity_decode( (string) $g->name, ENT_QUOTES, 'UTF-8' );
        }
    }
    return $memo[ $uid ] = $out;
}

/** The hub the viewer picked (?gs_hub=, or the referring page's on Load more AJAX), only if they belong to it. */
function gend_society_hub_feed_selected() {
    if ( ! is_user_logged_in() ) return 0;
    $raw = isset( $_GET['gs_hub'] ) ? (string) wp_unslash( $_GET['gs_hub'] ) : '';
    if ( '' === $raw && wp_doing_ajax() ) {
        $ref = wp_get_referer();
        if ( $ref ) {
            parse_str( (string) wp_parse_url( $ref, PHP_URL_QUERY ), $q );
            $raw = isset( $q['gs_hub'] ) ? (string) $q['gs_hub'] : '';
        }
    }
    $gid = absint( $raw );
    if ( ! $gid ) return 0;
    $mine = gend_society_hub_feed_groups( get_current_user_id() );
    return isset( $mine[ $gid ] ) ? $gid : 0;
}

function gend_society_hub_feed_is_hubs_screen() {
    return is_user_logged_in()
        && function_exists( 'bp_is_my_profile' ) && bp_is_my_profile()
        && function_exists( 'bp_is_activity_component' ) && bp_is_activity_component()
        && function_exists( 'bp_is_current_action' ) && function_exists( 'bp_get_groups_slug' ) && bp_is_current_action( bp_get_groups_slug() );
}

// One hub picked: that group's feed (its hidden items too: the viewer is a member) instead of every hub's.
add_filter( 'bp_after_has_activities_parse_args', function ( $r ) {
    if ( ! is_array( $r ) || empty( $r['scope'] ) || 'groups' !== $r['scope'] || ! empty( $r['include'] ) ) return $r;
    $gid = gend_society_hub_feed_selected();
    if ( ! $gid || ! function_exists( 'buddypress' ) ) return $r;
    $r['scope']       = false;
    $r['user_id']     = false;
    $r['object']      = buddypress()->groups->id;
    $r['primary_id']  = $gid;
    $r['show_hidden'] = true;
    return $r;
}, 20 );

// Hub chips + composer above the Integration Hubs feed (the member template only prints the composer on Personal).
add_action( 'bp_before_member_activity_post_form', function () {
    if ( ! gend_society_hub_feed_is_hubs_screen() ) return;
    $uid    = get_current_user_id();
    $groups = gend_society_hub_feed_groups( $uid );
    $sel    = gend_society_hub_feed_selected();
    $base   = remove_query_arg( array( 'gs_hub', 'acpage' ) );
    ?>
    <nav class="gs-hubbar" aria-label="<?php esc_attr_e( 'Choose a web app feed', 'gend-society' ); ?>">
        <span class="gs-hubbar__label"><?php esc_html_e( 'Feed', 'gend-society' ); ?></span>
        <div class="gs-hubbar__chips" data-gs-hubbar>
            <a class="gs-hubchip<?php echo $sel ? '' : ' is-active'; ?>" href="<?php echo esc_url( $base ); ?>" target="_self">
                <span class="gs-hubchip__all" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/></svg></span>
                <?php esc_html_e( 'All my web apps', 'gend-society' ); ?><em><?php echo (int) count( $groups ); ?></em>
            </a>
            <?php foreach ( $groups as $gid => $name ) :
                $av = function_exists( 'bp_core_fetch_avatar' ) ? (string) bp_core_fetch_avatar( array( 'item_id' => $gid, 'object' => 'group', 'type' => 'thumb', 'html' => false ) ) : ''; ?>
            <a class="gs-hubchip<?php echo $sel === $gid ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'gs_hub', $gid, $base ) ); ?>" target="_self" title="<?php echo esc_attr( $name ); ?>">
                <?php if ( $av ) : ?><img src="<?php echo esc_url( $av ); ?>" alt="" loading="lazy"><?php endif; ?>
                <span><?php echo esc_html( $name ); ?></span>
            </a>
            <?php endforeach; ?>
        </div>
    </nav>
    <script>(function(){var c=document.querySelector('[data-gs-hubbar] .is-active');if(c&&c.scrollIntoView){c.parentNode.scrollLeft=Math.max(0,c.offsetLeft-60);}})();</script>
    <?php
    if ( ! $groups ) {
        echo '<div class="gs-hubbar__empty"><b>' . esc_html__( 'You are not in any web apps yet', 'gend-society' ) . '</b><span>' . esc_html__( 'Join a web app group from Memberships › Joined to post into its feed and follow its activity here.', 'gend-society' ) . '</span></div>';
        return;
    }
    $GLOBALS['gend_society_hub_postin'] = $sel ? $sel : (int) array_key_first( $groups );
    bp_get_template_part( 'activity/post-form' );
}, 5 );

// "Post to" picker in that composer (the wall JS posts #whats-new-post-in + #whats-new-post-object).
add_action( 'youzify_wall_before_submit_form_action', function () {
    if ( empty( $GLOBALS['gend_society_hub_postin'] ) || ! gend_society_hub_feed_is_hubs_screen() ) return;
    $pick   = (int) $GLOBALS['gend_society_hub_postin'];
    $groups = gend_society_hub_feed_groups( get_current_user_id() );
    ?>
    <div id="whats-new-post-in-box" class="gs-postto">
        <label for="whats-new-post-in"><?php esc_html_e( 'Post to', 'gend-society' ); ?></label>
        <select id="whats-new-post-in" name="whats-new-post-in">
            <?php foreach ( $groups as $gid => $name ) : ?>
            <option value="<?php echo (int) $gid; ?>"<?php selected( $pick, $gid ); ?>><?php echo esc_html( $name ); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <input type="hidden" id="whats-new-post-object" name="whats-new-post-object" value="groups">
    <?php
} );

// ─── Activity feeds: "Invite your network" sidebar (owner 2026-11-12) ───────────────────────────────────────────────
// Every filter of the member's own Activity frame gets the shared invite card (profile-board-tabs.php) in a sticky
// sidebar. The frame scrolls itself, so CSS sticky works; stacked widths show it as a compact card above the feed.
function gend_society_act_side_on() {
    return ! empty( $_GET['gdc_tab_only'] ) && ! gend_society_act_native_req() && is_user_logged_in()
        && function_exists( 'bp_is_user' ) && bp_is_user() && bp_is_my_profile()
        && function_exists( 'bp_is_activity_component' ) && bp_is_activity_component()
        && function_exists( 'gend_society_invite_cta_html' );
}

add_filter( 'body_class', function ( $classes ) {
    if ( gend_society_act_side_on() ) $classes[] = 'gs-act-side-on';
    return $classes;
} );

add_action( 'wp_footer', function () {
    if ( ! gend_society_act_side_on() ) return;
    gend_society_invite_cta_assets();
    echo '<template id="gs-invite-cta-tpl">' . gend_society_invite_cta_html( get_current_user_id() ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    ?>
    <script id="gs-act-side-js">
    (function () {
        function build() {
            var host = document.querySelector('.youzify-page-main-content'), tpl = document.getElementById('gs-invite-cta-tpl');
            if (!host || !tpl || host.querySelector('.gs-act-layout')) return;
            var layout = document.createElement('div'); layout.className = 'gs-act-layout';
            var main = document.createElement('div'); main.className = 'gs-act-main';
            var side = document.createElement('aside'); side.className = 'gs-act-side';
            while (host.firstChild) main.appendChild(host.firstChild);
            layout.appendChild(main); layout.appendChild(side); host.appendChild(layout);
            side.appendChild(tpl.content.cloneNode(true));
            var cta = side.querySelector('.gs-invite-cta'), mq = window.matchMedia ? window.matchMedia('(max-width: 1000px)') : null;
            function fit() { if (cta && mq) cta.classList.toggle('is-compact', mq.matches); }
            fit();
            if (mq) { if (mq.addEventListener) mq.addEventListener('change', fit); else if (mq.addListener) mq.addListener(fit); }
        }
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', build); else build();
    })();
    </script>
    <?php
}, 20 );

// Group invitation links (e-mails, notifications: /members/<me>/groups/invites/?n=1) open the profile's
// Projects › Memberships › Invitations tab instead of BuddyPress's bare invites screen (owner 2026-11-12). The invite
// notifications are marked read first, as that screen does. Accept / reject links (/invites/accept/…) are untouched.
add_action( 'bp_screens', 'gend_society_invites_to_memberships_tab', 1 );
function gend_society_invites_to_memberships_tab() {
    if ( wp_doing_ajax() || 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) || ! empty( $_GET['gdc_tab_only'] ) ) return;
    if ( ! function_exists( 'bp_is_my_profile' ) || ! bp_is_my_profile() || ! bp_is_groups_component() || ! bp_is_current_action( 'invites' ) ) return;
    if ( bp_action_variables() ) return;
    if ( ! function_exists( 'gdc_render_account_memberships_endpoint' ) ) return; // no Memberships tab here: keep BuddyPress's screen
    if ( function_exists( 'gend_society_hb_community' ) && gend_society_hb_community() ) return; // a web app's community has no member board
    if ( function_exists( 'bp_notifications_mark_notifications_by_type' ) ) {
        bp_notifications_mark_notifications_by_type( bp_loggedin_user_id(), buddypress()->groups->id, 'group_invite' );
    }
    bp_core_redirect( add_query_arg( 'tab', 'invites', trailingslashit( bp_displayed_user_domain() . bp_get_groups_slug() ) ) );
}
