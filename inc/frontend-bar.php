<?php
if (!defined('ABSPATH')) {
  exit;
}

// Cached admin-mirror nav for the current request. Used by both the gate and
// the renderer so we don't rebuild it three times per page.
function gend_society_frontend_bar_admin_nav()
{
  static $cache = null;
  if ($cache === null) {
    $cache = is_user_logged_in() ? gend_society_build_frontend_nav() : [];
  }
  return $cache;
}

// True when the current request is an iframed embed of a BP group
// (rendered by [psoo_group] from the projects plugin). In that case the
// parent host page is already painting the gend-society chrome — we
// must not duplicate it inside the iframe.
function gend_society_is_embed_request()
{
  static $cached = null;
  if ($cached !== null) return $cached;
  $cached = isset($_GET['gend_embed']) && (string) $_GET['gend_embed'] === '1';
  return $cached;
}

// The sidebar shows when the user is logged in AND (admin-mirror nav has
// items OR social plugin is active so we can use the profile-mirror nav).
// Suppressed entirely on iframed embed requests so the parent page's
// chrome isn't duplicated inside the iframe.
function gend_society_frontend_bar_should_show()
{
  if (gend_society_is_embed_request()) {
    return false;
  }
  if (!is_user_logged_in()) {
    return false;
  }
  if (!empty(gend_society_frontend_bar_admin_nav())) {
    return true;
  }
  return gend_society_plugin_active('social-network/social-network.php');
}

// Text + link of one read notification, through the same component callback / filter BuddyPress uses for unread ones.
function gend_society_bar_notif_content($n)
{
  $bp = buddypress();
  $component = $n->component_name === 'xprofile' ? 'profile' : $n->component_name;
  if (isset($bp->{$component}->notification_callback) && is_callable($bp->{$component}->notification_callback)) {
    $content = call_user_func($bp->{$component}->notification_callback, $n->component_action, $n->item_id, $n->secondary_item_id, 1, 'array', $n->id);
  } else {
    $content = apply_filters_ref_array('bp_notifications_get_notifications_for_user', [$n->component_action, $n->item_id, $n->secondary_item_id, 1, 'object', $n->component_action, $component, $n->id]); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BuddyPress core filter.
  }
  if (is_string($content)) {
    return ['text' => $content, 'link' => ''];
  }
  return ['text' => (string) ($content['text'] ?? ''), 'link' => (string) ($content['link'] ?? '')];
}

// Top-right menu Notifications: unread count + the signed-in member's newest unread (default) or read notifications.
add_action('wp_ajax_gend_society_bar_notifications', function () {
  check_ajax_referer('gs_bar_notif', 'nonce');
  $uid = get_current_user_id();
  if (!$uid || !function_exists('bp_notifications_get_notifications_for_user')) {
    wp_send_json_success(['count' => 0, 'items' => []]);
  }
  $count = (int) bp_notifications_get_unread_notification_count($uid);
  $status = (isset($_POST['status']) && $_POST['status'] === 'read') ? 'read' : 'unread';
  if ($status === 'read') {
    $items = [];
    $read = class_exists('BP_Notifications_Notification') ? BP_Notifications_Notification::get([
      'user_id'    => $uid,
      'is_new'     => 0,
      'order_by'   => 'date_notified',
      'sort_order' => 'DESC',
      'page'       => 1,
      'per_page'   => 15,
    ]) : [];
    foreach ((array) $read as $n) {
      if (!is_object($n)) continue;
      $c = gend_society_bar_notif_content($n);
      $text = trim(wp_strip_all_tags($c['text']));
      if ($text === '') continue;
      $when = !empty($n->date_notified) ? strtotime($n->date_notified . ' UTC') : 0;
      $items[] = [
        'text' => html_entity_decode($text, ENT_QUOTES, 'UTF-8'),
        'url'  => esc_url_raw($c['link']),
        'when' => $when ? sprintf(__('%s ago', 'gend-society'), human_time_diff($when)) : '',
        'ts'   => $when,
      ];
    }
    wp_send_json_success(['count' => $count, 'status' => 'read', 'items' => $items, 'requests' => []]);
  }
  $items = [];
  foreach ((array) bp_notifications_get_notifications_for_user($uid, 'object') as $n) {
    if (!is_object($n)) continue;
    $text = trim(wp_strip_all_tags((string) ($n->content ?? '')));
    if ($text === '') continue;
    $when = !empty($n->date_notified) ? strtotime($n->date_notified . ' UTC') : 0;
    $items[] = [
      'text' => html_entity_decode($text, ENT_QUOTES, 'UTF-8'),
      'url'  => esc_url_raw((string) ($n->href ?? '')),
      'when' => $when ? sprintf(__('%s ago', 'gend-society'), human_time_diff($when)) : '',
      'ts'   => $when,
    ];
  }
  usort($items, function ($a, $b) { return $b['ts'] <=> $a['ts']; });
  // Pending connection requests to you, each with its note, answered right in the list.
  $requests = [];
  if (function_exists('friends_get_friendship_request_user_ids')) {
    foreach (array_slice(array_map('intval', (array) friends_get_friendship_request_user_ids($uid)), 0, 10) as $from) {
      $u = get_userdata($from);
      if (!$u) continue;
      $requests[] = [
        'id'     => $from,
        'name'   => $u->display_name,
        'avatar' => function_exists('bp_core_fetch_avatar') ? (string) bp_core_fetch_avatar(['item_id' => $from, 'type' => 'thumb', 'html' => false]) : get_avatar_url($from),
        'url'    => function_exists('bp_core_get_user_domain') ? bp_core_get_user_domain($from) : '',
        'note'   => function_exists('gend_society_connect_note') ? gend_society_connect_note($uid, $from) : '',
      ];
    }
    // The grouped "pending connection requests" line is replaced by the request cards.
    if ($requests) {
      $items = array_values(array_filter($items, function ($it) { return strpos($it['url'], '/requests') === false; }));
    }
  }
  wp_send_json_success(['count' => $count, 'status' => 'unread', 'items' => array_slice($items, 0, 15), 'requests' => $requests]);
});

// Top-right menu group picker (2026-12-01): the signed-in member's own groups only (confirmed, not banned; hidden
// groups they belong to included). Empty query = their 3 most recent groups: last visited first
// (user meta gs_recent_groups, kept by the hook below), topped up with their most recently active groups.
function gend_society_bar_group_row($g)
{
  $avatar = function_exists('bp_core_fetch_avatar') ? (string) bp_core_fetch_avatar(['item_id' => $g->id, 'object' => 'group', 'type' => 'thumb', 'html' => false]) : '';
  $url = function_exists('bp_get_group_url') ? bp_get_group_url($g) : bp_get_group_permalink($g);
  return [
    'id'     => (int) $g->id,
    'name'   => html_entity_decode((string) $g->name, ENT_QUOTES, 'UTF-8'),
    'url'    => esc_url_raw($url),
    'avatar' => esc_url_raw($avatar),
  ];
}

add_action('wp_ajax_gend_society_bar_groups', function () {
  check_ajax_referer('gs_bar_groups', 'nonce');
  $uid = get_current_user_id();
  if (!$uid || !function_exists('groups_get_groups') || !bp_is_active('groups')) {
    wp_send_json_success(['mode' => 'recent', 'items' => []]);
  }
  $q = isset($_POST['q']) ? trim(sanitize_text_field(wp_unslash($_POST['q']))) : '';
  $q = function_exists('mb_substr') ? mb_substr($q, 0, 60) : substr($q, 0, 60);
  $base = ['user_id' => $uid, 'show_hidden' => true, 'update_meta_cache' => false, 'update_admin_cache' => false];
  $items = [];
  if ($q !== '') {
    $res = groups_get_groups($base + ['type' => 'alphabetical', 'per_page' => 8, 'search_terms' => $q]);
    foreach ((array) ($res['groups'] ?? []) as $g) {
      $items[] = gend_society_bar_group_row($g);
    }
    wp_send_json_success(['mode' => 'search', 'items' => $items]);
  }
  $seen = [];
  $recent = array_slice(array_filter(array_map('intval', (array) get_user_meta($uid, 'gs_recent_groups', true))), 0, 3);
  if ($recent) {
    // user_id keeps this to groups they still belong to.
    $res = groups_get_groups($base + ['include' => $recent, 'per_page' => 3]);
    $by_id = [];
    foreach ((array) ($res['groups'] ?? []) as $g) {
      $by_id[(int) $g->id] = $g;
    }
    foreach ($recent as $gid) {
      if (isset($by_id[$gid])) {
        $items[] = gend_society_bar_group_row($by_id[$gid]);
        $seen[] = $gid;
      }
    }
  }
  if (count($items) < 3) {
    $res = groups_get_groups($base + ['type' => 'active', 'per_page' => 3 + count($seen), 'exclude' => $seen ?: false]);
    foreach ((array) ($res['groups'] ?? []) as $g) {
      if (count($items) >= 3) break;
      $items[] = gend_society_bar_group_row($g);
    }
  }
  wp_send_json_success(['mode' => 'recent', 'items' => $items]);
});

// Remember the groups a member opens (newest first, max 10) for the picker's "recent" list. Writes only when the
// group is not already at the front, so repeat views of the same group cost nothing.
add_action('template_redirect', function () {
  if (!is_user_logged_in() || !function_exists('bp_is_group') || !bp_is_group()) {
    return;
  }
  $uid = get_current_user_id();
  $gid = (int) bp_get_current_group_id();
  if (!$gid || !groups_is_user_member($uid, $gid)) {
    return;
  }
  $list = array_values(array_filter(array_map('intval', (array) get_user_meta($uid, 'gs_recent_groups', true))));
  if (isset($list[0]) && $list[0] === $gid) {
    return;
  }
  $list = array_slice(array_values(array_diff($list, [$gid])), 0, 9);
  array_unshift($list, $gid);
  update_user_meta($uid, 'gs_recent_groups', $list);
}, 20);

// Profile-mirror mode kicks in whenever the admin-mirror nav is empty AND
// the social plugin is active — covers BOTH "user lacks edit_posts" and
// "user has edit_posts but no gs_feature_access entries" (the symptom is the
// same: a logged-in user with no accessible WP-admin menus).
function gend_society_frontend_bar_is_profile_mode()
{
  if (!is_user_logged_in()) {
    return false;
  }
  if (!gend_society_plugin_active('social-network/social-network.php')) {
    return false;
  }
  return empty(gend_society_frontend_bar_admin_nav());
}

// Enqueue frontend assets for the sidebar.
add_action('wp_enqueue_scripts', 'gend_society_enqueue_frontend_assets');
function gend_society_enqueue_frontend_assets()
{
  if (!gend_society_frontend_bar_should_show()) {
    return;
  }
  $v = GEND_SOCIETY_VERSION . '.' . filemtime(GEND_SOCIETY_DIR . 'assets/frontend-bar.css');
  wp_enqueue_style('gs-frontend-bar', GEND_SOCIETY_URL . 'assets/frontend-bar.css', ['dashicons'], $v);
  wp_enqueue_script('gs-frontend-bar-js', GEND_SOCIETY_URL . 'assets/frontend-bar.js', [], $v, true);

  // Enqueue chat modal
  wp_enqueue_script('gs-template-modal', GEND_SOCIETY_URL . 'assets/gs-template-modal.js', ['jquery'], GEND_SOCIETY_VERSION . '.' . filemtime(GEND_SOCIETY_DIR . 'assets/gs-template-modal.js'), true);
  wp_localize_script('gs-template-modal', 'GS_TEMPLATE_MODAL', [
    'rest_url' => esc_url_raw(rest_url()),
    'nonce' => wp_create_nonce('wp_rest')
  ]);

  // Hide WP admin bar on frontend
  remove_action('wp_head', '_admin_bar_bump_cb');
  // Speed pass 2026-12-17: the bar is hidden here, so do not build it (~0.1 s: every plugin's menus, and "My Sites"
  // loading each site's options). Scripts that look for #wpadminbar already handle it being absent.
  remove_action('wp_body_open', 'wp_admin_bar_render', 0);
  remove_action('wp_footer', 'wp_admin_bar_render', 1000);
  add_action('wp_head', function () {
    // 2026-12-12 (owner): also zero the bar's height variable, or sticky headers (top: var(--wp-admin--admin-bar--height)) keep a 32px empty band above them.
    echo '<style>#wpadminbar{display:none!important;}html{margin-top:0!important;--wp-admin--admin-bar--height:0px!important;}</style>';
  });
}

/**
 * Paint the gend.me gif background on BuddyPress groups pages so the
 * frontend groups area matches the wp-admin look. Same fixed pseudo-element
 * pattern as inc/admin-style.php — gif on body::before, dark radial
 * overlay on body::after, theme wrappers go transparent so it shows
 * through. BuddyPress group "item" cards get a light glass treatment so
 * they sit on the gif rather than floating raw.
 *
 * Scoped to any /groups/* URL (directory, single group, user's groups tab)
 * by bp_is_groups_component(). All other frontend pages render normally.
 */
