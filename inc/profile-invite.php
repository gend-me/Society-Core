<?php
/**
 * Profile Invite — Connections page "Invite" sub-tab
 *
 * Lets a logged-in member invite non-members to gend.me by email. Supports:
 *   - Manual email entry (email + optional name)
 *   - CSV upload (parsed client-side)
 *   - Editable subject + body template (with placeholders)
 *   - Auto-injected affiliate tracking URL (?ref=<sender_id>) on every link
 *   - Google / Outlook contacts buttons (placeholder for future OAuth wiring)
 *
 * REST endpoints (all require an authenticated user):
 *   POST gs/v1/invite/template          → save the user's custom template
 *   GET  gs/v1/invite/template          → fetch current template (custom or default)
 *   POST gs/v1/invite/send              → send invitations to a list of emails
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'gend_social_sharing_allowed' ) ) {
    /**
     * Social posting (Share on social / invite through social accounts / profile Social tab) is "coming soon" while the
     * network app integrations await approval (owner 2026-11-14). Only these accounts keep it, for recording videos.
     * Same function (function_exists-guarded) in sales-team includes/grow-network.php.
     */
    function gend_social_sharing_allowed( $user_id = 0 ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- established name, called from member-profile-pages.php.
        $user_id = $user_id ? (int) $user_id : get_current_user_id();
        if ( ! $user_id ) return false;
        $u = get_userdata( $user_id );
        if ( ! $u ) return false;
        $allowed = (array) apply_filters( 'gend_social_sharing_allowed_emails', array( 'admin@gend.me', 'jordan@gend.me' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- established filter name (gend_social_sharing_allowed).
        return in_array( strtolower( (string) $u->user_email ), array_map( 'strtolower', $allowed ), true );
    }
}

/**
 * Build the affiliate / referral URL for a given user. Mirrors the format
 * used by the [affiliate_link] shortcode in sales-team/includes/shortcodes.php
 * (option `aas_tracking_url_param` defaults to "ref").
 *
 * @param int    $user_id   Sender's WP user ID.
 * @param string $base_url  Optional base URL to append the tracking param to.
 *                          Defaults to home_url('/').
 * @return string
 */
function gend_society_invite_get_affiliate_url( $user_id, $base_url = '' ) {
    $param = get_option( 'aas_tracking_url_param', 'ref' );
    // Same parameter as the affiliate dashboard's link ([affiliate_link]): the member's referral program's url_param.
    if ( function_exists( 'aas_get_user_referral_program' ) ) {
        $prog = aas_get_user_referral_program( (int) $user_id );
        if ( is_array( $prog ) && ! empty( $prog['url_param'] ) ) $param = (string) $prog['url_param'];
    }
    $base  = $base_url ?: home_url( '/' );
    $sep   = ( strpos( $base, '?' ) !== false ) ? '&' : '?';
    return $base . $sep . rawurlencode( $param ) . '=' . (int) $user_id;
}

/**
 * Add the sender's affiliate tracking parameter to EVERY link in an invite email that points at this
 * site (or one of its sub-domains), so whatever the sender typed into the message — the button, a
 * "learn more" link, a store URL — is attributed to them. Links that already carry the parameter,
 * mailto:/tel:/anchor links and off-site links are left alone.
 */
function gend_society_invite_add_tracking_to_links( $html, $sender_id ) {
    $home = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
    if ( ! $home || ! is_string( $html ) || $html === '' ) return $html;
    $home  = strtolower( $home );
    $param = (string) get_option( 'aas_tracking_url_param', 'ref' );
    return preg_replace_callback(
        '/(<a\b[^>]*?\shref\s*=\s*)(["\'])(.*?)\2/is',
        function ( $m ) use ( $home, $param, $sender_id ) {
            $href = html_entity_decode( trim( $m[3] ), ENT_QUOTES );
            if ( $href === '' || preg_match( '#^(mailto:|tel:|sms:|\#|javascript:)#i', $href ) ) return $m[0];
            $host = wp_parse_url( $href, PHP_URL_HOST );
            if ( ! $host ) return $m[0];
            $host = strtolower( $host );
            if ( $host !== $home && substr( $host, -strlen( '.' . $home ) ) !== '.' . $home ) return $m[0];
            $query = (string) wp_parse_url( $href, PHP_URL_QUERY );
            parse_str( $query, $qs );
            if ( isset( $qs[ $param ] ) ) return $m[0];
            $frag = '';
            if ( strpos( $href, '#' ) !== false ) { list( $href, $frag ) = explode( '#', $href, 2 ); $frag = '#' . $frag; }
            return $m[1] . $m[2] . esc_url( gend_society_invite_get_affiliate_url( $sender_id, $href ) . $frag ) . $m[2];
        },
        $html
    );
}

/**
 * Default invite email template. Placeholders are replaced per-recipient in
 * gs_invite_render_template(). Stored as user meta when the sender edits it.
 */
function gend_society_invite_default_template() {
    return array(
        'subject' => __( '{sender_name} invited you to join gend.me', 'gend-society' ),
        'body'    => __(
            '<p>Hi {name},</p>'
            . '<p><strong>{sender_name}</strong> thinks you\'d be a great addition to <a href="https://gend.me">gend.me</a> &mdash; a community for digital business builders, web app creators, and remote teams.</p>'
            . '<p><a href="{invite_link}" style="display:inline-block;background:#b608c9;color:#fff;padding:12px 22px;border-radius:8px;font-weight:700;text-decoration:none;">Join through their invite</a></p>'
            . '<p>Or paste this link into your browser:<br><a href="{invite_link}">{invite_link}</a></p>'
            . '<p>See you there!<br>&mdash; The gend.me team</p>',
            'gend-society'
        ),
    );
}

/**
 * Default SHARE email template — used when the panel renders in share mode
 * (sharing a specific activity post / piece of content instead of inviting
 * new members). {invite_link} carries the shared-post URL + the sender's
 * affiliate tracking param.
 */
function gend_society_invite_share_template( $title = '' ) {
    $what = $title !== '' ? $title : __( 'a post', 'gend-society' );
    return array(
        /* translators: %s: shared post title */
        'subject' => sprintf( __( '{sender_name} shared %s with you on gend.me', 'gend-society' ), $what ),
        'body'    => __(
            '<p>Hi {name},</p>'
            . '<p><strong>{sender_name}</strong> thought you\'d want to see this on <a href="https://gend.me">gend.me</a>:</p>'
            . '<p><a href="{invite_link}" style="display:inline-block;background:#b608c9;color:#fff;padding:12px 22px;border-radius:8px;font-weight:700;text-decoration:none;">View the post</a></p>'
            . '<p>Or paste this link into your browser:<br><a href="{invite_link}">{invite_link}</a></p>'
            . '<p>See you there!<br>&mdash; The gend.me team</p>',
            'gend-society'
        ),
    );
}

/**
 * Get the sender's saved template, falling back to the default.
 *
 * @param int $user_id
 * @return array { subject, body }
 */
function gend_society_invite_get_template( $user_id ) {
    $saved = get_user_meta( $user_id, 'gend_society_invite_template', true );
    if ( is_array( $saved ) && ! empty( $saved['subject'] ) && ! empty( $saved['body'] ) ) {
        return array(
            'subject' => (string) $saved['subject'],
            'body'    => (string) $saved['body'],
        );
    }
    return gend_society_invite_default_template();
}

/**
 * Replace placeholders for a specific recipient.
 *
 * @param string $template     Template string (subject or body).
 * @param array  $vars         { name, sender_name, sender_email, invite_link }
 * @return string
 */
function gend_society_invite_render_template( $template, $vars ) {
    $vars = wp_parse_args( $vars, array(
        'name'         => '',
        'sender_name'  => '',
        'sender_email' => '',
        'invite_link'  => '',
    ) );
    $replacements = array(
        '{name}'         => $vars['name'] ?: __( 'there', 'gend-society' ),
        '{sender_name}'  => $vars['sender_name'],
        '{sender_email}' => $vars['sender_email'],
        '{invite_link}'  => $vars['invite_link'],
    );
    return strtr( (string) $template, $replacements );
}

/**
 * HMAC-signed token round-tripped through email tracking pixels and
 * reminder URLs. Payload {sender_id, log_id, kind} packed base64.
 */
function gend_society_invite_make_token( $sender_id, $log_id, $kind = 'open' ) {
    $payload = array( 'u' => (int) $sender_id, 'l' => (string) $log_id, 'k' => (string) $kind );
    $b64 = rtrim( strtr( base64_encode( wp_json_encode( $payload ) ), '+/', '-_' ), '=' );
    $sig = hash_hmac( 'sha256', $b64, wp_salt( 'auth' ) );
    return $b64 . '.' . substr( $sig, 0, 32 );
}
function gend_society_invite_verify_token( $token ) {
    if ( ! is_string( $token ) || strpos( $token, '.' ) === false ) return null;
    list( $b64, $sig ) = explode( '.', $token, 2 );
    $expect = substr( hash_hmac( 'sha256', $b64, wp_salt( 'auth' ) ), 0, 32 );
    if ( ! hash_equals( $expect, $sig ) ) return null;
    $data = json_decode( base64_decode( strtr( $b64, '-_', '+/' ) ), true );
    return is_array( $data ) ? $data : null;
}

/**
 * Site-wide pending-invite index (email → [{ sender_id, log_id }]) used by
 * the user_register hook to mark log entries as registered. Stored in
 * wp_options because it's keyed by recipient email, not sender.
 */
function gend_society_invite_index_add( $email, $sender_id, $log_id ) {
    $email = strtolower( trim( (string) $email ) );
    if ( ! $email ) return;
    $index = get_option( 'gend_society_invite_pending', array() );
    if ( ! is_array( $index ) ) $index = array();
    if ( ! isset( $index[ $email ] ) ) $index[ $email ] = array();
    $index[ $email ][] = array( 'u' => (int) $sender_id, 'l' => (string) $log_id );
    // Cap each email's pending list at 10 senders to keep option bounded.
    if ( count( $index[ $email ] ) > 10 ) $index[ $email ] = array_slice( $index[ $email ], -10 );
    update_option( 'gend_society_invite_pending', $index, false );
}

/**
 * On registration, mark every log entry pointing at the new user's email
 * as registered, then drop them from the pending index.
 */
add_action( 'user_register', 'gend_society_invite_handle_user_register', 30 );   // after the Sales Team cookie attribution (10)
function gend_society_invite_handle_user_register( $user_id ) {
    $user = get_userdata( $user_id );
    if ( ! $user || empty( $user->user_email ) ) return;
    $email = strtolower( trim( $user->user_email ) );
    $index = get_option( 'gend_society_invite_pending', array() );
    if ( empty( $index[ $email ] ) ) return;

    // Add the new member to the team of whoever invited them. The ?ref link normally does this through the
    // Sales Team cookie; this covers invitees who sign up from a different browser/device or after the
    // cookie expired. An attribution that already exists (cookie, checkout) is never overwritten.
    if ( function_exists( 'aas_umk' ) && ! get_user_meta( $user_id, aas_umk( 'referrer_id' ), true ) ) {
        $last = end( $index[ $email ] );
        $sid  = is_array( $last ) ? (int) $last['u'] : 0;
        if ( $sid && $sid !== (int) $user_id && get_userdata( $sid ) ) {
            $prog = function_exists( 'aas_get_user_referral_program' ) ? aas_get_user_referral_program( $sid ) : null;
            $cond = is_array( $prog ) ? ( $prog['tracking_condition'] ?? 'registration' ) : 'registration';
            if ( in_array( $cond, array( 'registration', 'both' ), true ) ) {
                update_user_meta( $user_id, aas_umk( 'referrer_id' ), $sid );
                if ( is_array( $prog ) && ! empty( $prog['id'] ) ) {
                    update_user_meta( $user_id, aas_umk( 'referrer_program_id' ), $prog['id'] );
                }
            }
        }
    }
    reset( $index[ $email ] );
    foreach ( $index[ $email ] as $ref ) {
        $log = get_user_meta( $ref['u'], 'gend_society_invite_log', true );
        if ( ! is_array( $log ) ) continue;
        foreach ( $log as &$entry ) {
            if ( isset( $entry['id'] ) && $entry['id'] === $ref['l'] && empty( $entry['registered_at'] ) ) {
                $entry['registered_at'] = time();
                $entry['registered_user_id'] = (int) $user_id;
            }
        }
        unset( $entry );
        update_user_meta( $ref['u'], 'gend_society_invite_log', $log );
    }
    unset( $index[ $email ] );
    update_option( 'gend_society_invite_pending', $index, false );
}

// ─── New gend.me members: auto-friend the referrer + join the gend.me group, silently (owner 2026-11-14) ─────────────
// Rows are written with the BuddyPress classes' save() (no friends_friendship_accepted / groups_join_group actions), so
// no "accepted" / "joined" emails, notifications or activity items go out. AI agent accounts are skipped (not members).

/** True for users that should never be auto-connected (AI agents). */
function gend_society_autolink_skip( $user_id ) {
    if ( function_exists( 'gend_is_agent_user' ) && gend_is_agent_user( $user_id ) ) return true;
    $u = get_userdata( $user_id );
    return ! $u || 0 === strpos( (string) $u->user_login, 'agent-' ) || in_array( 'ai_agent', (array) $u->roles, true );
}

/** Confirmed friendship between two members without any request/accept emails. */
function gend_society_silent_friendship( $a, $b ) {
    $a = (int) $a; $b = (int) $b;
    if ( ! $a || ! $b || $a === $b || ! class_exists( 'BP_Friends_Friendship' ) || ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'friends' ) ) return false;
    if ( BP_Friends_Friendship::check_is_friend( $a, $b ) !== 'not_friends' ) return false; // already friends or pending
    $f = new BP_Friends_Friendship();
    $f->initiator_user_id = $a;   // the referrer
    $f->friend_user_id    = $b;   // the new member
    $f->is_confirmed      = 1;
    $f->is_limited        = 0;
    $f->date_created      = bp_core_current_time();
    if ( ! $f->save() ) return false;
    if ( function_exists( 'friends_update_friend_totals' ) ) friends_update_friend_totals( $a, $b, 'add' );
    if ( function_exists( 'gend_society_invite_cta_data' ) ) { delete_transient( 'gs_invite_cta_' . $a ); delete_transient( 'gs_invite_cta_' . $b ); }
    return true;
}

/** Confirmed member of a group without join emails or activity. */
function gend_society_silent_group_join( $group_id, $user_id ) {
    $group_id = (int) $group_id; $user_id = (int) $user_id;
    if ( ! $group_id || ! $user_id || ! class_exists( 'BP_Groups_Member' ) || ! function_exists( 'groups_is_user_member' ) ) return false;
    if ( groups_is_user_member( $user_id, $group_id ) || groups_is_user_banned( $user_id, $group_id ) ) return false;
    $m = new BP_Groups_Member();
    $m->group_id      = $group_id;
    $m->user_id       = $user_id;
    $m->inviter_id    = 0;
    $m->is_admin      = 0;
    $m->is_mod        = 0;
    $m->is_banned     = 0;
    $m->user_title    = '';
    $m->date_modified = bp_core_current_time();
    $m->is_confirmed  = 1;
    $m->comments      = '';
    $m->invite_sent   = 0;
    if ( ! $m->save() ) return false;
    // The member count is recounted (real users only) by gend_society_group_real_member_count() on groups_member_after_save.
    return true;
}

/**
 * Group member counts count real users only (owner 2026-11-14): AI agent accounts (login agent-*, or _aipa_is_agent /
 * _aipa_agent_slug meta) are group members for tooling but are not people, so they never count.
 */
function gend_society_group_real_member_count( $group_id ) {
    global $wpdb;
    $bp = buddypress();
    if ( empty( $bp->groups->table_name_members ) ) return 0;
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$bp->groups->table_name_members} m JOIN {$wpdb->users} u ON u.ID = m.user_id
         WHERE m.group_id = %d AND m.is_confirmed = 1 AND m.is_banned = 0 AND u.user_login NOT LIKE %s
           AND NOT EXISTS ( SELECT 1 FROM {$wpdb->usermeta} um WHERE um.user_id = u.ID AND um.meta_key IN ( '_aipa_is_agent', '_aipa_agent_slug' ) AND um.meta_value NOT IN ( '', '0' ) )",
        (int) $group_id, $wpdb->esc_like( 'agent-' ) . '%'
    ) );
}
function gend_society_group_recount( $group_id ) {
    $group_id = (int) $group_id;
    if ( $group_id && function_exists( 'groups_update_groupmeta' ) ) groups_update_groupmeta( $group_id, 'total_member_count', gend_society_group_real_member_count( $group_id ) );
}
// After BuddyPress's own recount (which counts agents), on every way a membership changes.
add_action( 'groups_member_after_save', function ( $m ) { if ( is_object( $m ) && ! empty( $m->group_id ) ) gend_society_group_recount( $m->group_id ); }, 999 );
add_action( 'groups_member_after_remove', function ( $m ) { if ( is_object( $m ) && ! empty( $m->group_id ) ) gend_society_group_recount( $m->group_id ); }, 999 );
add_action( 'bp_groups_member_after_delete', function ( $user_id, $group_id ) { gend_society_group_recount( $group_id ); }, 999, 2 );
foreach ( array( 'groups_join_group', 'groups_leave_group', 'groups_remove_member', 'groups_ban_member', 'groups_unban_member', 'groups_accept_invite', 'groups_membership_accepted' ) as $gs_h ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- loop variable at file scope.
    add_action( $gs_h, function ( $a = 0, $b = 0 ) use ( $gs_h ) {
        // groups_join_group / leave / remove / ban / unban pass ( group_id, user_id ); accept_invite / membership_accepted pass ( user_id, group_id )
        gend_society_group_recount( in_array( $gs_h, array( 'groups_accept_invite', 'groups_membership_accepted' ), true ) ? $b : $a );
    }, 999, 2 );
}
unset( $gs_h );

/** Friend the new member with their referrer (whenever the referrer is first recorded on a new account). */
function gend_society_autolink_referrer( $user_id ) {
    if ( ! function_exists( 'aas_umk' ) || gend_society_autolink_skip( $user_id ) ) return;
    $ref = (int) get_user_meta( $user_id, aas_umk( 'referrer_id' ), true );
    if ( $ref && get_userdata( $ref ) && ! gend_society_autolink_skip( $ref ) ) gend_society_silent_friendship( $ref, $user_id );
}

add_action( 'user_register', function ( $user_id ) {
    $user_id = (int) $user_id;
    if ( gend_society_autolink_skip( $user_id ) || ! function_exists( 'groups_get_id' ) ) return;
    // Sign-ups on gend.me itself (not a web app's own site registration).
    if ( function_exists( 'is_main_site' ) && ! is_main_site() ) return;
    $gid = (int) groups_get_id( 'www-gend-me' );
    if ( $gid ) gend_society_silent_group_join( $gid, $user_id );
    gend_society_autolink_referrer( $user_id ); // cookie (10) / invite (30) attribution already ran
}, 40 );

