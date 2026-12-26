<?php
/**
 * Hub: Fast pages (Plan D) for connected installs. gend.me builds static copies of a member's own WordPress site;
 * the GenD Society plugin (inc/static-pages.php, full build) serves them on the member's hosting.
 *
 * Routes (install token, like every install route; permission_callback __return_true because the token is verified
 * inside by gdc_self_hosted_route_install(), exactly as gdc-install-feature-packages.php does):
 *
 *   POST install/{id}/static/enable    {secret, home}       store the site secret (encrypted), switch on  -> {ok, limits}
 *   POST install/{id}/static/disable                        switch off, forget the secret, delete bundles
 *   POST install/{id}/static/build     {reason, changed[]}  queue a build on the builder                  -> {job}
 *   GET  install/{id}/static/latest                         job state + the latest SIGNED bundle manifest; finalises a
 *                                                           finished builder job on the way (fetch, hash, sign, store)
 *   GET  install/{id}/static/download?build=<id>            the zip, streamed from the PRIVATE bucket
 *
 * Trust
 *   - The site address the builder renders is ALWAYS the install record's gdc_external_url (proved at connect by the
 *     challenge call), never a request value; enable refuses a home URL on another origin.
 *   - The builder never sees the site secret: each job carries job_key = HMAC(secret, "gend-static-job|v1|install|job|exp")
 *     with exp <= 3 h; the plugin recomputes it (inc/static-serve.php).
 *   - Bundles are signed here with the hub Ed25519 key (Self_Hosted_Helper::sign_body, the key whose public half every
 *     connected site stored at connect as gend_society_gend_pubkey and already trusts for support access). The signed
 *     message is domain-separated ("gend-static-bundle|v1|...") and bound to the install id, build, sha256, size, time.
 *   - Builder API calls are HMAC-signed with the connected builder's own secret (GDC_STATIC_BUILDER_SECRET), body hash
 *     included, 5-minute window.
 *
 * Limits per plan (rank of the effective dashboard plan; site option gdc_static_connected_limits overrides):
 *   rank 0 (Connected, free): not included (402). content-builder 100 pages / 12 builds a day, store-owner 300 / 24,
 *   social-connector 1000 / 48. A full build at most every 10 minutes; incremental builds count against the day.
 *
 * Kill switches: site option gdc_static_connected_enabled !== '1' (global, default OFF until the owner switches it on;
 * install ids listed in gdc_static_connected_pilot still work), install meta gdc_static_kill = '1' (one site). Both make
 * latest answer kill: true and the plugin stops serving at its next check (hourly, or every 2 minutes during a build).
 *
 * @package WP_Ultimo
 */

use WP_Ultimo\Helpers\Self_Hosted_Helper;

defined('ABSPATH') || exit;

if (!defined('GDC_STATIC_MAX_BUNDLE')) {
    define('GDC_STATIC_MAX_BUNDLE', 200 * 1024 * 1024);
}

/* ----------------------------------------------------------------------
 * Configuration
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_static_enabled')) {
    /**
     * Global switch (network option, off by default), or the pilot list: install ids in gdc_static_connected_pilot are
     * allowed while the global switch is off (test tunnels first).
     *
     * @param mixed $record Install record (null = global switch only).
     */
    function gdc_static_enabled($record = null): bool {
        if ((string) get_site_option('gdc_static_connected_enabled', '0') === '1') {
            return true;
        }
        $pilot = (array) get_site_option('gdc_static_connected_pilot', array());
        return $record !== null && in_array((string) $record->install_id(), array_map('strval', $pilot), true);
    }
}

if (!function_exists('gdc_static_bucket')) {
    function gdc_static_bucket(): string {
        $b = trim((string) get_site_option('gdc_static_bundles_bucket', ''));
        return preg_match('/^[a-z0-9][a-z0-9._-]{2,62}$/', $b) ? $b : '';
    }
}

if (!function_exists('gdc_static_builder_url')) {
    function gdc_static_builder_url(): string {
        $u = (string) get_site_option('gdc_static_connected_builder', 'http://gend-static-connected.wp-hub.svc.cluster.local:8091');
        return untrailingslashit($u);
    }
}

