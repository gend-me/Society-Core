<?php
/**
 * Plan C (2026-12-26): Leo and the gend.me Claude connector read and edit a member's OWN WordPress site, connected
 * through the GenD Society plugin, with the same safety model as web apps hosted on gend.me.
 *
 * Plugin side: gend-society inc/ai-edit-access.php (route gs/v1/ai-edit, Settings > gend.me AI access).
 *
 *  - The site's administrator turns access on there (Read only, or Read and edit). The plugin makes a 32-byte grant
 *    key, seals it to gend.me's X25519 key (derived from the Ed25519 signing key it got when it connected) and sends it
 *    to POST /install/{id}/ai-edit with its install token and an Ed25519 signature by the install key. Only its
 *    secretbox-sealed form is stored here (membership meta gdc_ai_edit_key).
 *  - Every call to the site is one signed envelope: Ed25519 by gend.me's signing key over "gend-ai-edit-v1|" . body
 *    (the prefix keeps it apart from every other signed gend.me request) plus HMAC-SHA256 with the grant key. The body
 *    names the install, the site, the caller on gend.me, a single-use id and a lifetime of 120 seconds.
 *  - Nothing here mints a WordPress password on the site. No application password, no cookie.
 *  - Who may use it: an admin of the connected business group or the Connected membership's customer. Super admins
 *    are NOT added (gend.me staff use the support access the customer grants instead).
 *  - Live changes: Leo's live guard turns them into a Confirm; the member's click (aipa/v1/unified-chat/app-confirm)
 *    sets $GLOBALS['gdc_ai_edit_confirm'] for that request only, and it is signed into the envelope. The site refuses
 *    a live change without it (HTTP 428), whatever gend.me sent.
 *
 * Grant meta on the Connected membership: gdc_ai_edit_key (secretbox), gdc_ai_edit_kv (env|derived), gdc_ai_edit_kid,
 * gdc_ai_edit_level (read|edit|off), gdc_ai_edit_granted_at, gdc_ai_edit_token_at (the install token the grant was made
 * under: a reconnect mints a new token, which voids the grant), gdc_ai_edit_last_ts.
 *
 * Seal key: GDC_AI_EDIT_SEAL_KEY (constant or environment, base64 of 32 bytes; from the Kubernetes secret). Without it,
 * a key derived from gend.me's signing keypair is used and marked "derived" (works, weaker: same database).
 *
 * @package WP_Ultimo
 * @subpackage Integrations
 */

use WP_Ultimo\Helpers\Install_Record;
use WP_Ultimo\Helpers\Self_Hosted_Helper;

defined('ABSPATH') || exit;

if (!defined('GDC_AI_EDIT_PREFIX')) {
    define('GDC_AI_EDIT_PREFIX', 'gend-ai-edit-v1|');
}
if (!defined('GDC_AI_EDIT_LIFETIME')) {
    define('GDC_AI_EDIT_LIFETIME', 120);
}
if (!defined('GDC_AI_EDIT_RATE')) {
    define('GDC_AI_EDIT_RATE', 120); // calls per person and site per minute
}

add_action('rest_api_init', 'gdc_ai_edit_register_routes');

if (!function_exists('gdc_ai_edit_register_routes')) {
    function gdc_ai_edit_register_routes() {
        register_rest_route(gdc_connect_rest_namespace(), '/install/(?P<install_id>[a-z0-9-]+)/ai-edit', array(
            'methods'             => 'POST',
            'callback'            => 'gdc_ai_edit_rest_grant',
            // Install token + install key signature (no cookie: the site itself calls).
            'permission_callback' => 'gdc_ai_edit_rest_grant_permission',
        ));
    }
}