// Attribution recorded after sign-up (e.g. at checkout): friend them then, for accounts made in the last 2 days only, so a
// later admin re-assignment of an old member's referrer doesn't create a friendship.
add_action( 'added_user_meta', function ( $mid, $user_id, $meta_key ) {
    if ( ! function_exists( 'aas_umk' ) || $meta_key !== aas_umk( 'referrer_id' ) || doing_action( 'user_register' ) ) return;
    $u = get_userdata( (int) $user_id );
    if ( ! $u || strtotime( $u->user_registered . ' UTC' ) < time() - 2 * DAY_IN_SECONDS ) return;
    gend_society_autolink_referrer( (int) $user_id );
}, 20, 3 );

/**
 * Inject a 1×1 tracking pixel and rewrite the invite link to a tracker
 * redirect so we can record opens + clicks. Idempotent — only operates
 * on HTML bodies and only if no tracking elements already present.
 */
function gend_society_invite_inject_tracking( $html_body, $sender_id, $log_id ) {
    $token = gend_society_invite_make_token( $sender_id, $log_id, 'open' );
    $pixel_url = esc_url_raw( rest_url( 'gs/v1/invite/open?t=' . rawurlencode( $token ) ) );
    $pixel = '<img src="' . esc_attr( $pixel_url ) . '" width="1" height="1" alt="" style="display:none !important;width:1px;height:1px;">';
    // Append before </body> if present, otherwise at end of body.
    if ( stripos( $html_body, '</body>' ) !== false ) {
        return preg_replace( '#</body>#i', $pixel . '</body>', $html_body, 1 );
    }
    return $html_body . $pixel;
}

/**
 * Ensure the rich editor assets (TinyMCE + quicktags) are enqueued on the
 * BuddyPress profile page where our Invite tab lives. wp_editor() requires
 * these to be loaded; on the frontend they aren't enqueued by default.
 */
add_action( 'wp_enqueue_scripts', 'gend_society_invite_enqueue_editor_assets', 5 );
function gend_society_invite_enqueue_editor_assets() {
    if ( ! function_exists( 'bp_is_user_friends' ) || ! bp_is_user_friends() ) return;
    if ( function_exists( 'wp_enqueue_editor' ) ) wp_enqueue_editor();
}

/**
 * Render the Invite panel HTML. Called from the connections-tabs close hook
 * inside member-profile-pages.php.
 */