if (!function_exists('gdc_static_builder_secret')) {
    /** The connected builder's HMAC secret: wp-config constant (from the Kubernetes Secret). Never printed or stored in options. */
    function gdc_static_builder_secret(): string {
        return defined('GDC_STATIC_BUILDER_SECRET') ? (string) GDC_STATIC_BUILDER_SECRET : '';
    }
}

if (!function_exists('gdc_static_limits')) {
    /**
     * The plan's limits, or null when the plan does not include fast pages.
     *
     * @param mixed $record Install record.
     * @return array{pages:int,builds_per_day:int,rank:int}|null
     */
    function gdc_static_limits($record): ?array {
        $eff  = function_exists('gdc_install_effective_plan') ? gdc_install_effective_plan($record) : array();
        $rank = isset($eff['rank']) ? (int) $eff['rank'] : (function_exists('gdc_install_tier_rank') ? gdc_install_tier_rank($eff['slug'] ?? null) : 0);
        $table = get_site_option('gdc_static_connected_limits', null);
        if (!is_array($table)) {
            $table = array(
                1 => array('pages' => 100, 'builds_per_day' => 12),
                2 => array('pages' => 300, 'builds_per_day' => 24),
                3 => array('pages' => 1000, 'builds_per_day' => 48),
            );
        }
        $row = null;
        foreach ($table as $min_rank => $l) {
            if ($rank >= (int) $min_rank && is_array($l)) {
                $row = $l;
            }
        }
        if ($rank < 1 || !$row) {
            return null;
        }
        return array(
            'pages'          => max(1, min(2000, (int) ($row['pages'] ?? 100))),
            'builds_per_day' => max(1, min(200, (int) ($row['builds_per_day'] ?? 12))),
            'rank'           => $rank,
        );
    }
}

/* ----------------------------------------------------------------------
 * Site secret at rest
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_static_kek')) {
    /** Key-encryption key: GDC_STATIC_KEK (wp-config, from a Kubernetes Secret) when set, else derived from the auth salt. */
    function gdc_static_kek(): string {
        $base = defined('GDC_STATIC_KEK') && GDC_STATIC_KEK !== '' ? (string) GDC_STATIC_KEK : wp_salt('auth');
        return sodium_crypto_generichash('gdc-static-secret|v1|' . $base, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}

if (!function_exists('gdc_static_secret_put')) {
    function gdc_static_secret_put($record, string $secret): void {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ct    = sodium_crypto_secretbox($secret, $nonce, gdc_static_kek());
        $record->update_meta('gdc_static_secret', base64_encode($nonce . $ct));
    }
}

if (!function_exists('gdc_static_secret_get')) {
    /** The site secret, '' when missing or no longer decryptable (salt or KEK changed: the plugin re-registers on 409). */
    function gdc_static_secret_get($record): string {
        $raw = base64_decode((string) $record->get_meta('gdc_static_secret', ''), true);
        if (!is_string($raw) || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }
        $pt = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), gdc_static_kek());
        return is_string($pt) ? $pt : '';
    }
}