add_action('wp_head', 'gend_society_groups_frontend_background', 99);
function gend_society_groups_frontend_background() {
    if ( is_admin() ) {
        return;
    }
    if ( ! function_exists( 'bp_is_groups_component' ) || ! bp_is_groups_component() ) {
        return;
    }
    $bg_url = function_exists( 'gend_society_remote_asset_url' ) ? gend_society_remote_asset_url( 'account_background' ) : '';
    // Speed audit 2026-12-18: the animated WebP is 1.1 MB. Its first frame (~40 KB) is the background now, and the same
    // loop as an MP4 (~150 KB) fades in behind the overlay once the page has loaded (not for reduced motion / Save-Data).
    $bg_video = '';
    if ( '' !== $bg_url && preg_match( '#/gs105-account_background\.webp$#', $bg_url ) ) {
        $bg_video = substr( $bg_url, 0, -5 ) . '.mp4';
        $bg_url   = substr( $bg_url, 0, -5 ) . '-poster.jpg';
    }
    $bg_video = (string) apply_filters( 'gend_society_groups_bg_video', $bg_video, $bg_url );
    ?>
    <style id="gs-groups-bg">
        html { background: transparent !important; }
        body { background: transparent !important; position: relative; }
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            <?php echo '' !== $bg_url ? 'background-image: url("' . esc_url( $bg_url ) . '");' : esc_html( function_exists( 'gend_society_remote_asset_placeholder_css' ) ? gend_society_remote_asset_placeholder_css() : '' ); ?>

            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            z-index: -2;
            pointer-events: none;
        }
        body::after {
            content: "";
            position: fixed;
            inset: 0;
            background: radial-gradient(ellipse at top, rgba(11, 14, 20, 0.55) 0%, rgba(5, 7, 10, 0.85) 80%);
            z-index: -1;
            pointer-events: none;
        }
        /* Theme content wrappers — broad selector so this works whether the
           hub theme is Astra, Hello, Elementor canvas, or block themes. Any
           wrapper that paints its own solid background gets cleared so the
           gif shows through. */
        body #page,
        body .site,
        body #content,
        body #primary,
        body .content-area,
        body .site-content,
        body .site-main,
        body .elementor-section-wrap,
        body .entry-content { background: transparent !important; }

        /* Group cards — frosted glass so each tile reads on the gif. */
        body #buddypress .item-list li.item,
        body #buddypress .bp-list li.item,
        body #buddypress #groups-dir-list .item,
        body #buddypress .group-card,
        body #buddypress .members-group-loop .item,
        body #groups-list .item {
            background: linear-gradient(180deg, rgba(20, 24, 34, 0.55), rgba(11, 14, 20, 0.65)) !important;
            border: 1px solid rgba(255, 255, 255, 0.10) !important;
            border-radius: 14px !important;
            backdrop-filter: blur(20px) saturate(160%);
            -webkit-backdrop-filter: blur(20px) saturate(160%);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.06),
                0 16px 40px rgba(0, 0, 0, 0.35);
            color: #e6edf7 !important;
            padding: 18px !important;
            margin-bottom: 14px !important;
        }
        body #buddypress .item-list li.item a,
        body #buddypress .bp-list li.item a,
        body #buddypress #groups-dir-list .item a { color: #c7d2fe !important; }
        body #buddypress .item-list li.item a:hover,
        body #buddypress .bp-list li.item a:hover { color: #fff !important; }

        /* Single group header / nav so it doesn't look like a white slab
           pasted onto the gif. */
        body #buddypress.single-item,
        body #buddypress #item-header,
        body #buddypress #item-nav,
        body #buddypress #item-body,
        body #buddypress .item-list-tabs,
        body #buddypress .item-list-tabs ul {
            background: transparent !important;
            color: #e6edf7;
        }
        body #buddypress #item-header,
        body #buddypress #item-body {
            background: linear-gradient(180deg, rgba(20, 24, 34, 0.55), rgba(11, 14, 20, 0.65)) !important;
            border: 1px solid rgba(255, 255, 255, 0.10) !important;
            border-radius: 16px !important;
            padding: 20px !important;
            backdrop-filter: blur(20px) saturate(160%);
            -webkit-backdrop-filter: blur(20px) saturate(160%);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.06),
                0 16px 40px rgba(0, 0, 0, 0.35);
            margin-bottom: 16px;
        }
        body #buddypress #item-header h2,
        body #buddypress #item-header h1,
        body #buddypress #item-body h1,
        body #buddypress #item-body h2,
        body #buddypress #item-body h3 { color: #fff !important; }

        /* Directory subnav pills */
        body #buddypress .item-list-tabs li a,
        body #buddypress div.item-list-tabs#subnav ul li a {
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 8px;
            color: #cbd5f5;
            padding: 6px 12px;
        }
        body #buddypress .item-list-tabs li.selected a,
        body #buddypress div.item-list-tabs#subnav ul li.selected a {
            background: rgba(78, 170, 255, 0.18) !important;
            border-color: rgba(78, 170, 255, 0.45) !important;
            color: #fff !important;
        }

        /* ── Group-page section blocks ─────────────────────────────────
           Every "panel" you can land on inside a group (home, members,
           activity, invites, manage, send-invites, custom tabs) gets the
           same frosted-glass treatment so the gif background reads
           consistently across the whole group experience. */
        body #buddypress .home-tabs,
        body #buddypress .group-home,
        body #buddypress #activity-stream,
        body #buddypress .activity,
        body #buddypress .activity-list .activity-item,
        body #buddypress #subnav,
        body #buddypress .subnav,
        body #buddypress .group-members,
        body #buddypress #members-group-list,
        body #buddypress .members .item-list,
        body #buddypress .group-invites,
        body #buddypress #invitation-list,
        body #buddypress .group-settings-section,
        body #buddypress .group-create-body,
        body #buddypress .standard-form,
        body #buddypress .dir-form,
        body #buddypress .bp-feedback,
        body #buddypress .bp-messages,
        body #buddypress .info-group,
        body #buddypress .gs-group-tab-panel {
            background: linear-gradient(180deg, rgba(20, 24, 34, 0.55), rgba(11, 14, 20, 0.65)) !important;
            border: 1px solid rgba(255, 255, 255, 0.10) !important;
            border-radius: 14px !important;
            backdrop-filter: blur(18px) saturate(160%);
            -webkit-backdrop-filter: blur(18px) saturate(160%);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.06),
                0 14px 32px rgba(0, 0, 0, 0.32);
            color: #e6edf7 !important;
            padding: 18px !important;
            margin-bottom: 14px !important;
        }
        /* Nested panels inside an already-glassed wrapper drop the second
           backdrop blur so things don't fog up. */
        body #buddypress #item-body .home-tabs,
        body #buddypress #item-body .group-home,
        body #buddypress #item-body .activity-list .activity-item,
        body #buddypress #item-body .standard-form,
        body #buddypress #item-body .group-members,
        body #buddypress #item-body #members-group-list,
        body #buddypress #item-body .gs-group-tab-panel {
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
            background: rgba(255, 255, 255, 0.03) !important;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.04) !important;
        }
        /* Common BP text + meta legibility on the dark glass */
        body #buddypress p,
        body #buddypress .activity-content,
        body #buddypress .activity-header,
        body #buddypress .activity-meta,
        body #buddypress .item-meta,
        body #buddypress .item-desc,
        body #buddypress .info-group p { color: #e6edf7 !important; }
        body #buddypress .activity-header strong a,
        body #buddypress .item-title a,
        body #buddypress h2 a,
        body #buddypress h3 a { color: #fff !important; }
        body #buddypress .item-meta,
        body #buddypress .activity-meta a,
        body #buddypress small,
        body #buddypress time { color: rgba(203, 213, 245, 0.65) !important; }
        body #buddypress input[type="text"],
        body #buddypress input[type="search"],
        body #buddypress input[type="email"],
        body #buddypress textarea {
            background: rgba(0, 0, 0, 0.25) !important;
            border: 1px solid rgba(255, 255, 255, 0.12) !important;
            color: #fff !important;
            border-radius: 8px !important;
        }
        body #buddypress button,
        body #buddypress .button,
        body #buddypress input[type="submit"] {
            background: rgba(78, 170, 255, 0.18) !important;
            border: 1px solid rgba(78, 170, 255, 0.40) !important;
            color: #fff !important;
            border-radius: 8px !important;
        }
        body #buddypress button:hover,
        body #buddypress .button:hover,
        body #buddypress input[type="submit"]:hover {
            background: rgba(78, 170, 255, 0.30) !important;
        }
    </style>
    <?php if ( '' !== $bg_video ) : ?>
    <style id="gs-groups-bg-video-css">.gs-groups-bg-video{position:fixed;inset:0;width:100%;height:100%;object-fit:cover;z-index:-2;pointer-events:none;opacity:0;transition:opacity .6s ease}.gs-groups-bg-video.is-on{opacity:1}</style>
    <script id="gs-groups-bg-video">(function(){var src=<?php echo wp_json_encode( esc_url_raw( $bg_video ) ); ?>;
    if((window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches)||(navigator.connection&&navigator.connection.saveData))return;
    function go(){if(document.querySelector('.gs-groups-bg-video'))return;var v=document.createElement('video');v.className='gs-groups-bg-video';v.muted=true;v.loop=true;v.playsInline=true;
    v.setAttribute('muted','');v.setAttribute('playsinline','');v.setAttribute('aria-hidden','true');v.preload='auto';
    v.addEventListener('playing',function(){v.classList.add('is-on');},{once:true});
    v.src=src;document.body.insertBefore(v,document.body.firstChild);var p=v.play();if(p&&p.catch)p.catch(function(){});}
    function later(){if(window.requestIdleCallback)requestIdleCallback(go,{timeout:3000});else setTimeout(go,1200);}
    if(document.readyState==='complete')later();else addEventListener('load',later);})();</script>
    <?php endif; ?>
    <?php
}

// Enqueue global site branding and animation utilities for ALL visitors
add_action('wp_enqueue_scripts', 'gend_society_enqueue_global_frontend_assets');
function gend_society_enqueue_global_frontend_assets()
{
    // Animations
    wp_enqueue_style('gs-animation-utilities', GEND_SOCIETY_URL . 'assets/animation-utilities.css', [], GEND_SOCIETY_VERSION . '.' . filemtime(GEND_SOCIETY_DIR . 'assets/animation-utilities.css'));

    // Site Header & Footer Branding
    wp_enqueue_style('gs-site-header-footer', GEND_SOCIETY_URL . 'assets/site-header-footer.css', [], GEND_SOCIETY_VERSION . '.' . filemtime(GEND_SOCIETY_DIR . 'assets/site-header-footer.css'));
}


// NOTE: admin gsAdminData is localized by admin-style.php
// (gs_enqueue_admin_assets) with the FULL data set — userName, logout,
// gendOauth, gendProfileMenu, etc. A second, minimal localize used to
// live here and clobbered window.gsAdminData (it ran on the same
// admin_enqueue_scripts hook and overwrote the rich object with one that
// had no gendOauth), which made the backend header fall back to the old
// image-button layout. Removed — admin-style.php is the single source.