function gend_society_invite_render_panel( $share = array(), $opts = array() ) {
    $embedded = ! empty( $opts['embedded'] );
    if ( ! is_user_logged_in() ) {
        echo '<p class="psoo-pm-empty">' . esc_html__( 'Please log in to invite members.', 'gend-society' ) . '</p>';
        return;
    }
    $user_id      = get_current_user_id();
    $sender       = wp_get_current_user();
    // Share mode — same panel, but every tab's messaging is about sharing a
    // specific post/content: {invite_link} becomes the shared URL (with the
    // sender's tracking param appended by gs_invite_get_affiliate_url).
    $is_share     = is_array( $share ) && ! empty( $share['url'] );
    $share_title  = $is_share ? (string) ( $share['title'] ?? '' ) : '';
    $template     = $is_share ? gend_society_invite_share_template( $share_title ) : gend_society_invite_get_template( $user_id );
    $invite_url   = gend_society_invite_get_affiliate_url( $user_id, $is_share ? (string) $share['url'] : '' );
    $rest_root    = esc_url_raw( rest_url( 'gs/v1/invite' ) );
    $rest_nonce   = wp_create_nonce( 'wp_rest' );
    // Per-render unique ID so the inline IIFE can find its own wrap by id —
    // the script tag sometimes ends up parented outside .gs-invite-wrap when
    // surrounding plugins/templates juggle the DOM, which makes
    // document.currentScript.closest('.gs-invite-wrap') return null and
    // querySelector('.gs-invite-wrap') ambiguous.
    $wrap_id = 'gs-invite-' . wp_generate_uuid4();
    // wp_editor needs a stable, unique ID we can hand to JS so it can call
    // tinyMCE.get( ID ) to pull the body content before AJAX submit.
    $editor_id = 'gs_invite_body_' . str_replace( '-', '_', wp_generate_uuid4() );

    // ── Social tab data — the member's connected social accounts ─────────
    // Youzify stores each network link as user meta keyed by the network id
    // (read via youzify_get_user_meta), with the network catalog (name +
    // icon) in the youzify_social_networks option. "Connecting" an account =
    // filling it in on the Youzify profile social-networks settings screen.
    $social_networks = array();
    if ( function_exists( 'gend_sn_option' ) ) {
        $nets = gend_sn_option( 'youzify_social_networks' );
        if ( is_array( $nets ) ) {
            foreach ( $nets as $net_key => $net ) {
                $net_url = function_exists( 'gend_sn_user_meta' )
                    ? gend_sn_user_meta( $net_key, $user_id )
                    : get_user_meta( $user_id, $net_key, true );
                $social_networks[ $net_key ] = array(
                    'name' => isset( $net['name'] ) ? (string) $net['name'] : ucfirst( $net_key ),
                    'icon' => isset( $net['icon'] ) ? (string) $net['icon'] : '',
                    'url'  => $net_url ? esc_url_raw( $net_url ) : '',
                );
            }
        }
    }
    $social_settings_url = function_exists( 'gend_sn_profile_settings_url' )
        ? gend_sn_profile_settings_url( 'social-networks' )
        : '';

    // ── Social tab, current connector: the member's Content Campaigns channels (the same accounts as the
    // profile Social tab) + the member app's Composer with this invite/share link as the post link. Falls back to
    // the Youzify DM list above when Content Campaigns isn't active.
    $gs_cc_social = class_exists( 'BM_Social_DB' ) && class_exists( 'BM_Member_App' );
    $gs_cc_channels = array();
    $gs_cc_app = $gs_cc_manage = '';
    if ( $gs_cc_social ) {
        $rules = class_exists( 'BM_Publisher' ) ? BM_Publisher::rules() : array();
        foreach ( (array) BM_Social_DB::get_accounts( $user_id ) as $a ) {
            if ( $rules && ! isset( $rules[ $a->platform ] ) ) continue;   // social networks only (no analytics / ads)
            $r = isset( $rules[ $a->platform ] ) ? $rules[ $a->platform ] : array( 'label' => ucfirst( $a->platform ), 'color' => '#64748b', 'icon' => 'share' );
            $gs_cc_channels[] = array( 'name' => (string) $a->name, 'network' => $r['label'], 'color' => $r['color'], 'icon' => $r['icon'], 'picture' => (string) $a->picture );
        }
        $gs_cc_app    = add_query_arg( array( 'embed' => '1', 'subtab' => 'composer', 'bm_link' => rawurlencode( $invite_url ) ), BM_Member_App::url() );
        $gs_cc_manage = BM_Member_App::return_url( $user_id );
    }
    ?>
    <div id="<?php echo esc_attr( $wrap_id ); ?>" class="gs-invite-wrap<?php echo $embedded ? ' is-embedded' : ''; ?>" data-gs-invite
         data-rest-root="<?php echo esc_attr( $rest_root ); ?>"
         data-rest-nonce="<?php echo esc_attr( $rest_nonce ); ?>"
         data-invite-link="<?php echo esc_attr( $invite_url ); ?>"
         data-sender-name="<?php echo esc_attr( $sender->display_name ); ?>"
         data-sender-email="<?php echo esc_attr( $sender->user_email ); ?>"
         data-editor-id="<?php echo esc_attr( $editor_id ); ?>">

        <div class="gs-invite-hero">
            <?php if ( $is_share ) : ?>
                <h2><?php echo $share_title !== '' ? esc_html( sprintf( __( 'Share: %s', 'gend-society' ), $share_title ) ) : esc_html__( 'Share This Post', 'gend-society' ); ?></h2>
                <p><?php esc_html_e( 'Send this post to anyone — by email or from your connected social accounts. The link carries your tracking automatically, so anyone who joins gend.me through it is attributed to you.', 'gend-society' ); ?></p>
            <?php else : ?>
                <h2><?php esc_html_e( 'Grow Your Network', 'gend-society' ); ?></h2>
                <p><?php esc_html_e( 'Invite people who aren\'t on gend.me yet. Every link carries your affiliate tracking automatically — when invitees join and purchase, the commission flows back to you.', 'gend-society' ); ?></p>
            <?php endif; ?>
            <div class="gs-invite-link-pill">
                <span class="gs-invite-link-label"><?php echo $is_share ? esc_html__( 'Share link', 'gend-society' ) : esc_html__( 'Your invite link', 'gend-society' ); ?></span>
                <code><?php echo esc_html( $invite_url ); ?></code>
                <button type="button" class="gs-invite-btn gs-invite-btn--ghost gs-invite-copy-btn" data-gs-copy-link><?php esc_html_e( 'Copy', 'gend-society' ); ?></button>
            </div>
        </div>

        <!-- ── Main invite tabs: Email / Social / Invitations ─────────── -->
        <div class="gs-invite-tabs" role="tablist" data-gs-invite-tabs>
            <button type="button" class="gs-invite-tab is-active" data-gs-tab="email" role="tab" aria-selected="true"><?php esc_html_e( 'Email', 'gend-society' ); ?></button>
            <button type="button" class="gs-invite-tab" data-gs-tab="social" role="tab" aria-selected="false"><?php esc_html_e( 'Social', 'gend-society' ); ?><?php if ( ! gend_social_sharing_allowed() ) : ?> <span class="gs-invite-soon-pill"><?php esc_html_e( 'Coming soon', 'gend-society' ); ?></span><?php endif; ?></button>
            <?php if ( ! $is_share ) : ?>
            <button type="button" class="gs-invite-tab" data-gs-tab="invitations" role="tab" aria-selected="false"><?php esc_html_e( 'Invitations', 'gend-society' ); ?></button>
            <?php endif; ?>
        </div>

        <div class="gs-invite-tabpanel is-active" data-gs-tab-panel="email" role="tabpanel">
        <div class="gs-invite-compose">

            <!-- Step 1 — who: type / paste / import, all on one screen -->
            <section class="gs-invite-card gs-invite-who">
                <header class="gs-invite-step">
                    <span class="gs-invite-step__n">1</span>
                    <div>
                        <h3><?php esc_html_e( 'Who are you inviting?', 'gend-society' ); ?></h3>
                        <p><?php esc_html_e( 'Type or paste one email or a whole list — commas, spaces or new lines all work.', 'gend-society' ); ?></p>
                    </div>
                </header>

                <div class="gs-invite-entry">
                    <input type="text" data-gs-email inputmode="email" autocomplete="off" spellcheck="false"
                           placeholder="<?php esc_attr_e( 'name@example.com — or paste a whole list', 'gend-society' ); ?>" aria-label="<?php esc_attr_e( 'Email addresses', 'gend-society' ); ?>" />
                    <input type="text" data-gs-name autocomplete="off" class="gs-invite-entry__name"
                           placeholder="<?php esc_attr_e( 'Name (optional)', 'gend-society' ); ?>" aria-label="<?php esc_attr_e( 'Name', 'gend-society' ); ?>" />
                    <button type="button" class="gs-invite-btn gs-invite-btn--primary" data-gs-add-email><?php esc_html_e( 'Add', 'gend-society' ); ?></button>
                </div>

                <div class="gs-invite-import" role="group" aria-label="<?php esc_attr_e( 'Import contacts', 'gend-society' ); ?>">
                    <span class="gs-invite-import__lbl"><?php esc_html_e( 'Or import your list', 'gend-society' ); ?></span>
                    <div class="gs-invite-import__tiles">
                        <label class="gs-invite-tile" title="<?php esc_attr_e( 'Upload a contacts export from Outlook, Gmail, LinkedIn or any spreadsheet saved as CSV. In Outlook: Settings → People → Export contacts (or File → Open & Export → Import/Export → Export to a file → CSV).', 'gend-society' ); ?>">
                            <input type="file" accept=".csv,text/csv" data-gs-csv hidden />
                            <span class="gs-invite-tile__ico" aria-hidden="true">&#128196;</span><span class="gs-invite-tile__t"><?php esc_html_e( 'CSV file', 'gend-society' ); ?></span>
                        </label>
                        <button type="button" class="gs-invite-tile" data-gs-oauth="google"><span class="gs-invite-tile__ico gs-invite-tile__ico--logo" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg></span><span class="gs-invite-tile__t"><?php esc_html_e( 'Google', 'gend-society' ); ?></span></button>
                        <button type="button" class="gs-invite-tile" data-gs-oauth="microsoft" title="<?php esc_attr_e( 'Works with personal Outlook.com, Hotmail and Live accounts. Using a work or school Microsoft 365 account? Export your contacts from Outlook as CSV and use CSV file.', 'gend-society' ); ?>"><span class="gs-invite-tile__ico gs-invite-tile__ico--logo" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><rect x="8" y="3.5" width="15" height="17" rx="2.2" fill="#28A8EA"/><path d="M8 8.2l7.5 5.1L23 8.2" fill="none" stroke="#fff" stroke-width="1.5" stroke-linejoin="round"/><rect x="1" y="6" width="12.5" height="12.5" rx="2.2" fill="#0364B8"/><ellipse cx="7.25" cy="12.25" rx="3" ry="3.6" fill="none" stroke="#fff" stroke-width="1.9"/></svg></span><span class="gs-invite-tile__t"><?php esc_html_e( 'Outlook', 'gend-society' ); ?></span></button>
                        <label class="gs-invite-tile" title="<?php esc_attr_e( 'Apple has no public Contacts API. Export Contacts.app via File → Export → Export vCard, then upload the .vcf here.', 'gend-society' ); ?>">
                            <input type="file" accept=".vcf,text/vcard" data-gs-vcf hidden />
                            <span class="gs-invite-tile__ico gs-invite-tile__ico--logo" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path fill="#111" d="M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.09 1.013 1.454 2.208 3.09 3.792 3.039 1.52-.065 2.09-.987 3.935-.987 1.831 0 2.35.987 3.96.948 1.637-.026 2.676-1.48 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.22-4.857-.026-3.04 2.48-4.494 2.597-4.559-1.429-2.09-3.623-2.324-4.39-2.376-2-.156-3.675 1.09-4.61 1.09zM15.53 3.83c.843-1.012 1.4-2.427 1.245-3.83-1.207.052-2.662.805-3.532 1.818-.78.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.559-1.701"/></svg></span><span class="gs-invite-tile__t"><?php esc_html_e( 'Apple (.vcf)', 'gend-society' ); ?></span>
                        </label>
                    </div>
                </div>

                <div class="gs-invite-list" data-gs-list>
                    <div class="gs-invite-list-header">
                        <span><?php esc_html_e( 'Ready to invite', 'gend-society' ); ?> <b class="gs-invite-count" data-gs-count>0</b></span>
                        <button type="button" class="gs-invite-link-btn" data-gs-clear><?php esc_html_e( 'Clear all', 'gend-society' ); ?></button>
                    </div>
                    <div class="gs-invite-list-body" data-gs-list-body>
                        <p class="gs-invite-empty"><?php esc_html_e( 'Add emails or upload a CSV to stage recipients.', 'gend-society' ); ?></p>
                    </div>
                </div>
            </section>

            <!-- Step 2 — the message -->
            <section class="gs-invite-card gs-invite-msg">
                <header class="gs-invite-step">
                    <span class="gs-invite-step__n">2</span>
                    <div>
                        <h3><?php esc_html_e( 'Your message', 'gend-society' ); ?></h3>
                        <p><?php esc_html_e( 'Personalised for each person. Every gend.me link in it — your button included — automatically carries your affiliate link, so anyone who joins is added to your team.', 'gend-society' ); ?></p>
                    </div>
                </header>
                <p class="gs-invite-help">
                    <?php esc_html_e( 'Placeholders:', 'gend-society' ); ?>
                    <code>{name}</code> <code>{sender_name}</code> <code>{sender_email}</code> <code>{invite_link}</code>
                </p>

                <label><?php esc_html_e( 'Subject', 'gend-society' ); ?></label>
                <input type="text" data-gs-subject value="<?php echo esc_attr( $template['subject'] ); ?>" />

                <label><?php esc_html_e( 'Body', 'gend-society' ); ?></label>
                <?php
                // wp_editor renders Visual + Code tabs natively. The unique
                // $editor_id is computed at the top of this function so the
                // wrap data-editor-id attribute references it.
                wp_editor(
                    $template['body'],
                    $editor_id,
                    array(
                        'media_buttons' => true,   // "Add Media" upload button above toolbar
                        'textarea_name' => 'gs_invite_body',
                        'textarea_rows' => 22,     // taller default (Text-mode height)
                        'editor_height' => 420,    // hard min-height in pixels for Visual mode
                        'tinymce'       => array(
                            'toolbar1' => 'formatselect,bold,italic,underline,strikethrough,forecolor,backcolor,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink',
                            'toolbar2' => 'fontselect,fontsizeselect,outdent,indent,undo,redo,removeformat,fullscreen',
                            'wpautop'  => false,
                        ),
                        'quicktags'     => true,
                    )
                );
                ?>

                <?php if ( ! $is_share ) : ?>
                <div class="gs-invite-tpl-actions">
                    <button type="button" class="gs-invite-btn gs-invite-btn--ghost" data-gs-tpl-save><?php esc_html_e( 'Save as my default', 'gend-society' ); ?></button>
                    <button type="button" class="gs-invite-btn gs-invite-btn--ghost" data-gs-tpl-reset><?php esc_html_e( 'Reset to default', 'gend-society' ); ?></button>
                </div>
                <?php endif; ?>

                <div class="gs-invite-test">
                    <label><?php esc_html_e( 'Send yourself a test first', 'gend-society' ); ?></label>
                    <div class="gs-invite-test-row">
                        <input type="email" data-gs-test-email placeholder="<?php esc_attr_e( 'name@example.com', 'gend-society' ); ?>" />
                        <button type="button" class="gs-invite-btn gs-invite-btn--ghost" data-gs-test-send><?php esc_html_e( 'Send test', 'gend-society' ); ?></button>
                    </div>
                </div>
            </section>
        </div>

        <!-- Send bar -->
        <div class="gs-invite-sendbar">
            <div class="gs-invite-sendbar__info">
                <div class="gs-invite-status" data-gs-status aria-live="polite"></div>
                <div class="gs-invite-progress" data-gs-progress hidden><span></span></div>
            </div>
            <button type="button" class="gs-invite-btn gs-invite-btn--primary gs-invite-btn--send" data-gs-send disabled><?php esc_html_e( 'Send invites', 'gend-society' ); ?></button>
        </div>
        </div><!-- /tabpanel:email -->

        <!-- ── Social panel — DM your invite link from your own accounts ── -->
        <div class="gs-invite-tabpanel" data-gs-tab-panel="social" role="tabpanel">
            <?php if ( ! gend_social_sharing_allowed() ) : // awaiting the networks' app approval (owner 2026-11-14) ?>
            <section class="gs-invite-card gs-invite-soon">
                <span class="gs-invite-soon-pill"><?php esc_html_e( 'Coming soon', 'gend-society' ); ?></span>
                <h3><?php echo $is_share ? esc_html__( 'Share From Your Social Accounts', 'gend-society' ) : esc_html__( 'Invite Through Your Social Accounts', 'gend-society' ); ?></h3>
                <p class="gs-invite-help"><?php esc_html_e( 'Posting to your connected social accounts is coming soon — we’re finishing approval with the social networks. Until then, copy your link above or invite people by email.', 'gend-society' ); ?></p>
            </section>
            <?php elseif ( $gs_cc_social ) : ?>
            <section class="gs-invite-card gs-invite-social gs-invite-cc">
                <h3><?php echo $is_share ? esc_html__( 'Share From Your Social Accounts', 'gend-society' ) : esc_html__( 'Invite Through Your Social Accounts', 'gend-society' ); ?></h3>
                <?php if ( $gs_cc_channels ) : ?>
                <div class="gs-invite-cc-channels">
                    <?php foreach ( $gs_cc_channels as $c ) : ?>
                    <span class="gs-invite-cc-chan" style="--c:<?php echo esc_attr( $c['color'] ); ?>">
                        <span class="gs-invite-cc-chan__av"><?php if ( $c['picture'] ) : ?><img src="<?php echo esc_url( $c['picture'] ); ?>" alt="" referrerpolicy="no-referrer"><?php endif; ?><i class="dashicons dashicons-<?php echo esc_attr( $c['icon'] ); ?>"></i></span>
                        <span><b><?php echo esc_html( $c['name'] ); ?></b><small><?php echo esc_html( $c['network'] ); ?></small></span>
                    </span>
                    <?php endforeach; ?>
                    <a class="gs-invite-cc-chan is-add" href="<?php echo esc_url( $gs_cc_manage ); ?>"><span class="dashicons dashicons-plus-alt2"></span><span><b><?php esc_html_e( 'Manage channels', 'gend-society' ); ?></b><small><?php esc_html_e( 'On your profile’s Social tab', 'gend-society' ); ?></small></span></a>
                </div>
                <p class="gs-invite-help" style="margin:0 0 12px !important;"><?php echo $is_share
                    ? esc_html__( 'The link to this post is already in the composer, with your tracking on it — post it to any of your channels now or schedule it.', 'gend-society' )
                    : esc_html__( 'Your invite link is already in the post, with your tracking on it — post it to any of your channels now or schedule it. Any gend.me link you share from here carries it automatically.', 'gend-society' ); ?></p>
                <iframe class="gs-invite-cc-app" data-gs-src="<?php echo esc_url( $gs_cc_app ); ?>" title="<?php esc_attr_e( 'Compose a social post', 'gend-society' ); ?>"></iframe>
                <?php else : ?>
                <div class="gs-invite-cc-empty">
                    <p><?php esc_html_e( 'Connect your social accounts on your profile’s Social tab — then come back here to post your invite link to all of them at once, schedule posts and track who joins.', 'gend-society' ); ?></p>
                    <a class="gs-invite-btn gs-invite-btn--primary" href="<?php echo esc_url( $gs_cc_manage ); ?>"><?php esc_html_e( 'Connect your channels', 'gend-society' ); ?></a>
                </div>
                <?php endif; ?>
            </section>
            <?php else : ?>
            <section class="gs-invite-card gs-invite-social">
                <h3><?php echo $is_share ? esc_html__( 'Share From Your Social Accounts', 'gend-society' ) : esc_html__( 'Invite Through Your Social Accounts', 'gend-society' ); ?></h3>
                <p class="gs-invite-help" style="margin:0 0 14px !important;">
                    <?php echo $is_share
                        ? esc_html__( 'Send this post as a private DM from any social account connected to your profile. Your tracking link is baked into every message, so sign-ups it brings in are attributed to you.', 'gend-society' )
                        : esc_html__( 'Send a private DM from any social account connected to your profile. Your custom tracking link is baked into every message — invites and sign-ups are attributed to you automatically, per network.', 'gend-society' ); ?>
                </p>

                <label><?php esc_html_e( 'Your DM message', 'gend-society' ); ?></label>
                <textarea data-gs-social-msg rows="4"><?php
                    if ( $is_share ) {
                        /* translators: default social share DM; %1$s post title, %2$s link placeholder. */
                        echo esc_textarea( sprintf(
                            __( 'Check this out on gend.me — %1$s: %2$s', 'gend-society' ),
                            ( $share_title !== '' ? $share_title : __( 'a post worth seeing', 'gend-society' ) ),
                            '{invite_link}'
                        ) );
                    } else {
                        /* translators: default social DM text; {invite_link} is replaced per network. */
                        echo esc_textarea( sprintf( __( "Hey! I'm building on gend.me — a community for digital business builders. Come join me: %s", 'gend-society' ), '{invite_link}' ) );
                    }
                ?></textarea>
                <p class="gs-invite-help"><?php esc_html_e( 'Keep {invite_link} in the message — it becomes your personal tracking URL for each network when you send.', 'gend-society' ); ?></p>

                <div class="gs-invite-social-list" data-gs-social-list>
                    <?php foreach ( $social_networks as $net_key => $net ) : ?>
                    <div class="gs-invite-social-row <?php echo $net['url'] ? 'is-connected' : 'is-unconnected'; ?>" data-gs-network="<?php echo esc_attr( $net_key ); ?>">
                        <span class="gs-invite-social-icon" aria-hidden="true"><i class="<?php echo esc_attr( $net['icon'] ); ?>"></i></span>
                        <span class="gs-invite-social-meta">
                            <strong><?php echo esc_html( $net['name'] ); ?></strong>
                            <?php if ( $net['url'] ) : ?>
                                <span class="gs-invite-social-status is-on"><?php esc_html_e( 'Connected', 'gend-society' ); ?></span>
                            <?php else : ?>
                                <span class="gs-invite-social-status"><?php esc_html_e( 'Not connected', 'gend-society' ); ?></span>
                            <?php endif; ?>
                        </span>
                        <?php if ( $net['url'] ) : ?>
                            <button type="button" class="gs-invite-btn gs-invite-btn--primary gs-invite-dm-btn" data-gs-dm="<?php echo esc_attr( $net_key ); ?>"><?php esc_html_e( 'Send DM', 'gend-society' ); ?></button>
                        <?php elseif ( $social_settings_url ) : ?>
                            <a class="gs-invite-btn gs-invite-btn--ghost" href="<?php echo esc_url( $social_settings_url ); ?>"><?php esc_html_e( 'Connect', 'gend-society' ); ?></a>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                    <?php if ( empty( $social_networks ) ) : ?>
                        <p class="gs-invite-empty"><?php esc_html_e( 'No social networks are configured on this site yet.', 'gend-society' ); ?></p>
                    <?php endif; ?>
                </div>

                <div class="gs-invite-status" data-gs-social-status aria-live="polite" style="margin-top:12px;"></div>
            </section>
            <?php endif; ?>
        </div><!-- /tabpanel:social -->

        <!-- ── Invitations panel — the complete tracking list ───────────── -->
        <?php if ( ! $is_share ) : ?>
        <div class="gs-invite-tabpanel" data-gs-tab-panel="invitations" role="tabpanel">
        <section class="gs-invite-sent" data-gs-sent>
            <div class="gs-invite-sent-head">
                <h3><?php esc_html_e( 'Sent Invitations', 'gend-society' ); ?></h3>
                <button type="button" class="gs-invite-link-btn" data-gs-sent-refresh><?php esc_html_e( 'Refresh', 'gend-society' ); ?></button>
            </div>
            <div class="gs-invite-sent-body" data-gs-sent-body>
                <p class="gs-invite-empty"><?php esc_html_e( 'Loading…', 'gend-society' ); ?></p>
            </div>
        </section>
        </div><!-- /tabpanel:invitations -->
        <?php endif; ?>

        <div class="gs-invite-reminder" data-gs-reminder hidden>
            <div class="gs-invite-reminder__backdrop" data-rm-close></div>
            <div class="gs-invite-reminder__modal">
                <div class="gs-invite-reminder__head">
                    <h3 data-rm-title><?php esc_html_e( 'Send Reminder', 'gend-society' ); ?></h3>
                    <button type="button" class="gs-invite-picker__x" data-rm-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
                </div>
                <div class="gs-invite-reminder__body">
                    <label><?php esc_html_e( 'To', 'gend-society' ); ?></label>
                    <input type="email" data-rm-to readonly />

                    <label><?php esc_html_e( 'Subject', 'gend-society' ); ?></label>
                    <input type="text" data-rm-subject />

                    <label><?php esc_html_e( 'Body (HTML)', 'gend-society' ); ?></label>
                    <textarea data-rm-body rows="10"></textarea>
                    <p class="gs-invite-help"><?php esc_html_e( 'Placeholders {name}, {sender_name}, {invite_link} render per recipient.', 'gend-society' ); ?></p>
                </div>
                <div class="gs-invite-reminder__footer">
                    <span class="gs-invite-status" data-rm-status></span>
                    <button type="button" class="gs-invite-btn gs-invite-btn--ghost" data-rm-close><?php esc_html_e( 'Cancel', 'gend-society' ); ?></button>
                    <button type="button" class="gs-invite-btn gs-invite-btn--primary" data-rm-send><?php esc_html_e( 'Send Reminder', 'gend-society' ); ?></button>
                </div>
            </div>
        </div>
    </div>

    <style>
    .gs-invite-wrap { color:#e2e8f0; padding:24px 0; }
    .gs-invite-hero { background:linear-gradient(135deg, rgba(182,8,201,0.12), rgba(137,194,224,0.08)); border:1px solid rgba(255,255,255,0.08); border-radius:16px; padding:24px 28px; margin-bottom:20px; }
    .gs-invite-hero h2 { margin:0 0 8px; font-size:1.4rem; color:#f8fafc; }
    .gs-invite-hero p { margin:0 0 14px; color:#cbd5e1; line-height:1.5; }
    .gs-invite-link-pill { display:inline-flex; align-items:center; gap:12px; background:rgba(11,14,20,0.6); border:1px solid rgba(255,255,255,0.1); padding:8px 14px; border-radius:999px; max-width:100%; overflow:hidden; }
    .gs-invite-link-label { font-size:0.7rem; letter-spacing:0.12em; text-transform:uppercase; color:#94a3b8; }
    .gs-invite-link-pill code { background:transparent; color:#89C2E0; font-size:0.85rem; word-break:break-all; }

    .gs-invite-grid { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); gap:16px; }
    @media (max-width:900px){ .gs-invite-grid{ grid-template-columns:1fr; } }
    .gs-invite-card { background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.08); border-radius:14px; padding:20px; }
    .gs-invite-card h3 { margin:0 0 14px; font-size:1rem; color:#f8fafc; letter-spacing:0.04em; text-transform:uppercase; }
    .gs-invite-row { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); gap:12px; margin-bottom:12px; }
    @media (max-width:600px){ .gs-invite-row{ grid-template-columns:1fr; } }
    .gs-invite-row label, .gs-invite-card > label { display:block; font-size:0.7rem; color:#94a3b8; letter-spacing:0.12em; text-transform:uppercase; margin-bottom:6px; }
    .gs-invite-card input[type="email"], .gs-invite-card input[type="text"], .gs-invite-card textarea { width:100%; background:rgba(11,14,20,0.6); border:1px solid rgba(255,255,255,0.12); border-radius:10px; padding:10px 12px; color:#f8fafc; font-family:inherit; font-size:0.9rem; box-sizing:border-box; }
    .gs-invite-card textarea { font-family:"SF Mono", Menlo, Consolas, monospace; line-height:1.5; resize:vertical; }
    .gs-invite-card > label + input,
    .gs-invite-card > label + textarea { margin-bottom:14px; }

    .gs-invite-actions { display:flex; flex-wrap:wrap; gap:8px; margin:6px 0 14px; }
    .gs-invite-btn { display:inline-flex; align-items:center; padding:8px 14px; border-radius:10px; border:1px solid rgba(255,255,255,0.16); background:rgba(255,255,255,0.04); color:#e2e8f0; font-size:0.78rem; font-weight:600; letter-spacing:0.06em; text-transform:uppercase; cursor:pointer; transition:all 0.18s; }
    .gs-invite-btn:hover:not([disabled]) { background:rgba(182,8,201,0.16); border-color:rgba(182,8,201,0.45); color:#fff; }
    .gs-invite-btn[disabled] { opacity:0.45; cursor:not-allowed; }
    .gs-invite-btn--primary { background:#b608c9; border-color:#b608c9; color:#fff; }
    .gs-invite-btn--primary:hover:not([disabled]) { background:#cc1ee1; border-color:#cc1ee1; }
    .gs-invite-csv { display:inline-flex; }
    .gs-invite-link-btn { background:none; border:none; color:#89C2E0; font-size:0.75rem; cursor:pointer; padding:4px 8px; }

    .gs-invite-list { background:rgba(11,14,20,0.45); border:1px solid rgba(255,255,255,0.08); border-radius:10px; }
    .gs-invite-list-header { display:flex; justify-content:space-between; align-items:center; padding:10px 14px; border-bottom:1px solid rgba(255,255,255,0.08); font-size:0.7rem; color:#94a3b8; letter-spacing:0.12em; text-transform:uppercase; }
    .gs-invite-list-body { padding:8px 4px; max-height:220px; overflow:auto; }
    .gs-invite-empty { color:#64748b; font-size:0.85rem; text-align:center; margin:18px 0; }
    .gs-invite-row-item { display:flex; justify-content:space-between; align-items:center; padding:6px 12px; border-radius:6px; }
    .gs-invite-row-item:hover { background:rgba(255,255,255,0.04); }
    .gs-invite-row-item .gs-invite-row-meta { display:flex; flex-direction:column; min-width:0; }
    .gs-invite-row-item .gs-invite-row-meta strong { color:#e2e8f0; font-size:0.85rem; font-weight:600; }
    .gs-invite-row-item .gs-invite-row-meta span { color:#94a3b8; font-size:0.78rem; }
    .gs-invite-row-item .gs-invite-row-remove { background:none; border:none; color:#f87171; cursor:pointer; font-size:1.2rem; line-height:1; }

    .gs-invite-tpl-actions { display:flex; gap:8px; }

    .gs-invite-send-bar { display:flex; align-items:center; gap:14px; justify-content:flex-end; margin-top:18px; padding:14px 0; border-top:1px solid rgba(255,255,255,0.08); }
    .gs-invite-status { color:#94a3b8; font-size:0.85rem; }
    .gs-invite-status.is-error { color:#f87171; }
    .gs-invite-status.is-success { color:#34d399; }

    /* ── Contact picker modal ─────────────────────────────────────────── */
    .gs-invite-picker { position: fixed; inset: 0; z-index: 999999; display: none; }
    .gs-invite-picker.is-open { display: block; }
    .gs-invite-picker__backdrop { position: absolute; inset: 0; background: rgba(3,7,18,0.78); backdrop-filter: blur(2px); }
    .gs-invite-picker__modal { position: relative; max-width: 600px; width: calc(100% - 32px); margin: 5vh auto 0; max-height: 80vh; background: #0b1220; border: 1px solid rgba(255,255,255,0.12); border-radius: 16px; box-shadow: 0 24px 80px rgba(0,0,0,.55); display: flex; flex-direction: column; color: #e2e8f0; font-family: inherit; }
    .gs-invite-picker__head { display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; border-bottom: 1px solid rgba(255,255,255,0.08); }
    .gs-invite-picker__head h3 { margin: 0; font-size: 1rem; font-weight: 700; color: #f8fafc; text-transform: capitalize; }
    .gs-invite-picker__x { background: none; border: 0; color: #94a3b8; font-size: 1.6rem; line-height: 1; cursor: pointer; padding: 0 4px; }
    .gs-invite-picker__x:hover { color: #f8fafc; }
    .gs-invite-picker__toolbar { display: flex; flex-direction: column; gap: 8px; padding: 12px 20px; border-bottom: 1px solid rgba(255,255,255,0.06); }
    .gs-invite-picker__search { width: 100%; background: rgba(11,14,20,0.6); border: 1px solid rgba(255,255,255,0.12); border-radius: 8px; padding: 8px 12px; color: #f8fafc; font-size: 0.9rem; box-sizing: border-box; }
    .gs-invite-picker__bulk { display: flex; align-items: center; gap: 14px; font-size: 0.78rem; color: #94a3b8; }
    .gs-invite-picker__count { margin-left: auto; }
    .gs-invite-picker__list { flex: 1 1 auto; overflow-y: auto; padding: 4px 8px; }
    .gs-invite-picker__row { display: grid; grid-template-columns: auto minmax(0, 1fr) minmax(0, 1.4fr); align-items: center; gap: 12px; padding: 8px 12px; border-radius: 6px; cursor: pointer; }
    .gs-invite-picker__row:hover { background: rgba(255,255,255,0.04); }
    .gs-invite-picker__row input { accent-color: #b608c9; flex-shrink: 0; }
    .gs-invite-picker__row-name { color: #e2e8f0; font-size: 0.9rem; font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .gs-invite-picker__row-email { color: #94a3b8; font-size: 0.82rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .gs-invite-picker__footer { display: flex; justify-content: flex-end; gap: 8px; padding: 14px 20px; border-top: 1px solid rgba(255,255,255,0.08); }

    /* ── Send-test row ────────────────────────────────────────────────── */
    .gs-invite-test { margin-top: 18px; padding-top: 14px; border-top: 1px solid rgba(255,255,255,0.06); }
    .gs-invite-test-row { display: grid; grid-template-columns: 1fr auto; gap: 8px; margin-bottom: 8px; }

    /* ── Sent-invitations list ────────────────────────────────────────── */
    .gs-invite-sent { margin-top: 28px; padding-top: 18px; border-top: 1px solid rgba(255,255,255,0.08); }
    .gs-invite-sent-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
    .gs-invite-sent-head h3 { margin: 0; font-size: 0.95rem; font-weight: 700; color: #f8fafc; letter-spacing: 0.04em; text-transform: uppercase; }
    .gs-invite-sent-row { display: grid; grid-template-columns: minmax(0,1.6fr) minmax(0,1fr) minmax(0,1fr) auto; gap: 14px; align-items: center; padding: 10px 14px; border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; background: rgba(255,255,255,0.02); margin-bottom: 8px; font-size: 0.85rem; }
    .gs-invite-sent-row > div { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .gs-invite-sent-meta { color: #94a3b8; font-size: 0.78rem; }
    .gs-invite-sent-meta strong { color: #e2e8f0; font-weight: 600; }
    .gs-invite-sent-pill { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; }
    .gs-invite-sent-pill.is-sent      { background: rgba(125,211,252,0.16); color: #7dd3fc; }
    .gs-invite-sent-pill.is-opened    { background: rgba(168,85,247,0.18);  color: #c4b5fd; }
    .gs-invite-sent-pill.is-registered{ background: rgba(52,211,153,0.18);  color: #34d399; }

    /* ── Reminder popup ───────────────────────────────────────────────── */
    .gs-invite-reminder { position: fixed; inset: 0; z-index: 999998; }
    .gs-invite-reminder[hidden] { display: none; }
    .gs-invite-reminder__backdrop { position: absolute; inset: 0; background: rgba(3,7,18,0.78); backdrop-filter: blur(2px); }
    .gs-invite-reminder__modal { position: relative; max-width: 640px; width: calc(100% - 32px); margin: 5vh auto 0; background: #0b1220; border: 1px solid rgba(255,255,255,0.12); border-radius: 16px; box-shadow: 0 24px 80px rgba(0,0,0,0.55); color: #e2e8f0; }
    .gs-invite-reminder__head { display: flex; justify-content: space-between; align-items: center; padding: 16px 20px; border-bottom: 1px solid rgba(255,255,255,0.08); }
    .gs-invite-reminder__head h3 { margin: 0; font-size: 1rem; font-weight: 700; color: #f8fafc; }
    .gs-invite-reminder__body { padding: 16px 20px; }
    .gs-invite-reminder__body label { display: block; font-size: 0.7rem; color: #94a3b8; letter-spacing: 0.12em; text-transform: uppercase; margin: 10px 0 6px; }
    .gs-invite-reminder__body input,
    .gs-invite-reminder__body textarea { width: 100%; background: rgba(11,14,20,0.6); border: 1px solid rgba(255,255,255,0.12); border-radius: 8px; padding: 10px 12px; color: #f8fafc; font-family: inherit; font-size: 0.9rem; box-sizing: border-box; }
    .gs-invite-reminder__body textarea { font-family: "SF Mono", Menlo, Consolas, monospace; line-height: 1.5; }
    .gs-invite-reminder__body input[readonly] { color: #94a3b8; }
    .gs-invite-reminder__footer { display: flex; justify-content: flex-end; align-items: center; gap: 10px; padding: 14px 20px; border-top: 1px solid rgba(255,255,255,0.08); }
    .gs-invite-reminder__footer .gs-invite-status { margin-right: auto; }

    /* ── Main tabs (Email / Social / Invitations) — enclosed pills, all
       visible, wrapping instead of clipping. Matches the Connections
       mobile pill-tray language. ─────────────────────────────────────── */
    .gs-invite-tabs {
        display: flex; flex-wrap: wrap; gap: 8px;
        padding: 10px; margin: 0 0 20px;
        background: rgba(0,0,0,0.45);
        border: 1px solid rgba(255,255,255,0.1);
        border-radius: 16px;
        backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
    }
    .gs-invite-tab {
        flex: 1 1 0; min-width: 100px;
        display: inline-flex; align-items: center; justify-content: center;
        padding: 11px 14px;
        border: 1px solid rgba(255,255,255,0.12); border-radius: 999px;
        background: rgba(255,255,255,0.035);
        color: #94a3b8;
        font-size: 0.7rem; font-weight: 800; letter-spacing: 0.8px;
        text-transform: uppercase; cursor: pointer; white-space: nowrap;
        transition: background 0.25s ease, border-color 0.25s ease, color 0.25s ease, box-shadow 0.25s ease;
    }
    .gs-invite-tab:active { transform: scale(0.97); }
    .gs-invite-tab.is-active {
        background: rgba(182,8,201,0.14);
        border-color: rgba(182,8,201,0.5);
        color: #fff;
        box-shadow: 0 0 16px rgba(182,8,201,0.22), inset 0 0 12px rgba(182,8,201,0.08);
    }
    .gs-invite-tabpanel { display: none; }
    .gs-invite-tabpanel.is-active { display: block; }

    /* Email sub-tabs (Individual Invite / Bulk Invite) — smaller pills */
    .gs-invite-subtabs { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 16px; }
    .gs-invite-subtab {
        flex: 1 1 0; min-width: 120px;
        display: inline-flex; align-items: center; justify-content: center;
        padding: 9px 12px;
        border: 1px solid rgba(255,255,255,0.12); border-radius: 999px;
        background: rgba(255,255,255,0.035);
        color: #94a3b8;
        font-size: 0.66rem; font-weight: 800; letter-spacing: 0.7px;
        text-transform: uppercase; cursor: pointer; white-space: nowrap;
        transition: background 0.25s ease, border-color 0.25s ease, color 0.25s ease, box-shadow 0.25s ease;
    }
    .gs-invite-subtab.is-active {
        background: rgba(137,194,224,0.12);
        border-color: rgba(137,194,224,0.5);
        color: #fff;
        box-shadow: 0 0 14px rgba(137,194,224,0.2);
    }
    .gs-invite-subpanel { display: none; }
    .gs-invite-subpanel.is-active { display: block; }

    /* Copy button inside the invite-link pill */
    .gs-invite-copy-btn { flex: 0 0 auto; padding: 6px 12px !important; }

    /* Social tab — Content Campaigns channels + composer */
    .gs-invite-cc-channels { display: flex; flex-wrap: wrap; gap: 10px; margin: 6px 0 14px; }
    .gs-invite-cc-chan { display: inline-flex; align-items: center; gap: 10px; padding: 8px 14px 8px 8px; border-radius: 14px; border: 1px solid rgba(255,255,255,0.1); background: rgba(11,14,20,0.55); color: #e2e8f0; text-decoration: none; }
    .gs-invite-cc-chan b { display: block; font-size: 0.85rem; color: #f8fafc; }
    .gs-invite-cc-chan small { display: block; font-size: 0.7rem; color: #94a3b8; letter-spacing: 0.04em; }
    .gs-invite-cc-chan__av { position: relative; width: 34px; height: 34px; border-radius: 50%; background: var(--c, #64748b); display: inline-flex; align-items: center; justify-content: center; overflow: hidden; flex: 0 0 34px; }
    .gs-invite-cc-chan__av img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .gs-invite-cc-chan__av .dashicons { color: #fff; font-size: 18px; width: 18px; height: 18px; }
    .gs-invite-cc-chan__av img + .dashicons { position: absolute; right: -2px; bottom: -2px; width: 16px; height: 16px; font-size: 11px; line-height: 16px; border-radius: 50%; background: var(--c, #64748b); }
    .gs-invite-cc-chan.is-add { border-style: dashed; border-color: rgba(182,8,201,0.45); }
    .gs-invite-cc-chan.is-add > .dashicons { width: 34px; height: 34px; font-size: 22px; line-height: 34px; text-align: center; color: #e11fd7; }
    .gs-invite-cc-chan.is-add:hover { border-color: #e11fd7; }
    .gs-invite-cc-app { display: block; width: 100%; height: 640px; border: 0; border-radius: 14px; background: transparent; }
    .gs-invite-cc-empty { text-align: center; padding: 18px 10px; }
    .gs-invite-cc-empty p { color: #cbd5e1; margin: 0 auto 14px; max-width: 560px; }

    /* Social network rows */
    .gs-invite-social-list { display: flex; flex-direction: column; gap: 10px; margin-top: 14px; }
    .gs-invite-social-row {
        display: flex; align-items: center; gap: 14px;
        padding: 12px 16px;
        background: rgba(11,14,20,0.45);
        border: 1px solid rgba(255,255,255,0.08);
        border-radius: 12px;
        transition: border-color 0.2s ease, transform 0.2s ease;
    }
    .gs-invite-social-row:hover { border-color: rgba(182,8,201,0.32); transform: translateY(-1px); }
    .gs-invite-social-row.is-unconnected { opacity: 0.65; }
    .gs-invite-social-icon {
        flex: 0 0 auto; width: 38px; height: 38px;
        display: inline-flex; align-items: center; justify-content: center;
        border-radius: 10px;
        background: rgba(255,255,255,0.04);
        border: 1px solid rgba(255,255,255,0.1);
        color: #89C2E0; font-size: 1rem;
    }
    .gs-invite-social-meta { flex: 1 1 auto; display: flex; flex-direction: column; gap: 2px; min-width: 0; }
    .gs-invite-social-meta strong { color: #e2e8f0; font-size: 0.9rem; }
    .gs-invite-social-status { color: #64748b; font-size: 0.7rem; letter-spacing: 0.08em; text-transform: uppercase; }
    .gs-invite-social-status.is-on { color: #34d399; }
    .gs-invite-dm-btn { flex: 0 0 auto; }
    @media (max-width: 600px) {
        .gs-invite-social-row { flex-wrap: wrap; }
        .gs-invite-social-meta { flex: 1 1 auto; }
        .gs-invite-dm-btn, .gs-invite-social-row .gs-invite-btn--ghost { flex: 1 1 100%; justify-content: center; }
    }
    </style>

    <style id="gs-invite-polish">
    /* ── Typography reset & dashboard polish ─────────────────────────────
       Beats theme/Youzify CSS that turns <p>/<label>/<h2>/<h3> serif. We
       deliberately AVOID a universal selector here — `.gs-invite-wrap *`
       was clobbering TinyMCE's `tinymce` icon font and the dashicons font,
       leaving the toolbar with empty icon boxes. List the elements that
       actually need the override instead. TinyMCE/quicktags trees inherit
       through their own internal font-family rules. */
    .gs-invite-wrap {
        font-family: "Inter", "Segoe UI", -apple-system, BlinkMacSystemFont, sans-serif !important;
        box-sizing: border-box;
    }
    .gs-invite-wrap p,
    .gs-invite-wrap h1, .gs-invite-wrap h2, .gs-invite-wrap h3, .gs-invite-wrap h4, .gs-invite-wrap h5,
    .gs-invite-wrap label,
    .gs-invite-wrap a,
    .gs-invite-wrap span:not(.mce-ico):not([class*="mce-i-"]):not(.dashicons),
    .gs-invite-wrap div:not([class*="mce-"]):not(.quicktags-toolbar),
    .gs-invite-wrap button:not([class*="mce-"]):not(.qt-html):not([class*="ed_"]),
    .gs-invite-wrap input,
    .gs-invite-wrap small,
    .gs-invite-wrap strong, .gs-invite-wrap em {
        font-family: "Inter", "Segoe UI", -apple-system, BlinkMacSystemFont, sans-serif !important;
        box-sizing: border-box;
    }
    .gs-invite-wrap > * { box-sizing: border-box; }
    .gs-invite-wrap code, .gs-invite-wrap pre, .gs-invite-wrap textarea {
        font-family: "SF Mono", Menlo, Consolas, "Courier New", monospace !important;
    }
    .gs-invite-wrap h1, .gs-invite-wrap h2, .gs-invite-wrap h3, .gs-invite-wrap h4 {
        font-weight: 700 !important; line-height: 1.25 !important; letter-spacing: -0.005em !important;
    }
    .gs-invite-wrap p { margin: 0 0 10px !important; line-height: 1.55 !important; }
    .gs-invite-wrap p:last-child { margin-bottom: 0 !important; }

    /* Tighten root spacing & override the older gs-invite-wrap padding. */
    .gs-invite-wrap { padding: 28px 0 60px !important; opacity: 0; animation: gs-i-fade 0.4s ease-out 0.05s forwards; }

    /* Hero — bigger, animated sheen */
    .gs-invite-hero {
        position: relative !important;
        background: linear-gradient(135deg, rgba(182,8,201,0.18), rgba(137,194,224,0.10) 60%, rgba(0,0,0,0)) !important;
        border: 1px solid rgba(182,8,201,0.25) !important;
        border-radius: 18px !important;
        padding: 30px 34px !important;
        margin-bottom: 24px !important;
        overflow: hidden !important;
    }
    .gs-invite-hero::before {
        content: ""; position: absolute; inset: 0;
        background: linear-gradient(110deg, transparent 30%, rgba(255,255,255,0.06) 50%, transparent 70%);
        background-size: 200% 100%;
        animation: gs-i-scan 7s ease-in-out infinite;
        pointer-events: none;
    }
    .gs-invite-hero h2 { font-size: 1.55rem !important; color: #f8fafc !important; margin: 0 0 10px !important; }
    .gs-invite-hero p { color: #cbd5e1 !important; font-size: 0.95rem !important; max-width: 720px; margin: 0 0 16px !important; }
    .gs-invite-link-pill { padding: 10px 18px !important; gap: 14px !important; }
    .gs-invite-link-label { font-size: 0.65rem !important; letter-spacing: 0.18em !important; font-weight: 600 !important; }
    .gs-invite-link-pill code { font-size: 0.85rem !important; }

    /* Two-column grid spacing */
    .gs-invite-grid { gap: 18px !important; }
    .gs-invite-card {
        background: rgba(11,14,20,0.45) !important;
        border: 1px solid rgba(255,255,255,0.08) !important;
        border-radius: 16px !important;
        padding: 24px !important;
        backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
    }
    .gs-invite-card h3 {
        font-size: 0.78rem !important; color: #f8fafc !important;
        letter-spacing: 0.18em !important; text-transform: uppercase !important;
        margin: 0 0 18px !important; padding-bottom: 14px !important;
        border-bottom: 1px solid rgba(255,255,255,0.06) !important;
    }

    /* Labels — beat the WP frontend / Youzify default <label> styling that
       was rendering as serif large text. */
    .gs-invite-wrap label,
    .gs-invite-wrap .gs-invite-row label,
    .gs-invite-wrap .gs-invite-card > label,
    .gs-invite-wrap .gs-invite-test > label,
    .gs-invite-wrap .gs-invite-reminder__body label {
        display: block !important;
        font-size: 0.65rem !important;
        font-weight: 700 !important;
        color: #94a3b8 !important;
        letter-spacing: 0.18em !important;
        text-transform: uppercase !important;
        margin: 0 0 8px !important;
        line-height: 1.2 !important;
    }

    /* Inputs — focus ring, consistent height */
    .gs-invite-wrap input[type="email"],
    .gs-invite-wrap input[type="text"],
    .gs-invite-wrap input[type="search"],
    .gs-invite-wrap textarea {
        background: rgba(11,14,20,0.7) !important;
        border: 1px solid rgba(255,255,255,0.12) !important;
        border-radius: 10px !important;
        padding: 11px 14px !important;
        color: #f8fafc !important;
        font-size: 0.92rem !important;
        line-height: 1.4 !important;
        transition: border-color 0.18s, box-shadow 0.18s !important;
    }
    .gs-invite-wrap input:focus, .gs-invite-wrap textarea:focus {
        outline: none !important;
        border-color: rgba(182,8,201,0.6) !important;
        box-shadow: 0 0 0 3px rgba(182,8,201,0.18) !important;
    }
    .gs-invite-wrap input[readonly] { color: #94a3b8 !important; }

    /* Help text — fixes the "Available placeholders" serif overflow */
    .gs-invite-help {
        color: #64748b !important;
        font-size: 0.78rem !important;
        font-weight: 400 !important;
        margin: 8px 0 0 !important;
        line-height: 1.5 !important;
        text-transform: none !important;
        letter-spacing: 0 !important;
    }
    .gs-invite-help code {
        background: rgba(137,194,224,0.12) !important;
        color: #89C2E0 !important;
        padding: 2px 6px !important;
        border-radius: 4px !important;
        font-size: 0.78rem !important;
        margin: 0 2px;
    }

    /* Buttons — gradient primary, lift on hover */
    .gs-invite-btn {
        padding: 10px 16px !important; border-radius: 10px !important;
        font-size: 0.72rem !important; font-weight: 700 !important;
        letter-spacing: 0.10em !important; gap: 8px !important;
        transition: all 0.2s ease !important;
        text-decoration: none !important;
    }
    .gs-invite-btn:hover:not([disabled]) {
        transform: translateY(-1px);
        box-shadow: 0 6px 20px rgba(182,8,201,0.20);
    }
    .gs-invite-btn--primary {
        background: linear-gradient(135deg, #b608c9, #cc1ee1) !important;
        border-color: rgba(255,255,255,0.14) !important;
        box-shadow: 0 8px 24px rgba(182,8,201,0.32) !important;
    }
    .gs-invite-btn--primary:hover:not([disabled]) {
        background: linear-gradient(135deg, #cc1ee1, #d957ec) !important;
        box-shadow: 0 12px 36px rgba(182,8,201,0.45) !important;
    }
    .gs-invite-link-btn {
        font-size: 0.7rem !important; font-weight: 600 !important;
        letter-spacing: 0.1em !important; text-transform: uppercase !important;
    }

    /* Test-send row */
    .gs-invite-test { margin-top: 22px !important; padding-top: 18px !important; }
    .gs-invite-test-row { gap: 10px !important; margin: 8px 0 6px !important; }

    /* Inline send block — sits inside the Recipients card under the staged
       list so the recipient flow (add → stage → send) all lives in one column. */
    .gs-invite-send-inline {
        margin-top: 18px;
        padding-top: 16px;
        border-top: 1px solid rgba(255,255,255,0.06);
        display: flex; flex-direction: column; gap: 10px;
    }
    .gs-invite-send-inline .gs-invite-status {
        margin: 0 !important;
        text-align: left;
    }
    .gs-invite-btn--full {
        width: 100%;
        justify-content: center;
        padding: 14px 18px !important;
        font-size: 0.78rem !important;
    }

    /* Sent invitations */
    .gs-invite-sent { margin-top: 32px !important; padding-top: 0 !important; border-top: 0 !important; }
    .gs-invite-sent-head h3 {
        font-size: 0.78rem !important;
        letter-spacing: 0.18em !important;
        margin: 0 0 14px !important;
    }
    .gs-invite-sent-row {
        background: rgba(11,14,20,0.45) !important;
        border: 1px solid rgba(255,255,255,0.08) !important;
        padding: 14px 18px !important;
        border-radius: 12px !important;
        transition: border-color 0.2s, transform 0.2s !important;
    }
    .gs-invite-sent-row:hover { border-color: rgba(182,8,201,0.32) !important; transform: translateY(-1px); }
    .gs-invite-sent-meta { font-size: 0.78rem !important; }

    /* TinyMCE / wp_editor — keep TinyMCE in its NATIVE light theme so toolbar
       icons render with proper contrast AND the editing surface looks like
       a real email inbox (white background, dark text). Hands off the
       internal layout: the Add Media row + Visual/Text tabs use slight
       negative-margin offsets that get clipped if we set overflow:hidden
       or a tight border on the wrap. */
    .gs-invite-wrap .wp-editor-wrap {
        margin-bottom: 14px;
    }
    /* Make the Visual mode iframe + Text mode textarea tall enough to
       comfortably read more than four lines at a time. */
    .gs-invite-wrap .mce-edit-area iframe,
    .gs-invite-wrap textarea.wp-editor-area {
        min-height: 380px !important;
    }
    /* Native MCE / Quicktags styling stays — no dark overrides. */

    /* ── Entrance animations ──────────────────────────────────────────── */
    @keyframes gs-i-rise {
        0%   { opacity: 0; transform: translateY(22px) scale(0.985); filter: blur(4px); }
        100% { opacity: 1; transform: translateY(0)    scale(1);     filter: blur(0); }
    }
    @keyframes gs-i-fade {
        from { opacity: 0; }
        to   { opacity: 1; }
    }
    @keyframes gs-i-scan {
        from { background-position: -100% 0; }
        to   { background-position: 200% 0; }
    }
    /* Per-section staggered build-in. Numeric prefix in the variable lets
       us cascade across the whole panel in one rule set. */
    .gs-invite-wrap > .gs-invite-hero      { --i: 1; opacity: 0; animation: gs-i-rise 0.7s cubic-bezier(0.16,1,0.3,1) both; animation-delay: calc(var(--i) * 80ms + 80ms); }
    .gs-invite-wrap > .gs-invite-tabs      { --i: 2; opacity: 0; animation: gs-i-rise 0.7s cubic-bezier(0.16,1,0.3,1) both; animation-delay: calc(var(--i) * 80ms + 80ms); }
    .gs-invite-wrap .gs-invite-grid        { opacity: 1; }
    .gs-invite-wrap .gs-invite-grid > .gs-invite-card:nth-child(1) { --i: 3; opacity: 0; animation: gs-i-rise 0.7s cubic-bezier(0.16,1,0.3,1) both; animation-delay: calc(var(--i) * 80ms + 80ms); }
    .gs-invite-wrap .gs-invite-grid > .gs-invite-card:nth-child(2) { --i: 5; opacity: 0; animation: gs-i-rise 0.7s cubic-bezier(0.16,1,0.3,1) both; animation-delay: calc(var(--i) * 80ms + 80ms); }
    .gs-invite-wrap .gs-invite-sent        { --i: 7; opacity: 0; animation: gs-i-rise 0.7s cubic-bezier(0.16,1,0.3,1) both; animation-delay: calc(var(--i) * 80ms + 80ms); }
    /* Send Invites button is now inside the Recipients card; cascade it to
       fade in last among that card's children. */
    .gs-invite-card .gs-invite-send-inline { opacity: 0; animation: gs-i-rise 0.55s cubic-bezier(0.16,1,0.3,1) both; animation-delay: 600ms; }

    /* Inside the recipients card, stagger child rows */
    .gs-invite-card .gs-invite-row     { opacity: 0; animation: gs-i-rise 0.55s cubic-bezier(0.16,1,0.3,1) both; animation-delay: 360ms; }
    .gs-invite-card .gs-invite-actions { opacity: 0; animation: gs-i-rise 0.55s cubic-bezier(0.16,1,0.3,1) both; animation-delay: 440ms; }
    .gs-invite-card .gs-invite-list    { opacity: 0; animation: gs-i-rise 0.55s cubic-bezier(0.16,1,0.3,1) both; animation-delay: 520ms; }

    /* Inside the email-template card, stagger sub-blocks */
    .gs-invite-card > label,
    .gs-invite-card .gs-invite-help,
    .gs-invite-card input[type="text"],
    .gs-invite-card .wp-editor-wrap,
    .gs-invite-card .gs-invite-tpl-actions,
    .gs-invite-card .gs-invite-test {
        opacity: 0;
        animation: gs-i-rise 0.55s cubic-bezier(0.16,1,0.3,1) both;
    }
    .gs-invite-card .gs-invite-help                   { animation-delay: 540ms; }
    .gs-invite-card > label:nth-of-type(1)            { animation-delay: 580ms; }
    .gs-invite-card input[type="text"][data-gs-subject]{ animation-delay: 620ms; }
    .gs-invite-card .wp-editor-wrap                   { animation-delay: 680ms; }
    .gs-invite-card .gs-invite-tpl-actions            { animation-delay: 760ms; }
    .gs-invite-card .gs-invite-test                   { animation-delay: 820ms; }

    /* Sent-list rows fade in after the section header */
    .gs-invite-sent-row { opacity: 0; animation: gs-i-rise 0.45s ease-out both; }
    .gs-invite-sent-row:nth-child(1){ animation-delay: 80ms; }
    .gs-invite-sent-row:nth-child(2){ animation-delay: 140ms; }
    .gs-invite-sent-row:nth-child(3){ animation-delay: 200ms; }
    .gs-invite-sent-row:nth-child(4){ animation-delay: 260ms; }
    .gs-invite-sent-row:nth-child(n+5){ animation-delay: 320ms; }

    @media (prefers-reduced-motion: reduce) {
        .gs-invite-wrap *, .gs-invite-wrap { animation-duration: 0.01ms !important; animation-delay: 0ms !important; }
    }
    </style>

    <style>
    /* ═══ Invite studio — glass restyle (one-screen email composer) ═══════════════════════════════ */
    .gs-invite-wrap { --gi-line: rgba(255,255,255,.12); --gi-glass: rgba(255,255,255,.055); --gi-glass-hi: rgba(255,255,255,.1);
        --gi-mag: #b608c9; --gi-blue: #6ec1e4; --gi-ok: #34d399; --gi-bad: #f87171; }
    .gs-invite-wrap.is-embedded { padding: 0; }
    .gs-invite-soon-pill { display: inline-block; margin-left: 6px; padding: 3px 9px; border-radius: 999px; vertical-align: middle; font: 800 .6rem/1.2 Inter, system-ui, sans-serif; letter-spacing: .1em; text-transform: uppercase; color: #fff; background: linear-gradient(135deg, #b608c9, #3b82f6); }
    .gs-invite-soon { text-align: center; }
    .gs-invite-soon .gs-invite-soon-pill { margin: 0 0 10px; }
    .gs-invite-wrap.is-embedded .gs-invite-hero, .gs-invite-wrap.is-embedded .gs-invite-tabs { display: none !important; }

    .gs-invite-wrap .gs-invite-hero { background: radial-gradient(700px 240px at 0% 0%, rgba(182,8,201,.28), transparent 60%), radial-gradient(600px 260px at 100% 100%, rgba(110,193,228,.2), transparent 60%), var(--gi-glass);
        border: 1px solid var(--gi-line); border-radius: 22px; backdrop-filter: blur(22px) saturate(160%); -webkit-backdrop-filter: blur(22px) saturate(160%);
        box-shadow: 0 18px 50px rgba(0,0,0,.28), inset 0 1px 0 rgba(255,255,255,.14); }
    .gs-invite-wrap .gs-invite-tabs { background: var(--gi-glass); border: 1px solid var(--gi-line); border-radius: 999px; padding: 5px; backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px); }
    .gs-invite-wrap .gs-invite-tab { border-radius: 999px; }
    .gs-invite-wrap .gs-invite-tab.is-active { background: linear-gradient(135deg, rgba(182,8,201,.55), rgba(110,193,228,.4)); border-color: transparent; color: #fff; box-shadow: 0 8px 22px rgba(182,8,201,.28); }

    .gs-invite-compose { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 6fr); gap: 18px; align-items: start; }
    @media (max-width: 980px) { .gs-invite-compose { grid-template-columns: 1fr; } }
    .gs-invite-wrap .gs-invite-card { background: linear-gradient(160deg, rgba(255,255,255,.09), rgba(255,255,255,.03)); border: 1px solid var(--gi-line); border-radius: 22px; padding: 22px;
        backdrop-filter: blur(24px) saturate(160%); -webkit-backdrop-filter: blur(24px) saturate(160%); box-shadow: 0 16px 44px rgba(0,0,0,.3), inset 0 1px 0 rgba(255,255,255,.14); opacity: 1; animation: none; }
    .gs-invite-wrap .gs-invite-card > *, .gs-invite-wrap .gs-invite-card .wp-editor-wrap { opacity: 1 !important; animation: none !important; }
    .gs-invite-step { display: flex; gap: 14px; align-items: flex-start; margin-bottom: 18px; }
    .gs-invite-step h3 { margin: 0 0 4px !important; font-size: 1.05rem !important; letter-spacing: 0 !important; text-transform: none !important; color: #fff !important; }
    .gs-invite-step p { margin: 0; color: #a7b4c9; font-size: .84rem; line-height: 1.5; }
    .gs-invite-step__n { flex: 0 0 auto; width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center; font-weight: 800; color: #fff;
        background: linear-gradient(135deg, var(--gi-mag), var(--gi-blue)); box-shadow: 0 8px 20px rgba(182,8,201,.4); }

    .gs-invite-entry { display: grid; grid-template-columns: minmax(0, 1fr) 150px auto; gap: 8px; margin-bottom: 14px; }
    @media (max-width: 640px) { .gs-invite-entry { grid-template-columns: 1fr 1fr; } .gs-invite-entry [data-gs-email] { grid-column: 1 / -1; } }
    .gs-invite-wrap .gs-invite-card input[type="text"], .gs-invite-wrap .gs-invite-card input[type="email"] { background: rgba(8,11,20,.55); border: 1px solid var(--gi-line); border-radius: 14px; padding: 13px 15px; font-size: .92rem; color: #f8fafc; transition: border-color .2s, box-shadow .2s, background .2s; }
    .gs-invite-wrap .gs-invite-card input:focus, .gs-invite-wrap .gs-invite-card textarea:focus { outline: none; background: rgba(8,11,20,.75); border-color: rgba(182,8,201,.65); box-shadow: 0 0 0 4px rgba(182,8,201,.18); }
    .gs-invite-wrap .gs-invite-card > label { margin-top: 14px; }

    .gs-invite-wrap .gs-invite-btn { border-radius: 14px; padding: 11px 18px; font-size: .84rem; border: 1px solid var(--gi-line); background: var(--gi-glass); transition: transform .16s, box-shadow .2s, background .2s; }
    .gs-invite-wrap .gs-invite-btn:hover:not([disabled]) { transform: translateY(-1px); background: var(--gi-glass-hi); border-color: rgba(182,8,201,.5); }
    .gs-invite-wrap .gs-invite-btn--primary { background: linear-gradient(135deg, var(--gi-mag), #7a6cf0 60%, var(--gi-blue)); border-color: transparent; box-shadow: 0 10px 26px rgba(182,8,201,.35); }
    .gs-invite-wrap .gs-invite-btn--primary:hover:not([disabled]) { background: linear-gradient(135deg, #cc1ee1, #8a7cff 60%, #7fd0f0); box-shadow: 0 14px 32px rgba(182,8,201,.5); }

    .gs-invite-import { margin: 4px 0 16px; padding: 14px; border: 1px dashed rgba(255,255,255,.22); border-radius: 18px; background: rgba(255,255,255,.03); }
    .gs-invite-import__lbl { display: block; margin-bottom: 10px; font-size: .7rem; letter-spacing: .14em; text-transform: uppercase; color: #94a3b8; }
    .gs-invite-import__tiles { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
    @media (max-width: 520px) { .gs-invite-import__tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .gs-invite-wrap .gs-invite-card label.gs-invite-tile { display: flex !important; flex-direction: column !important; align-items: center !important; justify-content: center !important; gap: 6px; margin: 0 !important; padding: 12px 6px !important; text-transform: none !important; letter-spacing: 0 !important; font-size: .78rem; font-weight: 600; color: #e2e8f0 !important; text-align: center; }
    .gs-invite-wrap .gs-invite-tile .gs-invite-tile__t { color: #e2e8f0 !important; }
    .gs-invite-wrap .gs-invite-tile__t { text-transform: none; letter-spacing: 0; font-size: .78rem; font-weight: 600; line-height: 1.2; }
    .gs-invite-wrap .gs-invite-step h3 { border: 0 !important; padding: 0 !important; }
    .gs-invite-tile { all: unset; box-sizing: border-box; cursor: pointer; display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 12px 6px; border-radius: 14px; text-align: center;
        background: var(--gi-glass); border: 1px solid var(--gi-line); color: #e2e8f0; font-size: .78rem; font-weight: 600; transition: transform .16s, background .2s, border-color .2s, box-shadow .2s; }
    .gs-invite-tile:hover { transform: translateY(-2px); background: var(--gi-glass-hi); border-color: rgba(110,193,228,.55); box-shadow: 0 10px 24px rgba(0,0,0,.3); }
    .gs-invite-tile__ico--logo { background: #fff !important; box-shadow: 0 4px 12px rgba(0,0,0,.35); }
    .gs-invite-tile__ico { width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center; font-size: 1rem; font-weight: 800; background: rgba(110,193,228,.16); color: #bfe6f7; }

    .gs-invite-wrap .gs-invite-list { background: rgba(8,11,20,.4); border: 1px solid var(--gi-line); border-radius: 18px; overflow: hidden; }
    .gs-invite-count { display: inline-grid; place-items: center; min-width: 22px; height: 22px; padding: 0 7px; margin-left: 6px; border-radius: 999px; background: linear-gradient(135deg, var(--gi-mag), var(--gi-blue)); color: #fff; font-size: .72rem; }
    .gs-invite-wrap .gs-invite-list-body { display: flex; flex-wrap: wrap; gap: 6px; padding: 10px; max-height: 190px; }
    .gs-invite-wrap .gs-invite-empty { flex: 1 1 100%; }
    .gs-invite-wrap .gs-invite-row-item { gap: 8px; padding: 5px 6px 5px 12px; border-radius: 999px; background: var(--gi-glass-hi); border: 1px solid var(--gi-line); max-width: 100%; animation: gs-i-rise .25s ease-out both; }
    .gs-invite-wrap .gs-invite-row-item .gs-invite-row-meta { flex-direction: row; align-items: baseline; gap: 6px; min-width: 0; }
    .gs-invite-wrap .gs-invite-row-item .gs-invite-row-meta strong { font-size: .8rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .gs-invite-wrap .gs-invite-row-item .gs-invite-row-meta span { font-size: .72rem; }
    .gs-invite-wrap .gs-invite-row-item .gs-invite-row-remove { width: 22px; height: 22px; border-radius: 50%; display: grid; place-items: center; font-size: 1rem; color: #fca5a5; }
    .gs-invite-wrap .gs-invite-row-item .gs-invite-row-remove:hover { background: rgba(248,113,113,.2); }

    .gs-invite-wrap .gs-invite-msg .wp-editor-wrap { border-radius: 16px; overflow: hidden; }
    .gs-invite-wrap .gs-invite-msg .wp-switch-editor { border-radius: 10px 10px 0 0; }
    .gs-invite-wrap .gs-invite-tpl-actions { margin-top: 14px; }

    .gs-invite-sendbar { position: sticky; bottom: 0; z-index: 5; display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-top: 18px; padding: 14px 18px;
        background: linear-gradient(160deg, rgba(20,24,42,.82), rgba(12,15,28,.82)); border: 1px solid var(--gi-line); border-radius: 22px;
        backdrop-filter: blur(24px) saturate(170%); -webkit-backdrop-filter: blur(24px) saturate(170%); box-shadow: 0 -10px 40px rgba(0,0,0,.35), inset 0 1px 0 rgba(255,255,255,.14); }
    .gs-invite-sendbar__info { flex: 1; min-width: 0; }
    .gs-invite-wrap .gs-invite-status { min-height: 1.2em; font-size: .88rem; }
    .gs-invite-progress { height: 6px; margin-top: 8px; border-radius: 999px; background: rgba(255,255,255,.1); overflow: hidden; }
    .gs-invite-progress[hidden] { display: none; }
    .gs-invite-progress span { display: block; height: 100%; width: 0; border-radius: inherit; background: linear-gradient(90deg, var(--gi-mag), var(--gi-blue)); transition: width .3s ease; }
    .gs-invite-wrap .gs-invite-btn--send { padding: 15px 30px; font-size: .95rem; font-weight: 800; letter-spacing: .02em; white-space: nowrap; }
    .gs-invite-wrap .gs-invite-btn--send[disabled] { opacity: .4; box-shadow: none; }
    @media (max-width: 560px) { .gs-invite-sendbar { flex-direction: column; align-items: stretch; } }

    /* Sent invitations — glass rows */
    .gs-invite-wrap .gs-invite-sent { border-top: 0; margin-top: 0; padding-top: 0; }
    .gs-invite-wrap .gs-invite-sent-row { background: var(--gi-glass); border: 1px solid var(--gi-line); border-radius: 16px; backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px); }
    </style>

    <script>
    (function () {
        var WRAP_ID = <?php echo wp_json_encode( $wrap_id ); ?>;
        function init () {
        // Resolve the wrap by its unique ID so we always find OUR instance,
        // regardless of where the parser ended up putting this <script> tag.
        var wrap = document.getElementById( WRAP_ID );
        if ( ! wrap ) {
            console.warn('[gs-invite] wrap not found:', WRAP_ID);
            return;
        }

        var REST_ROOT  = wrap.getAttribute('data-rest-root');
        var REST_NONCE = wrap.getAttribute('data-rest-nonce');
        var senderName  = wrap.getAttribute('data-sender-name');
        var senderEmail = wrap.getAttribute('data-sender-email');

        var emailInput  = wrap.querySelector('[data-gs-email]');
        var nameInput   = wrap.querySelector('[data-gs-name]');
        var addBtn      = wrap.querySelector('[data-gs-add-email]');
        var csvInput    = wrap.querySelector('[data-gs-csv]');
        var clearBtn    = wrap.querySelector('[data-gs-clear]');
        var listBody    = wrap.querySelector('[data-gs-list-body]');
        var subjectInput= wrap.querySelector('[data-gs-subject]');
        var tplSaveBtn  = wrap.querySelector('[data-gs-tpl-save]');
        var tplResetBtn = wrap.querySelector('[data-gs-tpl-reset]');
        var sendBtn     = wrap.querySelector('[data-gs-send]');
        var statusEl    = wrap.querySelector('[data-gs-status]');
        var sentBody    = wrap.querySelector('[data-gs-sent-body]');
        var sentRefresh = wrap.querySelector('[data-gs-sent-refresh]');
        var testEmail   = wrap.querySelector('[data-gs-test-email]');
        var testSendBtn = wrap.querySelector('[data-gs-test-send]');

        var EDITOR_ID   = wrap.getAttribute('data-editor-id');
        // Body lives in TinyMCE in Visual mode and the textarea in Text mode.
        // tinymce.get(id) returns null in Text mode; the textarea always has
        // the latest value when in Text mode. Combine both reads.
        function getBody () {
            var ed = window.tinymce && tinymce.get( EDITOR_ID );
            if ( ed && ! ed.isHidden() ) { return ed.getContent(); }
            var ta = document.getElementById( EDITOR_ID );
            return ta ? ta.value : '';
        }
        function setBody ( html ) {
            var ed = window.tinymce && tinymce.get( EDITOR_ID );
            if ( ed ) { ed.setContent( html || '' ); }
            var ta = document.getElementById( EDITOR_ID );
            if ( ta ) { ta.value = html || ''; }
        }

        var staged = []; // { email, name }
        if ( sendBtn ) sendBtn.disabled = true;

        function setStatus( msg, type ) {
            statusEl.textContent = msg || '';
            statusEl.classList.remove('is-error','is-success');
            if ( type ) statusEl.classList.add('is-' + type);
        }

        function isValidEmail( e ) {
            return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( String(e || '').trim() );
        }

        var countEl     = wrap.querySelector('[data-gs-count]');
        var progressEl  = wrap.querySelector('[data-gs-progress]');
        function syncSendState() {
            if ( countEl ) countEl.textContent = staged.length;
            if ( sendBtn ) {
                sendBtn.disabled = ! staged.length;
                sendBtn.textContent = staged.length ? 'Send ' + staged.length + ' invite' + ( staged.length === 1 ? '' : 's' ) : 'Send invites';
            }
        }
        function setProgress( done, total ) {
            if ( ! progressEl ) return;
            progressEl.hidden = ! total;
            var bar = progressEl.firstElementChild;
            if ( bar ) bar.style.width = ( total ? Math.round( done / total * 100 ) : 0 ) + '%';
        }

        function renderList() {
            syncSendState();
            if ( ! staged.length ) {
                listBody.innerHTML = '<p class="gs-invite-empty">Add emails or upload a CSV to stage recipients.</p>';
                return;
            }
            listBody.innerHTML = '';
            staged.forEach(function ( row, idx ) {
                var item = document.createElement('div');
                item.className = 'gs-invite-row-item';
                item.innerHTML =
                    '<div class="gs-invite-row-meta">'
                    + '<strong></strong>'
                    + '<span></span>'
                    + '</div>'
                    + '<button type="button" class="gs-invite-row-remove" aria-label="Remove">&times;</button>';
                item.querySelector('strong').textContent = row.email;
                item.querySelector('span').textContent = row.name || '';
                item.querySelector('.gs-invite-row-remove').addEventListener('click', function () {
                    staged.splice( idx, 1 );
                    renderList();
                });
                listBody.appendChild( item );
            });
        }

        function addEmail( email, name, quiet ) {
            email = String(email || '').trim().toLowerCase();
            name  = String(name  || '').trim();
            if ( ! isValidEmail( email ) ) return false;
            if ( staged.some(function(r){ return r.email === email; }) ) return false;
            staged.push({ email: email, name: name });
            if ( ! quiet ) renderList();
            return true;
        }

        // One box for one person or a whole list: "a@x.com, Sam Lee <sam@x.com>\nb@y.com c@z.com".
        function parseEntries( text ) {
            var out = [];
            String( text || '' ).split(/[\n\r,;]+/).forEach(function ( piece ) {
                piece = piece.trim();
                if ( ! piece ) return;
                var found = ( piece.match(/[^\s<>"'(),;:]+@[^\s<>"'(),;:]+\.[^\s<>"'(),;:]+/g) || [] ).map(function ( e ) { return e.replace(/[.\-_]+$/, ''); });
                if ( found.length === 1 ) {
                    out.push({ email: found[0], name: piece.replace( found[0], '' ).replace(/[<>"'()]/g, '').trim() });
                } else {
                    found.forEach(function ( e ) { out.push({ email: e, name: '' }); });
                }
            });
            return out;
        }
        function addMany( text, fallbackName ) {
            var items = parseEntries( text ), added = 0, dup = 0;
            if ( items.length === 1 && ! items[0].name && fallbackName ) items[0].name = fallbackName;
            items.forEach(function ( it ) { if ( addEmail( it.email, it.name, true ) ) added++; else dup++; });
            renderList();
            return { found: items.length, added: added, dup: dup };
        }
        function reportAdded( r ) {
            if ( ! r.found ) { setStatus( 'Enter a valid email address.', 'error' ); return; }
            if ( ! r.added ) { setStatus( 'Already in your list.', 'error' ); return; }
            setStatus( 'Added ' + r.added + ( r.dup ? ' · ' + r.dup + ' already in the list' : '' ) + '.', 'success' );
        }

        addBtn.addEventListener('click', function () {
            var r = addMany( emailInput.value, nameInput.value );
            reportAdded( r );
            if ( r.added ) { emailInput.value = ''; nameInput.value = ''; }
            emailInput.focus();
        });
        emailInput.addEventListener('keydown', function ( e ) {
            if ( e.key === 'Enter' ) { e.preventDefault(); addBtn.click(); }
        });
        emailInput.addEventListener('paste', function ( e ) {
            var t = ( e.clipboardData || window.clipboardData ).getData('text') || '';
            if ( ( t.match(/@/g) || [] ).length > 1 || /[\n\r]/.test( t.trim() ) ) {
                e.preventDefault();
                reportAdded( addMany( t, '' ) );
            }
        });

        clearBtn.addEventListener('click', function () {
            staged = [];
            renderList();
            setStatus( '' );
        });

        // CSV import (2026-11-12) — reads contact exports from Outlook (classic + new/Outlook.com),
        // Gmail / Google Contacts, LinkedIn, Apple (via spreadsheet), or any sheet with an email column.
        // Real CSV parsing (quoted fields, commas/newlines inside quotes, ; or tab separators, BOM),
        // finds the header row even after preamble lines, joins First + Last names, and reads every
        // email column (E-mail 2 / E-mail 3 …). Contacts open in the same picker as Google / Outlook.
        function gsParseCsv( text ) {
            text = String( text || '' ).replace( /^﻿/, '' );
            var firstLine = text.split( /\r?\n/, 1 )[0] || '';
            var count = function ( ch ) { return firstLine.split( ch ).length - 1; };
            var sep = ',';
            if ( count( ';' ) > count( sep ) ) sep = ';';
            if ( count( '\t' ) > count( sep ) ) sep = '\t';
            var rows = [], row = [], cell = '', q = false, i, c;
            for ( i = 0; i < text.length; i++ ) {
                c = text.charAt( i );
                if ( q ) {
                    if ( c === '"' ) {
                        if ( text.charAt( i + 1 ) === '"' ) { cell += '"'; i++; }
                        else q = false;
                    } else cell += c;
                } else if ( c === '"' ) q = true;
                else if ( c === sep ) { row.push( cell ); cell = ''; }
                else if ( c === '\n' || c === '\r' ) {
                    if ( c === '\r' && text.charAt( i + 1 ) === '\n' ) i++;
                    row.push( cell ); rows.push( row ); row = []; cell = '';
                } else cell += c;
            }
            if ( cell !== '' || row.length ) { row.push( cell ); rows.push( row ); }
            return rows.map(function ( r ) { return r.map(function ( x ) { return String( x ).trim(); }); })
                       .filter(function ( r ) { return r.some(function ( x ) { return x !== ''; }); });
        }

        function gsCsvContacts( rows ) {
            var norm = function ( h ) { return String( h || '' ).toLowerCase().replace( /[^a-z0-9]+/g, ' ' ).trim(); };
            // Header row = first of the first 10 rows with an email-ish column title.
            var hi = -1;
            for ( var r = 0; r < Math.min( rows.length, 10 ); r++ ) {
                if ( rows[ r ].some(function ( h ) { var n = norm( h ); return /\be ?mail\b/.test( n ) && ! /@/.test( h ); }) ) { hi = r; break; }
            }
            var out = [];
            if ( hi === -1 ) {
                // No header: every cell that looks like an email; a non-email cell next to it is the name.
                rows.forEach(function ( cells ) {
                    var name = '';
                    cells.forEach(function ( x ) { if ( ! name && x && x.indexOf( '@' ) === -1 && ! /^\d/.test( x ) ) name = x; });
                    cells.forEach(function ( x ) { if ( isValidEmail( x.toLowerCase() ) ) out.push({ email: x, name: name }); });
                });
                return out;
            }
            var H = rows[ hi ].map( norm );
            var emailCols = [], first = -1, last = -1, middle = -1, full = -1, display = -1;
            H.forEach(function ( h, k ) {
                if ( /\be ?mail\b/.test( h ) && ! /\b(type|display name|label|kind)\b/.test( h ) ) emailCols.push( k );
                else if ( h === 'first name' || h === 'given name' || h === 'firstname' ) first = k;
                else if ( h === 'last name' || h === 'family name' || h === 'surname' || h === 'lastname' ) last = k;
                else if ( h === 'middle name' || h === 'additional name' ) middle = k;
                else if ( h === 'name' || h === 'full name' ) full = k;
                else if ( h === 'display name' || h === 'e mail display name' ) display = k;
            });
            rows.slice( hi + 1 ).forEach(function ( cells ) {
                var at = function ( k ) { return k > -1 && cells[ k ] ? cells[ k ] : ''; };
                var name = at( full ) || [ at( first ), at( middle ), at( last ) ].filter( Boolean ).join( ' ' ) || at( display );
                var seen = {};
                emailCols.forEach(function ( k ) {
                    // A cell can hold several addresses ("a@x.com ::: b@y.com" in Google exports).
                    ( at( k ).match( /[^\s<>"'(),;:]+@[^\s<>"'(),;:]+\.[^\s<>"'(),;:]+/g ) || [] ).forEach(function ( e ) {
                        e = e.toLowerCase();
                        if ( seen[ e ] || ! isValidEmail( e ) ) return;
                        seen[ e ] = 1;
                        out.push({ email: e, name: name });
                    });
                });
            });
            return out;
        }

        csvInput.addEventListener('change', function () {
            var file = csvInput.files && csvInput.files[0];
            if ( ! file ) return;
            var fname = file.name.toLowerCase();
            if ( /\.(xlsx|xls|numbers)$/.test( fname ) ) {
                setStatus( 'Please save the spreadsheet as CSV (File → Save As / Export → CSV) and upload that.', 'error' );
                csvInput.value = '';
                return;
            }
            var reader = new FileReader();
            reader.onload = function ( ev ) {
                csvInput.value = '';
                var rows = gsParseCsv( ev.target.result );
                if ( ! rows.length ) { setStatus( 'That CSV file is empty.', 'error' ); return; }
                var contacts = gsCsvContacts( rows );
                if ( ! contacts.length ) { setStatus( 'No email addresses found in that file.', 'error' ); return; }
                if ( contacts.length === 1 ) {
                    var ok = addEmail( contacts[0].email, contacts[0].name );
                    setStatus( ok ? 'Imported 1 contact from CSV.' : 'Already in your list.', ok ? 'success' : 'error' );
                    return;
                }
                setStatus( '' );
                openContactPicker( 'imported', contacts );
            };
            reader.onerror = function () { setStatus( 'Could not read that file.', 'error' ); csvInput.value = ''; };
            reader.readAsText( file );
        });

        if ( tplSaveBtn ) tplSaveBtn.addEventListener('click', function () {
            setStatus( 'Saving template…' );
            fetch( REST_ROOT + '/template', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                body: JSON.stringify({ subject: subjectInput.value, body: getBody() })
            }).then(function(r){ return r.json(); }).then(function(d){
                if ( d && d.ok ) setStatus( 'Template saved.', 'success' );
                else setStatus( ( d && d.message ) || 'Save failed.', 'error' );
            }).catch(function(){ setStatus( 'Network error.', 'error' ); });
        });

        if ( tplResetBtn ) tplResetBtn.addEventListener('click', function () {
            setStatus( 'Resetting…' );
            fetch( REST_ROOT + '/template?reset=1', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                body: JSON.stringify({ reset: true })
            }).then(function(r){ return r.json(); }).then(function(d){
                if ( d && d.ok ) {
                    subjectInput.value = d.subject || '';
                    setBody( d.body || '' );
                    setStatus( 'Reset to default.', 'success' );
                } else {
                    setStatus( 'Reset failed.', 'error' );
                }
            }).catch(function(){ setStatus( 'Network error.', 'error' ); });
        });

        // Sent in batches of 20 so a long list never times out, with a live progress bar.
        sendBtn.addEventListener('click', function () {
            if ( ! staged.length ) { setStatus( 'No recipients staged.', 'error' ); return; }
            var queue = staged.slice(), total = queue.length, done = 0, sent = 0, failed = [], skipped = [];
            var subject = subjectInput.value, body = getBody();
            sendBtn.disabled = true;
            setStatus( 'Sending ' + total + ' invite' + ( total === 1 ? '' : 's' ) + '…' );
            setProgress( 0, total );
            function next() {
                if ( ! queue.length ) return finish();
                var chunk = queue.splice( 0, 20 );
                return fetch( REST_ROOT + '/send', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ recipients: chunk, subject: subject, body: body })
                }).then(function ( r ) { return r.json(); }).then(function ( d ) {
                    if ( d && d.ok ) {
                        sent += d.sent || 0;
                        failed = failed.concat( d.failed || [] );
                        skipped = skipped.concat( d.skipped || [] );
                    } else {
                        failed = failed.concat( chunk.map(function ( c ) { return c.email; }) );
                    }
                }).catch(function () {
                    failed = failed.concat( chunk.map(function ( c ) { return c.email; }) );
                }).then(function () {
                    done += chunk.length;
                    setProgress( done, total );
                    setStatus( 'Sending… ' + done + ' of ' + total );
                    return next();
                });
            }
            function finish() {
                var done_emails = {};
                failed.forEach(function ( e ) { done_emails[ e ] = 1; });
                staged = staged.filter(function ( r ) { return done_emails[ r.email ]; });
                renderList();
                var msg = 'Sent ' + sent + ' invite' + ( sent === 1 ? '' : 's' ) + '.';
                if ( skipped.length ) msg += ' ' + skipped.length + ' already on gend.me (skipped).';
                if ( failed.length ) msg += ' Could not send to: ' + failed.join(', ');
                setStatus( msg, failed.length || ! sent ? 'error' : 'success' );
                setTimeout(function () { setProgress( 0, 0 ); }, 1500 );
                if ( sent && typeof refreshSent === 'function' ) { try { refreshSent(); } catch ( e ) {} }
            }
            next();
        });

        // ── OAuth contacts (Google / Microsoft) ─────────────────────────
        // Click → POST to /auth-url to get the provider's authorize URL →
        // open it in a popup → wait for the callback page to postMessage
        // success → fetch contacts → stage them.
        function openOAuthPopup ( url, name ) {
            var w = 520, h = 640;
            var left = (window.screen.width  - w) / 2;
            var top  = (window.screen.height - h) / 2;
            return window.open(
                url,
                name || 'gs-invite-oauth',
                'width=' + w + ',height=' + h + ',left=' + left + ',top=' + top + ',resizable=yes,scrollbars=yes'
            );
        }

        function fetchProviderContacts ( provider ) {
            setStatus( 'Loading ' + provider + ' contacts…' );
            return fetch( REST_ROOT + '/oauth/contacts?provider=' + encodeURIComponent( provider ), {
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': REST_NONCE }
            }).then(function(r){ return r.json(); }).then(function(d){
                if ( ! d || d.code ) {
                    setStatus( ( d && d.message ) || 'Could not load contacts.', 'error' );
                    return;
                }
                var contacts = d.contacts || [];
                if ( ! contacts.length ) {
                    setStatus( 'No contacts found in your ' + provider + ' account.', 'error' );
                    return;
                }
                openContactPicker( provider, contacts );
            }).catch(function(){ setStatus( 'Network error fetching contacts.', 'error' ); });
        }

        // Renders a modal that lets the user pick which contacts to stage.
        // Lazy-initialized — built once on first use, then reused.
        var pickerEl = null;
        function ensurePicker () {
            if ( pickerEl ) return pickerEl;
            pickerEl = document.createElement('div');
            pickerEl.className = 'gs-invite-picker';
            pickerEl.innerHTML =
                '<div class="gs-invite-picker__backdrop" data-pk-close></div>' +
                '<div class="gs-invite-picker__modal" role="dialog" aria-modal="true" aria-labelledby="gs-pk-title">'
                + '<div class="gs-invite-picker__head">'
                +   '<h3 id="gs-pk-title">Select contacts to invite</h3>'
                +   '<button type="button" class="gs-invite-picker__x" data-pk-close aria-label="Close">&times;</button>'
                + '</div>'
                + '<div class="gs-invite-picker__toolbar">'
                +   '<input type="search" class="gs-invite-picker__search" data-pk-search placeholder="Search by name or email…" />'
                +   '<div class="gs-invite-picker__bulk">'
                +     '<button type="button" data-pk-all class="gs-invite-link-btn">Select all</button>'
                +     '<button type="button" data-pk-none class="gs-invite-link-btn">None</button>'
                +     '<span class="gs-invite-picker__count" data-pk-count></span>'
                +   '</div>'
                + '</div>'
                + '<div class="gs-invite-picker__list" data-pk-list></div>'
                + '<div class="gs-invite-picker__footer">'
                +   '<button type="button" class="gs-invite-btn gs-invite-btn--ghost" data-pk-close>Cancel</button>'
                +   '<button type="button" class="gs-invite-btn gs-invite-btn--primary" data-pk-add>Add Selected</button>'
                + '</div>'
                + '</div>';
            document.body.appendChild( pickerEl );

            // Close handlers (backdrop click, X button, Cancel)
            pickerEl.querySelectorAll('[data-pk-close]').forEach(function ( el ) {
                el.addEventListener('click', function () { pickerEl.classList.remove('is-open'); });
            });
            return pickerEl;
        }

        function openContactPicker ( provider, contacts ) {
            var p = ensurePicker();
            var listEl   = p.querySelector('[data-pk-list]');
            var searchEl = p.querySelector('[data-pk-search]');
            var countEl  = p.querySelector('[data-pk-count]');
            var titleEl  = p.querySelector('#gs-pk-title');
            var addBtn   = p.querySelector('[data-pk-add]');
            var allBtn   = p.querySelector('[data-pk-all]');
            var noneBtn  = p.querySelector('[data-pk-none]');

            titleEl.textContent = 'Select ' + provider + ' contacts to invite';

            // De-dupe by email, sort by name (then email).
            var seen = {};
            var rows = [];
            contacts.forEach(function ( c ) {
                var key = String( c.email || '' ).toLowerCase().trim();
                if ( ! key || seen[ key ] ) return;
                seen[ key ] = true;
                rows.push({ email: key, name: String( c.name || '' ).trim() });
            });
            rows.sort(function ( a, b ) {
                var an = ( a.name || a.email ).toLowerCase();
                var bn = ( b.name || b.email ).toLowerCase();
                return an < bn ? -1 : an > bn ? 1 : 0;
            });

            // Render rows
            listEl.innerHTML = '';
            rows.forEach(function ( r, idx ) {
                var row = document.createElement('label');
                row.className = 'gs-invite-picker__row';
                row.innerHTML =
                    '<input type="checkbox" data-pk-row="' + idx + '" />' +
                    '<span class="gs-invite-picker__row-name"></span>' +
                    '<span class="gs-invite-picker__row-email"></span>';
                row.querySelector('.gs-invite-picker__row-name').textContent  = r.name || r.email;
                row.querySelector('.gs-invite-picker__row-email').textContent = r.name ? r.email : '';
                row.dataset.search = ( r.name + ' ' + r.email ).toLowerCase();
                listEl.appendChild( row );
            });

            function updateCount () {
                var sel = listEl.querySelectorAll('input[type="checkbox"]:checked').length;
                countEl.textContent = sel + ' of ' + rows.length + ' selected';
            }

            // Toolbar wiring (rebound each open since we replace contents)
            searchEl.value = '';
            searchEl.oninput = function () {
                var q = searchEl.value.toLowerCase().trim();
                listEl.querySelectorAll('.gs-invite-picker__row').forEach(function ( el ) {
                    el.style.display = ( ! q || el.dataset.search.indexOf( q ) !== -1 ) ? '' : 'none';
                });
            };
            allBtn.onclick = function () {
                listEl.querySelectorAll('.gs-invite-picker__row').forEach(function ( el ) {
                    if ( el.style.display === 'none' ) return;
                    el.querySelector('input[type="checkbox"]').checked = true;
                });
                updateCount();
            };
            noneBtn.onclick = function () {
                listEl.querySelectorAll('input[type="checkbox"]').forEach(function ( c ) { c.checked = false; });
                updateCount();
            };
            listEl.onchange = updateCount;
            addBtn.onclick = function () {
                var added = 0;
                listEl.querySelectorAll('input[type="checkbox"]:checked').forEach(function ( c ) {
                    var idx = parseInt( c.getAttribute('data-pk-row'), 10 );
                    var r = rows[ idx ];
                    if ( r && addEmail( r.email, r.name ) ) added++;
                });
                p.classList.remove('is-open');
                setStatus( 'Added ' + added + ' contact' + ( added === 1 ? '' : 's' ) + ' from ' + provider + '.', added ? 'success' : 'error' );
            };

            updateCount();
            p.classList.add('is-open');
            setStatus( '' );
        }

        // Single message listener — provider callback page postMessages us
        // back when auth completes (success or failure).
        var pendingProvider = null;
        window.addEventListener('message', function ( ev ) {
            if ( ev.origin !== window.location.origin ) return;
            var data = ev.data;
            if ( ! data || data.gs_invite_oauth !== true ) return;
            if ( data.success ) {
                fetchProviderContacts( data.provider || pendingProvider );
            } else {
                setStatus( data.message || 'OAuth connection failed.', 'error' );
            }
            pendingProvider = null;
        });

        wrap.querySelectorAll('[data-gs-oauth]').forEach(function ( btn ) {
            btn.addEventListener('click', function () {
                var provider = btn.getAttribute('data-gs-oauth');
                pendingProvider = provider;
                setStatus( 'Opening ' + provider + ' authorization…' );

                // CRITICAL: open the popup SYNCHRONOUSLY in this click handler
                // so the user-gesture token is captured. Browsers (Safari,
                // Firefox, recent Chrome) silently block window.open() calls
                // made later from inside fetch().then() callbacks. We open it
                // pointed at about:blank, then navigate it once the auth URL
                // arrives.
                var popup = openOAuthPopup( 'about:blank', 'gs-invite-' + provider );
                if ( ! popup ) {
                    setStatus( 'Popup blocked — please allow popups for this site and try again.', 'error' );
                    return;
                }

                // Status check first — if already connected, close the popup
                // and fetch contacts directly.
                fetch( REST_ROOT + '/oauth/status?provider=' + encodeURIComponent( provider ), {
                    credentials: 'same-origin',
                    headers: { 'X-WP-Nonce': REST_NONCE }
                }).then(function(r){ return r.json(); }).then(function(d){
                    if ( d && d.connected ) {
                        try { popup.close(); } catch (e) {}
                        return fetchProviderContacts( provider );
                    }
                    return fetch( REST_ROOT + '/oauth/auth-url?provider=' + encodeURIComponent( provider ), {
                        credentials: 'same-origin',
                        headers: { 'X-WP-Nonce': REST_NONCE }
                    }).then(function(r){ return r.json(); }).then(function(d2){
                        if ( ! d2 || ! d2.url ) {
                            try { popup.close(); } catch (e) {}
                            setStatus( ( d2 && d2.message ) || 'Provider not configured. An admin needs to add OAuth credentials in Social → Invite Settings.', 'error' );
                            return;
                        }
                        // Popup already open; just navigate it.
                        try { popup.location.href = d2.url; } catch (e) {
                            // Cross-origin assignment can throw on some browsers;
                            // fall back to opening a new window with the real URL.
                            openOAuthPopup( d2.url, 'gs-invite-' + provider );
                        }
                    });
                }).catch(function(){
                    try { popup.close(); } catch (e) {}
                    setStatus( 'Network error reaching the server.', 'error' );
                });
            });
        });

        // ── Apple vCard upload ──────────────────────────────────────────
        var vcfInput = wrap.querySelector('[data-gs-vcf]');
        if ( vcfInput ) {
            vcfInput.addEventListener('change', function () {
                var file = vcfInput.files && vcfInput.files[0];
                if ( ! file ) return;
                var reader = new FileReader();
                reader.onload = function ( ev ) {
                    var text = String( ev.target.result || '' );
                    // Split into individual VCARDs. vCard property values can
                    // be folded onto the next line if it starts with a space —
                    // unfold first.
                    text = text.replace( /\r\n[ \t]/g, '' ).replace( /\n[ \t]/g, '' );
                    var cards = text.split( /BEGIN:VCARD/i ).slice( 1 );
                    var added = 0;
                    cards.forEach(function ( card ) {
                        var endIdx = card.search( /END:VCARD/i );
                        if ( endIdx !== -1 ) card = card.slice( 0, endIdx );

                        var fnMatch    = card.match( /(?:^|\r?\n)FN[^:]*:([^\r\n]+)/i );
                        var emailMatch = card.match( /(?:^|\r?\n)EMAIL[^:]*:([^\r\n]+)/gi );
                        if ( ! emailMatch ) return;

                        var name = fnMatch ? String( fnMatch[1] ).trim() : '';
                        emailMatch.forEach(function ( raw ) {
                            var v = raw.split( ':' ).slice( 1 ).join( ':' ).trim();
                            // Some entries are URI-style "mailto:foo@bar"
                            v = v.replace( /^mailto:/i, '' );
                            if ( v && addEmail( v, name ) ) added++;
                        });
                    });
                    setStatus( 'Imported ' + added + ' contact' + ( added === 1 ? '' : 's' ) + ' from vCard.', added ? 'success' : 'error' );
                    vcfInput.value = '';
                };
                reader.readAsText( file );
            });
        }

        // ── Send test email ─────────────────────────────────────────────
        if ( testSendBtn ) {
            testSendBtn.addEventListener('click', function () {
                var to = ( testEmail.value || '' ).trim();
                if ( ! isValidEmail( to ) ) {
                    setStatus( 'Enter a valid test email address.', 'error' );
                    return;
                }
                testSendBtn.disabled = true;
                setStatus( 'Sending test to ' + to + '…' );
                fetch( REST_ROOT + '/send-test', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ email: to, subject: subjectInput.value, body: getBody() })
                }).then(function(r){ return r.json(); }).then(function(d){
                    testSendBtn.disabled = false;
                    setStatus( ( d && d.ok ) ? ( 'Test sent to ' + to + '.' ) : ( ( d && d.message ) || 'Test send failed.' ), ( d && d.ok ) ? 'success' : 'error' );
                }).catch(function(){
                    testSendBtn.disabled = false;
                    setStatus( 'Network error.', 'error' );
                });
            });
        }

        // ── Sent-invitations list ──────────────────────────────────────
        function fmtDate ( ts ) {
            if ( ! ts ) return '—';
            try { return new Date( ts * 1000 ).toLocaleString(); } catch ( e ) { return String( ts ); }
        }
        function escapeHTML ( s ) {
            return String( s == null ? '' : s ).replace(/[&<>"]/g, function(c){
                return { '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;' }[c];
            });
        }
        function renderSent ( entries ) {
            if ( ! entries.length ) {
                sentBody.innerHTML = '<p class="gs-invite-empty">No invitations sent yet.</p>';
                return;
            }
            // Newest first
            entries.sort(function ( a, b ) { return ( b.sent_at || 0 ) - ( a.sent_at || 0 ); });
            var html = entries.map(function ( e ) {
                var status = 'sent';
                if ( e.registered_at ) status = 'registered';
                else if ( e.opened_at ) status = 'opened';
                var label = status === 'registered' ? 'Registered' : status === 'opened' ? 'Opened' : 'Sent';
                var canRemind = ! e.registered_at;
                return '<div class="gs-invite-sent-row">'
                    + '<div><strong>' + escapeHTML( e.name || e.email ) + '</strong>' + ( e.name ? '<br><span class="gs-invite-sent-meta">' + escapeHTML( e.email ) + '</span>' : '' ) + '</div>'
                    + '<div class="gs-invite-sent-meta"><strong>Sent</strong><br>' + escapeHTML( fmtDate( e.sent_at ) ) + '</div>'
                    + '<div class="gs-invite-sent-meta"><strong>' + ( e.registered_at ? 'Registered' : e.opened_at ? 'Opened' : '—' ) + '</strong><br>'
                    +   escapeHTML( fmtDate( e.registered_at || e.opened_at ) ) + '</div>'
                    + '<div style="display:flex;flex-direction:column;align-items:flex-end;gap:6px;">'
                    +   '<span class="gs-invite-sent-pill is-' + status + '">' + label + '</span>'
                    +   ( canRemind ? '<button type="button" class="gs-invite-link-btn" data-gs-remind="' + escapeHTML( e.id ) + '">Send Reminder</button>' : '' )
                    + '</div>'
                    + '</div>';
            }).join('');
            sentBody.innerHTML = html;
            // Wire reminder buttons
            sentBody.querySelectorAll('[data-gs-remind]').forEach(function ( btn ) {
                btn.addEventListener('click', function () {
                    var id = btn.getAttribute('data-gs-remind');
                    var entry = entries.find(function ( e ) { return e.id === id; });
                    if ( entry ) openReminder( entry );
                });
            });
        }
        function refreshSent () {
            sentBody.innerHTML = '<p class="gs-invite-empty">Loading…</p>';
            fetch( REST_ROOT + '/log', {
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': REST_NONCE }
            }).then(function(r){ return r.json(); }).then(function(d){
                if ( d && d.ok ) renderSent( d.entries || [] );
                else sentBody.innerHTML = '<p class="gs-invite-empty">Could not load sent log.</p>';
            }).catch(function(){
                sentBody.innerHTML = '<p class="gs-invite-empty">Network error.</p>';
            });
        }
        if ( sentRefresh ) sentRefresh.addEventListener('click', refreshSent);
        refreshSent();

        // ── Reminder popup ─────────────────────────────────────────────
        var rmModal = wrap.querySelector('[data-gs-reminder]');
        var rmTo, rmSubj, rmBody, rmTitle, rmStatus, rmSendBtn;
        function openReminder ( entry ) {
            if ( ! rmModal ) return;
            rmTo     = rmTo     || rmModal.querySelector('[data-rm-to]');
            rmSubj   = rmSubj   || rmModal.querySelector('[data-rm-subject]');
            rmBody   = rmBody   || rmModal.querySelector('[data-rm-body]');
            rmTitle  = rmTitle  || rmModal.querySelector('[data-rm-title]');
            rmStatus = rmStatus || rmModal.querySelector('[data-rm-status]');
            rmSendBtn= rmSendBtn|| rmModal.querySelector('[data-rm-send]');

            rmTitle.textContent = 'Send Reminder to ' + ( entry.name || entry.email );
            rmTo.value   = entry.email;
            rmSubj.value = 'Reminder: ' + ( subjectInput.value || 'Join me on gend.me' );
            // Pre-fill with current body — sender can edit per-recipient.
            rmBody.value = getBody();
            rmStatus.textContent = '';
            rmStatus.className = 'gs-invite-status';
            rmModal.removeAttribute('hidden');
        }
        if ( rmModal ) {
            rmModal.querySelectorAll('[data-rm-close]').forEach(function ( el ) {
                el.addEventListener('click', function () { rmModal.setAttribute('hidden', ''); });
            });
            rmModal.querySelector('[data-rm-send]').addEventListener('click', function () {
                var to = ( rmTo.value || '' ).trim();
                rmSendBtn.disabled = true;
                rmStatus.textContent = 'Sending…';
                rmStatus.className = 'gs-invite-status';
                fetch( REST_ROOT + '/remind', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ email: to, subject: rmSubj.value, body: rmBody.value })
                }).then(function(r){ return r.json(); }).then(function(d){
                    rmSendBtn.disabled = false;
                    if ( d && d.ok ) {
                        rmStatus.textContent = 'Reminder sent.';
                        rmStatus.className = 'gs-invite-status is-success';
                        refreshSent();
                        setTimeout(function(){ rmModal.setAttribute('hidden', ''); }, 1500);
                    } else {
                        rmStatus.textContent = ( d && d.message ) || 'Send failed.';
                        rmStatus.className = 'gs-invite-status is-error';
                    }
                }).catch(function(){
                    rmSendBtn.disabled = false;
                    rmStatus.textContent = 'Network error.';
                    rmStatus.className = 'gs-invite-status is-error';
                });
            });
        }
        } // end init
        // Run init now if DOM is ready, otherwise wait for it. If the wrap
        // got moved by a downstream script we still bind to the right one.
        if ( document.readyState === 'loading' ) {
            document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }
    })();
    </script>

    <!-- ── Tabs (Email / Social / Invitations) + sub-tabs + Social DMs ──
         Kept as its own IIFE so the main invite controller above stays
         untouched — this script only shows/hides panels, copies the
         invite link, and drives the per-network DM composer. -->
    <script>
    (function () {
        var WRAP_ID = <?php echo wp_json_encode( $wrap_id ); ?>;
        function init () {
            var wrap = document.getElementById( WRAP_ID );
            if ( ! wrap ) return;

            var inviteLink = wrap.getAttribute('data-invite-link') || '';

            // The embedded Content Campaigns app reports its height so it never scrolls inside itself.
            window.addEventListener('message', function ( e ) {
                if ( e.origin !== location.origin || ! e.data || e.data.bmMemberApp !== 'height' ) return;
                wrap.querySelectorAll('iframe.gs-invite-cc-app').forEach(function ( f ) {
                    if ( f.contentWindow === e.source ) f.style.height = Math.max( 500, +e.data.h || 0 ) + 'px';
                });
            });

            // ── Main tab switcher ────────────────────────────────────
            var tabs   = wrap.querySelectorAll('.gs-invite-tab');
            var panels = wrap.querySelectorAll('.gs-invite-tabpanel');
            tabs.forEach(function ( tab ) {
                tab.addEventListener('click', function () {
                    var target = tab.getAttribute('data-gs-tab');
                    tabs.forEach(function ( t ) {
                        t.classList.toggle('is-active', t === tab);
                        t.setAttribute('aria-selected', t === tab ? 'true' : 'false');
                    });
                    panels.forEach(function ( p ) {
                        p.classList.toggle('is-active', p.getAttribute('data-gs-tab-panel') === target);
                    });
                    // Social: load the Content Campaigns composer the first time the tab opens.
                    if ( target === 'social' ) {
                        wrap.querySelectorAll('iframe[data-gs-src]').forEach(function ( f ) {
                            if ( ! f.getAttribute('src') ) f.setAttribute('src', f.getAttribute('data-gs-src'));
                        });
                    }
                    // Mobile: land at the top of the freshly opened panel.
                    if ( window.matchMedia && window.matchMedia('(max-width: 720px)').matches ) {
                        var y = wrap.getBoundingClientRect().top + window.pageYOffset - 12;
                        window.scrollTo({ top: Math.max(0, y), behavior: 'smooth' });
                    }
                });
            });

            // The Grow-your-network popup hosts this panel in an iframe and drives its tabs by message.
            window.addEventListener('message', function ( e ) {
                if ( e.origin !== location.origin || ! e.data || ! e.data.gsInviteTab ) return;
                var t = wrap.querySelector('.gs-invite-tab[data-gs-tab="' + e.data.gsInviteTab + '"]');
                if ( t ) t.click();
            });

            // ── Email sub-tabs (retired: single + bulk are one screen now) ───
            var subtabs   = wrap.querySelectorAll('.gs-invite-subtab');
            var subpanels = wrap.querySelectorAll('.gs-invite-subpanel');
            subtabs.forEach(function ( tab ) {
                tab.addEventListener('click', function () {
                    var target = tab.getAttribute('data-gs-subtab');
                    subtabs.forEach(function ( t ) {
                        t.classList.toggle('is-active', t === tab);
                        t.setAttribute('aria-selected', t === tab ? 'true' : 'false');
                    });
                    subpanels.forEach(function ( p ) {
                        p.classList.toggle('is-active', p.getAttribute('data-gs-subtab-panel') === target);
                    });
                });
            });

            // ── Copy invite link ─────────────────────────────────────
            var copyBtn = wrap.querySelector('[data-gs-copy-link]');
            if ( copyBtn ) {
                copyBtn.addEventListener('click', function () {
                    copyText( inviteLink ).then(function () {
                        var old = copyBtn.textContent;
                        copyBtn.textContent = 'Copied!';
                        setTimeout(function(){ copyBtn.textContent = old; }, 1600);
                    });
                });
            }

            function copyText ( text ) {
                if ( navigator.clipboard && navigator.clipboard.writeText ) {
                    return navigator.clipboard.writeText( text ).catch(function(){ return legacyCopy( text ); });
                }
                return Promise.resolve( legacyCopy( text ) );
            }
            function legacyCopy ( text ) {
                var ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed'; ta.style.left = '-9999px';
                document.body.appendChild( ta );
                ta.select();
                try { document.execCommand('copy'); } catch ( e ) {}
                document.body.removeChild( ta );
            }

            // ── Social DM composer ───────────────────────────────────
            // Per-network tracking URL: the affiliate link + a src marker so
            // clicks/sign-ups can be attributed to the exact network the DM
            // went out on. The message template keeps {invite_link} as the
            // placeholder; it is rendered per network at send time.
            var msgBox   = wrap.querySelector('[data-gs-social-msg]');
            var socStat  = wrap.querySelector('[data-gs-social-status]');
            function socialStatus ( msg, type ) {
                if ( ! socStat ) return;
                socStat.textContent = msg || '';
                socStat.classList.remove('is-error','is-success');
                if ( type ) socStat.classList.add('is-' + type);
            }
            function trackedLinkFor ( network ) {
                return inviteLink + ( inviteLink.indexOf('?') === -1 ? '?' : '&' ) + 'src=social-' + encodeURIComponent( network );
            }
            function renderedMessage ( network ) {
                var tpl = msgBox ? msgBox.value : '';
                var link = trackedLinkFor( network );
                if ( tpl.indexOf('{invite_link}') !== -1 ) {
                    return tpl.split('{invite_link}').join( link );
                }
                // Placeholder removed by the user — append the link so every
                // DM still carries the tracking URL.
                return ( tpl ? tpl.trim() + ' ' : '' ) + link;
            }
            // Where each network can take a prefilled DM. Networks without a
            // prefill API get the message copied to the clipboard + their DM
            // surface opened, ready to paste.
            function dmTarget ( network, msg, link ) {
                var n = String( network ).toLowerCase();
                if ( n.indexOf('whatsapp') !== -1 ) return { url: 'https://wa.me/?text=' + encodeURIComponent( msg ), prefilled: true };
                if ( n.indexOf('telegram') !== -1 ) return { url: 'https://t.me/share/url?url=' + encodeURIComponent( link ) + '&text=' + encodeURIComponent( msg.split( link ).join('').trim() ), prefilled: true };
                if ( n.indexOf('twitter') !== -1 || n === 'x' ) return { url: 'https://twitter.com/messages/compose?text=' + encodeURIComponent( msg ), prefilled: true };
                if ( n.indexOf('facebook') !== -1 || n.indexOf('messenger') !== -1 ) return { url: 'https://www.facebook.com/messages/t/', prefilled: false };
                if ( n.indexOf('instagram') !== -1 ) return { url: 'https://www.instagram.com/direct/new/', prefilled: false };
                if ( n.indexOf('linkedin') !== -1 ) return { url: 'https://www.linkedin.com/messaging/', prefilled: false };
                return { url: '', prefilled: false };
            }
            wrap.addEventListener('click', function ( e ) {
                var btn = e.target.closest('[data-gs-dm]');
                if ( ! btn ) return;
                var network = btn.getAttribute('data-gs-dm');
                var link    = trackedLinkFor( network );
                var msg     = renderedMessage( network );
                var target  = dmTarget( network, msg, link );
                // Always copy the full message first — every network then has
                // it ready to paste even if its composer ignores prefills.
                copyText( msg ).then(function () {
                    if ( target.url ) {
                        window.open( target.url, '_blank', 'noopener' );
                        socialStatus(
                            target.prefilled
                                ? 'DM composer opened with your tracked message.'
                                : 'Message (with your tracking link) copied — paste it into the DM that just opened.',
                            'success'
                        );
                    } else {
                        socialStatus( 'Message with your tracking link copied — paste it into a private DM on ' + network + '.', 'success' );
                    }
                });
            });
        }
        if ( document.readyState === 'loading' ) {
            document.addEventListener('DOMContentLoaded', init);
        } else {
            init();
        }
    })();
    </script>
    <?php
}

/**
 * REST routes — template save/get + send invites.
 */
add_action( 'rest_api_init', 'gend_society_invite_register_routes' );
function gend_society_invite_register_routes() {
    $auth = function () {
        return is_user_logged_in()
            ? true
            : new WP_Error( 'gs_invite_auth', __( 'Login required.', 'gend-society' ), array( 'status' => 401 ) );
    };

    register_rest_route( 'gs/v1', '/invite/template', array(
        array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'gend_society_invite_rest_get_template',
            'permission_callback' => $auth,
        ),
        array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => 'gend_society_invite_rest_save_template',
            'permission_callback' => $auth,
        ),
    ) );

    register_rest_route( 'gs/v1', '/invite/send', array(
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'gend_society_invite_rest_send',
        'permission_callback' => $auth,
    ) );

    register_rest_route( 'gs/v1', '/invite/send-test', array(
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'gend_society_invite_rest_send_test',
        'permission_callback' => $auth,
    ) );

    register_rest_route( 'gs/v1', '/invite/log', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'gend_society_invite_rest_log',
        'permission_callback' => $auth,
    ) );

    register_rest_route( 'gs/v1', '/invite/remind', array(
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'gend_society_invite_rest_remind',
        'permission_callback' => $auth,
    ) );

    // Tracking pixel — anyone can hit this; the HMAC token validates it.
    register_rest_route( 'gs/v1', '/invite/open', array(
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'gend_society_invite_rest_open',
        'permission_callback' => '__return_true',
    ) );
}

function gend_society_invite_rest_get_template( WP_REST_Request $req ) {
    $tpl = gend_society_invite_get_template( get_current_user_id() );
    return rest_ensure_response( array( 'ok' => true ) + $tpl );
}

function gend_society_invite_rest_save_template( WP_REST_Request $req ) {
    $user_id = get_current_user_id();
    $params  = $req->get_json_params();

    if ( ! empty( $params['reset'] ) ) {
        delete_user_meta( $user_id, 'gend_society_invite_template' );
        $tpl = gend_society_invite_default_template();
        return rest_ensure_response( array( 'ok' => true ) + $tpl );
    }

    $subject = isset( $params['subject'] ) ? trim( wp_unslash( $params['subject'] ) ) : '';
    $body    = isset( $params['body'] )    ? trim( wp_unslash( $params['body'] ) )    : '';
    if ( $subject === '' || $body === '' ) {
        return new WP_Error( 'gs_invite_template', __( 'Subject and body are required.', 'gend-society' ), array( 'status' => 400 ) );
    }
    update_user_meta( $user_id, 'gend_society_invite_template', array(
        'subject' => $subject,
        'body'    => $body,
    ) );
    return rest_ensure_response( array( 'ok' => true, 'subject' => $subject, 'body' => $body ) );
}

/**
 * Send a single invite email, append a log entry with tracking metadata,
 * and update the pending-email index. Returns array { ok, log_id }.
 */
function gend_society_invite_send_one( $sender, $email, $name, $subject_tpl, $body_tpl, $skip_member_check = false ) {
    $email = sanitize_email( $email );
    if ( ! $email || ! is_email( $email ) ) return array( 'ok' => false, 'reason' => 'invalid' );
    if ( ! $skip_member_check && email_exists( $email ) ) return array( 'ok' => false, 'reason' => 'exists' );

    $log_id      = wp_generate_password( 12, false );
    $invite_link = gend_society_invite_get_affiliate_url( $sender->ID );
    $vars = array(
        'name'         => $name,
        'sender_name'  => $sender->display_name,
        'sender_email' => $sender->user_email,
        'invite_link'  => $invite_link,
    );
    $subject = gend_society_invite_render_template( $subject_tpl, $vars );
    $body    = gend_society_invite_render_template( $body_tpl,    $vars );
    $body    = gend_society_invite_add_tracking_to_links( $body, $sender->ID );
    $body    = gend_society_invite_inject_tracking( $body, $sender->ID, $log_id );

    $headers = array(
        'Content-Type: text/html; charset=UTF-8',
        'Reply-To: ' . $sender->display_name . ' <' . $sender->user_email . '>',
    );

    $ok = wp_mail( $email, $subject, $body, $headers );
    if ( ! $ok ) return array( 'ok' => false, 'reason' => 'send_failed' );

    // Persist log entry on the sender. Skip logging for "test" sends to the
    // sender's own address — we don't want our own test mail in the history.
    if ( ! $skip_member_check ) {
        $log = get_user_meta( $sender->ID, 'gend_society_invite_log', true );
        if ( ! is_array( $log ) ) $log = array();
        $log[] = array(
            'id'             => $log_id,
            'email'          => $email,
            'name'           => $name,
            'sent_at'        => time(),
            'opened_at'      => 0,
            'registered_at'  => 0,
            'reminders'      => 0,
        );
        if ( count( $log ) > 500 ) $log = array_slice( $log, -500 );
        update_user_meta( $sender->ID, 'gend_society_invite_log', $log );
        gend_society_invite_index_add( $email, $sender->ID, $log_id );
    }

    return array( 'ok' => true, 'log_id' => $log_id );
}

function gend_society_invite_rest_send( WP_REST_Request $req ) {
    $sender   = wp_get_current_user();
    $params   = $req->get_json_params();

    $recipients = isset( $params['recipients'] ) && is_array( $params['recipients'] ) ? $params['recipients'] : array();
    if ( empty( $recipients ) ) {
        return new WP_Error( 'gs_invite_recipients', __( 'No recipients provided.', 'gend-society' ), array( 'status' => 400 ) );
    }

    $subject_tpl = isset( $params['subject'] ) ? wp_unslash( $params['subject'] ) : '';
    $body_tpl    = isset( $params['body'] )    ? wp_unslash( $params['body'] )    : '';
    if ( ! $subject_tpl || ! $body_tpl ) {
        $tpl         = gend_society_invite_get_template( $sender->ID );
        $subject_tpl = $subject_tpl ?: $tpl['subject'];
        $body_tpl    = $body_tpl    ?: $tpl['body'];
    }

    $sent = 0; $failed = array(); $skipped = array();
    $cap = (int) apply_filters( 'gend_society_invite_max_per_batch', 100 );
    $recipients = array_slice( $recipients, 0, $cap );

    foreach ( $recipients as $row ) {
        $email = isset( $row['email'] ) ? $row['email'] : '';
        $name  = isset( $row['name'] )  ? sanitize_text_field( $row['name'] ) : '';
        $r = gend_society_invite_send_one( $sender, $email, $name, $subject_tpl, $body_tpl );
        if ( $r['ok'] ) $sent++;
        else if ( $r['reason'] === 'exists' || $r['reason'] === 'invalid' ) $skipped[] = $email;
        else $failed[] = $email;
    }

    return rest_ensure_response( array(
        'ok'      => true,
        'sent'    => $sent,
        'failed'  => $failed,
        'skipped' => $skipped,
        'total'   => count( $recipients ),
    ) );
}

function gend_society_invite_rest_send_test( WP_REST_Request $req ) {
    $sender = wp_get_current_user();
    $params = $req->get_json_params();
    $email  = isset( $params['email'] ) ? sanitize_email( $params['email'] ) : '';
    if ( ! $email || ! is_email( $email ) ) {
        return new WP_Error( 'gs_invite_test', __( 'Invalid test email.', 'gend-society' ), array( 'status' => 400 ) );
    }
    $subject_tpl = isset( $params['subject'] ) ? wp_unslash( $params['subject'] ) : '';
    $body_tpl    = isset( $params['body'] )    ? wp_unslash( $params['body'] )    : '';
    if ( ! $subject_tpl || ! $body_tpl ) {
        $tpl         = gend_society_invite_get_template( $sender->ID );
        $subject_tpl = $subject_tpl ?: $tpl['subject'];
        $body_tpl    = $body_tpl    ?: $tpl['body'];
    }
    // Test sends bypass the email_exists check (so you can test against your
    // own address) and don't write to the log.
    $r = gend_society_invite_send_one( $sender, $email, '', $subject_tpl, $body_tpl, true );
    if ( ! $r['ok'] ) {
        return new WP_Error( 'gs_invite_test_send', __( 'Test send failed.', 'gend-society' ), array( 'status' => 500 ) );
    }
    return rest_ensure_response( array( 'ok' => true ) );
}

function gend_society_invite_rest_log( WP_REST_Request $req ) {
    $log = get_user_meta( get_current_user_id(), 'gend_society_invite_log', true );
    if ( ! is_array( $log ) ) $log = array();
    // Backfill missing fields on legacy entries that only had {email,name,ts}.
    $log = array_map( function ( $e ) {
        if ( ! isset( $e['id'] ) )            $e['id']            = isset( $e['ts'] ) ? md5( ($e['email'] ?? '') . $e['ts'] ) : wp_generate_password( 8, false );
        if ( ! isset( $e['sent_at'] ) )       $e['sent_at']       = isset( $e['ts'] ) ? (int) $e['ts'] : 0;
        if ( ! isset( $e['opened_at'] ) )     $e['opened_at']     = 0;
        if ( ! isset( $e['registered_at'] ) ) $e['registered_at'] = 0;
        if ( ! isset( $e['reminders'] ) )     $e['reminders']     = 0;
        return $e;
    }, $log );
    return rest_ensure_response( array( 'ok' => true, 'entries' => array_values( $log ) ) );
}

function gend_society_invite_rest_remind( WP_REST_Request $req ) {
    $sender = wp_get_current_user();
    $params = $req->get_json_params();
    $email  = isset( $params['email'] )   ? sanitize_email( $params['email'] ) : '';
    $subject_tpl = isset( $params['subject'] ) ? wp_unslash( $params['subject'] ) : '';
    $body_tpl    = isset( $params['body'] )    ? wp_unslash( $params['body'] )    : '';
    if ( ! $email || ! is_email( $email ) ) {
        return new WP_Error( 'gs_invite_remind', __( 'Invalid email.', 'gend-society' ), array( 'status' => 400 ) );
    }
    if ( email_exists( $email ) ) {
        return new WP_Error( 'gs_invite_remind_exists', __( 'That user is already a member.', 'gend-society' ), array( 'status' => 400 ) );
    }
    $r = gend_society_invite_send_one( $sender, $email, '', $subject_tpl, $body_tpl );
    if ( ! $r['ok'] ) {
        return new WP_Error( 'gs_invite_remind_send', __( 'Reminder send failed.', 'gend-society' ), array( 'status' => 500 ) );
    }
    // Increment reminder count on the most recent matching log entry.
    $log = get_user_meta( $sender->ID, 'gend_society_invite_log', true );
    if ( is_array( $log ) ) {
        for ( $i = count( $log ) - 1; $i >= 0; $i-- ) {
            if ( isset( $log[ $i ]['email'] ) && strtolower( $log[ $i ]['email'] ) === strtolower( $email ) ) {
                $log[ $i ]['reminders'] = (int) ( $log[ $i ]['reminders'] ?? 0 ) + 1;
                $log[ $i ]['last_reminded_at'] = time();
                break;
            }
        }
        update_user_meta( $sender->ID, 'gend_society_invite_log', $log );
    }
    return rest_ensure_response( array( 'ok' => true ) );
}

/**
 * Tracking pixel — recipient's email client requests this when images load.
 * We mark the corresponding log entry as opened (only the first time, so
 * later reloads don't churn user meta) and return a 1×1 transparent GIF.
 */
function gend_society_invite_rest_open( WP_REST_Request $req ) {
    $token = (string) $req->get_param( 't' );
    $data  = gend_society_invite_verify_token( $token );
    if ( $data && ! empty( $data['u'] ) && ! empty( $data['l'] ) ) {
        $sender_id = (int) $data['u'];
        $log_id    = (string) $data['l'];
        $log = get_user_meta( $sender_id, 'gend_society_invite_log', true );
        if ( is_array( $log ) ) {
            $changed = false;
            foreach ( $log as &$entry ) {
                if ( isset( $entry['id'] ) && $entry['id'] === $log_id && empty( $entry['opened_at'] ) ) {
                    $entry['opened_at'] = time();
                    $changed = true;
                    break;
                }
            }
            unset( $entry );
            if ( $changed ) update_user_meta( $sender_id, 'gend_society_invite_log', $log );
        }
    }
    // Return a 1x1 transparent GIF (43 bytes) regardless of token validity
    // so we don't reveal anything to a probe.
    $gif = base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' );
    nocache_headers();
    header( 'Content-Type: image/gif' );
    header( 'Content-Length: ' . strlen( $gif ) );
    echo $gif;
    exit;
}

/**
 * Chat-widget fragment — the SAME Invite panel the Connections → Invite
 * profile sub-tab renders, served bare over admin-ajax so the gend.me chat
 * widget's "＋ Invite new" popup can graft it (markup + inline styles +
 * inline IIFE script; the script bootstraps itself by the wrap's unique id,
 * and the email-body editor degrades to a plain textarea when the host page
 * has no TinyMCE — both by design, see gs_invite_render_panel()).
 */
add_action( 'wp_ajax_gend_society_invite_panel_fragment', 'gend_society_invite_ajax_panel_fragment' );
function gend_society_invite_ajax_panel_fragment() {
    if ( ! is_user_logged_in() ) {
        status_header( 401 );
        exit;
    }
    // Optional SHARE mode — ?share_url= (+ share_title=) renders the panel
    // about sharing that piece of content instead of inviting new members.
    // Same-host URLs only, so the tracking link can't be pointed off-site.
    $share = array();
    if ( ! empty( $_REQUEST['share_url'] ) ) {
        $u = esc_url_raw( (string) wp_unslash( $_REQUEST['share_url'] ) );
        if ( $u && wp_parse_url( $u, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
            $share = array(
                'url'   => $u,
                'title' => sanitize_text_field( (string) wp_unslash( $_REQUEST['share_title'] ?? '' ) ),
            );
        }
    }
    header( 'Content-Type: text/html; charset=utf-8' );
    gend_society_invite_render_panel( $share );
    exit;
}

/**
 * The invite panel as its own document, for iframes (Grow-your-network popup, chat widget). Its email body is a
 * wp_editor(), whose TinyMCE assets only exist on pages that enqueue them — grafting the bare fragment into an
 * arbitrary page (or a PJAX-swapped one) left a raw textarea. A real document always loads them.
 * admin-ajax counts as is_admin(), so the editor registers its init on the ADMIN footer action.
 */
add_action( 'wp_ajax_gend_society_invite_frame', 'gend_society_invite_ajax_frame' );
function gend_society_invite_ajax_frame() {
    if ( ! is_user_logged_in() ) {
        status_header( 403 );
        exit;
    }
    $share = array();
    if ( ! empty( $_REQUEST['share_url'] ) ) {
        $u = esc_url_raw( (string) wp_unslash( $_REQUEST['share_url'] ) );
        if ( $u && wp_parse_url( $u, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
            $share = array( 'url' => $u, 'title' => sanitize_text_field( (string) wp_unslash( $_REQUEST['share_title'] ?? '' ) ) );
        }
    }
    if ( function_exists( 'wp_enqueue_editor' ) ) wp_enqueue_editor();
    wp_enqueue_style( 'dashicons' );
    wp_enqueue_style( 'buttons' );
    wp_enqueue_style( 'editor-buttons' );
    header( 'Content-Type: text/html; charset=utf-8' );
    echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<style>html,body{margin:0;padding:0;background:transparent;color:#e8edf5;font-family:Inter,"Segoe UI",system-ui,sans-serif}html{color-scheme:dark;scrollbar-width:thin;scrollbar-color:rgba(182,8,201,.45) transparent}body{padding:2px 2px 18px}::-webkit-scrollbar{width:8px;height:8px}::-webkit-scrollbar-track{background:transparent}::-webkit-scrollbar-thumb{background:rgba(182,8,201,.4);border-radius:8px}::-webkit-scrollbar-thumb:hover{background:rgba(182,8,201,.65)}</style>';
    wp_print_styles();
    wp_print_head_scripts();
    echo '</head><body class="gs-invite-frame">';
    gend_society_invite_render_panel( $share, array( 'embedded' => ! empty( $_REQUEST['embedded'] ) ) );
    // Report the panel's height to the parent (same origin), so a host can size the frame to it: the activity Share
    // popup does, so its body is the only scrollbar. Hosts that keep a fixed-height frame ignore the message.
    echo '<script>(function(){if(window.parent===window)return;var w=document.querySelector(".gs-invite-wrap");if(!w)return;var last=0;function post(){var h=Math.ceil(w.getBoundingClientRect().height)+24;if(Math.abs(h-last)<2)return;last=h;try{window.parent.postMessage({gsInviteFrameH:h},location.origin);}catch(e){}}if("ResizeObserver" in window)new ResizeObserver(post).observe(w);window.addEventListener("load",post);post();})();</script>';
    if ( is_admin() ) {
        do_action( 'admin_print_footer_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
    } else {
        wp_print_footer_scripts();
    }
    echo '</body></html>';
    exit;
}