/* ----------------------------------------------------------------------
 * Guard shared by every route
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_static_guard')) {
    /**
     * Install token -> connected membership record with fast pages allowed.
     *
     * @param \WP_REST_Request $request
     * @param bool             $need_on Require the install to have switched fast pages on.
     * @return array{record:mixed,limits:array}|\WP_Error
     */
    function gdc_static_guard(\WP_REST_Request $request, bool $need_on = true) {
        if (!function_exists('\\WP_Ultimo\\Integrations\\gdc_self_hosted_route_install')) {
            return new \WP_Error('unavailable', __('Install service unavailable.', 'wp-ultimo'), array('status' => 503));
        }
        $record = \WP_Ultimo\Integrations\gdc_self_hosted_route_install($request);
        if (is_wp_error($record)) {
            return $record;
        }
        // Connected external installs only: hub sub-sites and containers get static pages from the hub's own builder later.
        if (($record->type ?? '') !== 'membership' || !method_exists($record, 'state') || $record->state() !== 'connected') {
            return new \WP_Error('not_connected_install', __('Fast pages are for sites connected to gend.me.', 'wp-ultimo'), array('status' => 403));
        }
        $limits = gdc_static_limits($record);
        if ($limits === null) {
            $ref = function_exists('gdc_install_plan_ref') ? gdc_install_plan_ref('content-builder') : null;
            return new \WP_Error('upgrade_required', __('Your dashboard plan does not include fast pages.', 'wp-ultimo'), array('status' => 402, 'unlock_plan' => $ref));
        }
        if ($need_on && (string) $record->get_meta('gdc_static_on', '') !== '1') {
            return new \WP_Error('static_off', __('Fast pages are not switched on for this site.', 'wp-ultimo'), array('status' => 409));
        }
        return array('record' => $record, 'limits' => $limits);
    }
}

if (!function_exists('gdc_static_origin')) {
    /** scheme://host[:port] of a URL, lower case, '' when not http(s). */
    function gdc_static_origin(string $url): string {
        $p = wp_parse_url($url);
        if (!is_array($p) || empty($p['host']) || !in_array(strtolower((string) ($p['scheme'] ?? '')), array('http', 'https'), true)) {
            return '';
        }
        $scheme = strtolower($p['scheme']);
        $port   = isset($p['port']) ? (int) $p['port'] : ($scheme === 'https' ? 443 : 80);
        return $scheme . '://' . strtolower($p['host']) . ':' . $port;
    }
}

/* ----------------------------------------------------------------------
 * Builder API (cluster-internal)
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_static_builder_call')) {
    /**
     * Signed call to the connected builder. Header X-GenD-Builder: <t>.<hmac(secret, purpose|t|sha256(body))>.
     *
     * @param string      $method GET|POST.
     * @param string      $path   /connected/...
     * @param array|null  $body   JSON body.
     * @param string|null $file   Stream the response into this file.
     * @return array|true|\WP_Error
     */
    function gdc_static_builder_call(string $method, string $path, ?array $body = null, ?string $file = null) {
        $secret = gdc_static_builder_secret();
        if ($secret === '') {
            return new \WP_Error('builder_unconfigured', __('The static builder is not configured.', 'wp-ultimo'), array('status' => 503));
        }
        $json = $body === null ? '' : (string) wp_json_encode($body);
        $t    = (string) time();
        $sig  = hash_hmac('sha256', 'connected|' . $t . '|' . hash('sha256', $json), $secret);
        $args = array(
            'method'  => $method,
            'timeout' => $file !== null ? 300 : 15,
            'headers' => array('X-GenD-Builder' => $t . '.' . $sig, 'Content-Type' => 'application/json'),
        );
        if ($json !== '') {
            $args['body'] = $json;
        }
        if ($file !== null) {
            $args['stream']              = true;
            $args['filename']            = $file;
            $args['limit_response_size'] = GDC_STATIC_MAX_BUNDLE + 1;
        }
        $r = wp_remote_request(gdc_static_builder_url() . $path, $args);
        if (is_wp_error($r)) {
            return new \WP_Error('builder_unreachable', __('The static builder could not be reached.', 'wp-ultimo'), array('status' => 503));
        }
        $code = (int) wp_remote_retrieve_response_code($r);
        if ($code >= 300) {
            return new \WP_Error('builder_error', sprintf('Static builder answered %d.', $code), array('status' => 502));
        }
        if ($file !== null) {
            return true;
        }
        $j = json_decode((string) wp_remote_retrieve_body($r), true);
        return is_array($j) ? $j : array();
    }
}