// Inject the sidebar into wp_footer for logged-in users
add_action('wp_footer', 'gend_society_render_frontend_bar', 5);
function gend_society_render_frontend_bar()
{
  if (!gend_society_frontend_bar_should_show()) {
    return;
  }

  $user = wp_get_current_user();
  $avatar = get_avatar_url($user->ID, ['size' => 60]);
  $avatar_init = strtoupper(substr($user->display_name, 0, 1));
  $role = implode(', ', array_map('ucfirst', $user->roles));

  // Determine edit link for current page
  $post_id = get_queried_object_id();
  $post_type = $post_id ? get_post_type($post_id) : '';
  $edit_url = '';

  // Check if we are on a singular post/page/product and user has permission
  if (is_singular() && $post_id) {
    $post_type_object = get_post_type_object($post_type);
    if ($post_type_object && current_user_can($post_type_object->cap->edit_post, $post_id)) {
      $edit_url = get_edit_post_link($post_id, 'raw');
    }
  } elseif (function_exists('is_shop') && is_shop()) {
    // Special case for WooCommerce Shop page which is an archive but backed by a page ID
    $shop_page_id = get_option('woocommerce_shop_page_id');
    if ($shop_page_id && current_user_can('edit_page', $shop_page_id)) {
      $edit_url = get_edit_post_link($shop_page_id, 'raw');
    }
  }
  // 2026-11-26 (owner: "Edit Page on /shop/ should open the shop template, not a blank shop page; products and posts
  // need Edit template and Edit <name>"): the block template this request rendered with, opened in the builder (it
  // takes over site-editor.php template routes). The shop is an archive: its look is the template, not the Shop page.
  $edit_tpl_url = '';
  $edit_tpl_label = '';
  $edit_item_label = '';
  if (current_user_can('edit_theme_options') && function_exists('wp_is_block_theme') && wp_is_block_theme()) {
    $tpl_id = isset($GLOBALS['_wp_current_template_id']) ? (string) $GLOBALS['_wp_current_template_id'] : '';
    if ($tpl_id === '' || false === strpos($tpl_id, '//')) {
      $slug = '';
      if (function_exists('is_shop') && is_shop()) $slug = 'archive-product';
      elseif (function_exists('is_product') && is_product()) $slug = 'single-product';
      elseif (is_singular('post')) $slug = 'single';
      elseif (function_exists('is_product_taxonomy') && is_product_taxonomy()) $slug = 'archive-product';
      $tpl_id = $slug !== '' ? get_stylesheet() . '//' . $slug : '';
    }
    $is_item = is_singular() && $post_id && 'page' !== $post_type;
    $is_shop_like = (function_exists('is_shop') && is_shop()) || (function_exists('is_product_taxonomy') && is_product_taxonomy());
    if ($tpl_id !== '' && ($is_item || $is_shop_like)) {
      $edit_tpl_url = add_query_arg(array('p' => '/wp_template/' . $tpl_id, 'canvas' => 'edit'), admin_url('site-editor.php'));
      $edit_tpl_label = $is_shop_like ? __('Edit Shop template', 'gend-society') : __('Edit template', 'gend-society');
      if ($is_shop_like) $edit_url = ''; // the Shop page itself isn't what shows here
    }
    if ($is_item && $edit_url) {
      $pto = get_post_type_object($post_type);
      $edit_item_label = sprintf(__('Edit this %s', 'gend-society'), $pto ? strtolower((string) $pto->labels->singular_name) : __('item', 'gend-society'));
    }
  }
  if (is_home() && get_option('page_for_posts')) {
    // Special case for the Blog Posts page which is an archive but backed by a page ID
    $blog_page_id = get_option('page_for_posts');
    if ($blog_page_id && current_user_can('edit_page', $blog_page_id)) {
      $edit_url = get_edit_post_link($blog_page_id, 'raw');
    }
  }

  // ── "Edit Agent" quick-switch — viewing an Agent Member's own BP profile,
  // as a site admin or super admin. A Group Admin/Project Consultant already
  // gets "Switch to this Agent" on the group roster card itself (see
  // projects/includes/group-members-screen.php); this surfaces the SAME
  // underlying action (psoo/v1/agents/switch-to — its permission check
  // already passes any manage_options/super-admin caller regardless of group
  // role) for an admin who browsed directly to the agent's profile page.
  $edit_agent_slug     = '';
  $edit_agent_group_id = 0;
  if ( function_exists( 'bp_is_user' ) && bp_is_user()
       && ( is_super_admin( $user->ID ) || current_user_can( 'manage_options' ) ) // site-admin check, not a hub signal (104 audit)
       && function_exists( 'gend_society_user_is_agent' ) ) {
    $edit_agent_displayed_id = function_exists( 'bp_displayed_user_id' ) ? (int) bp_displayed_user_id() : 0;
    if ( $edit_agent_displayed_id && gend_society_user_is_agent( $edit_agent_displayed_id ) ) {
      $edit_agent_slug = (string) get_user_meta( $edit_agent_displayed_id, '_aipa_agent_slug', true );
      // Resolve the group this agent belongs to — prefer the bookkeeping meta
      // (newer agents), fall back to actual BP group membership (older agents
      // created via the desktop-sync path never got that meta stamped — same
      // reasoning as psoo_rest_agents_switch_to()'s group-scope fix).
      $edit_agent_group_id = (int) get_user_meta( $edit_agent_displayed_id, '_aipa_agent_container_group_id', true );
      if ( ! $edit_agent_group_id && function_exists( 'groups_get_user_groups' ) ) {
        $edit_agent_ug = groups_get_user_groups( $edit_agent_displayed_id );
        if ( ! empty( $edit_agent_ug['groups'][0] ) ) {
          $edit_agent_group_id = (int) $edit_agent_ug['groups'][0];
        }
      }
      if ( $edit_agent_slug === '' || $edit_agent_group_id <= 0 ) {
        $edit_agent_slug = ''; // could not resolve a target — hide the button
      }
    }
  }

  // Build the nav items.
  // - If the admin-mirror nav has items → render those (existing behaviour).
  // - Otherwise (no accessible WP-admin menus) and social plugin active →
  //   render the profile-mirror nav.
  $nav_items = gend_society_frontend_bar_admin_nav();
  if (empty($nav_items) && gend_society_frontend_bar_is_profile_mode()) {
    $nav_items = gend_society_build_frontend_profile_nav();
  } elseif (!empty($nav_items)) {
    // Members with backend menus get the same Notifications row at the top as the profile menu.
    $gs_notif_row = gend_society_frontend_bar_notif_item();
    if ($gs_notif_row) {
      array_unshift($nav_items, $gs_notif_row + ['children' => []]);
    }
  }
  // Notifications live on the bell to the left of the profile picture (2026-12-06, owner), not as a row in the list.
  $gs_notif_item = null;
  foreach ($nav_items as $gs_k => $gs_it) {
    if (isset($gs_it['notif'])) {
      $gs_notif_item = $gs_it;
      unset($nav_items[$gs_k]);
      break;
    }
  }
  $nav_items = array_values($nav_items);
  $cart_count = 0;
  if (function_exists('WC') && WC() && WC()->cart) {
    $cart_count = (int) WC()->cart->get_cart_contents_count();
  }
  ?>
  <!-- Top-right floating menu toggle: reveals the slide-in sidebar. -->
  <button type="button" class="gs-float-menu" id="gs-float-menu"
          aria-label="<?php esc_attr_e('Open menu', 'gend-society'); ?>"
          aria-expanded="false" aria-controls="gs-front-sidebar">
    <span class="gs-float-menu-glow" aria-hidden="true"></span>
    <span class="gs-float-menu-icon" aria-hidden="true">
      <span></span><span></span><span></span>
    </span>
  </button>
  <?php // Unread notifications on the menu toggle (profile menu); kept outside the round, overflow-hidden button.
  if ($gs_notif_item) {
    echo '<span class="gs-float-menu-badge" id="gs-float-menu-badge" aria-hidden="true"' . ($gs_notif_item['notif'] ? '' : ' hidden') . '>' . ($gs_notif_item['notif'] > 99 ? '99+' : (int) $gs_notif_item['notif']) . '</span>';
  }
  // Cart items on the menu toggle too. The mini-cart's sync() updates every .gs-float-cart-count, so this stays live.
  if (function_exists('WC')) {
    echo '<span class="gs-float-cart-count gs-float-menu-cart" aria-hidden="true"' . ($cart_count > 0 ? '' : ' hidden') . '>' . ($cart_count > 99 ? '99+' : (int) $cart_count) . '</span>';
  } ?>

  <div class="gs-front-sidebar" id="gs-front-sidebar" role="navigation" aria-label="<?php esc_attr_e('Admin Sidebar', 'gend-society'); ?>" aria-hidden="true">

    <!-- Brand: gend.me wordmark → home page -->
    <a href="<?php echo esc_url(home_url('/')); ?>" class="gs-sidebar-brand gs-delay-1" data-gs-animate
       aria-label="<?php esc_attr_e('gend.me home', 'gend-society'); ?>">
      <img class="gs-sidebar-logo" src="<?php echo esc_url(GEND_SOCIETY_URL . 'assets/gendme-wordmark.svg'); ?>" alt="gend.me" width="150" height="49" decoding="async">
    </a>

    <!-- Quick actions: profile + cart, side by side (moved from the old bottom-left dock, 2026-11-23) -->
    <div class="gs-sidebar-quick gs-delay-2" data-gs-animate role="group" aria-label="<?php esc_attr_e('Quick actions', 'gend-society'); ?>">
      <?php if ($gs_notif_item): // Bell (2026-12-06): hover / first tap slides the Unread/Read list out beside the menu (frontend-bar.js). ?>
        <a href="<?php echo esc_url($gs_notif_item['url']); ?>" class="gs-float-btn gs-float-notif" data-gs-notif="1" aria-haspopup="true" aria-expanded="false"
           title="<?php esc_attr_e('Notifications', 'gend-society'); ?>" aria-label="<?php esc_attr_e('Notifications', 'gend-society'); ?>">
          <span class="gs-float-btn-ring" aria-hidden="true"></span>
          <svg class="gs-float-notif-icon" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
          </svg>
          <span class="gs-float-notif-count" data-gs-notif-count<?php echo $gs_notif_item['notif'] ? '' : ' hidden'; ?>><?php echo $gs_notif_item['notif'] > 99 ? '99+' : (int) $gs_notif_item['notif']; ?></span>
        </a>
      <?php endif; ?>
      <a href="/members/me" class="gs-float-btn gs-float-profile" title="<?php echo esc_attr($user->display_name); ?>"
         aria-label="<?php echo esc_attr(sprintf(__('Open profile for %s', 'gend-society'), $user->display_name)); ?>">
        <span class="gs-float-btn-ring" aria-hidden="true"></span>
        <span class="gs-float-avatar">
          <?php if ($avatar): ?>
            <img src="<?php echo esc_url($avatar); ?>" alt="">
          <?php else: ?>
            <?php echo esc_html($avatar_init); ?>
          <?php endif; ?>
        </span>
      </a>
      <?php if (function_exists('WC')): ?>
        <button type="button" class="gs-float-btn gs-float-cart" id="gs-float-cart" title="<?php esc_attr_e('Cart', 'gend-society'); ?>"
                aria-label="<?php esc_attr_e('Open shopping cart', 'gend-society'); ?>">
          <span class="gs-float-btn-ring" aria-hidden="true"></span>
          <svg class="gs-float-cart-icon" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>
          </svg>
          <span class="gs-float-cart-count"<?php echo $cart_count > 0 ? '' : ' hidden'; ?>><?php echo (int) $cart_count; ?></span>
        </button>
      <?php endif; ?>
    </div>

    <?php // Group picker (2026-12-01): search the member's own groups; focusing the empty field lists their 3 most recent (frontend-bar.js).
    if (function_exists('bp_is_active') && bp_is_active('groups')): ?>
      <div class="gs-group-pick gs-delay-2" data-gs-animate
           data-ajax="<?php echo esc_attr(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('gs_bar_groups')); ?>">
        <label class="gs-group-pick__field">
          <svg class="gs-group-pick__icon" xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
          <input type="search" class="gs-group-pick__input" id="gs-group-pick-input" autocomplete="off" spellcheck="false"
                 placeholder="<?php esc_attr_e('Search hubs', 'gend-society'); ?>"
                 aria-label="<?php esc_attr_e('Search hubs', 'gend-society'); ?>"
                 role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="gs-group-pick-list">
        </label>
        <div class="gs-group-pick__head" id="gs-group-pick-head" hidden></div>
        <ul class="gs-group-pick__list" id="gs-group-pick-list" role="listbox" aria-label="<?php esc_attr_e('Your hubs', 'gend-society'); ?>" hidden></ul>
      </div>
    <?php endif; ?>

    <div class="gs-sidebar-divider gs-delay-2" data-gs-animate></div>

    <!-- Edit Agent (admin/super-admin, viewing an Agent Member's profile) -->
    <?php if ($edit_agent_slug !== ''): ?>
      <div class="gs-sidebar-actions gs-delay-3" data-gs-animate>
        <button type="button" class="gs-sidebar-action-btn" id="gs-edit-agent-btn"
          data-agent-slug="<?php echo esc_attr($edit_agent_slug); ?>"
          data-agent-group-id="<?php echo esc_attr($edit_agent_group_id); ?>"
          aria-label="<?php esc_attr_e('Switch to this Agent', 'gend-society'); ?>">
          <span class="gs-sidebar-icon dashicons dashicons-admin-users"></span>
          <span class="gs-sidebar-label"><?php esc_html_e('Edit Agent', 'gend-society'); ?></span>
        </button>
      </div>
      <div class="gs-sidebar-divider gs-delay-4" data-gs-animate></div>
    <?php endif; ?>

    <!-- Edit Action -->
    <?php if ($edit_url || $edit_tpl_url): ?>
      <div class="gs-sidebar-actions gs-delay-3" data-gs-animate>
        <?php if ($edit_tpl_url): ?>
        <a href="<?php echo esc_url($edit_tpl_url); ?>" class="gs-sidebar-action-btn" aria-label="<?php echo esc_attr($edit_tpl_label); ?>">
          <span class="gs-sidebar-icon dashicons dashicons-layout"></span>
          <span class="gs-sidebar-label"><?php echo esc_html($edit_tpl_label); ?></span>
        </a>
        <?php endif; ?>
        <?php if ($edit_url): ?>
        <a href="<?php echo esc_url($edit_url); ?>" class="gs-sidebar-action-btn"
          aria-label="<?php echo esc_attr($edit_item_label !== '' ? $edit_item_label : __('Edit this page', 'gend-society')); ?>">
          <span class="gs-sidebar-icon dashicons dashicons-edit"></span>
          <span class="gs-sidebar-label"><?php echo esc_html($edit_item_label !== '' ? $edit_item_label : __('Edit Page', 'gend-society')); ?></span>
        </a>
        <?php endif; ?>
      </div>
      <div class="gs-sidebar-divider gs-delay-4" data-gs-animate></div>
    <?php endif; ?>

    <!-- Nav -->
    <nav class="gs-sidebar-nav">
      <?php
      $idx = 5;
      foreach ($nav_items as $item):
        $has_sub = !empty($item['children']);
        $target = !empty($item['external']) ? ' target="_blank" rel="noopener"' : '';
        // Parent pages (gs-content / gs-store / gs-social) have no screen of their own, so a parent row opens its first child.
        $href = $has_sub ? $item['children'][0]['url'] : $item['url'];
        ?>
        <div class="gs-sidebar-item<?php echo $has_sub ? '" data-has-sub="1' : ''; ?> gs-delay-<?php echo $idx++; ?>" data-gs-animate>
          <a href="<?php echo esc_url($href); ?>" class="gs-sidebar-link" <?php echo $target; ?><?php echo $has_sub ? ' aria-haspopup="true" aria-expanded="false"' : ''; ?><?php echo isset($item['notif']) ? ' data-gs-notif="1" aria-haspopup="true"' : ''; ?><?php echo !empty($item['settings']) ? ' data-gs-settings="1"' : ''; ?>>
            <span class="gs-sidebar-icon dashicons <?php echo esc_attr($item['icon']); ?>"></span>
            <span class="gs-sidebar-label"><?php echo esc_html($item['label']); ?></span>
            <?php if (isset($item['notif'])) : ?><span class="gs-sidebar-badge" data-gs-notif-count<?php echo $item['notif'] ? '' : ' hidden'; ?>><?php echo $item['notif'] > 99 ? '99+' : (int) $item['notif']; ?></span><?php endif; ?>
            <?php if ($has_sub) : ?><span class="gs-sidebar-chev dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span><?php endif; ?>
          </a>
          <?php if ($has_sub): ?>
            <div class="gs-sidebar-flyout">
              <div class="gs-sidebar-flyout-title"><?php echo esc_html($item['label']); ?></div>
              <?php foreach ($item['children'] as $child): ?>
                <a href="<?php echo esc_url($child['url']); ?>"><?php echo esc_html($child['label']); ?></a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </nav>
  </div>
  <?php
  if ($gs_notif_item) : ?>
  <div class="gs-notif-panel" id="gs-notif-panel" role="dialog" aria-label="<?php esc_attr_e('Notifications', 'gend-society'); ?>" hidden
       data-ajax="<?php echo esc_attr(admin_url('admin-ajax.php')); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('gs_bar_notif')); ?>">
    <div class="gs-notif-panel__head">
      <strong><?php esc_html_e('Notifications', 'gend-society'); ?></strong>
      <a href="<?php echo esc_url($gs_notif_item['url']); ?>" data-gs-notif-all data-unread="<?php echo esc_url($gs_notif_item['url']); ?>" data-read="<?php echo esc_url(trailingslashit($gs_notif_item['url']) . 'read/'); ?>"><?php esc_html_e('View all', 'gend-society'); ?></a>
    </div>
    <div class="gs-notif-panel__seg" role="tablist" aria-label="<?php esc_attr_e('Show notifications', 'gend-society'); ?>">
      <button type="button" role="tab" class="is-on" aria-selected="true" data-gs-notif-mode="unread"><?php esc_html_e('Unread', 'gend-society'); ?></button>
      <button type="button" role="tab" aria-selected="false" data-gs-notif-mode="read"><?php esc_html_e('Read', 'gend-society'); ?></button>
    </div>
    <div class="gs-notif-panel__list" aria-live="polite"><div class="gs-notif-panel__load"><i></i></div></div>
  </div>
  <?php endif; ?>

  <?php if ($edit_agent_slug !== ''): ?>
  <script>
    (function () {
      // Wire the "Edit Agent" sidebar button to the SAME switch-to-agent REST
      // route the group roster card uses (projects plugin, psoo/v1 — the
      // permission check there already passes any manage_options/super-admin
      // caller regardless of group role, which is exactly this button's
      // audience). On success the server has swapped the auth cookie, so a
      // FULL navigation (not a repaint) is required for the new identity to
      // take effect app-wide.
      function gsBindEditAgent() {
        var btn = document.getElementById('gs-edit-agent-btn');
        if (!btn || btn.__gsBound) return;
        btn.__gsBound = true;
        btn.addEventListener('click', function (e) {
          e.preventDefault();
          var slug = btn.getAttribute('data-agent-slug') || '';
          var groupId = btn.getAttribute('data-agent-group-id') || '0';
          if (!slug || !groupId) return;
          var orig = btn.innerHTML;
          btn.setAttribute('disabled', 'disabled');
          fetch('<?php echo esc_url_raw( rest_url( 'psoo/v1/agents/switch-to' ) ); ?>', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/json',
              'X-WP-Nonce': <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>
            },
            body: JSON.stringify({ group_id: parseInt(groupId, 10), slug: slug, return_url: window.location.href })
          })
            .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
            .then(function (result) {
              if (!result.ok || !result.data || result.data.ok === false) {
                throw new Error((result.data && result.data.message) || 'switch_failed');
              }
              window.location.href = result.data.redirect_url || window.location.href;
            })
            .catch(function (err) {
              btn.removeAttribute('disabled');
              btn.innerHTML = orig;
              window.alert((err && err.message) || <?php echo wp_json_encode( __( 'Could not switch to this agent.', 'gend-society' ) ); ?>);
            });
        });
      }
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', gsBindEditAgent);
      } else {
        gsBindEditAgent();
      }
    })();
  </script>
  <?php endif; ?>

  <?php // Profile + cart now sit at the top of the sidebar (.gs-sidebar-quick); the bottom-left dock is gone. ?>

  <?php if (function_exists('WC')): ?>
  <script>
    (function () {
      // Wire the floating cart button to #gs-mini-cart-overlay (injected by
      // gs_inject_mini_cart) and keep the badge synced with WC fragments.
      function gsBindFloatCart () {
        var trigger = document.getElementById('gs-float-cart');
        var overlay = document.getElementById('gs-mini-cart-overlay');
        if (!trigger || !overlay || trigger.__gsBound) return;
        trigger.__gsBound = true;
        trigger.addEventListener('click', function (e) {
          e.preventDefault();
          // The button lives in the sidebar: close the sidebar so the cart has the screen, and hand
          // focus back to the (still visible) menu toggle when the cart closes.
          var side = document.getElementById('gs-front-sidebar');
          var menuBtn = document.getElementById('gs-float-menu');
          if (side && side.classList.contains('gs-revealed')) {
            side.classList.remove('gs-revealed');
            side.setAttribute('aria-hidden', 'true');
            if (menuBtn) menuBtn.setAttribute('aria-expanded', 'false');
          }
          // window.gsMiniCart (gend_society_inject_mini_cart) handles focus, scroll lock and the badge.
          if (window.gsMiniCart) { window.gsMiniCart.toggle(menuBtn || trigger); return; }
          overlay.classList.toggle('is-open');
          overlay.setAttribute('aria-hidden', overlay.classList.contains('is-open') ? 'false' : 'true');
        });
      }
      if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', gsBindFloatCart);
      } else {
        gsBindFloatCart();
      }
      // The header-injected .gs-mini-cart-btn is redundant for logged-in
      // users — hide it so we don't show two cart triggers.
      var hide = document.createElement('style');
      hide.textContent = '.gs-mini-cart-btn{display:none!important;}';
      document.head.appendChild(hide);
    })();
  </script>
  <?php endif; ?>
  <?php
}

