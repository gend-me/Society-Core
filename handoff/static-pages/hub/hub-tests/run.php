<?php
/**
 * Hub fast-pages routes with stubs (no WordPress, no network):
 *   php run.php <hub file> <plugin dir>
 * Checks: plan limits, secret at rest round trip, origin check on enable, budget + 10-minute full limit, and that the
 * job key + header the hub/builder produce verify in the PLUGIN's own code (interop of the HMAC channel).
 */
// phpcs:ignoreFile
namespace WP_Ultimo\Helpers {
	class Self_Hosted_Helper {
		public static $kp;
		public static function sign_body($b) { return base64_encode(sodium_crypto_sign_detached((string) $b, sodium_crypto_sign_secretkey(self::$kp))); }
		public static function find_install($id) { return $GLOBALS['rec']; }
	}
}
namespace WP_Ultimo\Integrations {
	function gdc_self_hosted_route_install($req) { return $GLOBALS['token_ok'] ? $GLOBALS['rec'] : new \WP_Error('unauthorized', 'no', array('status' => 401)); }
}
namespace {
	[, $hubFile, $pluginDir] = $argv;
	define('ABSPATH', __DIR__ . '/');
	define('MINUTE_IN_SECONDS', 60);
	define('HOUR_IN_SECONDS', 3600);
	define('DAY_IN_SECONDS', 86400);
	$GLOBALS['site_opt'] = array('gdc_static_connected_enabled' => '0', 'gdc_static_connected_pilot' => array());
	$GLOBALS['builder_calls'] = array();
	class WP_Error { public $c, $m, $d; function __construct($c = '', $m = '', $d = null) { $this->c = $c; $this->m = $m; $this->d = $d; } function get_error_code() { return $this->c; } function get_error_message() { return $this->m; } function get_error_data() { return $this->d; } }
	function is_wp_error($x) { return $x instanceof WP_Error; }
	function __($s) { return $s; }
	function add_action() {}
	function get_site_option($k, $d = false) { return $GLOBALS['site_opt'][$k] ?? $d; }
	function update_site_option($k, $v) { $GLOBALS['site_opt'][$k] = $v; }
	function untrailingslashit($s) { return rtrim($s, '/'); }
	function wp_salt() { return 'test-salt-not-secret'; }
	function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
	function wp_json_encode($x) { return json_encode($x); }
	function rest_ensure_response($x) { return $x; }
	function rest_url($p) { return 'https://gend.me/wp-json/' . $p; }
	function wp_generate_password($n) { return substr(bin2hex(random_bytes($n)), 0, $n); }
	function get_site_transient() { return false; }
	function set_site_transient() {}
	function delete_site_transient() {}
	function wp_remote_request($url, $args) { $GLOBALS['builder_calls'][] = array($url, $args); return array('code' => 202, 'body' => '{"accepted":true,"position":1}'); }
	function wp_remote_retrieve_response_code($r) { return $r['code']; }
	function wp_remote_retrieve_body($r) { return $r['body']; }
	function gdc_install_effective_plan($r) { return array('rank' => $GLOBALS['rank']); }
	function gdc_install_plan_ref($s) { return array('slug' => $s); }
	define('GDC_STATIC_BUILDER_SECRET', 'builder-test-secret');
	class Rec {
		public $type = 'membership'; public $meta = array();
		function install_id() { return '6f1c1d0e-1111-4222-8333-944455556666'; }
		function state() { return 'connected'; }
		function get_meta($k, $d = '') { return $this->meta[$k] ?? $d; }
		function update_meta($k, $v) { $this->meta[$k] = $v; }
		function delete_meta($k) { unset($this->meta[$k]); }
	}
	class Req { public $p; function __construct($p) { $this->p = $p; } function get_json_params() { return $this->p; } function get_param($k) { return $this->p[$k] ?? null; } }
	// The hub functions type-hint \WP_REST_Request: alias the stub.
	class_alias('Req', 'WP_REST_Request');
	require $hubFile;

	$fails = 0; $n = 0;
	$check = function ($name, $ok) use (&$fails, &$n) { $n++; if (!$ok) { $fails++; } echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; };

	$GLOBALS['rec'] = new Rec();
	$GLOBALS['rec']->meta['gdc_external_url'] = 'https://member.example';
	$GLOBALS['token_ok'] = true;
	\WP_Ultimo\Helpers\Self_Hosted_Helper::$kp = sodium_crypto_sign_keypair();