/* ----------------------------------------------------------------------
 * Private bucket (same Google identity as the feature packages)
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_static_gcs')) {
    /**
     * GET (into $file), PUT (from $file) or DELETE one object.
     *
     * @return true|\WP_Error
     */
    function gdc_static_gcs(string $op, string $object, ?string $file = null) {
        $bucket = gdc_static_bucket();
        if ($bucket === '' || !class_exists('\\WP_Ultimo\\Helpers\\GDC_Billing_Client')) {
            return new \WP_Error('bundles_unavailable', __('Static bundle storage is not configured.', 'wp-ultimo'), array('status' => 503));
        }
        $token = \WP_Ultimo\Helpers\GDC_Billing_Client::get_token();
        if (is_wp_error($token)) {
            return new \WP_Error('bundles_unavailable', __('No storage token.', 'wp-ultimo'), array('status' => 503));
        }
        $obj = rawurlencode($object);
        if ($op === 'put') {
            // Streamed upload (bundles can be tens of MB): cURL with an input file, POST uploadType=media.
            $fh = fopen((string) $file, 'rb');
            $ch = curl_init('https://storage.googleapis.com/upload/storage/v1/b/' . rawurlencode($bucket) . '/o?uploadType=media&name=' . $obj);
            curl_setopt_array($ch, array(
                CURLOPT_UPLOAD         => true,
                CURLOPT_CUSTOMREQUEST  => 'POST',
                CURLOPT_INFILE         => $fh,
                CURLOPT_INFILESIZE     => (int) filesize((string) $file),
                CURLOPT_HTTPHEADER     => array('Authorization: Bearer ' . $token, 'Content-Type: application/zip'),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 600,
            ));
            curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            fclose($fh);
            return $code === 200 ? true : new \WP_Error('bundles_unavailable', sprintf('Storage answered %d.', $code), array('status' => 502));
        }
        $url  = 'https://storage.googleapis.com/storage/v1/b/' . rawurlencode($bucket) . '/o/' . $obj . ($op === 'get' ? '?alt=media' : '');
        $args = array('method' => $op === 'delete' ? 'DELETE' : 'GET', 'timeout' => $op === 'get' ? 600 : 20, 'headers' => array('Authorization' => 'Bearer ' . $token));
        if ($op === 'get') {
            $args['stream']   = true;
            $args['filename'] = $file;
        }
        $r    = wp_remote_request($url, $args);
        $code = is_wp_error($r) ? 0 : (int) wp_remote_retrieve_response_code($r);
        if ($op === 'delete') {
            return true; // best effort; a lifecycle rule on the bucket removes leftovers after 7 days
        }
        return $code === 200 ? true : new \WP_Error('no_bundle', __('The static bundle is not available.', 'wp-ultimo'), array('status' => $code === 404 ? 404 : 502));
    }
}