/**
 * Build frontend nav from the current user's accessible admin menu.
 */
function gend_society_build_frontend_nav()
{
  $items = [];

  // Our top-level nav structure (capability-checked)
  $items[] = [
    'label' => __('Dashboard', 'gend-society'),
    'url' => admin_url('index.php'),
    'icon' => 'dashicons-dashboard',
    'cap' => 'read',
    'children' => [],
  ];

  // Users menu removed from the sidebar — User Access lives in the
  // dashboard membership card's User Access tab. Your Profile is still
  // reachable via the admin bar avatar dropdown.

  // The old standalone "App" nav item (gs-app) is gone — it only ever held
  // Digital Media, which is removed outright. "Write" is renamed to "App"
  // and takes over the label below. Theme Editor moved to the top of its
  // children; Permalinks moved into the Dashboard's Settings tab (see
  // gs_render_permalink_settings_form() in inc/pages/dashboard.php).
  // Info Pages used to be its own link (edit.php?post_type=page), then a
  // separate "Info Pages" submenu item pointing at the Content Campaigns
  // "pages" tab. That submenu item is removed — Info Pages is reachable as
  // a tab from within Content Campaigns itself, so it doesn't need its own
  // sidebar entry.
  $content_children = [];
  if (current_user_can('edit_theme_options')) {
    $content_children[] = ['label' => __('Theme Builder', 'gend-society'), 'url' => admin_url('site-editor.php')];
  }
  if (gend_society_plugin_active('blog-manager/blog-manager.php') && current_user_can('edit_posts')) {
    $content_children[] = ['label' => __('Content Campaigns', 'gend-society'), 'url' => admin_url('admin.php?page=' . (defined('BM_ADMIN_SLUG') ? BM_ADMIN_SLUG : 'blog-manager'))];
  }
  if (gend_society_plugin_active('email-manager/email-manager.php') && current_user_can('manage_options')) {
    $content_children[] = ['label' => __('Talk Flows', 'gend-society'), 'url' => admin_url('admin.php?page=talk-flows')];
  }

  $items[] = [
    'label' => __('App', 'gend-society'),
    'url' => admin_url('admin.php?page=gs-content'),
    'icon' => 'dashicons-edit',
    'cap' => 'manage_options',
    'children' => $content_children,
  ];

  // Conditionally add Store
  $has_store_apps = gend_society_plugin_active('online-store/online-store.php') || gend_society_plugin_active('sales-team/advanced-affiliate-system.php') || gend_society_plugin_active('projects/project-service-orders.php') || gend_society_plugin_active('contracts-and-payments/contracts-and-payments.php');
  if ($has_store_apps) {
    $store_children = [];

    // Add Online Store submenus if active
    if (gend_society_plugin_active('online-store/online-store.php') && current_user_can('manage_woocommerce')) {
      $store_children[] = ['label' => __('Business', 'gend-society'), 'url' => admin_url('admin.php?page=gdc-store-settings')];
    }

    if (gend_society_plugin_active('sales-team/advanced-affiliate-system.php') && current_user_can('manage_options')) {
      $store_children[] = ['label' => __('Sales Team', 'gend-society'), 'url' => admin_url('admin.php?page=st_sales_team')];
    }
    // Owner 2026-12-06: Payments sits under Store; Project Services moved to Social (here only when Social isn't).
    if (gend_society_plugin_active('contracts-and-payments/contracts-and-payments.php') && current_user_can('manage_options')) {
      $store_children[] = ['label' => __('Payments', 'gend-society'), 'url' => admin_url('admin.php?page=gend-contracts-payments')];
    }
    if (gend_society_plugin_active('projects/project-service-orders.php') && !gend_society_plugin_active('social-network/social-network.php') && current_user_can('manage_options')) {
      $store_children[] = ['label' => __('Project Services', 'gend-society'), 'url' => admin_url('admin.php?page=psoo-projects')];
    }

    $items[] = [
      'label' => __('Store', 'gend-society'),
      'url' => admin_url('admin.php?page=gs-store'),
      'icon' => 'dashicons-store',
      'cap' => 'manage_options', // lower capability to show menu to managers even if WC is inactive
      'children' => $store_children,
    ];
  }

  // Conditionally add Social
  if (gend_society_plugin_active('social-network/social-network.php') && current_user_can('manage_options')) {
    $social_children = [
      ['label' => __('Member Management', 'gend-society'), 'url' => admin_url('admin.php?page=gdc-social-network-settings')],
    ];
    if (gend_society_plugin_active('reward-programs/reward-programs.php')) {
      $social_children[] = ['label' => __('Point Bank', 'gend-society'), 'url' => admin_url('admin.php?page=gs-rewards')];
    }
    if (gend_society_plugin_active('projects/project-service-orders.php')) {
      $social_children[] = ['label' => __('Project Services', 'gend-society'), 'url' => admin_url('admin.php?page=psoo-projects')];
    }
    $items[] = [
      'label' => __('Social', 'gend-society'),
      'url' => admin_url('admin.php?page=gs-social'),
      'icon' => 'dashicons-share',
      'cap' => 'manage_options',
      'children' => $social_children,
    ];
  }

  // Note: Rewards is listed under Social children above, not as a top-level item.

  // Features (Shortcodes / Code Packages / Updates) was removed from the bar,
  // matching the wp-admin sidebar.

  // Filter by capability and feature access
  $final_items = [];
  $current_user_id = get_current_user_id();
  $is_super = is_super_admin($current_user_id) || current_user_can('manage_network') || gend_society_hb_is_site_admin(); // site-admin check, not a hub signal (104 audit)
  $allowed_features = get_user_meta($current_user_id, gend_society_hb_access_key(), true);
  if (!is_array($allowed_features)) {
    $allowed_features = [];
  }

  // Pre-process items: if the parent slug isn't strictly known, we might need a mapping.
  // We'll rely on the top-level slugs defined in admin-menu.php where possible.
  // 'App' used to map to the now-removed gs-app menu; it's the renamed
  // "Write" item now, so it maps to gs-content (users whose Feature Access
  // grid already allows gs-content keep seeing this item, unchanged).
  $slug_map = [
    'Dashboard' => 'index.php',
    'App' => 'gs-content',
    'Store' => 'gs-store',
    'Social' => 'gs-social',
    'Features' => 'gs-features'
  ];

  foreach ($items as $item) {
    if (!current_user_can($item['cap'])) {
      continue;
    }

    if (!$is_super) {
      $mapped_slug = isset($slug_map[$item['label']]) ? $slug_map[$item['label']] : '';
      if ($mapped_slug && !in_array($mapped_slug, $allowed_features, true)) {
        continue; // Top level menu not allowed
      }
    }

    // Filter children
    if (!empty($item['children']) && !$is_super) {
      $filtered_children = [];
      foreach ($item['children'] as $child) {
        // Extract the slug from the URL. e.g., admin.php?page=gdc-store -> gdc-store, or edit.php -> edit.php
        $parsed_url = wp_parse_url($child['url']);
        $child_slug = '';
        if (isset($parsed_url['query'])) {
          parse_str($parsed_url['query'], $query_args);
          if (isset($query_args['page'])) {
            $child_slug = $query_args['page'];
          } else if (strpos($parsed_url['path'], 'edit.php') !== false) {
            $child_slug = $query_args['post_type'] ? 'edit.php?post_type=' . $query_args['post_type'] : 'edit.php';
          }
        } else if (isset($parsed_url['path'])) {
          $child_slug = basename($parsed_url['path']);
        }

        if ($child_slug === 'profile.php' || in_array($child_slug, $allowed_features, true)) {
          $filtered_children[] = $child;
        }
      }
      $item['children'] = $filtered_children;
    }

    $final_items[] = $item;
  }

  return $final_items;
}

/**
 * The Notifications row (live unread count; hovering it slides the list out beside the menu, frontend-bar.js).
 * Shared by the profile menu and the backend (admin-mirror) menu. Null when BuddyPress notifications are off.
 */
function gend_society_frontend_bar_notif_item()
{
  $base = function_exists('bp_loggedin_user_domain') ? bp_loggedin_user_domain() : '';
  if (!$base || !function_exists('bp_is_active') || !bp_is_active('notifications')) {
    return null;
  }
  return [
    'label' => __('Notifications', 'gend-society'),
    'url'   => trailingslashit($base) . (function_exists('bp_get_notifications_slug') ? bp_get_notifications_slug() : 'notifications') . '/',
    'icon'  => 'dashicons-bell',
    'notif' => function_exists('bp_notifications_get_unread_notification_count') ? (int) bp_notifications_get_unread_notification_count(get_current_user_id()) : 0,
  ];
}

/**
 * Build the frontend sidebar nav for non-backend users when the social plugin
 * is active. Mirrors the member profile primary tabs and links each item to
 * the LOGGED-IN user's own profile section, so the sidebar acts as the user's
 * personal navigation regardless of which page they're on.
 * (The "Profile" row shown on other members' profiles was removed 2026-11-08: Overview already links home.)
 */
function gend_society_build_frontend_profile_nav()
{
  $base = function_exists('bp_loggedin_user_domain') ? bp_loggedin_user_domain() : '';
  if (!$base) {
    return [];
  }
  $base = trailingslashit($base);

  $bp_active = function_exists('bp_is_active');

  $items = [];

  $notif_row = gend_society_frontend_bar_notif_item();
  if ($notif_row) {
    $items[] = $notif_row;
  }

  // Overview (profile landing tab)
  $items[] = ['label' => __('Overview', 'gend-society'), 'url' => $base, 'icon' => 'dashicons-id'];

  // Projects (BP Groups)
  if ($bp_active && bp_is_active('groups')) {
    $items[] = ['label' => __('Apps', 'gend-society'), 'url' => $base . 'groups/', 'icon' => 'dashicons-screenoptions'];
  }

  // Commissions (gend-society custom BP tab, slug 'invest').
  $items[] = ['label' => __('Commissions', 'gend-society'), 'url' => $base . 'invest/', 'icon' => 'dashicons-media-text'];

  // Wallet (gend-society custom BP tab, slug 'member-wallet'; /wallet/ 404s).
  $items[] = ['label' => __('Wallet', 'gend-society'), 'url' => $base . 'member-wallet/', 'icon' => 'dashicons-money-alt'];

  // Settings: the designed settings popup (member-profile-header.php opens it for #gs-settings on your own profile).
  if ($bp_active && bp_is_active('settings')) {
    $items[] = ['label' => __('Settings', 'gend-society'), 'url' => $base . '#gs-settings', 'icon' => 'dashicons-admin-generic', 'settings' => true];
  }

  // Match the shape used by gs_build_frontend_nav (renderer expects 'children').
  foreach ($items as &$it) {
    $it['children'] = [];
  }
  unset($it);

  return $items;
}





// End of file


/**
 * GS Mini-Cart — the slide-over cart opened by the floating dock cart button (logged-in members,
 * gend_society_render_frontend_bar) or the header cart button injected below (visitors).
 *
 * Layout: desktop = floating glass panel on the right; tablet = full-height drawer; phones = bottom
 * sheet (swipe the header down to close). The contents sit inside .widget_shopping_cart_content so
 * WooCommerce cart fragments keep them current, cached pages included. Quantity steppers post to
 * wc-ajax=gs_mini_cart_qty (nonce delivered in the .gs-mini-cart-meta fragment); removal uses core
 * wc-ajax=remove_from_cart. Other mini-cart widgets keep core markup: every addition carries
 * .gs-mc-extra, which is hidden outside the drawer.
 */
function gend_society_mini_cart_count() {
    return ( function_exists( 'WC' ) && WC()->cart ) ? (int) WC()->cart->get_cart_contents_count() : 0;
}

/** Header sub-line ("3 items") + the quantity nonce. Also served as a cart fragment. */
function gend_society_mini_cart_meta_html() {
    $count = gend_society_mini_cart_count();
    /* translators: %s: number of items in the cart */
    $label = $count ? sprintf( _n( '%s item', '%s items', $count, 'gend-society' ), number_format_i18n( $count ) ) : __( 'Nothing here yet', 'gend-society' );
    return '<div class="gs-mini-cart-meta" data-count="' . (int) $count . '" data-nonce="' . esc_attr( wp_create_nonce( 'gs_mini_cart_qty' ) ) . '">' . esc_html( $label ) . '</div>';
}

add_filter( 'woocommerce_add_to_cart_fragments', 'gend_society_mini_cart_meta_fragment' );
function gend_society_mini_cart_meta_fragment( $fragments ) {
    if ( is_array( $fragments ) ) {
        $fragments['div.gs-mini-cart-meta'] = gend_society_mini_cart_meta_html();
    }
    return $fragments;
}

/** Same payload as WC_AJAX::get_refreshed_fragments(), returned as an array. */
function gend_society_mini_cart_fragments() {
    ob_start();
    woocommerce_mini_cart();
    $mini = ob_get_clean();
    return apply_filters( 'woocommerce_add_to_cart_fragments', array( // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
        'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini . '</div>',
    ) );
}

