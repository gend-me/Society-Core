<?php
/**
 * GenD Society: receive support-access grant/revoke calls from gend.me
 * and handle the resulting magic-link admin login.
 *
 * Inbound REST routes:
 *   POST /wp-json/gs/v1/grant-admin-access   — verify gend.me signature,
 *                                              mint a one-time login URL
 *                                              for the gend_support user.
 *   POST /wp-json/gs/v1/revoke-admin-access  — invalidate any active grant
 *                                              and demote the gend_support user.
 *
 * Signature, audience, single-use id and install id are checked by inc/signed-request.php (2027-01-02).
 *
 * Front-end magic-link handler:
 *   /?gs_support_login=<token>  —  consumes the token and logs the visitor
 *                                  in as gend_support (admin), then redirects
 *                                  to wp-admin.
 *
 * @package GenD_Society
 */

if (!defined('ABSPATH')) {
    exit;
}

const GEND_SOCIETY_SUPPORT_USER_LOGIN = 'gend_support';
const GEND_SOCIETY_SUPPORT_USER_EMAIL = 'support@gend.me';

const GEND_SOCIETY_SUPPORT_OPTION_TOKEN     = 'gend_society_support_grant_token_hash';
const GEND_SOCIETY_SUPPORT_OPTION_EXPIRES   = 'gend_society_support_grant_expires_at';
const GEND_SOCIETY_SUPPORT_OPTION_ISSUED_BY = 'gend_society_support_grant_issued_by';
const GEND_SOCIETY_SUPPORT_REPLAY_TTL       = 5 * MINUTE_IN_SECONDS; // kept for compatibility; the window lives in inc/signed-request.php

/**
 * Logins nobody may register or rename to: the support account is created only by the
 * support-access flow below. Security 2027-01-02: an attacker registered the support login
 * with their own e-mail so that the next grant promoted their account to administrator.
 */
function gend_society_support_reserved_logins() {
    return array(GEND_SOCIETY_SUPPORT_USER_LOGIN, 'gend-support', 'gendsupport', 'gend.support');
}

add_filter('illegal_user_logins', function ($logins) {
    if (!empty($GLOBALS['gend_society_support_creating'])) {
        return $logins; // the flow itself creating the account
    }
    return array_values(array_unique(array_merge((array) $logins, gend_society_support_reserved_logins())));
});

/**
 * Was this account created by the support-access flow? Accounts made before 2027-01-02 carry no
 * marker but always the support mailbox.
 */
function gend_society_support_access_user_is_ours(\WP_User $user) {
    if ((int) get_user_meta($user->ID, 'gend_society_support_user', true) === 1) {
        return true;
    }
    return strtolower((string) $user->user_email) === strtolower(GEND_SOCIETY_SUPPORT_USER_EMAIL);
}

add_action('rest_api_init', 'gend_society_support_access_register_routes');
add_action('init', 'gend_society_support_access_consume_magic_link', 1);

function gend_society_support_access_register_routes() {

    register_rest_route('gs/v1', '/grant-admin-access', array(
        'methods'             => 'POST',
        'callback'            => 'gend_society_support_access_grant',
        'permission_callback' => '__return_true',
    ));

    register_rest_route('gs/v1', '/revoke-admin-access', array(
        'methods'             => 'POST',
        'callback'            => 'gend_society_support_access_revoke',
        'permission_callback' => '__return_true',
    ));
}

/**
 * Verify the inbound request was signed by the paired gend.me portal.
 * Returns the decoded payload on success, WP_Error on failure.
 */
function gend_society_support_access_verify_signed_request(\WP_REST_Request $request) {

    // 2027-01-02: one verifier for every hub-signed rail (inc/signed-request.php): aud, single-use jti and
    // this site's install id are required, and the hub's own main site accepts nothing.
    if (!function_exists('gend_society_signed_request_verify')) {
        return new \WP_Error('unavailable', __('Signed requests are not available on this site.', 'gend-society'), array('status' => 503));
    }
    return gend_society_signed_request_verify($request);
}

function gend_society_support_access_grant(\WP_REST_Request $request) {

    $payload = gend_society_support_access_verify_signed_request($request);
    if (is_wp_error($payload)) {
        return $payload;
    }

    $ttl_seconds = isset($payload['ttl_seconds']) ? (int) $payload['ttl_seconds'] : 30 * MINUTE_IN_SECONDS;
    $ttl_seconds = max(60, min(2 * HOUR_IN_SECONDS, $ttl_seconds));

    $user = gend_society_support_access_ensure_support_user();
    if (is_wp_error($user)) {
        return $user;
    }
    if (!$user) {
        return new \WP_Error('user_failed', __('Could not create or load support user.', 'gend-society'), array('status' => 500));
    }

    $raw_token = bin2hex(random_bytes(32));
    $expires   = time() + $ttl_seconds;

    update_option(GEND_SOCIETY_SUPPORT_OPTION_TOKEN, wp_hash($raw_token), false);
    update_option(GEND_SOCIETY_SUPPORT_OPTION_EXPIRES, $expires, false);
    update_option(GEND_SOCIETY_SUPPORT_OPTION_ISSUED_BY, isset($payload['requested_by_login']) ? (string) $payload['requested_by_login'] : '', false);

    $login_url = add_query_arg('gs_support_login', $raw_token, home_url('/'));

    return rest_ensure_response(array(
        'login_url'  => $login_url,
        'expires_at' => $expires,
        'user_login' => $user->user_login,
    ));
}