/* ----------------------------------------------------------------------
 * Finalise: builder output -> signed bundle in the bucket
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_static_signed_message')) {
    function gdc_static_signed_message(string $install_id, array $m): string {
        return 'gend-static-bundle|v1|' . $install_id . '|' . $m['build'] . '|' . strtolower((string) $m['sha256']) . '|' . (int) $m['size'] . '|' . (int) $m['created_at'];
    }
}

if (!function_exists('gdc_static_finalize')) {
    /**
     * Fetch a finished bundle from the builder, hash it, sign it, store it, remember it. Locked per install.
     *
     * @param mixed $record Install record.
     * @param array $b      Builder's bundle info {build, size, started_at, pages, failed}.
     * @return array|\WP_Error The new latest manifest.
     */
    function gdc_static_finalize($record, array $b) {
        $install = (string) $record->install_id();
        $build   = (string) ($b['build'] ?? '');
        if (!preg_match('/^[0-9]{8}T[0-9]{6}-[a-z0-9]{4,12}$/', $build)) {
            return new \WP_Error('bad_build', 'Builder returned a bad build id.', array('status' => 502));
        }
        $lock = 'gdc_static_fin_' . md5($install);
        if (get_site_transient($lock)) {
            return new \WP_Error('busy', __('The build is being stored.', 'wp-ultimo'), array('status' => 409));
        }
        set_site_transient($lock, 1, 10 * MINUTE_IN_SECONDS);
        $tmp = wp_tempnam('gdc-static');
        try {
            $r = gdc_static_builder_call('GET', '/connected/bundle?install=' . rawurlencode($install) . '&build=' . rawurlencode($build), null, $tmp);
            if (is_wp_error($r)) {
                return $r;
            }
            clearstatcache(true, $tmp);
            $size = (int) filesize($tmp);
            if ($size <= 0 || $size > GDC_STATIC_MAX_BUNDLE) {
                return new \WP_Error('bad_bundle', 'Bundle size out of range.', array('status' => 502));
            }
            $m = array(
                'build'       => $build,
                'sha256'      => hash_file('sha256', $tmp),
                'size'        => $size,
                'created_at'  => (int) ($b['started_at'] ?? time()),   // render start: guest nonces age from here
                'manifest_at' => (int) ($b['started_at'] ?? time()),
                'pages'       => (int) ($b['pages'] ?? 0),
                'failed'      => count((array) ($b['failed'] ?? array())),
            );
            $m['signature'] = Self_Hosted_Helper::sign_body(gdc_static_signed_message($install, $m));
            $object         = 'static/' . $install . '/' . $build . '.zip';
            $up             = gdc_static_gcs('put', $object, $tmp);
            if (is_wp_error($up)) {
                return $up;
            }
            $m['object'] = $object;
            $objects     = (array) $record->get_meta('gdc_static_objects', array());
            $objects[]   = $object;
            foreach (array_slice($objects, 0, -2) as $old) {
                gdc_static_gcs('delete', (string) $old);
            }
            $record->update_meta('gdc_static_objects', array_values(array_slice($objects, -2)));
            $record->update_meta('gdc_static_latest', $m);
            error_log(sprintf('[gdc-static] stored %s for install %s (%d bytes, %d pages)', $build, $install, $size, $m['pages']));
            return $m;
        } finally {
            @unlink($tmp);
            delete_site_transient($lock);
        }
    }
}

/* ----------------------------------------------------------------------
 * Routes
 * ---------------------------------------------------------------------- */

if (!function_exists('gdc_static_route_enable')) {
    function gdc_static_route_enable(\WP_REST_Request $request) {
        $g = gdc_static_guard($request, false);
        if (is_wp_error($g)) {
            return $g;
        }
        if (!gdc_static_enabled($g['record'])) {
            return new \WP_Error('static_disabled', __('Fast pages are switched off on gend.me right now.', 'wp-ultimo'), array('status' => 503));
        }
        $body   = (array) $request->get_json_params();
        $secret = isset($body['secret']) && is_string($body['secret']) ? $body['secret'] : '';
        $home   = isset($body['home']) && is_string($body['home']) ? $body['home'] : '';
        if (!preg_match('/^[A-Za-z0-9_-]{43,86}$/', $secret)) {
            return new \WP_Error('bad_secret', __('Invalid request.', 'wp-ultimo'), array('status' => 400));
        }
        // The builder only ever renders the address proved at connect: the site must still live there.
        $known = gdc_static_origin((string) $g['record']->get_meta('gdc_external_url', ''));
        if ($known === '' || $known !== gdc_static_origin($home)) {
            return new \WP_Error('origin_mismatch', __('This site now lives at a different address than when it connected. Reconnect it first.', 'wp-ultimo'), array('status' => 409));
        }
        gdc_static_secret_put($g['record'], $secret);
        $g['record']->update_meta('gdc_static_on', '1');
        return rest_ensure_response(array('ok' => true, 'limits' => $g['limits']));
    }
}

if (!function_exists('gdc_static_route_disable')) {
    function gdc_static_route_disable(\WP_REST_Request $request) {
        $g = gdc_static_guard($request, false);
        if (is_wp_error($g) && $g->get_error_code() !== 'upgrade_required') {
            return $g;
        }
        $record = is_wp_error($g) ? \WP_Ultimo\Integrations\gdc_self_hosted_route_install($request) : $g['record'];
        if (is_wp_error($record)) {
            return $record;
        }
        foreach ((array) $record->get_meta('gdc_static_objects', array()) as $o) {
            gdc_static_gcs('delete', (string) $o);
        }
        foreach (array('gdc_static_on', 'gdc_static_secret', 'gdc_static_job', 'gdc_static_latest', 'gdc_static_objects') as $k) {
            $record->delete_meta($k);
        }
        gdc_static_builder_call('POST', '/connected/forget', array('install_id' => (string) $record->install_id()));
        return rest_ensure_response(array('ok' => true));
    }
}