// Drawer markup: added only while the mini-cart template renders.
add_action( 'woocommerce_before_mini_cart', 'gend_society_mini_cart_markup_on' );
add_action( 'woocommerce_after_mini_cart', 'gend_society_mini_cart_markup_off', 999 );
function gend_society_mini_cart_markup_on() {
    add_filter( 'woocommerce_cart_item_thumbnail', 'gend_society_mini_cart_thumb', PHP_INT_MAX );
    add_filter( 'woocommerce_cart_item_name', 'gend_society_mini_cart_name', PHP_INT_MAX );
    add_filter( 'woocommerce_widget_cart_item_quantity', 'gend_society_mini_cart_qty_html', 99, 3 );
    add_action( 'woocommerce_widget_shopping_cart_before_buttons', 'gend_society_mini_cart_note' );
    add_action( 'woocommerce_widget_shopping_cart_after_buttons', 'gend_society_mini_cart_trust' );
    add_action( 'woocommerce_after_mini_cart', 'gend_society_mini_cart_empty_state', 5 );
}
function gend_society_mini_cart_markup_off() {
    remove_filter( 'woocommerce_cart_item_thumbnail', 'gend_society_mini_cart_thumb', PHP_INT_MAX );
    remove_filter( 'woocommerce_cart_item_name', 'gend_society_mini_cart_name', PHP_INT_MAX );
    remove_filter( 'woocommerce_widget_cart_item_quantity', 'gend_society_mini_cart_qty_html', 99 );
    remove_action( 'woocommerce_widget_shopping_cart_before_buttons', 'gend_society_mini_cart_note' );
    remove_action( 'woocommerce_widget_shopping_cart_after_buttons', 'gend_society_mini_cart_trust' );
    remove_action( 'woocommerce_after_mini_cart', 'gend_society_mini_cart_empty_state', 5 );
}
function gend_society_mini_cart_thumb( $thumb ) {
    return '<span class="gs-mc-thumb">' . $thumb . '</span>';
}
function gend_society_mini_cart_name( $name ) {
    return '<span class="gs-mc-name">' . $name . '</span>';
}

/** Unit price, quantity stepper (or a fixed "Qty 1" pill) and line total under each item. */
function gend_society_mini_cart_qty_html( $html, $cart_item, $cart_item_key ) {
    $product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;
    if ( ! ( $product instanceof WC_Product ) || ! WC()->cart ) {
        return $html;
    }
    $qty  = (int) $cart_item['quantity'];
    $name = wp_strip_all_tags( $product->get_name() );
    $unit = apply_filters( 'woocommerce_cart_item_price', WC()->cart->get_product_price( $product ), $cart_item, $cart_item_key ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
    $line = apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $product, $qty ), $cart_item, $cart_item_key ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
    $max  = $product->is_sold_individually() ? 1 : (int) $product->get_max_purchase_quantity();

    // Bundled children follow their parent; plugins that lock quantity on the cart page replace its input.
    $locked = isset( $cart_item['gdc_bundled_by'] ) || 1 === $max;
    if ( ! $locked ) {
        $probe  = '<!--gs-mc-probe-->';
        $locked = apply_filters( 'woocommerce_cart_item_quantity', $probe, $cart_item_key, $cart_item ) !== $probe; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
    }

    if ( $locked ) {
        /* translators: %s: quantity */
        $control = '<span class="gs-mc-fixed">' . esc_html( sprintf( __( 'Qty %s', 'gend-society' ), number_format_i18n( $qty ) ) ) . '</span>';
    } else {
        $max_attr = max( 0, $max );
        $control  = '<span class="gs-mc-stepper" data-key="' . esc_attr( $cart_item_key ) . '" data-qty="' . $qty . '" data-max="' . $max_attr . '" data-name="' . esc_attr( $name ) . '">'
            . '<button type="button" class="gs-mc-step" data-step="-1" aria-label="' . esc_attr( sprintf( 1 === $qty ? __( 'Remove %s from cart', 'gend-society' ) : __( 'Decrease quantity of %s', 'gend-society' ), $name ) ) . '">'
            . '<svg class="gs-mc-i-minus" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/></svg>'
            . '<svg class="gs-mc-i-trash" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>'
            . '</button>'
            . '<span class="gs-mc-step-val">' . $qty . '</span>'
            . '<button type="button" class="gs-mc-step" data-step="1" aria-label="' . esc_attr( sprintf( __( 'Increase quantity of %s', 'gend-society' ), $name ) ) . '"' . ( $max_attr && $qty >= $max_attr ? ' disabled' : '' ) . '>'
            . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>'
            . '</button></span>';
    }

    /* translators: %s: unit price */
    return $html
        . '<span class="gs-mc-extra gs-mc-unit">' . sprintf( esc_html__( '%s each', 'gend-society' ), wp_kses_post( $unit ) ) . '</span>'
        . '<span class="gs-mc-extra gs-mc-row">' . $control . '<span class="gs-mc-line">' . wp_kses_post( $line ) . '</span></span>';
}