function gend_society_support_access_revoke(\WP_REST_Request $request) {

    $payload = gend_society_support_access_verify_signed_request($request);
    if (is_wp_error($payload)) {
        return $payload;
    }

    delete_option(GEND_SOCIETY_SUPPORT_OPTION_TOKEN);
    delete_option(GEND_SOCIETY_SUPPORT_OPTION_EXPIRES);
    delete_option(GEND_SOCIETY_SUPPORT_OPTION_ISSUED_BY);

    // Demote the support user so even a leaked cookie can't sign in as admin.
    $user = get_user_by('login', GEND_SOCIETY_SUPPORT_USER_LOGIN);
    if ($user) {
        // 2027-01-02: was wp_destroy_other_sessions_for_user(), which does not exist in WordPress, so every
        // revoke with a support user present died with a fatal error and the account stayed administrator.
        if (class_exists('WP_Session_Tokens')) {
            \WP_Session_Tokens::get_instance($user->ID)->destroy_all();
        }
        // Strip admin role; keep the user for audit history.
        $user->set_role('subscriber');
    }

    return rest_ensure_response(array('state' => 'revoked'));
}

/**
 * Ensure a `gend_support` user exists with the administrator role.
 *
 * @return \WP_User|null
 */
function gend_society_support_access_ensure_support_user() {

    $user = get_user_by('login', GEND_SOCIETY_SUPPORT_USER_LOGIN);
    if ($user) {
        // Security 2027-01-02: never promote an account this flow did not create.
        if (!gend_society_support_access_user_is_ours($user)) {
            return new \WP_Error('login_taken', __('The support login belongs to an account gend.me did not create; access was not granted.', 'gend-society'), array('status' => 409));
        }
        update_user_meta($user->ID, 'gend_society_support_user', 1);
        // Re-promote in case revoke previously demoted; rotate the password and end every session
        // so any prior credential is invalidated.
        $user->set_role('administrator');
        wp_set_password(wp_generate_password(64, true, true), $user->ID);
        if (class_exists('WP_Session_Tokens')) {
            \WP_Session_Tokens::get_instance($user->ID)->destroy_all();
        }
        $user = get_user_by('id', $user->ID);
        return $user instanceof \WP_User ? $user : null;
    }

    $GLOBALS['gend_society_support_creating'] = true; // lets the reserved login through illegal_user_logins
    $user_id = wp_insert_user(array(
        'user_login' => GEND_SOCIETY_SUPPORT_USER_LOGIN,
        'user_email' => GEND_SOCIETY_SUPPORT_USER_EMAIL,
        'user_pass'  => wp_generate_password(64, true, true),
        'role'       => 'administrator',
        'first_name' => 'GenD',
        'last_name'  => 'Support',
    ));
    unset($GLOBALS['gend_society_support_creating']);
    if (is_wp_error($user_id)) {
        return null;
    }
    update_user_meta($user_id, 'gend_society_support_user', 1);
    $user = get_user_by('id', $user_id);

    return $user instanceof \WP_User ? $user : null;
}

/**
 * Front-end handler: when ?gs_support_login=<token> is in the URL, validate
 * the token and log the visitor in as the gend_support user.
 */
function gend_society_support_access_consume_magic_link() {

    if (empty($_GET['gs_support_login']) || is_admin()) {
        return;
    }

    $token = (string) $_GET['gs_support_login'];

    $hash    = (string) get_option(GEND_SOCIETY_SUPPORT_OPTION_TOKEN, '');
    $expires = (int) get_option(GEND_SOCIETY_SUPPORT_OPTION_EXPIRES, 0);

    if ($hash === '' || $expires <= 0) {
        wp_die(esc_html__('No active support access grant.', 'gend-society'), '', array('response' => 403));
    }
    if (time() > $expires) {
        delete_option(GEND_SOCIETY_SUPPORT_OPTION_TOKEN);
        delete_option(GEND_SOCIETY_SUPPORT_OPTION_EXPIRES);
        wp_die(esc_html__('This support access link has expired.', 'gend-society'), '', array('response' => 410));
    }
    if (!hash_equals($hash, wp_hash($token))) {
        wp_die(esc_html__('Invalid support access token.', 'gend-society'), '', array('response' => 403));
    }

    $user = get_user_by('login', GEND_SOCIETY_SUPPORT_USER_LOGIN);
    if (!$user) {
        wp_die(esc_html__('Support user is missing.', 'gend-society'), '', array('response' => 500));
    }
    if (!gend_society_support_access_user_is_ours($user)) {
        wp_die(esc_html__('The support login is held by another account.', 'gend-society'), '', array('response' => 403));
    }

    // One-shot consumption: clear the token after it's used.
    delete_option(GEND_SOCIETY_SUPPORT_OPTION_TOKEN);
    delete_option(GEND_SOCIETY_SUPPORT_OPTION_EXPIRES);

    wp_clear_auth_cookie();
    wp_set_current_user($user->ID);
    wp_set_auth_cookie($user->ID, false);

    wp_safe_redirect(admin_url());
    exit;
}