if (!function_exists('gdc_static_route_build')) {
    function gdc_static_route_build(\WP_REST_Request $request) {
        $g = gdc_static_guard($request);
        if (is_wp_error($g)) {
            return $g;
        }
        $record = $g['record'];
        if (!gdc_static_enabled($record)) {
            return new \WP_Error('static_disabled', __('Fast pages are switched off on gend.me right now.', 'wp-ultimo'), array('status' => 503));
        }
        if ((string) $record->get_meta('gdc_static_kill', '') === '1') {
            return new \WP_Error('static_killed', __('Fast pages are paused for this site by gend.me.', 'wp-ultimo'), array('status' => 423));
        }
        $secret = gdc_static_secret_get($record);
        if ($secret === '') {
            return new \WP_Error('static_rekey', __('Register the site key again.', 'wp-ultimo'), array('status' => 409));
        }
        $body    = (array) $request->get_json_params();
        $changed = array();
        foreach (array_slice((array) ($body['changed'] ?? array()), 0, 200) as $p) {
            $p = is_string($p) ? $p : '';
            if ($p !== '' && $p[0] === '/' && strlen($p) <= 1024 && strpos($p, '..') === false && strpos($p, '//') === false && !preg_match('/[\x00-\x20\x7f\\\\?#]/', $p)) {
                $changed[] = $p;
            }
        }
        $mode = $changed ? 'incremental' : 'full';
        $now  = time();
        // Per-day budget (UTC).
        $count = (array) $record->get_meta('gdc_static_count', array());
        $day   = gmdate('Ymd', $now);
        $n     = ($count['day'] ?? '') === $day ? (int) ($count['n'] ?? 0) : 0;
        if ($n >= $g['limits']['builds_per_day']) {
            return new \WP_Error('static_budget', __('This site has used today\'s builds. Edits stay live through WordPress until tomorrow\'s build.', 'wp-ultimo'), array('status' => 429));
        }
        if ($mode === 'full' && $now - (int) $record->get_meta('gdc_static_last_full', 0) < 10 * MINUTE_IN_SECONDS) {
            return new \WP_Error('static_soon', __('A full build ran less than 10 minutes ago.', 'wp-ultimo'), array('status' => 429));
        }
        $job = strtolower(wp_generate_password(16, false, false));
        $exp = $now + 3 * HOUR_IN_SECONDS - 60;
        $install = (string) $record->install_id();
        $r = gdc_static_builder_call('POST', '/connected/build', array(
            'install_id' => $install,
            'job_id'     => $job,
            'site'       => (string) $record->get_meta('gdc_external_url', ''),
            'mode'       => $mode,
            'changed'    => $changed,
            'limit'      => $g['limits']['pages'],
            'exp'        => $exp,
            'key'        => hash_hmac('sha256', 'gend-static-job|v1|' . $install . '|' . $job . '|' . $exp, $secret),
        ));
        if (is_wp_error($r)) {
            return $r;
        }
        $record->update_meta('gdc_static_count', array('day' => $day, 'n' => $n + 1));
        if ($mode === 'full') {
            $record->update_meta('gdc_static_last_full', $now);
        }
        $record->update_meta('gdc_static_job', array('id' => $job, 'state' => 'queued', 'mode' => $mode, 'at' => $now, 'error' => ''));
        return rest_ensure_response(array('job' => $job, 'mode' => $mode, 'queued' => (int) ($r['position'] ?? 0)));
    }
}