function gend_society_mini_cart_note() {
    if ( wc_tax_enabled() && ! wc_prices_include_tax() ) {
        echo '<p class="gs-mc-extra gs-mc-note">' . esc_html__( 'Taxes are calculated at checkout.', 'gend-society' ) . '</p>';
    }
}
function gend_society_mini_cart_trust() {
    echo '<p class="gs-mc-extra gs-mc-trust"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>'
        . esc_html__( 'Secure, encrypted checkout', 'gend-society' ) . '</p>';
}
function gend_society_mini_cart_empty_state() {
    if ( WC()->cart && ! WC()->cart->is_empty() ) {
        return;
    }
    $shop = wc_get_page_permalink( 'shop' );
    ?>
    <div class="gs-mc-extra gs-mc-empty">
        <div class="gs-mc-empty-art" aria-hidden="true">
            <i></i><i></i><i></i>
            <span><svg viewBox="0 0 24 24"><path d="M6 7h12l-1 13H7L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg></span>
        </div>
        <p class="gs-mc-empty-title"><?php esc_html_e( 'Your cart is empty', 'gend-society' ); ?></p>
        <p class="gs-mc-empty-sub"><?php esc_html_e( 'Explore apps, services and credits to power your next build.', 'gend-society' ); ?></p>
        <?php if ( $shop ) : ?>
            <a class="gs-mc-cta" href="<?php echo esc_url( $shop ); ?>"><?php esc_html_e( 'Browse the store', 'gend-society' ); ?></a>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * wc-ajax=gs_mini_cart_qty — set one cart line's quantity from the drawer stepper.
 * The key must belong to the caller's own session cart; quantity is clamped to the product's limits and
 * runs the same validation filter as the cart page. Totals are recalculated server-side by WooCommerce.
 */
add_action( 'wc_ajax_gs_mini_cart_qty', 'gend_society_mini_cart_qty' );
function gend_society_mini_cart_qty() {
    if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
        wp_send_json( array( 'error' => 'unavailable' ), 400 );
    }
    $nonce = isset( $_POST['security'] ) ? sanitize_text_field( wp_unslash( $_POST['security'] ) ) : '';
    if ( ! wp_verify_nonce( $nonce, 'gs_mini_cart_qty' ) ) {
        // Cached pages / stored fragments can carry an old nonce: hand back a fresh one so the client retries once.
        wp_send_json( array( 'error' => 'nonce', 'fragments' => array( 'div.gs-mini-cart-meta' => gend_society_mini_cart_meta_html() ) ), 403 );
    }
    $key  = isset( $_POST['cart_item_key'] ) ? wc_clean( wp_unslash( $_POST['cart_item_key'] ) ) : '';
    $qty  = isset( $_POST['quantity'] ) ? (int) $_POST['quantity'] : -1;
    $item = ( is_string( $key ) && '' !== $key ) ? WC()->cart->get_cart_item( $key ) : array();
    if ( empty( $item ) || $qty < 0 || $qty > 9999 ) {
        wp_send_json( array( 'error' => 'invalid', 'fragments' => gend_society_mini_cart_fragments(), 'cart_hash' => WC()->cart->get_cart_hash() ), 400 );
    }

    if ( 0 === $qty ) {
        WC()->cart->remove_cart_item( $key );
    } elseif ( empty( $item['gdc_bundled_by'] ) ) {
        $product = $item['data'];
        if ( $product->is_sold_individually() ) {
            $qty = 1;
        }
        $max = (int) $product->get_max_purchase_quantity();
        if ( $max > 0 ) {
            $qty = min( $qty, $max );
        }
        if ( apply_filters( 'woocommerce_update_cart_validation', true, $key, $item, $qty ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
            WC()->cart->set_quantity( $key, $qty, true );
        }
    }

    $errors = function_exists( 'wc_get_notices' ) ? wc_get_notices( 'error' ) : array();
    $msg    = '';
    if ( $errors ) {
        $first = reset( $errors );
        $msg   = wp_strip_all_tags( is_array( $first ) && isset( $first['notice'] ) ? $first['notice'] : (string) $first );
    }
    if ( function_exists( 'wc_clear_notices' ) ) {
        wc_clear_notices();
    }
    wp_send_json( array(
        'fragments' => gend_society_mini_cart_fragments(),
        'cart_hash' => WC()->cart->get_cart_hash(),
        'message'   => $msg,
    ) );
}

/** R38k: does this site have a published product (a store's header shows the cart button)? */
function gend_society_mini_cart_sells() {
    $c = wp_count_posts( 'product' );
    return isset( $c->publish ) && (int) $c->publish > 0;
}

add_action( 'wp_footer', 'gend_society_inject_mini_cart', 20 );
function gend_society_inject_mini_cart() {
    // Skip on iframed embeds — the host page already renders one.
    if ( gend_society_is_embed_request() ) {
        return;
    }
    // Only run if WooCommerce is active
    if ( ! function_exists( 'WC' ) ) {
        return;
    }

    $count    = gend_society_mini_cart_count();
    $ajax_url = class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( '%%endpoint%%' ) : home_url( '/?wc-ajax=%%endpoint%%' );

    // A classic add-to-cart (form post / ?add-to-cart=) just ran on this page: greet it with the open drawer.
    $add_req  = isset( $_REQUEST['add-to-cart'] ) && is_scalar( $_REQUEST['add-to-cart'] ) ? absint( wp_unslash( $_REQUEST['add-to-cart'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
    $auto     = $add_req && did_action( 'woocommerce_add_to_cart' ) && ! is_cart() && ! is_checkout();

    $i18n = array(
        'removed'  => __( 'Removed from your cart', 'gend-society' ),
        'error'    => __( 'Something went wrong. Please try again.', 'gend-society' ),
        'max'      => __( 'That is the most you can add of this item.', 'gend-society' ),
        /* translators: %s: number of items */
        'trigOne'  => __( 'Shopping cart, %s item', 'gend-society' ),
        /* translators: %s: number of items */
        'trigMany' => __( 'Shopping cart, %s items', 'gend-society' ),
        /* translators: %s: product name */
        'dec'      => __( 'Decrease quantity of %s', 'gend-society' ),
        /* translators: %s: product name */
        'rem'      => __( 'Remove %s from cart', 'gend-society' ),
    );
    ?>
    <!-- GS Mini-Cart -->
    <div id="gs-mini-cart-overlay" class="gs-mini-cart-overlay<?php echo $count ? '' : ' is-empty'; ?>" aria-hidden="true"
         data-gs-mc-ajax="<?php echo esc_attr( $ajax_url ); ?>"<?php echo $auto ? ' data-gs-mc-open="1" data-gs-mc-new="' . (int) $add_req . '"' : ''; ?>>
        <div class="gs-mini-cart-drawer" role="dialog" aria-modal="true" aria-labelledby="gs-mini-cart-title" tabindex="-1">
            <span class="gs-mc-grab" aria-hidden="true"></span>
            <div class="gs-mini-cart-header">
                <span class="gs-mc-orb" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.6 12.4a2 2 0 0 0 2 1.6h8.2a2 2 0 0 0 2-1.5L21.5 7H6"/></svg></span>
                <div class="gs-mc-heading">
                    <h2 class="gs-mini-cart-title" id="gs-mini-cart-title"><?php esc_html_e( 'Your Cart', 'gend-society' ); ?></h2>
                    <?php echo gend_society_mini_cart_meta_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside ?>
                </div>
                <button type="button" class="gs-mini-cart-close" id="gs-mini-cart-close-btn" aria-label="<?php esc_attr_e( 'Close cart', 'gend-society' ); ?>">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div class="gs-mc-toast" role="status" aria-live="polite"></div>
            <div class="gs-mini-cart-body">
                <div class="widget_shopping_cart_content"><?php woocommerce_mini_cart(); ?></div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        'use strict';
        var overlay = document.getElementById('gs-mini-cart-overlay');
        if (!overlay || window.gsMiniCart) return;
        var drawer = overlay.querySelector('.gs-mini-cart-drawer');
        var toastEl = overlay.querySelector('.gs-mc-toast');
        var I18N = <?php echo wp_json_encode( $i18n ); ?>;
        var ajaxTpl = overlay.getAttribute('data-gs-mc-ajax') || '';
        var mqReduce = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
        var mqSheet = window.matchMedia ? window.matchMedia('(max-width: 600px)') : null;
        var lastFocus = null, pendingNew = null, enterTimer = 0, toastTimer = 0, newTimer = 0;
        var lastCount = null, lastTotal = null, qtyTimers = {};
        var each = function (list, fn) { Array.prototype.forEach.call(list, fn); };

        function reduced() { return !!(mqReduce && mqReduce.matches); }
        function isOpen() { return overlay.classList.contains('is-open'); }
        function fmt(s, v) { return String(s).replace('%s', v); }
        function triggers() { return document.querySelectorAll('#gs-float-cart, #gs-mini-cart-btn'); }

        // Header cart button for visitors (members use the floating dock button).
        // Guard: if already in DOM (e.g. baked into BM Speed cache), reuse it; never append a duplicate.
        var hb = document.getElementById('gs-mini-cart-btn');
        if (!hb) {
            hb = document.createElement('a');
            hb.href = '#';
            hb.id = 'gs-mini-cart-btn';
            hb.className = 'gs-mini-cart-btn';
            hb.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>'
                + '<span id="gs-mini-cart-count" class="gs-mini-cart-count"<?php echo $count ? '' : ' style="display:none"'; ?>><?php echo $count > 99 ? '99+' : (int) $count; ?></span>';
            // 2026-12-15 (R38k): a designed header (no template slot) gets the button only when the site sells
            // something; a store's design places its own button. Before, it fell below a non-store site's header.
            var host = document.querySelector('.nav-actions-right') || document.querySelector('.header-anchor-wrap') || (<?php echo gend_society_mini_cart_sells() ? 'true' : 'false'; ?> ? document.querySelector('header') : null);
            if (host) host.appendChild(hb);
        }
        // Remove any duplicate stale buttons that the cache may have baked in.
        (function () {
            var all = document.querySelectorAll('.gs-mini-cart-btn, #gs-mini-cart-btn');
            var seen = false;
            Array.prototype.forEach.call(all, function (el) {
                if (seen) { el.parentNode && el.parentNode.removeChild(el); } else { seen = true; }
            });
        }());

        function lockScroll(on) {
            var de = document.documentElement;
            if (on) {
                var sb = window.innerWidth - de.clientWidth;
                if (sb > 0) de.style.setProperty('--gs-mc-sb', sb + 'px');
                de.classList.add('gs-mc-lock');
            } else {
                de.classList.remove('gs-mc-lock');
                de.style.removeProperty('--gs-mc-sb');
            }
        }
        function setExpanded(on) { each(triggers(), function (t) { t.setAttribute('aria-expanded', on ? 'true' : 'false'); }); }
        function focusClose() {
            var c = overlay.querySelector('.gs-mini-cart-close');
            if (!c) return;
            try { c.focus({ preventScroll: true }); } catch (e) { c.focus(); }
        }
        function open(opener) {
            if (isOpen()) return;
            lastFocus = opener && opener.focus ? opener : document.activeElement;
            drawer.style.transform = '';
            overlay.classList.add('is-open', 'is-entering');
            overlay.setAttribute('aria-hidden', 'false');
            lockScroll(true);
            setExpanded(true);
            clearTimeout(enterTimer);
            enterTimer = setTimeout(function () { overlay.classList.remove('is-entering'); }, 1200);
            setTimeout(focusClose, reduced() ? 0 : 90);
            // Fragments stored before this drawer design lack its markup: fetch fresh ones.
            if (overlay.querySelector('.mini_cart_item') && !overlay.querySelector('.mini_cart_item .gs-mc-row')) refresh();
            sync();
        }
        function close() {
            if (!isOpen()) return;
            overlay.classList.remove('is-open', 'is-entering');
            overlay.setAttribute('aria-hidden', 'true');
            drawer.style.transform = '';
            lockScroll(false);
            setExpanded(false);
            if (lastFocus && lastFocus.focus && document.documentElement.contains(lastFocus)) {
                try { lastFocus.focus({ preventScroll: true }); } catch (e) {}
            }
            lastFocus = null;
        }
        function toggle(opener) { if (isOpen()) close(); else open(opener); }

        function toast(msg, isError) {
            if (!toastEl || !msg) return;
            toastEl.textContent = msg;
            toastEl.classList.toggle('is-error', !!isError);
            toastEl.classList.add('is-show');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(function () { toastEl.classList.remove('is-show'); }, 3200);
        }

        function applyFragments(frags) {
            if (!frags) return;
            Object.keys(frags).forEach(function (sel) {
                var nodes;
                try { nodes = document.querySelectorAll(sel); } catch (e) { return; }
                each(nodes, function (n) {
                    var tpl = document.createElement('template');
                    tpl.innerHTML = frags[sel];
                    n.replaceWith(tpl.content);
                });
            });
        }
        // Keep wc-cart-fragments' session copy in step so the next page shows the same cart.
        function storeFragments(frags, hash) {
            var p = window.wc_cart_fragments_params;
            if (!p) return;
            try {
                sessionStorage.setItem(p.fragment_name, JSON.stringify(frags));
                sessionStorage.setItem(p.cart_hash_key, hash || '');
                localStorage.setItem(p.cart_hash_key, hash || '');
                if (!sessionStorage.getItem('wc_cart_created')) sessionStorage.setItem('wc_cart_created', String(Date.now()));
            } catch (e) {}
        }
        function commit(resp) {
            applyFragments(resp.fragments);
            storeFragments(resp.fragments, resp.cart_hash);
            sync();
            if (window.jQuery) window.jQuery(document.body).trigger('wc_fragments_refreshed');
        }
        function post(endpoint, data) {
            var body = new URLSearchParams();
            Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
            return fetch(ajaxTpl.replace('%%endpoint%%', endpoint), {
                method: 'POST', credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: body
            }).then(function (r) { return r.json().catch(function () { return null; }); });
        }
        function refresh() {
            return post('get_refreshed_fragments', {}).then(function (r) { if (r && r.fragments) commit(r); }).catch(function () {});
        }

        function removeItem(li, key) {
            if (!li || !key || li.classList.contains('is-leaving')) return;
            clearTimeout(qtyTimers[key]);
            delete qtyTimers[key];
            li.style.setProperty('--gs-mc-h', li.offsetHeight + 'px');
            li.classList.add('is-leaving');
            var wait = new Promise(function (r) { setTimeout(r, reduced() ? 0 : 360); });
            Promise.all([post('remove_from_cart', { cart_item_key: key }), wait]).then(function (res) {
                if (res[0] && res[0].fragments) { commit(res[0]); toast(I18N.removed); }
                else { li.classList.remove('is-leaving'); toast(I18N.error, true); refresh(); }
            }).catch(function () { li.classList.remove('is-leaving'); toast(I18N.error, true); });
        }
        function sendQty(li, key, qty, retried) {
            li.classList.add('is-busy');
            var meta = overlay.querySelector('.gs-mini-cart-meta');
            post('gs_mini_cart_qty', {
                cart_item_key: key, quantity: qty,
                security: meta ? (meta.getAttribute('data-nonce') || '') : ''
            }).then(function (resp) {
                if (resp && resp.error === 'nonce' && !retried && resp.fragments) {
                    applyFragments(resp.fragments);
                    return sendQty(li, key, qty, true);
                }
                if (resp && resp.fragments) {
                    commit(resp);
                    if (resp.message) toast(resp.message, true);
                } else {
                    li.classList.remove('is-busy', 'is-pending');
                    toast(I18N.error, true);
                    refresh();
                }
            }).catch(function () { li.classList.remove('is-busy', 'is-pending'); toast(I18N.error, true); });
        }
        function updateStepper(sp) {
            var q = parseInt(sp.getAttribute('data-qty'), 10) || 1;
            var max = parseInt(sp.getAttribute('data-max'), 10) || 0;
            var name = sp.getAttribute('data-name') || '';
            var dec = sp.querySelector('[data-step="-1"]'), inc = sp.querySelector('[data-step="1"]');
            if (dec) dec.setAttribute('aria-label', fmt(q <= 1 ? I18N.rem : I18N.dec, name));
            if (inc) inc.disabled = !!(max && q >= max);
        }
        function step(btn) {
            var sp = btn.closest('.gs-mc-stepper'), li = btn.closest('.mini_cart_item');
            if (!sp || !li || li.classList.contains('is-busy')) return;
            var key = sp.getAttribute('data-key');
            var cur = parseInt(sp.getAttribute('data-qty'), 10) || 1;
            var max = parseInt(sp.getAttribute('data-max'), 10) || 0;
            var next = cur + (parseInt(btn.getAttribute('data-step'), 10) || 0);
            if (next < 1) { removeItem(li, key); return; }
            if (max && next > max) { toast(I18N.max, true); return; }
            sp.setAttribute('data-qty', next);
            var v = sp.querySelector('.gs-mc-step-val');
            if (v) {
                v.textContent = next;
                v.classList.remove('is-tick'); void v.offsetWidth; v.classList.add('is-tick');
            }
            updateStepper(sp);
            li.classList.add('is-pending');
            clearTimeout(qtyTimers[key]);
            qtyTimers[key] = setTimeout(function () { delete qtyTimers[key]; sendQty(li, key, next, false); }, 380);
        }

        function bump(el) {
            if (reduced()) return;
            el.classList.remove('gs-mc-bump'); void el.offsetWidth; el.classList.add('gs-mc-bump');
        }
        function sync() {
            var meta = overlay.querySelector('.gs-mini-cart-meta');
            var items = overlay.querySelectorAll('.mini_cart_item');
            var count = meta ? (parseInt(meta.getAttribute('data-count'), 10) || 0) : items.length;
            var label = count > 99 ? '99+' : String(count);
            overlay.classList.toggle('is-empty', !items.length);
            each(document.querySelectorAll('#gs-mini-cart-count, .gs-float-cart-count'), function (b) {
                b.textContent = label;
                if (b.id === 'gs-mini-cart-count') b.style.display = count ? '' : 'none'; else b.hidden = !count;
                if (lastCount !== null && count !== lastCount && count) bump(b);
            });
            each(triggers(), function (t) { t.setAttribute('aria-label', fmt(count === 1 ? I18N.trigOne : I18N.trigMany, count)); });
            var tot = overlay.querySelector('.woocommerce-mini-cart__total');
            var totText = tot ? tot.textContent.replace(/\s+/g, ' ') : '';
            if (tot && lastTotal !== null && totText !== lastTotal) bump(tot);
            lastTotal = totText;
            lastCount = count;
            each(overlay.querySelectorAll('.gs-mc-stepper'), updateStepper);
            if (pendingNew) {
                var rm = overlay.querySelector('.mini_cart_item a.remove[data-product_id="' + pendingNew + '"]');
                var li = rm && rm.closest('.mini_cart_item');
                if (li && !li.classList.contains('is-new')) {
                    li.classList.add('is-new');
                    try { li.scrollIntoView({ block: 'nearest', behavior: reduced() ? 'auto' : 'smooth' }); } catch (e) {}
                }
            }
        }
        function markNew(pid) {
            pendingNew = String(pid || '').replace(/\D/g, '') || null;
            clearTimeout(newTimer);
            newTimer = setTimeout(function () { pendingNew = null; }, 2500);
        }

        // Clicks inside the drawer: backdrop, close, remove, stepper, checkout feedback.
        overlay.addEventListener('click', function (e) {
            var t = e.target;
            if (t === overlay) { close(); return; }
            if (!t.closest) return;
            if (t.closest('.gs-mini-cart-close')) { e.preventDefault(); close(); return; }
            var rm = t.closest('a.remove_from_cart_button');
            if (rm) {
                // Handled here (not by add-to-cart.js) so one request runs and the item animates out.
                e.preventDefault();
                e.stopPropagation();
                removeItem(rm.closest('.mini_cart_item'), rm.getAttribute('data-cart_item_key'));
                return;
            }
            var st = t.closest('.gs-mc-step');
            if (st) { e.preventDefault(); if (!st.disabled) step(st); return; }
            var co = t.closest('.woocommerce-mini-cart__buttons a.checkout');
            if (co && !e.metaKey && !e.ctrlKey && !e.shiftKey) co.classList.add('is-loading');
        });

        // Visitor header button + any [data-gs-open-cart] / href="#gs-cart" link opens the drawer.
        document.addEventListener('click', function (e) {
            var t = e.target.closest ? e.target.closest('#gs-mini-cart-btn, [data-gs-open-cart], a[href="#gs-cart"]') : null;
            if (!t) return;
            e.preventDefault();
            toggle(t);
        });

        document.addEventListener('keydown', function (e) {
            if (!isOpen()) return;
            if (e.key === 'Escape' || e.key === 'Esc') { e.preventDefault(); close(); return; }
            if (e.key !== 'Tab') return;
            var f = Array.prototype.filter.call(
                drawer.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])'),
                function (el) { return el.getClientRects().length > 0; }
            );
            if (!f.length) { e.preventDefault(); return; }
            var first = f[0], last = f[f.length - 1], a = document.activeElement;
            if (e.shiftKey && (a === first || !drawer.contains(a))) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && (a === last || !drawer.contains(a))) { e.preventDefault(); first.focus(); }
        });

        // Phones: drag the sheet's header down to dismiss it.
        var dragY = null, dragDy = 0;
        function dragStart(e) {
            if (!mqSheet || !mqSheet.matches || !isOpen() || e.touches.length !== 1) return;
            if (e.target.closest && e.target.closest('button, a')) return;
            dragY = e.touches[0].clientY; dragDy = 0;
            drawer.classList.add('is-dragging');
        }
        function dragMove(e) {
            if (dragY === null) return;
            dragDy = Math.max(0, e.touches[0].clientY - dragY);
            drawer.style.transform = 'translateY(' + dragDy + 'px)';
        }
        function dragEnd() {
            if (dragY === null) return;
            dragY = null;
            drawer.classList.remove('is-dragging');
            drawer.style.transform = '';
            if (dragDy > 90) close();
        }
        each(drawer.querySelectorAll('.gs-mc-grab, .gs-mini-cart-header'), function (h) {
            h.addEventListener('touchstart', dragStart, { passive: true });
            h.addEventListener('touchmove', dragMove, { passive: true });
            h.addEventListener('touchend', dragEnd);
            h.addEventListener('touchcancel', dragEnd);
        });

        window.addEventListener('pageshow', function (e) { if (e.persisted) close(); });

        function bindJq() {
            var $ = window.jQuery;
            if (!$ || bindJq.done) return;
            bindJq.done = true;
            $(document.body).on('wc_fragments_loaded wc_fragments_refreshed', function () { setTimeout(sync, 0); });
            $(document.body).on('added_to_cart', function (e, frags, hash, $btn) {
                var b = document.body.classList;
                if (b.contains('woocommerce-cart') || b.contains('woocommerce-checkout')) return;
                markNew($btn && $btn.attr ? $btn.attr('data-product_id') : '');
                if (frags && !window.wc_add_to_cart_params) applyFragments(frags);
                open();
                setTimeout(sync, 60);
                setTimeout(sync, 450);
            });
        }
        function init() {
            bindJq();
            each(triggers(), function (t) {
                t.setAttribute('aria-controls', 'gs-mini-cart-overlay');
                t.setAttribute('aria-haspopup', 'dialog');
                t.setAttribute('aria-expanded', 'false');
            });
            sync();
            if (overlay.getAttribute('data-gs-mc-open') === '1') {
                markNew(overlay.getAttribute('data-gs-mc-new'));
                setTimeout(function () { open(); }, 450);
            }
        }

        window.gsMiniCart = { open: open, close: close, toggle: toggle, refresh: refresh, sync: sync };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
    })();
    </script>
    <?php
}

/**
 * Enqueue mini-cart styles for the GS injected cart.
 */
add_action( 'wp_enqueue_scripts', 'gend_society_enqueue_mini_cart_styles' );
function gend_society_enqueue_mini_cart_styles() {
    if ( ! function_exists( 'WC' ) ) {
        return;
    }
    // Ensure WC fragment scripts are loaded (for AJAX cart updates)
    wp_enqueue_script( 'wc-cart-fragments' );
    wp_add_inline_style( 'gs-site-header-footer', gend_society_mini_cart_css() );
}