/* ----------------------------------------------------------------------
 * Keys
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_ai_edit_seal_key')) {
    /**
     * @return array{0:string,1:string} [32-byte key, 'env'|'derived']
     */
    function gdc_ai_edit_seal_key(): array {
        $b64 = defined('GDC_AI_EDIT_SEAL_KEY') ? (string) GDC_AI_EDIT_SEAL_KEY : (string) getenv('GDC_AI_EDIT_SEAL_KEY');
        $raw = $b64 !== '' ? base64_decode($b64, true) : false;
        if (is_string($raw) && strlen($raw) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            return array($raw, 'env');
        }
        $kp = Self_Hosted_Helper::get_signing_keypair();
        return array(sodium_crypto_generichash('gdc-ai-edit-seal|' . $kp['secret'], '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES), 'derived');
    }
}

if (!function_exists('gdc_ai_edit_store_key')) {
    function gdc_ai_edit_store_key(Install_Record $record, string $raw): void {
        list($seal, $kind) = gdc_ai_edit_seal_key();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $record->update_meta('gdc_ai_edit_key', base64_encode($nonce . sodium_crypto_secretbox($raw, $nonce, $seal)));
        $record->update_meta('gdc_ai_edit_kv', $kind);
        $record->update_meta('gdc_ai_edit_kid', substr(hash('sha256', $raw), 0, 12));
        sodium_memzero($seal);
    }
}

if (!function_exists('gdc_ai_edit_load_key')) {
    /** The raw grant key of a record, '' when none or it cannot be opened. Never logged or returned. */
    function gdc_ai_edit_load_key(Install_Record $record): string {
        $blob = base64_decode((string) $record->get_meta('gdc_ai_edit_key', ''), true);
        if (!is_string($blob) || strlen($blob) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }
        list($seal, $kind) = gdc_ai_edit_seal_key();
        if ((string) $record->get_meta('gdc_ai_edit_kv', '') !== $kind) {
            return ''; // sealed under the other key kind (the env key was added or removed): the site must grant again
        }
        $raw = sodium_crypto_secretbox_open(substr($blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $seal);
        sodium_memzero($seal);
        return (is_string($raw) && strlen($raw) === 32) ? $raw : '';
    }
}

if (!function_exists('gdc_ai_edit_forget')) {
    function gdc_ai_edit_forget(Install_Record $record): void {
        foreach (array('gdc_ai_edit_key', 'gdc_ai_edit_kv', 'gdc_ai_edit_kid', 'gdc_ai_edit_granted_at', 'gdc_ai_edit_token_at') as $k) {
            $record->delete_meta($k);
        }
        $record->update_meta('gdc_ai_edit_level', 'off');
    }
}

/* ----------------------------------------------------------------------
 * POST /install/{id}/ai-edit   {action: grant|level|revoke, level, sealed_key, kid, ts, nonce, sig}
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_ai_edit_grant_record')) {
    /** The record the permission callback verified for this request. */
    function gdc_ai_edit_grant_record($set = null) {
        static $record = null;
        if ($set !== null) {
            $record = $set;
        }
        return $record;
    }
}

if (!function_exists('gdc_ai_edit_rest_grant_permission')) {
    function gdc_ai_edit_rest_grant_permission(\WP_REST_Request $request) {
        $limited = gdc_connect_rate_or_error('install', (int) apply_filters('gdc_connect_rate_install', GDC_CONNECT_RATE_INSTALL));
        if ($limited) {
            return $limited;
        }
        $record = gdc_connect_resolve_request($request); // install id + bearer token, connected only
        if (!$record || $record->type !== 'membership') {
            return gdc_connect_unauthorized();
        }
        $body = $request->get_json_params();
        $body = is_array($body) ? $body : array();
        $sig  = isset($body['sig']) && is_string($body['sig']) ? $body['sig'] : '';
        unset($body['sig']);
        ksort($body);
        $json = (string) wp_json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $ts   = isset($body['ts']) && is_int($body['ts']) ? $body['ts'] : 0;
        if (!Self_Hosted_Helper::verify_install_signature((string) $record->get_meta('gdc_society_pubkey', ''), 'gend-ai-edit-grant|' . $json, $sig)
            || abs(time() - $ts) > 300
            || $ts <= (int) $record->get_meta('gdc_ai_edit_last_ts', 0)) {
            return gdc_connect_unauthorized();
        }
        $record->update_meta('gdc_ai_edit_last_ts', $ts);
        gdc_ai_edit_grant_record($record);
        return true;
    }
}

if (!function_exists('gdc_ai_edit_rest_grant')) {
    function gdc_ai_edit_rest_grant(\WP_REST_Request $request) {
        $record = gdc_ai_edit_grant_record();
        if (!$record instanceof Install_Record) {
            return gdc_connect_unauthorized();
        }
        $body   = (array) $request->get_json_params();
        $action = (string) ($body['action'] ?? '');
        $level  = (string) ($body['level'] ?? '');

        if ($action === 'revoke') {
            gdc_ai_edit_forget($record);
            gdc_ai_edit_audit('connected_ai_edit_revoke', $record, array());
            return rest_ensure_response(array('ok' => true, 'level' => 'off'));
        }
        if (!in_array($level, array('read', 'edit'), true)) {
            return new \WP_Error('bad_level', 'Unknown access level.', array('status' => 400));
        }
        if ($action === 'level') {
            if (gdc_ai_edit_load_key($record) === '') {
                return new \WP_Error('no_grant', 'There is no key for this site on gend.me. Turn access off and on again.', array('status' => 409));
            }
            $record->update_meta('gdc_ai_edit_level', $level);
            gdc_ai_edit_audit('connected_ai_edit_level', $record, array('level' => $level));
            return rest_ensure_response(array('ok' => true, 'level' => $level, 'kid' => (string) $record->get_meta('gdc_ai_edit_kid', '')));
        }
        if ($action !== 'grant') {
            return new \WP_Error('bad_action', 'Unknown action.', array('status' => 400));
        }
        $sealed = base64_decode((string) ($body['sealed_key'] ?? ''), true);
        if (!is_string($sealed) || strlen($sealed) !== SODIUM_CRYPTO_BOX_SEALBYTES + 32) {
            return new \WP_Error('bad_key', 'The key could not be read.', array('status' => 400));
        }
        $kp  = Self_Hosted_Helper::get_signing_keypair();
        $xsk = sodium_crypto_sign_ed25519_sk_to_curve25519($kp['secret']);
        $xkp = sodium_crypto_box_keypair_from_secretkey_and_publickey($xsk, sodium_crypto_sign_ed25519_pk_to_curve25519($kp['public']));
        $raw = sodium_crypto_box_seal_open($sealed, $xkp);
        sodium_memzero($xsk);
        sodium_memzero($xkp);
        if (!is_string($raw) || strlen($raw) !== 32 || !hash_equals(substr(hash('sha256', $raw), 0, 12), (string) ($body['kid'] ?? ''))) {
            return new \WP_Error('bad_key', 'The key could not be read.', array('status' => 400));
        }
        gdc_ai_edit_store_key($record, $raw);
        sodium_memzero($raw);
        $record->update_meta('gdc_ai_edit_level', $level);
        $record->update_meta('gdc_ai_edit_granted_at', time());
        $record->update_meta('gdc_ai_edit_token_at', (int) $record->get_meta('gdc_install_token_issued_at', 0));
        gdc_ai_edit_audit('connected_ai_edit_grant', $record, array('level' => $level, 'kid' => (string) $record->get_meta('gdc_ai_edit_kid', '')));
        return rest_ensure_response(array('ok' => true, 'level' => $level, 'kid' => (string) $record->get_meta('gdc_ai_edit_kid', '')));
    }
}

if (!function_exists('gdc_ai_edit_audit')) {
    function gdc_ai_edit_audit(string $event, Install_Record $record, array $details): void {
        if (class_exists('Gend_Compliance')) {
            \Gend_Compliance::audit($event, 'membership', $record->holder_id(), $details + array('group' => $record->group_id(), 'install' => $record->install_id()));
        }
    }
}

/* ----------------------------------------------------------------------
 * Which groups are connected sites, and who may use them
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_connected_install_for_group')) {
    /**
     * The Connected install of a business group (a membership with gdc_self_hosted = 1 and gdc_bp_group_id = group,
     * connected, exactly one, its group pointing back, an https address), or null.
     *
     * @param int $group_id
     * @return Install_Record|null
     */
    function gdc_connected_install_for_group($group_id) {
        static $memo = array();
        $group_id = (int) $group_id;
        if ($group_id <= 0 || !function_exists('wu_get_memberships')) {
            return null;
        }
        if (array_key_exists($group_id, $memo)) {
            return $memo[$group_id];
        }
        $rows = wu_get_memberships(array(
            'meta_query' => array(
                'relation' => 'AND',
                array('key' => 'gdc_bp_group_id', 'value' => (string) $group_id),
                array('key' => 'gdc_self_hosted', 'value' => '1'),
            ),
            'number' => 2,
        ));
        $rows = is_array($rows) ? array_values(array_filter($rows)) : array();
        $record = null;
        if (count($rows) === 1) {
            $r = Install_Record::from_membership($rows[0]);
            $url = (string) $r->get_meta('gdc_external_url', '');
            if ($r->state() === 'connected' && $r->group_id() === $group_id && Self_Hosted_Helper::is_uuid_v4($r->install_id())
                && strtolower((string) wp_parse_url($url, PHP_URL_SCHEME)) === 'https' && (string) wp_parse_url($url, PHP_URL_HOST) !== '') {
                $record = $r;
            }
        } elseif (count($rows) > 1) {
            error_log('[gdc-ai-edit] group ' . $group_id . ' has more than one connected install; refusing');
        }
        return $memo[$group_id] = $record;
    }
}