if (!function_exists('gdc_static_public_manifest')) {
    function gdc_static_public_manifest(array $m, string $install): array {
        return array(
            'build'       => (string) $m['build'],
            'sha256'      => (string) $m['sha256'],
            'size'        => (int) $m['size'],
            'created_at'  => (int) $m['created_at'],
            'manifest_at' => (int) ($m['manifest_at'] ?? $m['created_at']),
            'signature'   => (string) $m['signature'],
            'pages'       => (int) ($m['pages'] ?? 0),
            'package_url' => rest_url('gdc-app-manager/v1/install/' . rawurlencode($install) . '/static/download') . '?build=' . rawurlencode((string) $m['build']),
        );
    }
}

if (!function_exists('gdc_static_route_latest')) {
    function gdc_static_route_latest(\WP_REST_Request $request) {
        $g = gdc_static_guard($request);
        if (is_wp_error($g)) {
            return $g;
        }
        $record  = $g['record'];
        $install = (string) $record->install_id();
        $kill    = !gdc_static_enabled($record) || (string) $record->get_meta('gdc_static_kill', '') === '1';
        $job     = (array) $record->get_meta('gdc_static_job', array());
        $latest  = (array) $record->get_meta('gdc_static_latest', array());
        if (!$kill && !empty($job['id']) && in_array($job['state'] ?? '', array('queued', 'building'), true)) {
            $s = gdc_static_builder_call('GET', '/connected/status?install=' . rawurlencode($install));
            if (!is_wp_error($s)) {
                $bs = (string) ($s['state'] ?? '');
                $bj = (string) ($s['job_id'] ?? '');
                if ($bj === $job['id'] && $bs === 'done' && !empty($s['bundle']) && ($s['bundle']['build'] ?? '') !== ($latest['build'] ?? '')) {
                    $m = gdc_static_finalize($record, (array) $s['bundle']);
                    if (!is_wp_error($m)) {
                        $latest       = $m;
                        $job['state'] = 'done';
                    } elseif ($m->get_error_code() !== 'busy') {
                        $job['state'] = 'failed';
                        $job['error'] = $m->get_error_message();
                    }
                } elseif ($bj === $job['id'] && in_array($bs, array('failed', 'done'), true)) {
                    $job['state'] = $bs;
                    $job['error'] = mb_substr((string) ($s['error'] ?? ''), 0, 300);
                } elseif ($bs === 'building' || $bs === 'queued') {
                    $job['state'] = $bs;
                } elseif ($bs === 'idle' && time() - (int) ($job['at'] ?? 0) > 15 * MINUTE_IN_SECONDS) {
                    $job['state'] = 'failed'; // the builder restarted and lost the queue
                    $job['error'] = 'The builder restarted; ask for a new build.';
                }
                $record->update_meta('gdc_static_job', $job);
            }
        }
        return rest_ensure_response(array(
            'kill'   => $kill,
            'limits' => $g['limits'],
            'job'    => $job ? array('id' => (string) ($job['id'] ?? ''), 'state' => (string) ($job['state'] ?? ''), 'mode' => (string) ($job['mode'] ?? ''), 'error' => (string) ($job['error'] ?? '')) : null,
            'build'  => (!$kill && !empty($latest['build'])) ? gdc_static_public_manifest($latest, $install) : null,
        ));
    }
}

if (!function_exists('gdc_static_route_download')) {
    function gdc_static_route_download(\WP_REST_Request $request) {
        $g = gdc_static_guard($request);
        if (is_wp_error($g)) {
            return $g;
        }
        $latest = (array) $g['record']->get_meta('gdc_static_latest', array());
        $build  = (string) $request->get_param('build');
        if (empty($latest['object']) || !hash_equals((string) ($latest['build'] ?? ''), $build)) {
            return new \WP_Error('no_bundle', __('Not found.', 'wp-ultimo'), array('status' => 404));
        }
        $tmp = wp_tempnam('gdc-static-dl');
        $r   = gdc_static_gcs('get', (string) $latest['object'], $tmp);
        clearstatcache(true, $tmp);
        if (is_wp_error($r) || (int) filesize($tmp) !== (int) $latest['size']) {
            @unlink($tmp);
            return is_wp_error($r) ? $r : new \WP_Error('no_bundle', __('The static bundle is not available.', 'wp-ultimo'), array('status' => 502));
        }
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        nocache_headers();
        header('Content-Type: application/zip');
        header('Content-Length: ' . (int) $latest['size']);
        header('Content-Disposition: attachment; filename="static-' . $build . '.zip"');
        header('X-Content-Type-Options: nosniff');
        readfile($tmp);
        @unlink($tmp);
        exit;
    }
}