/** Drawer styles. Colours/fonts follow the site palette tokens, with gend.me values as fallbacks. */
function gend_society_mini_cart_css() {
    return <<<'CSS'
/* GS Mini-Cart Button (header, visitors) */
.gs-mini-cart-btn {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    text-decoration: none !important;
    padding: 6px 8px;
    border-radius: 8px;
    transition: background .2s, color .2s;
    vertical-align: middle;
}
/* Inside a designed header the button takes the header's own colour (built-pages.css). */
.gs-mini-cart-btn:where(:not(.gend-page *)) {
    color: #e8edf5 !important;
}
.gs-mini-cart-btn:where(:not(.gend-page *)):hover {
    background: rgba(182,8,201,.15);
    color: #fff !important;
}
.gs-mini-cart-count {
    position: absolute;
    top: -4px;
    right: -4px;
    background: var(--gs-magenta, #b608c9);
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    border-radius: 999px;
    min-width: 17px;
    height: 17px;
    padding: 0 4px;
    box-sizing: border-box;
    display: flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
}
@keyframes gsMcBump { 0% { transform: scale(1); } 30% { transform: scale(1.45); } 60% { transform: scale(.9); } 100% { transform: scale(1); } }
.gs-mini-cart-count.gs-mc-bump, .gs-float-cart-count.gs-mc-bump { animation: gsMcBump .6s cubic-bezier(.3,1.6,.5,1); }

/* Clip the off-screen fixed chrome (front sidebar + mini-cart) so it never
   creates a horizontal scrollbar. hidden on the html element (the viewport
   scroller) reliably clips fixed-position elements. On body use clip NOT
   hidden: hidden would force body overflow-y to auto, making it a SECOND
   vertical scroll container (double scrollbars). clip leaves overflow-y
   visible, so there is still exactly one vertical scrollbar (the viewport). */
html { overflow-x: hidden !important; }
body { overflow-x: clip !important; }
html.gs-mc-lock { overflow: hidden !important; padding-right: var(--gs-mc-sb, 0); }

/* ── Overlay + tokens ── */
.gs-mini-cart-overlay {
    --gs-mc-primary: var(--wp--preset--color--brand-primary, #b608c9);
    --gs-mc-glow: var(--wp--preset--color--brand-highlight, #e06bff);
    --gs-mc-blue: var(--wp--preset--color--brand-secondary, #6ec1e4);
    --gs-mc-green: var(--wp--preset--color--brand-success, #00ff88);
    --gs-mc-danger: var(--wp--preset--color--brand-action, #cc0000);
    --gs-mc-bg: var(--wp--preset--color--base, #0b0e14);
    --gs-mc-fg: var(--wp--preset--color--contrast, #ffffff);
    --gs-mc-soft: color-mix(in srgb, var(--gs-mc-fg) 82%, var(--gs-mc-bg));
    --gs-mc-muted: color-mix(in srgb, var(--gs-mc-fg) 56%, var(--gs-mc-bg));
    --gs-mc-line: color-mix(in srgb, var(--gs-mc-fg) 11%, transparent);
    --gs-mc-card: color-mix(in srgb, var(--gs-mc-fg) 4%, transparent);
    --gs-mc-ease: cubic-bezier(.22, 1, .36, 1);
    --gs-mc-f-head: var(--gs-font-heading, Georgia, serif);
    --gs-mc-f-body: var(--gs-font-body, system-ui, sans-serif);
    --gs-mc-f-btn: var(--gs-font-button, var(--gs-mc-f-body));
    --gs-mc-f-mono: var(--gs-font-mono, ui-monospace, monospace);
    position: fixed;
    inset: 0;
    z-index: 999999;
    background: color-mix(in srgb, #05070a 60%, transparent);
    -webkit-backdrop-filter: blur(6px);
    backdrop-filter: blur(6px);
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
    transition: opacity .35s ease, visibility 0s linear .55s;
    overflow: hidden; /* contain the off-screen drawer within the viewport */
    font-family: var(--gs-mc-f-body);
    -webkit-tap-highlight-color: transparent;
}
.gs-mini-cart-overlay.is-open {
    opacity: 1;
    visibility: visible;
    pointer-events: auto;
    transition: opacity .35s ease, visibility 0s;
}
/* 2026-12-19 speed audit: the closed drawer is visibility:hidden, which still downloads the fonts its text asks for.
   Its "Nothing here yet" line alone fetched the mono font (Fira Code ~104 KB on web apps, JetBrains Mono on the hub)
   on every page. Closed, it uses the system mono; the real one loads when the cart opens. */
.gs-mini-cart-overlay:not(.is-open) { --gs-mc-f-mono: ui-monospace, monospace; }
.gs-mc-orb svg, .gs-mini-cart-close svg, .gs-mc-step svg, .gs-mc-trust svg, .gs-mc-empty-art svg { fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }

/* ── Panel: tablet default = full-height drawer on the right ── */
.gs-mini-cart-drawer {
    position: absolute;
    top: 0;
    right: 0;
    bottom: 0;
    width: min(440px, 88vw);
    max-width: 100vw;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    color: var(--gs-mc-fg);
    background:
        radial-gradient(120% 55% at 100% 0%, color-mix(in srgb, var(--gs-mc-primary) 20%, transparent), transparent 62%),
        radial-gradient(90% 45% at 0% 100%, color-mix(in srgb, var(--gs-mc-blue) 10%, transparent), transparent 70%),
        color-mix(in srgb, var(--gs-mc-bg) 90%, transparent);
    -webkit-backdrop-filter: blur(28px) saturate(150%);
    backdrop-filter: blur(28px) saturate(150%);
    border-left: 1px solid var(--gs-mc-line);
    border-radius: 24px 0 0 24px;
    box-shadow: -30px 0 80px -24px rgba(0,0,0,.7), inset 0 0 0 1px color-mix(in srgb, var(--gs-mc-primary) 12%, transparent);
    transform: translateX(calc(100% + 40px));
    transition: transform .6s var(--gs-mc-ease);
    overflow: hidden;
    isolation: isolate;
    outline: none;
}
.gs-mini-cart-overlay.is-open .gs-mini-cart-drawer { transform: none; }
.gs-mini-cart-drawer.is-dragging { transition: none; }
/* Drifting aurora + a lit top edge */
.gs-mini-cart-drawer::before {
    content: "";
    position: absolute;
    z-index: -1;
    width: 340px;
    height: 340px;
    top: -170px;
    right: -120px;
    border-radius: 50%;
    background: radial-gradient(circle, color-mix(in srgb, var(--gs-mc-glow) 34%, transparent), transparent 68%);
    filter: blur(30px);
    animation: gsMcAurora 14s ease-in-out infinite alternate;
    pointer-events: none;
}
.gs-mini-cart-drawer::after {
    content: "";
    position: absolute;
    top: 0;
    left: 24px;
    right: 24px;
    height: 1px;
    background: linear-gradient(90deg, transparent, var(--gs-mc-glow), var(--gs-mc-blue), transparent);
    opacity: .75;
    pointer-events: none;
}
@keyframes gsMcAurora { from { transform: translate(0, 0) scale(1); } to { transform: translate(-90px, 60px) scale(1.25); } }

/* Desktop: floating glass panel */
@media (min-width: 1024px) {
    .gs-mini-cart-drawer {
        top: 14px;
        right: 14px;
        bottom: 14px;
        width: 440px;
        border: 1px solid var(--gs-mc-line);
        border-radius: 26px;
        box-shadow: 0 40px 100px -30px rgba(0,0,0,.8), 0 0 60px -20px color-mix(in srgb, var(--gs-mc-primary) 45%, transparent), inset 0 0 0 1px color-mix(in srgb, var(--gs-mc-primary) 10%, transparent);
        transform: translateX(calc(100% + 40px)) scale(.97);
    }
}

/* Phones: bottom sheet */
.gs-mc-grab { display: none; }
@media (max-width: 600px) {
    .gs-mini-cart-drawer {
        top: auto;
        left: 0;
        right: 0;
        bottom: 0;
        width: 100%;
        max-height: 90vh;
        max-height: 90dvh;
        border-left: 0;
        border-top: 1px solid var(--gs-mc-line);
        border-radius: 26px 26px 0 0;
        padding-bottom: env(safe-area-inset-bottom, 0px);
        transform: translateY(105%);
        box-shadow: 0 -30px 80px -20px rgba(0,0,0,.75);
    }
    .gs-mc-grab {
        display: block;
        flex: none;
        width: 44px;
        height: 5px;
        margin: 10px auto 0;
        border-radius: 99px;
        background: color-mix(in srgb, var(--gs-mc-fg) 28%, transparent);
    }
}

/* ── Header ── */
.gs-mini-cart-header {
    flex: none;
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 22px 22px 18px;
    border-bottom: 1px solid var(--gs-mc-line);
}
@media (max-width: 600px) { .gs-mini-cart-header { padding: 12px 18px 14px; } }
.gs-mc-orb {
    flex: none;
    width: 46px;
    height: 46px;
    border-radius: 15px;
    display: grid;
    place-items: center;
    color: #fff;
    background: linear-gradient(135deg, var(--gs-mc-primary), var(--gs-mc-glow));
    box-shadow: 0 10px 30px -8px color-mix(in srgb, var(--gs-mc-primary) 75%, transparent), inset 0 1px 0 rgba(255,255,255,.35);
}
.gs-mc-orb svg { width: 22px; height: 22px; }
.gs-mini-cart-overlay.is-entering .gs-mc-orb { animation: gsMcOrb .8s var(--gs-mc-ease) .1s both; }
@keyframes gsMcOrb { from { transform: scale(.4) rotate(-25deg); opacity: 0; } to { transform: none; opacity: 1; } }
.gs-mc-heading { flex: 1; min-width: 0; }
.gs-mini-cart-overlay .gs-mini-cart-title {
    margin: 0 !important;
    padding: 0 !important;
    font-family: var(--gs-mc-f-head) !important;
    font-size: 1.45rem !important;
    font-weight: 700 !important;
    line-height: 1.1 !important;
    letter-spacing: 0 !important;
    text-transform: none !important;
    color: var(--gs-mc-fg) !important;
}
.gs-mini-cart-meta {
    margin-top: 5px;
    font-family: var(--gs-mc-f-mono);
    font-size: .7rem;
    letter-spacing: .1em;
    text-transform: uppercase;
    color: var(--gs-mc-muted);
}
.gs-mini-cart-overlay .gs-mini-cart-close {
    flex: none;
    width: 40px;
    height: 40px;
    min-height: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    display: grid;
    place-items: center;
    border-radius: 50% !important;
    border: 1px solid var(--gs-mc-line) !important;
    background: var(--gs-mc-card) !important;
    color: var(--gs-mc-soft) !important;
    box-shadow: none !important;
    cursor: pointer;
    transition: transform .4s var(--gs-mc-ease), background .2s, color .2s, border-color .2s;
}
.gs-mini-cart-close svg { width: 18px; height: 18px; }
.gs-mini-cart-overlay .gs-mini-cart-close:hover {
    transform: rotate(90deg);
    background: color-mix(in srgb, var(--gs-mc-primary) 28%, transparent) !important;
    border-color: color-mix(in srgb, var(--gs-mc-primary) 50%, transparent) !important;
    color: #fff !important;
}
.gs-mini-cart-overlay :focus-visible { outline: 2px solid var(--gs-mc-glow) !important; outline-offset: 2px; }

/* ── Toast ── */
.gs-mc-toast {
    position: absolute;
    z-index: 3;
    top: 92px;
    left: 18px;
    right: 18px;
    padding: 11px 14px;
    border-radius: 14px;
    font-size: .82rem;
    line-height: 1.35;
    color: #fff;
    background: color-mix(in srgb, var(--gs-mc-bg) 70%, var(--gs-mc-primary));
    border: 1px solid color-mix(in srgb, var(--gs-mc-primary) 50%, transparent);
    box-shadow: 0 16px 40px -16px rgba(0,0,0,.8);
    opacity: 0;
    transform: translateY(-8px);
    transition: opacity .25s ease, transform .35s var(--gs-mc-ease);
    pointer-events: none;
}
.gs-mc-toast:empty { display: none; }
.gs-mc-toast.is-error { background: color-mix(in srgb, var(--gs-mc-bg) 45%, var(--gs-mc-danger)); border-color: color-mix(in srgb, var(--gs-mc-danger) 60%, transparent); }
.gs-mc-toast.is-show { opacity: 1; transform: none; }
@media (max-width: 600px) { .gs-mc-toast { top: 82px; } }

/* ── Body / list ── */
.gs-mini-cart-body {
    flex: 1 1 auto;
    min-height: 0;
    display: flex;
    flex-direction: column;
    padding: 0;
}
.gs-mini-cart-body .widget_shopping_cart_content {
    flex: 1 1 auto;
    min-height: 0;
    display: flex;
    flex-direction: column;
    color: var(--gs-mc-soft);
}
.gs-mini-cart-body ul.woocommerce-mini-cart {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    margin: 0 !important;
    padding: 16px 18px 6px !important;
    list-style: none !important;
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, var(--gs-mc-fg) 20%, transparent) transparent;
}
.gs-mini-cart-body ul.woocommerce-mini-cart li.mini_cart_item {
    position: relative;
    box-sizing: border-box;
    min-height: 94px;
    margin: 0 0 10px !important;
    padding: 14px 48px 14px 94px !important;
    list-style: none !important;
    border: 1px solid var(--gs-mc-line) !important;
    border-radius: 18px;
    background: var(--gs-mc-card);
    transition: transform .35s var(--gs-mc-ease), border-color .25s, background .25s, opacity .25s;
}
.gs-mini-cart-body ul.woocommerce-mini-cart li.mini_cart_item::before,
.gs-mini-cart-body ul.woocommerce-mini-cart li.mini_cart_item::marker { content: none; display: none; }
.gs-mini-cart-body ul.woocommerce-mini-cart li.mini_cart_item:hover {
    border-color: color-mix(in srgb, var(--gs-mc-primary) 42%, transparent) !important;
    background: color-mix(in srgb, var(--gs-mc-primary) 7%, transparent);
    transform: translateY(-1px);
}
.gs-mc-thumb {
    position: absolute;
    left: 14px;
    top: 14px;
    width: 64px;
    height: 64px;
    border-radius: 14px;
    overflow: hidden;
    background: color-mix(in srgb, var(--gs-mc-fg) 7%, transparent);
    box-shadow: 0 10px 22px -12px rgba(0,0,0,.8);
}
.gs-mini-cart-body .gs-mc-thumb img {
    display: block;
    width: 100% !important;
    height: 100% !important;
    max-width: none !important;
    margin: 0 !important;
    float: none !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    object-fit: cover;
    transition: transform .6s var(--gs-mc-ease);
}
.gs-mini-cart-body li.mini_cart_item:hover .gs-mc-thumb img { transform: scale(1.08); }
.gs-mini-cart-body li.mini_cart_item > a:not(.remove) {
    display: block;
    padding: 0 !important;
    color: var(--gs-mc-fg) !important;
    text-decoration: none !important;
    font-weight: 600 !important;
    line-height: 1.3;
}
.gs-mc-name {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    font-size: .95rem;
    color: var(--gs-mc-fg);
}
.gs-mini-cart-body li.mini_cart_item > a:not(.remove):hover .gs-mc-name { color: var(--gs-mc-glow); }
.gs-mini-cart-body .gdc-bundled-item-prefix { color: var(--gs-mc-muted) !important; font-size: .72rem !important; font-weight: 500; }
.gs-mini-cart-body dl.variation {
    display: flex;
    flex-wrap: wrap;
    gap: 2px 6px;
    margin: 6px 0 0 !important;
    padding: 0 !important;
    border: 0 !important;
    font-size: .75rem;
    color: var(--gs-mc-muted);
}
.gs-mini-cart-body dl.variation dt,
.gs-mini-cart-body dl.variation dd { float: none !important; margin: 0 !important; padding: 0 !important; font-weight: 500; }
.gs-mini-cart-body dl.variation dd p { display: inline; margin: 0 !important; }

/* Additions (hidden in any other mini-cart widget) */
.gs-mc-extra { display: none; }
.gs-mini-cart-body li.mini_cart_item .quantity { display: none !important; }
.gs-mini-cart-body .gs-mc-unit { display: block; margin-top: 4px; font-size: .75rem; color: var(--gs-mc-muted); }
.gs-mini-cart-body .gs-mc-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-top: 10px;
}
.gs-mc-stepper {
    display: inline-flex;
    align-items: center;
    height: 34px;
    border-radius: 999px;
    border: 1px solid var(--gs-mc-line);
    background: color-mix(in srgb, var(--gs-mc-bg) 55%, transparent);
    overflow: hidden;
}
.gs-mini-cart-overlay .gs-mc-step {
    width: 34px;
    height: 34px;
    min-height: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    display: grid;
    place-items: center;
    border: 0 !important;
    border-radius: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    color: var(--gs-mc-soft) !important;
    cursor: pointer;
    transition: background .2s, color .2s;
}
.gs-mc-step svg { width: 14px; height: 14px; }
.gs-mini-cart-overlay .gs-mc-step:hover:not([disabled]) { background: color-mix(in srgb, var(--gs-mc-primary) 28%, transparent) !important; color: #fff !important; }
.gs-mini-cart-overlay .gs-mc-step[disabled] { opacity: .3; cursor: not-allowed; }
.gs-mc-i-trash { display: none; }
.gs-mc-stepper[data-qty="1"] .gs-mc-i-trash { display: block; }
.gs-mc-stepper[data-qty="1"] .gs-mc-i-minus { display: none; }
.gs-mc-stepper[data-qty="1"] [data-step="-1"]:hover { background: color-mix(in srgb, var(--gs-mc-danger) 55%, transparent) !important; }
.gs-mc-step-val {
    min-width: 26px;
    text-align: center;
    font-family: var(--gs-mc-f-mono);
    font-size: .85rem;
    font-weight: 600;
    color: var(--gs-mc-fg);
}
.gs-mc-step-val.is-tick { animation: gsMcTick .35s var(--gs-mc-ease); }
@keyframes gsMcTick { 0% { transform: translateY(-6px); opacity: .2; } 100% { transform: none; opacity: 1; } }
.gs-mc-fixed {
    padding: 5px 11px;
    border-radius: 999px;
    border: 1px solid var(--gs-mc-line);
    font-family: var(--gs-mc-f-mono);
    font-size: .7rem;
    letter-spacing: .06em;
    text-transform: uppercase;
    color: var(--gs-mc-muted);
}
.gs-mc-line { font-weight: 700; font-size: .95rem; color: var(--gs-mc-fg); white-space: nowrap; text-align: right; }

/* Remove (×) */
.gs-mini-cart-body ul.woocommerce-mini-cart li.mini_cart_item a.remove {
    position: absolute !important;
    top: 10px !important;
    right: 10px !important;
    left: auto !important;
    width: 30px !important;
    height: 30px !important;
    display: grid !important;
    place-items: center;
    margin: 0 !important;
    padding: 0 !important;
    border-radius: 50% !important;
    font-size: 19px !important;
    font-weight: 400 !important;
    line-height: 1 !important;
    text-decoration: none !important;
    color: var(--gs-mc-muted) !important;
    background: transparent !important;
    transition: background .2s, color .2s, transform .3s var(--gs-mc-ease);
}
.gs-mini-cart-body ul.woocommerce-mini-cart li.mini_cart_item a.remove:hover {
    color: #fff !important;
    background: color-mix(in srgb, var(--gs-mc-danger) 70%, transparent) !important;
    transform: rotate(90deg);
}

/* Item states */
.gs-mini-cart-overlay.is-entering li.mini_cart_item { animation: gsMcIn .6s var(--gs-mc-ease) both; }
.gs-mini-cart-overlay.is-entering li.mini_cart_item:nth-child(1) { animation-delay: .12s; }
.gs-mini-cart-overlay.is-entering li.mini_cart_item:nth-child(2) { animation-delay: .17s; }
.gs-mini-cart-overlay.is-entering li.mini_cart_item:nth-child(3) { animation-delay: .22s; }
.gs-mini-cart-overlay.is-entering li.mini_cart_item:nth-child(4) { animation-delay: .27s; }
.gs-mini-cart-overlay.is-entering li.mini_cart_item:nth-child(5) { animation-delay: .32s; }
.gs-mini-cart-overlay.is-entering li.mini_cart_item:nth-child(n+6) { animation-delay: .37s; }
@keyframes gsMcIn { from { opacity: 0; transform: translateY(18px); } to { opacity: 1; transform: none; } }
.gs-mini-cart-body li.mini_cart_item.is-pending .gs-mc-line { opacity: .45; }
.gs-mini-cart-body li.mini_cart_item.is-busy { pointer-events: none; }
.gs-mini-cart-body li.mini_cart_item.is-busy::after {
    content: "";
    position: absolute;
    left: 94px;
    right: 14px;
    bottom: 7px;
    height: 2px;
    border-radius: 2px;
    background: linear-gradient(90deg, transparent, var(--gs-mc-glow), transparent) no-repeat;
    background-size: 45% 100%;
    animation: gsMcScan 1s linear infinite;
}
@keyframes gsMcScan { from { background-position: -60% 0; } to { background-position: 160% 0; } }
.gs-mini-cart-body ul.woocommerce-mini-cart li.mini_cart_item.is-leaving { animation: gsMcOut .36s var(--gs-mc-ease) forwards; pointer-events: none; }
@keyframes gsMcOut { to { opacity: 0; transform: translateX(48px) scale(.96); } }
.gs-mini-cart-body ul.woocommerce-mini-cart li.mini_cart_item.is-new { animation: gsMcNew 1.8s var(--gs-mc-ease); }
@keyframes gsMcNew {
    0% { box-shadow: 0 0 0 0 color-mix(in srgb, var(--gs-mc-glow) 70%, transparent); border-color: var(--gs-mc-glow); transform: scale(.97); }
    25% { transform: none; }
    100% { box-shadow: 0 0 0 16px transparent; }
}

/* ── Footer: subtotal, note, buttons, trust ── */
.gs-mini-cart-body .woocommerce-mini-cart__total {
    flex: none;
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px;
    margin: 0 !important;
    padding: 16px 22px 6px !important;
    border-top: 1px solid var(--gs-mc-line) !important;
    border-bottom: 0 !important;
    background: linear-gradient(180deg, color-mix(in srgb, var(--gs-mc-bg) 40%, transparent), transparent);
}
.gs-mini-cart-body .woocommerce-mini-cart__total strong {
    font-family: var(--gs-mc-f-mono);
    font-size: .7rem;
    font-weight: 500;
    letter-spacing: .14em;
    text-transform: uppercase;
    color: var(--gs-mc-muted);
}
.gs-mini-cart-body .woocommerce-mini-cart__total .amount {
    font-family: var(--gs-mc-f-head);
    font-size: 1.65rem;
    font-weight: 700;
    color: var(--gs-mc-fg);
}
.gs-mini-cart-body .woocommerce-mini-cart__total.gs-mc-bump .amount { display: inline-block; animation: gsMcPop .6s var(--gs-mc-ease); }
@keyframes gsMcPop { 0% { transform: scale(1); color: var(--gs-mc-glow); } 40% { transform: scale(1.08); } 100% { transform: none; } }
.gs-mini-cart-body .gs-mc-note { display: block; flex: none; margin: 0 !important; padding: 0 22px 10px; font-size: .75rem; color: var(--gs-mc-muted); }
.gs-mini-cart-body .woocommerce-mini-cart__buttons {
    flex: none;
    display: flex;
    flex-direction: column-reverse; /* Checkout first */
    gap: 10px;
    margin: 0 !important;
    padding: 6px 22px 10px !important;
}
.gs-mini-cart-body .woocommerce-mini-cart__buttons a.button,
.gs-mini-cart-overlay .gs-mc-cta {
    position: relative;
    overflow: hidden;
    display: flex !important;
    align-items: center;
    justify-content: center;
    gap: 10px;
    box-sizing: border-box;
    width: 100% !important;
    min-height: 0 !important;
    margin: 0 !important;
    padding: 14px 22px !important;
    border-radius: 999px !important;
    border: 1px solid var(--gs-mc-line) !important;
    background: transparent !important;
    box-shadow: none !important;
    color: var(--gs-mc-soft) !important;
    font-family: var(--gs-mc-f-btn) !important;
    font-size: .78rem !important;
    font-weight: 800 !important;
    letter-spacing: .14em !important;
    line-height: 1.2 !important;
    text-transform: uppercase !important;
    text-decoration: none !important;
    transition: transform .3s var(--gs-mc-ease), box-shadow .3s, background .2s, color .2s, border-color .2s;
}
.gs-mini-cart-body .woocommerce-mini-cart__buttons a.button:not(.checkout):hover {
    color: #fff !important;
    border-color: color-mix(in srgb, var(--gs-mc-fg) 30%, transparent) !important;
    background: var(--gs-mc-card) !important;
}
.gs-mini-cart-body .woocommerce-mini-cart__buttons a.button.checkout,
.gs-mini-cart-overlay .gs-mc-cta {
    padding: 18px 22px !important;
    font-size: .84rem !important;
    border: 0 !important;
    color: #fff !important;
    background: linear-gradient(135deg, var(--gs-mc-primary), color-mix(in srgb, var(--gs-mc-primary) 55%, var(--gs-mc-glow))) !important;
    box-shadow: 0 16px 36px -14px color-mix(in srgb, var(--gs-mc-primary) 90%, transparent), inset 0 1px 0 rgba(255,255,255,.25) !important;
}
.gs-mini-cart-body .woocommerce-mini-cart__buttons a.button.checkout::before,
.gs-mini-cart-overlay .gs-mc-cta::before {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(110deg, transparent 30%, rgba(255,255,255,.32) 50%, transparent 70%);
    transform: translateX(-120%);
    animation: gsMcShine 3.4s ease-in-out 1s infinite;
    pointer-events: none;
}
.gs-mini-cart-body .woocommerce-mini-cart__buttons a.button.checkout::after,
.gs-mini-cart-overlay .gs-mc-cta::after {
    content: "\2192";
    font-size: 1.1em;
    letter-spacing: 0;
    transition: transform .3s var(--gs-mc-ease);
}
.gs-mini-cart-body .woocommerce-mini-cart__buttons a.button.checkout:hover,
.gs-mini-cart-overlay .gs-mc-cta:hover {
    transform: translateY(-2px);
    box-shadow: 0 22px 44px -14px color-mix(in srgb, var(--gs-mc-primary) 100%, transparent), inset 0 1px 0 rgba(255,255,255,.3) !important;
}
.gs-mini-cart-body .woocommerce-mini-cart__buttons a.button.checkout:hover::after,
.gs-mini-cart-overlay .gs-mc-cta:hover::after { transform: translateX(4px); }
.gs-mini-cart-body .woocommerce-mini-cart__buttons a.button.checkout.is-loading { pointer-events: none; }
.gs-mini-cart-body .woocommerce-mini-cart__buttons a.button.checkout.is-loading::after {
    content: "";
    width: 15px;
    height: 15px;
    border-radius: 50%;
    border: 2px solid rgba(255,255,255,.35);
    border-top-color: #fff;
    animation: gsMcSpin .7s linear infinite;
}
@keyframes gsMcShine { 0%, 55% { transform: translateX(-120%); } 100% { transform: translateX(120%); } }
@keyframes gsMcSpin { to { transform: rotate(360deg); } }
.gs-mini-cart-body .gs-mc-trust {
    flex: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    margin: 0 !important;
    padding: 4px 22px 18px;
    font-family: var(--gs-mc-f-mono);
    font-size: .64rem;
    letter-spacing: .12em;
    text-transform: uppercase;
    color: var(--gs-mc-muted);
}
.gs-mc-trust svg { width: 13px; height: 13px; color: var(--gs-mc-green); }

/* ── Empty state ── */
.gs-mini-cart-body .woocommerce-mini-cart__empty-message { display: none !important; }
.gs-mini-cart-body .gs-mc-empty {
    flex: 1 1 auto;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 40px 28px 44px;
    text-align: center;
}
.gs-mc-empty-art { position: relative; width: 136px; height: 136px; margin-bottom: 18px; display: grid; place-items: center; }
.gs-mc-empty-art i {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    border: 1px solid color-mix(in srgb, var(--gs-mc-primary) 50%, transparent);
    animation: gsMcRing 3.6s var(--gs-mc-ease) infinite;
}
.gs-mc-empty-art i:nth-child(2) { animation-delay: 1.2s; border-color: color-mix(in srgb, var(--gs-mc-blue) 45%, transparent); }
.gs-mc-empty-art i:nth-child(3) { animation-delay: 2.4s; }
@keyframes gsMcRing { 0% { transform: scale(.5); opacity: 0; } 30% { opacity: 1; } 100% { transform: scale(1.15); opacity: 0; } }
.gs-mc-empty-art span {
    width: 74px;
    height: 74px;
    border-radius: 24px;
    display: grid;
    place-items: center;
    color: #fff;
    background: linear-gradient(135deg, var(--gs-mc-primary), var(--gs-mc-glow));
    box-shadow: 0 18px 40px -12px color-mix(in srgb, var(--gs-mc-primary) 85%, transparent), inset 0 1px 0 rgba(255,255,255,.35);
    animation: gsMcFloat 4.5s ease-in-out infinite;
}
.gs-mc-empty-art svg { width: 32px; height: 32px; }
@keyframes gsMcFloat { 50% { transform: translateY(-8px) rotate(-5deg); } }
.gs-mini-cart-body .gs-mc-empty-title { margin: 0 !important; font-family: var(--gs-mc-f-head); font-size: 1.5rem; font-weight: 700; line-height: 1.2; color: var(--gs-mc-fg); }
.gs-mini-cart-body .gs-mc-empty-sub { margin: 0 0 20px !important; max-width: 290px; font-size: .9rem; line-height: 1.55; color: var(--gs-mc-muted); }
.gs-mini-cart-overlay .gs-mc-cta { width: auto !important; padding: 16px 30px !important; }

@media (max-width: 600px) {
    .gs-mini-cart-body ul.woocommerce-mini-cart { padding: 14px 14px 6px !important; }
    .gs-mini-cart-body ul.woocommerce-mini-cart li.mini_cart_item { padding: 12px 44px 12px 86px !important; min-height: 86px; }
    .gs-mc-thumb { left: 12px; top: 12px; width: 60px; height: 60px; }
    .gs-mini-cart-body .woocommerce-mini-cart__total,
    .gs-mini-cart-body .woocommerce-mini-cart__buttons { padding-left: 18px !important; padding-right: 18px !important; }
    .gs-mini-cart-body .gs-mc-empty { padding: 28px 24px 36px; }
}

@media (prefers-reduced-motion: reduce) {
    .gs-mini-cart-overlay, .gs-mini-cart-overlay *, .gs-mini-cart-overlay *::before, .gs-mini-cart-overlay *::after {
        animation: none !important;
        transition-duration: .01ms !important;
    }
}
CSS;
}