if (!function_exists('gdc_connected_group_ids')) {
    /** Group ids of every connected install (for the chat's web app list). */
    function gdc_connected_group_ids(): array {
        static $ids = null;
        if ($ids !== null) {
            return $ids;
        }
        $ids = array();
        if (!function_exists('wu_get_memberships')) {
            return $ids;
        }
        $rows = wu_get_memberships(array(
            'meta_query' => array(
                'relation' => 'AND',
                array('key' => 'gdc_self_hosted', 'value' => '1'),
                array('key' => 'gdc_connection_state', 'value' => 'connected'),
            ),
            'number' => 500,
        ));
        foreach ((array) $rows as $m) {
            $gid = (int) $m->get_meta('gdc_bp_group_id', 0);
            if ($gid > 0 && gdc_connected_install_for_group($gid)) {
                $ids[] = $gid;
            }
        }
        return $ids = array_values(array_unique($ids));
    }
}

if (!function_exists('gdc_ai_edit_user_may')) {
    /** An admin of the group, or the Connected membership's customer. Not super admins by role alone. */
    function gdc_ai_edit_user_may(int $uid, int $group_id, Install_Record $record): bool {
        if ($uid <= 0) {
            return false;
        }
        if (function_exists('groups_is_user_banned') && groups_is_user_banned($uid, $group_id)) {
            return false;
        }
        if (function_exists('groups_is_user_admin') && groups_is_user_admin($uid, $group_id)) {
            return true;
        }
        $m = $record->membership;
        $c = ($m && method_exists($m, 'get_customer')) ? $m->get_customer() : null;
        return $c && method_exists($c, 'get_user_id') && (int) $c->get_user_id() === $uid;
    }
}