add_action('rest_api_init', function () {
    $routes = array(
        'enable'   => array('POST', 'gdc_static_route_enable'),
        'disable'  => array('POST', 'gdc_static_route_disable'),
        'build'    => array('POST', 'gdc_static_route_build'),
        'latest'   => array('GET', 'gdc_static_route_latest'),
        'download' => array('GET', 'gdc_static_route_download'),
    );
    foreach ($routes as $leaf => $r) {
        register_rest_route('gdc-app-manager/v1', '/install/(?P<install_id>[a-z0-9-]+)/static/' . $leaf, array(
            'methods'             => $r[0],
            'callback'            => $r[1],
            'permission_callback' => '__return_true', // the install token is verified inside (gdc_static_guard), like every install route
        ));
    }
});

/* ----------------------------------------------------------------------
 * Operator commands (network admins / kubectl exec only)
 * ---------------------------------------------------------------------- */

if (defined('WP_CLI') && WP_CLI) {
    \WP_CLI::add_command('gdc-static', new class {
        /**
         * Global switch: wp gdc-static global on|off
         */
        public function global($args) {
            update_site_option('gdc_static_connected_enabled', ($args[0] ?? '') === 'on' ? '1' : '0');
            \WP_CLI::success('gdc_static_connected_enabled = ' . get_site_option('gdc_static_connected_enabled'));
        }

        /**
         * Pilot list while the global switch is off: wp gdc-static pilot add|remove <install_id>
         */
        public function pilot($args) {
            $list = array_map('strval', (array) get_site_option('gdc_static_connected_pilot', array()));
            $id   = (string) ($args[1] ?? '');
            if (!Self_Hosted_Helper::find_install($id)) {
                \WP_CLI::error('Unknown install.');
            }
            $list = ($args[0] ?? '') === 'remove' ? array_values(array_diff($list, array($id))) : array_values(array_unique(array_merge($list, array($id))));
            update_site_option('gdc_static_connected_pilot', $list);
            \WP_CLI::success(count($list) . ' pilot install(s).');
        }

        /**
         * One site: wp gdc-static kill <install_id> [--lift]
         */
        public function kill($args, $assoc) {
            $record = Self_Hosted_Helper::find_install((string) ($args[0] ?? ''));
            if (!$record) {
                \WP_CLI::error('Unknown install.');
            }
            $record->update_meta('gdc_static_kill', empty($assoc['lift']) ? '1' : '');
            \WP_CLI::success(empty($assoc['lift']) ? 'Killed (the site stops serving at its next check, within an hour).' : 'Lifted.');
        }

        /**
         * State of one site (no secrets): wp gdc-static status <install_id>
         */
        public function status($args) {
            $record = Self_Hosted_Helper::find_install((string) ($args[0] ?? ''));
            if (!$record) {
                \WP_CLI::error('Unknown install.');
            }
            $latest = (array) $record->get_meta('gdc_static_latest', array());
            unset($latest['signature']);
            \WP_CLI::log(wp_json_encode(array(
                'on'      => $record->get_meta('gdc_static_on', ''),
                'kill'    => $record->get_meta('gdc_static_kill', ''),
                'secret'  => gdc_static_secret_get($record) !== '' ? 'set' : 'missing',
                'job'     => $record->get_meta('gdc_static_job', array()),
                'latest'  => $latest,
                'count'   => $record->get_meta('gdc_static_count', array()),
                'limits'  => gdc_static_limits($record),
            ), JSON_PRETTY_PRINT));
        }
    });
}