	$GLOBALS['rank'] = 0;
	$check('free plan: no fast pages (402)', is_wp_error($e = gdc_static_route_enable(new Req(array()))) && $e->get_error_code() === 'upgrade_required');
	$GLOBALS['rank'] = 1;
	$check('limits for rank 1', gdc_static_limits($GLOBALS['rec'])['pages'] === 100);
	$GLOBALS['rank'] = 3;
	$check('limits for rank 3', gdc_static_limits($GLOBALS['rec'])['builds_per_day'] === 48);
	$GLOBALS['token_ok'] = false;
	$check('bad token refused', is_wp_error(gdc_static_route_enable(new Req(array()))));
	$GLOBALS['token_ok'] = true;
	$secret = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
	$check('global off + not pilot: enable refused', is_wp_error($e = gdc_static_route_enable(new Req(array('secret' => $secret, 'home' => 'https://member.example/')))) && $e->get_error_code() === 'static_disabled');
	$GLOBALS['site_opt']['gdc_static_connected_pilot'] = array('6f1c1d0e-1111-4222-8333-944455556666');
	$check('enable refuses another origin', is_wp_error($e = gdc_static_route_enable(new Req(array('secret' => $secret, 'home' => 'https://evil.example/')))) && $e->get_error_code() === 'origin_mismatch');
	$check('enable refuses a short secret', is_wp_error(gdc_static_route_enable(new Req(array('secret' => 'short', 'home' => 'https://member.example/')))));
	$r = gdc_static_route_enable(new Req(array('secret' => $secret, 'home' => 'https://member.example/')));
	$check('pilot install can enable', is_array($r) && $r['ok'] === true);
	$check('secret stored encrypted, not in clear', strpos((string) $GLOBALS['rec']->meta['gdc_static_secret'], $secret) === false && gdc_static_secret_get($GLOBALS['rec']) === $secret);

	$r = gdc_static_route_build(new Req(array('reason' => 'manual', 'changed' => array())));
	$check('full build queued', is_array($r) && $r['mode'] === 'full');
	$call = json_decode($GLOBALS['builder_calls'][0][1]['body'], true);
	$check('builder gets the record URL, not a request value', $call['site'] === 'https://member.example');
	$check('builder call is HMAC signed with body hash', (function () use ($call) {
		[$t, $sig] = explode('.', $GLOBALS['builder_calls'][0][1]['headers']['X-GenD-Builder']);
		return hash_equals(hash_hmac('sha256', 'connected|' . $t . '|' . hash('sha256', $GLOBALS['builder_calls'][0][1]['body']), 'builder-test-secret'), $sig);
	})());
	$check('builder never receives the site secret', strpos($GLOBALS['builder_calls'][0][1]['body'], $secret) === false);
	$check('second full build within 10 minutes refused', is_wp_error($e = gdc_static_route_build(new Req(array()))) && $e->get_error_code() === 'static_soon');
	$r = gdc_static_route_build(new Req(array('changed' => array('/about/', '/../etc/', 'http://x/', '/ok?x=1'))));
	$call2 = json_decode(end($GLOBALS['builder_calls'])[1]['body'], true);
	$check('incremental keeps only clean paths', is_array($r) && $call2['changed'] === array('/about/'));

	// Interop: the plugin verifies a header made from the hub's job key.
	define('WPMU_PLUGIN_DIR', sys_get_temp_dir());
	function apply_filters($h, $v) { return $v; }
	function add_filter() {}
	function is_admin() { return false; }
	function is_multisite() { return false; }
	function get_option($k, $d = false) { return $d; }
	require $pluginDir . '/inc/static-serve.php';
	$t   = time();
	$hdr = 'v1.' . $call['job_id'] . '.' . $call['exp'] . '.' . $t . '.' . hash_hmac('sha256', 'render|' . $t, $call['key']);
	$check('plugin verifies the hub-derived job key', gend_society_static_verify_header($hdr, 'render', $secret, '6f1c1d0e-1111-4222-8333-944455556666'));
	$check('job key for another install fails in the plugin', !gend_society_static_verify_header($hdr, 'render', $secret, 'another'));

	// Budget.
	$GLOBALS['rec']->meta['gdc_static_count'] = array('day' => gmdate('Ymd'), 'n' => 48);
	$check('daily budget enforced', is_wp_error($e = gdc_static_route_build(new Req(array('changed' => array('/x/'))))) && $e->get_error_code() === 'static_budget');

	// Kill.
	$GLOBALS['rec']->meta['gdc_static_kill'] = '1';
	$l = gdc_static_route_latest(new Req(array()));
	$check('latest reports kill and hides the build', is_array($l) && $l['kill'] === true && $l['build'] === null);

	// Signature on a stored manifest verifies with the plugin's message format.
	$m = array('build' => '20261226T120000-ab12', 'sha256' => str_repeat('a', 64), 'size' => 10, 'created_at' => 1798000000);
	$sig = \WP_Ultimo\Helpers\Self_Hosted_Helper::sign_body(gdc_static_signed_message('6f1c1d0e-1111-4222-8333-944455556666', $m));
	$plugin_msg = 'gend-static-bundle|v1|6f1c1d0e-1111-4222-8333-944455556666|' . $m['build'] . '|' . $m['sha256'] . '|10|1798000000';
	$check('hub signs the exact message the plugin checks', sodium_crypto_sign_verify_detached(base64_decode($sig), $plugin_msg, sodium_crypto_sign_publickey(\WP_Ultimo\Helpers\Self_Hosted_Helper::$kp)));

	echo "\n" . ($n - $fails) . '/' . $n . " passed\n";
	exit($fails ? 1 : 0);
}