if (!function_exists('gdc_ai_edit_grant_ok')) {
    /** The site turned access on, under the install token it has now. */
    function gdc_ai_edit_grant_ok(Install_Record $record): bool {
        return in_array((string) $record->get_meta('gdc_ai_edit_level', ''), array('read', 'edit'), true)
            && (int) $record->get_meta('gdc_ai_edit_token_at', -1) === (int) $record->get_meta('gdc_install_token_issued_at', 0)
            && (string) $record->get_meta('gdc_ai_edit_key', '') !== '';
    }
}

if (!function_exists('gdc_ai_edit_site_for')) {
    /**
     * What Leo's site tools use for a group: null when the group is not a connected site (the caller carries on as
     * before), a WP_Error when it is but this person may not use it, else a descriptor in the shape of Leo's site
     * credentials, with no password in it: {base, user:'', pass:'', connected:{...}}.
     *
     * @return array|\WP_Error|null
     */
    function gdc_ai_edit_site_for(int $uid, int $group_id) {
        $record = gdc_connected_install_for_group($group_id);
        if (!$record) {
            return null;
        }
        if (!gdc_ai_edit_user_may($uid, $group_id, $record)) {
            return new \WP_Error('aipa_uc_no_access', 'Only an owner or admin of this business group can work on its connected WordPress site.', array('status' => 403));
        }
        if (!gdc_ai_edit_grant_ok($record)) {
            return new \WP_Error('gdc_ai_edit_off', 'This connected WordPress site has not turned on gend.me AI access. Its administrator can turn it on in WordPress: Settings > gend.me AI access.', array('status' => 403));
        }
        return array(
            'base'      => untrailingslashit(esc_url_raw((string) $record->get_meta('gdc_external_url', ''))),
            'user'      => '',
            'pass'      => '',
            'connected' => array(
                'install_id' => $record->install_id(),
                'group_id'   => $group_id,
                'uid'        => $uid,
                'level'      => (string) $record->get_meta('gdc_ai_edit_level', ''),
            ),
        );
    }
}

/* ----------------------------------------------------------------------
 * The call
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_ai_edit_remote')) {
    /**
     * aipa_uc_remote() for a connected site: same arguments, same answer shape (['ok'=>true,'data'=>…] or
     * ['error'=>…,'status'=>…]).
     *
     * @param array  $site   Descriptor from gdc_ai_edit_site_for().
     * @param string $path   e.g. /wp-json/wp/v2/pages/12?context=edit
     * @param string $method GET | POST
     * @param mixed  $body
     */
    function gdc_ai_edit_remote(array $site, $path, $method = 'GET', $body = null): array {
        $c   = (array) ($site['connected'] ?? array());
        $gid = (int) ($c['group_id'] ?? 0);
        $uid = (int) ($c['uid'] ?? 0);
        // Checked again on every call: access can be turned off, or the person removed, at any moment.
        $record = gdc_connected_install_for_group($gid);
        if (!$record || $record->install_id() !== (string) ($c['install_id'] ?? '') || $uid !== get_current_user_id()
            || !gdc_ai_edit_user_may($uid, $gid, $record) || !gdc_ai_edit_grant_ok($record)) {
            return array('error' => 'gend.me AI access to this connected site is not on, or not for this account.', 'status' => 403);
        }
        $method = strtoupper((string) $method);
        if (!in_array($method, array('GET', 'POST'), true)) {
            return array('error' => 'That is not available on a connected WordPress site.', 'status' => 403);
        }
        if ($method !== 'GET' && (string) $record->get_meta('gdc_ai_edit_level', '') !== 'edit') {
            return array('error' => 'This connected site allows gend.me AI to read only. Its administrator can allow editing in WordPress: Settings > gend.me AI access.', 'status' => 403);
        }
        if (!Self_Hosted_Helper::rate_limit('aiedit|' . $uid . '|' . $gid, (int) apply_filters('gdc_ai_edit_rate', GDC_AI_EDIT_RATE), 60)) {
            return array('error' => 'Too many changes in a minute. Wait a moment and try again.', 'status' => 429);
        }
        $path = (string) $path;
        if (strpos($path, '/wp-json/') !== 0 && $path !== '/wp-json') {
            return array('error' => 'That is not available on a connected WordPress site.', 'status' => 403);
        }
        $route = (string) substr($path, strlen('/wp-json'));
        $query = array();
        if (($q = strpos($route, '?')) !== false) {
            parse_str(substr($route, $q + 1), $query);
            $route = substr($route, 0, $q);
        }
        $route = $route === '' ? '/' : $route;

        $key = gdc_ai_edit_load_key($record);
        if ($key === '') {
            return array('error' => 'This connected site needs to turn gend.me AI access on again.', 'status' => 403);
        }
        $user = get_userdata($uid);
        $base = (string) $site['base'];
        $env  = array(
            'v'          => 1,
            'typ'        => 'gend-ai-edit',
            'iss'        => rtrim(network_home_url('/'), '/'),
            'install_id' => $record->install_id(),
            'aud'        => trailingslashit($base),
            'iat'        => time(),
            'exp'        => time() + GDC_AI_EDIT_LIFETIME,
            'jti'        => wp_generate_uuid4(),
            'actor'      => array('id' => $uid, 'name' => $user ? (string) $user->display_name : ''),
            'group_id'   => $gid,
            'op'         => array('method' => $method, 'route' => $route, 'query' => $query, 'body' => $method === 'POST' ? $body : null),
        );
        // The member's Confirm click (set only by aipa_uc_rest_app_confirm for this request and this group).
        $cf = $GLOBALS['gdc_ai_edit_confirm'] ?? null;
        if (is_array($cf) && (int) ($cf['group_id'] ?? 0) === $gid && (int) ($cf['by'] ?? 0) === $uid && $method === 'POST') {
            $env['confirm'] = array('id' => (string) $cf['id'], 'at' => (int) $cf['at'], 'by' => $uid);
        }
        $json = (string) wp_json_encode($env, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $sig  = Self_Hosted_Helper::sign_body(GDC_AI_EDIT_PREFIX . $json);
        $mac  = hash_hmac('sha256', GDC_AI_EDIT_PREFIX . $json, $key);
        sodium_memzero($key);

        // An address outside this network, fetched with the safe client: no private / loopback addresses, no redirects.
        $res = wp_safe_remote_post(trailingslashit($base) . '?rest_route=/gs/v1/ai-edit', array(
            'timeout'             => 45,
            'redirection'         => 0,
            'reject_unsafe_urls'  => true,
            'limit_response_size' => 8 * MB_IN_BYTES,
            'headers'             => array(
                'Content-Type'      => 'application/json',
                'Accept'            => 'application/json',
                'X-Gend-Signature'  => $sig,
                'X-Gend-Grant-Mac'  => $mac,
            ),
            'body'                => $json,
        ));
        if (is_wp_error($res)) {
            return array('error' => 'Could not reach the site.');
        }
        $code = (int) wp_remote_retrieve_response_code($res);
        $data = json_decode((string) wp_remote_retrieve_body($res), true);
        if ($method === 'POST') {
            gdc_ai_edit_audit('connected_site_write', $record, array(
                'user' => $uid, 'route' => substr($route, 0, 160), 'http' => $code,
                'inner' => is_array($data) ? (int) ($data['status'] ?? 0) : 0,
                'confirm' => isset($env['confirm']) ? $env['confirm']['id'] : '',
            ));
        }
        if ($code !== 200 || !is_array($data)) {
            $err = is_array($data) ? (string) ($data['code'] ?? '') : '';
            if ($err === 'gend_ai_edit_off') {
                gdc_ai_edit_forget($record); // the site turned it off: stop sending (its own key is already gone)
            }
            $msg = is_array($data) && !empty($data['message']) ? sanitize_text_field((string) $data['message']) : 'HTTP ' . $code;
            return array('error' => $msg, 'status' => $code, 'code' => $err);
        }
        $inner = (int) ($data['status'] ?? 0);
        if ($inner < 200 || $inner >= 300) {
            $d = (array) ($data['data'] ?? array());
            return array('error' => !empty($d['message']) ? (string) $d['message'] : 'HTTP ' . $inner, 'status' => $inner);
        }
        return array('ok' => true, 'data' => $data['data'] ?? null);
    }
}
