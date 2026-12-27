<?php
/**
 * gend.me AI editing for a connected site (Plan C, 2026-12-26).
 *
 * Lets Leo (the gend.me chat) and the gend.me Claude connector read and edit THIS site's content after the site's
 * administrator turned it on here. Same safety model as web apps hosted on gend.me: drafts and ordinary edits save at
 * once; anything visitors see (publishing, editing a published post or page, header / footer / templates) only runs
 * after the member clicked Confirm on gend.me, and this site checks that claim itself.
 *
 * Manifest: tier customer, needs standalone + paired. Full build only (wordpress.org build excludes it, like
 * support-access.php: remote editing).
 *
 * Channel: POST gs/v1/ai-edit. No cookie, no password, no application password. Every request carries
 *   X-Gend-Signature   base64 Ed25519 detached signature by the gend.me signing key this site received when it
 *                      connected (gend_society_gend_pubkey), over "gend-ai-edit-v1|" . raw body. The prefix keeps
 *                      these signatures apart from every other signed gend.me request (support access, agents).
 *   X-Gend-Grant-Mac   hex HMAC-SHA256 over the same message with this site's own grant key: 32 random bytes made
 *                      here when the administrator turned access on, sent once to gend.me sealed to its key.
 *                      Turning access off deletes the key here first, so gend.me can no longer call, whatever it holds.
 * Body (JSON): v=1, typ=gend-ai-edit, install_id, aud, iat, exp (<= iat + 300), jti (single use), actor {id, name},
 * group_id, op {method GET|POST, route, query, body}, optional confirm {id, at, by}.
 *
 * Only these operations run (everything else is refused before any code of WordPress runs it):
 *   GET  /                                     site name, description, address
 *   GET  /wp/v2/{posts|pages|product}[/<id>]   lists and single items
 *   GET  /wp/v2/media                          media library list
 *   GET  /wp/v2/{template-parts|templates}[/<theme>//<slug>]
 *   POST /wp/v2/{posts|pages|product}[/<id>]   title, content, excerpt, status only (needs level "edit")
 *   POST /wp/v2/{template-parts|templates}/<theme>//<slug>   content only (always needs confirm)
 * They run through WordPress's own REST API (rest_do_request) as a dedicated local user ("gend.me AI") that can't
 * sign in, has only "read" outside these calls and never gets delete, plugin, theme-install, user or settings rights.
 *
 * Options (gend_society_ prefixed, removed by uninstall.php and on disconnect):
 *   gend_society_ai_edit_level      off | read | edit
 *   gend_society_ai_edit_key        base64 grant key (not autoloaded; never printed, logged or returned)
 *   gend_society_ai_edit_kid        first 12 hex of sha256(key): shown to the administrator, logged on both sides
 *   gend_society_ai_edit_granted    {at, by}
 *   gend_society_ai_edit_user       local user id of "gend.me AI"
 *   gend_society_ai_edit_log        last 200 calls {t, who, op, target, result, confirm}
 *   gend_society_ai_edit_rate       {window, count}
 *   gend_society_ai_edit_jti_<h>    replay guard rows (one per request id, purged after 10 minutes)
 *   gend_society_ai_edit_cfm_<id>_<n>  uses of one confirm id (n = 1..3: the save and, if the check after it fails,
 *                                  the undo)
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_AI_EDIT_PREFIX      = 'gend-ai-edit-v1|';
const GEND_SOCIETY_AI_EDIT_MAX_AGE     = 300;
const GEND_SOCIETY_AI_EDIT_SKEW        = 60;
const GEND_SOCIETY_AI_EDIT_CONFIRM_TTL = 900;
const GEND_SOCIETY_AI_EDIT_CONFIRM_MAX = 3;
const GEND_SOCIETY_AI_EDIT_MAX_BODY    = 4194304;
const GEND_SOCIETY_AI_EDIT_RATE        = 120;
const GEND_SOCIETY_AI_EDIT_LOG_MAX     = 200;
const GEND_SOCIETY_AI_EDIT_ROLE        = 'gend_ai_editor';

add_action( 'rest_api_init', 'gend_society_ai_edit_register_routes' );
add_filter( 'rest_authentication_errors', 'gend_society_ai_edit_rest_auth_bypass', 999 );
add_filter( 'user_has_cap', 'gend_society_ai_edit_user_has_cap', 10, 4 );
add_filter( 'authenticate', 'gend_society_ai_edit_block_login', 100, 2 );
add_filter( 'wp_is_application_passwords_available_for_user', 'gend_society_ai_edit_no_app_passwords', 10, 2 );
add_action( 'admin_menu', 'gend_society_ai_edit_admin_menu' );
add_action( 'admin_post_gend_society_ai_edit_save', 'gend_society_ai_edit_handle_save' );
add_action( 'gend_society_ai_edit_purge', 'gend_society_ai_edit_purge_rows' );

/* ---------------------------------------------------------------------------------------------------------------------
 * State
 * ------------------------------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_ai_edit_level' ) ) {
	/**
	 * Current access level: off, read or edit. Anything but a stored grant key with a connection is off.
	 */
	function gend_society_ai_edit_level(): string {
		$level = (string) get_option( 'gend_society_ai_edit_level', 'off' );
		if ( ! in_array( $level, array( 'read', 'edit' ), true ) ) {
			return 'off';
		}
		if ( '' === gend_society_ai_edit_key_raw() || '' === (string) get_option( 'gend_society_install_token', '' ) || '' === (string) get_option( 'gend_society_gend_pubkey', '' ) ) {
			return 'off';
		}
		return $level;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_key_raw' ) ) {
	/**
	 * The raw 32-byte grant key, '' when there is none.
	 */
	function gend_society_ai_edit_key_raw(): string {
		$b64 = (string) get_option( 'gend_society_ai_edit_key', '' );
		$raw = '' !== $b64 ? base64_decode( $b64, true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- stored key material, strict decode.
		return ( is_string( $raw ) && 32 === strlen( $raw ) ) ? $raw : '';
	}
}

if ( ! function_exists( 'gend_society_ai_edit_forget' ) ) {
	/**
	 * Turn access off on this site at once (key first), then remove the local AI user's rights. Used by Turn off,
	 * Rotate (before the new key) and disconnect. Never needs gend.me to answer.
	 *
	 * @param bool $remove_user Also delete the gend.me AI user (its content is given to the connection owner).
	 */
	function gend_society_ai_edit_forget( bool $remove_user = false ): void {
		delete_option( 'gend_society_ai_edit_key' );
		delete_option( 'gend_society_ai_edit_kid' );
		update_option( 'gend_society_ai_edit_level', 'off', false );
		delete_option( 'gend_society_ai_edit_granted' );
		if ( $remove_user ) {
			$uid = (int) get_option( 'gend_society_ai_edit_user', 0 );
			if ( $uid > 0 && get_user_meta( $uid, 'gend_society_ai_user', true ) ) {
				if ( ! function_exists( 'wp_delete_user' ) ) {
					require_once ABSPATH . 'wp-admin/includes/user.php';
				}
				$owner = gend_society_ai_edit_owner_id();
				wp_delete_user( $uid, $owner > 0 && $owner !== $uid ? $owner : null );
			}
			delete_option( 'gend_society_ai_edit_user' );
		}
	}
}

if ( ! function_exists( 'gend_society_ai_edit_owner_id' ) ) {
	/**
	 * The local user who owns the gend.me connection (new content is theirs), 0 when unknown.
	 */
	function gend_society_ai_edit_owner_id(): int {
		$conn  = get_option( 'gend_society_connection', array() );
		$owner = is_array( $conn ) ? (int) ( $conn['owner_user_id'] ?? 0 ) : 0;
		return ( $owner > 0 && user_can( $owner, 'edit_others_posts' ) ) ? $owner : 0;
	}
}

/* ---------------------------------------------------------------------------------------------------------------------
 * The gend.me AI user
 * ------------------------------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_ai_edit_user_id' ) ) {
	/**
	 * Id of the local "gend.me AI" user, created on first use. It has only "read" outside a verified call, can't
	 * sign in and can't have application passwords.
	 */
	function gend_society_ai_edit_user_id(): int {
		$uid = (int) get_option( 'gend_society_ai_edit_user', 0 );
		if ( $uid > 0 && get_userdata( $uid ) && get_user_meta( $uid, 'gend_society_ai_user', true ) ) {
			return $uid;
		}
		if ( ! get_role( GEND_SOCIETY_AI_EDIT_ROLE ) ) {
			add_role( GEND_SOCIETY_AI_EDIT_ROLE, __( 'gend.me AI (connected editing)', 'gend-society' ), array( 'read' => true ) );
		}
		$login = 'gendme-ai';
		if ( username_exists( $login ) ) {
			$login = 'gendme-ai-' . strtolower( wp_generate_password( 6, false ) );
		}
		$uid = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_pass'    => wp_generate_password( 64, true, true ),
				'display_name' => 'gend.me AI',
				'role'         => GEND_SOCIETY_AI_EDIT_ROLE,
			)
		);
		if ( is_wp_error( $uid ) ) {
			return 0;
		}
		update_user_meta( (int) $uid, 'gend_society_ai_user', 1 );
		update_option( 'gend_society_ai_edit_user', (int) $uid, false );
		return (int) $uid;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_acting' ) ) {
	/**
	 * Whether a verified gend.me call is running right now (the only time the AI user has editing rights).
	 *
	 * @param bool|null $set Set the flag (internal).
	 */
	function gend_society_ai_edit_acting( ?bool $set = null ): bool {
		static $on = false;
		if ( null !== $set ) {
			$on = $set;
		}
		return $on;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_caps' ) ) {
	/**
	 * Capabilities the AI user has during a verified call. No delete_*, no users, plugins, themes, options or files.
	 * edit_theme_options is there for template parts only (the route list allows nothing else that needs it).
	 *
	 * @param string $level read | edit.
	 * @return string[]
	 */
	function gend_society_ai_edit_caps( string $level ): array {
		$read = array( 'read', 'read_private_posts', 'read_private_pages', 'read_private_products', 'edit_posts', 'edit_pages', 'edit_others_posts', 'edit_others_pages', 'edit_published_posts', 'edit_published_pages', 'edit_private_posts', 'edit_private_pages', 'edit_products', 'edit_others_products', 'edit_published_products', 'edit_private_products', 'edit_theme_options' );
		if ( 'edit' !== $level ) {
			// context=edit reads need the edit_* capabilities; the route list refuses every write at this level.
			return $read;
		}
		return array_merge( $read, array( 'publish_posts', 'publish_pages', 'publish_products', 'unfiltered_html' ) );
	}
}

if ( ! function_exists( 'gend_society_ai_edit_user_has_cap' ) ) {
	/**
	 * user_has_cap: grants the AI user its capabilities only while a verified call runs.
	 *
	 * @param array   $allcaps All capabilities.
	 * @param array   $caps    Required primitive capabilities.
	 * @param array   $args    Arguments.
	 * @param WP_User $user    User.
	 * @return array
	 */
	function gend_society_ai_edit_user_has_cap( $allcaps, $caps, $args, $user ) {
		if ( ! gend_society_ai_edit_acting() || ! ( $user instanceof WP_User ) || (int) $user->ID !== (int) get_option( 'gend_society_ai_edit_user', 0 ) ) {
			return $allcaps;
		}
		foreach ( gend_society_ai_edit_caps( gend_society_ai_edit_level() ) as $cap ) {
			$allcaps[ $cap ] = true;
		}
		return $allcaps;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_block_login' ) ) {
	/**
	 * authenticate: the AI user never signs in (password, cookie or any other way through wp_authenticate).
	 *
	 * @param WP_User|WP_Error|null $user     Result so far.
	 * @param string                $username Login name.
	 * @return WP_User|WP_Error|null
	 */
	function gend_society_ai_edit_block_login( $user, $username ) {
		if ( $user instanceof WP_User && get_user_meta( $user->ID, 'gend_society_ai_user', true ) ) {
			return new WP_Error( 'gend_ai_user', __( 'This account is used by gend.me AI editing and cannot sign in.', 'gend-society' ) );
		}
		return $user;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_no_app_passwords' ) ) {
	/**
	 * No application passwords for the AI user.
	 *
	 * @param bool    $available Current answer.
	 * @param WP_User $user      User.
	 */
	function gend_society_ai_edit_no_app_passwords( $available, $user ) {
		return ( $user instanceof WP_User && get_user_meta( $user->ID, 'gend_society_ai_user', true ) ) ? false : $available;
	}
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Route + verification
 * ------------------------------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_ai_edit_register_routes' ) ) {
	/**
	 * POST gs/v1/ai-edit. The permission callback IS the signature + grant-key check.
	 */
	function gend_society_ai_edit_register_routes(): void {
		register_rest_route(
			'gs/v1',
			'/ai-edit',
			array(
				'methods'             => 'POST',
				'callback'            => 'gend_society_ai_edit_rest_handle',
				'permission_callback' => 'gend_society_ai_edit_rest_permission',
			)
		);
	}
}

if ( ! function_exists( 'gend_society_ai_edit_rest_auth_bypass' ) ) {
	/**
	 * rest_authentication_errors (late): a "REST needs login" rule from a security plugin does not block this one
	 * signed route; every other route keeps its answer.
	 *
	 * @param mixed $result Current result.
	 * @return mixed
	 */
	function gend_society_ai_edit_rest_auth_bypass( $result ) {
		if ( ! is_wp_error( $result ) ) {
			return $result;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; the route verifies its own signature.
		$route = isset( $_GET['rest_route'] ) ? (string) wp_unslash( $_GET['rest_route'] ) : '';
		if ( '' === $route && isset( $_SERVER['REQUEST_URI'] ) ) {
			$path  = (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared only.
			$route = substr( $path, (int) strrpos( $path, '/gs/v1/' ) );
		}
		return '/gs/v1/ai-edit' === untrailingslashit( $route ) ? null : $result;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_rate_ok' ) ) {
	/**
	 * Fixed one-minute window: every request counts, whatever its outcome.
	 */
	function gend_society_ai_edit_rate_ok(): bool {
		$window = (int) floor( time() / 60 );
		$rate   = get_option( 'gend_society_ai_edit_rate', array() );
		$count  = is_array( $rate ) && (int) ( $rate['window'] ?? -1 ) === $window ? (int) $rate['count'] : 0;
		++$count;
		update_option(
			'gend_society_ai_edit_rate',
			array(
				'window' => $window,
				'count'  => $count,
			),
			false
		);
		return $count <= (int) apply_filters( 'gend_society_ai_edit_rate', GEND_SOCIETY_AI_EDIT_RATE );
	}
}

if ( ! function_exists( 'gend_society_ai_edit_host' ) ) {
	/**
	 * Lowercase host of a URL without a leading www.
	 *
	 * @param string $url URL.
	 */
	function gend_society_ai_edit_host( string $url ): string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_claim_once' ) ) {
	/**
	 * Inserts an option row only if it does not exist yet. add_option() upserts (ON DUPLICATE KEY UPDATE), so it cannot
	 * tell two parallel requests apart; INSERT IGNORE on the unique option_name can.
	 *
	 * @param string $name  Option name (gend_society_ai_edit_ prefixed).
	 * @param int    $value Time stamp.
	 * @return bool True when this call inserted it.
	 */
	function gend_society_ai_edit_claim_once( string $name, int $value ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic single-use guard row, never read through the options cache.
		$n = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, (string) $value ) );
		return 1 === (int) $n;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_verify' ) ) {
	/**
	 * Checks a request completely before anything runs. Returns the decoded envelope or a WP_Error (generic messages:
	 * no oracle about which part failed).
	 *
	 * @param string $body Raw body.
	 * @param string $sig  X-Gend-Signature header.
	 * @param string $mac  X-Gend-Grant-Mac header.
	 * @param int    $now  Current time (tests).
	 * @return array|WP_Error
	 */
	function gend_society_ai_edit_verify( string $body, string $sig, string $mac, int $now = 0 ) {
		$now     = $now > 0 ? $now : time();
		$refused = new WP_Error( 'gend_ai_edit_refused', __( 'Not allowed.', 'gend-society' ), array( 'status' => 401 ) );

		if ( 'off' === gend_society_ai_edit_level() ) {
			return new WP_Error( 'gend_ai_edit_off', __( 'gend.me AI editing is turned off on this site.', 'gend-society' ), array( 'status' => 403 ) );
		}
		if ( '' === $body || strlen( $body ) > GEND_SOCIETY_AI_EDIT_MAX_BODY ) {
			return $refused;
		}

		// 1. This site's own grant key (HMAC-SHA256 only; compared in constant time).
		$key = gend_society_ai_edit_key_raw();
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $mac ) || ! hash_equals( hash_hmac( 'sha256', GEND_SOCIETY_AI_EDIT_PREFIX . $body, $key ), $mac ) ) {
			return $refused;
		}

		// 2. gend.me's Ed25519 signing key from the connection (the only algorithm; nothing in the request picks one).
		$pub = base64_decode( (string) get_option( 'gend_society_gend_pubkey', '' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- stored public key.
		$raw = base64_decode( $sig, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- signature transport.
		if ( ! is_string( $pub ) || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $pub ) || ! is_string( $raw ) || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $raw ) ) {
			return $refused;
		}
		try {
			if ( ! sodium_crypto_sign_verify_detached( $raw, GEND_SOCIETY_AI_EDIT_PREFIX . $body, $pub ) ) {
				return $refused;
			}
		} catch ( Throwable $e ) {
			return $refused;
		}

		// 3. Claims: this site, now, once.
		$env = json_decode( $body, true );
		if ( ! is_array( $env ) || 1 !== ( $env['v'] ?? 0 ) || 'gend-ai-edit' !== ( $env['typ'] ?? '' ) ) {
			return $refused;
		}
		$install = (string) get_option( 'gend_society_install_id', '' );
		if ( '' === $install || ! is_string( $env['install_id'] ?? null ) || ! hash_equals( $install, $env['install_id'] ) ) {
			return $refused;
		}
		if ( ! is_string( $env['aud'] ?? null ) || gend_society_ai_edit_host( $env['aud'] ) !== gend_society_ai_edit_host( home_url( '/' ) ) ) {
			return $refused;
		}
		$iat = is_int( $env['iat'] ?? null ) ? $env['iat'] : 0;
		$exp = is_int( $env['exp'] ?? null ) ? $env['exp'] : 0;
		if ( $iat <= 0 || $iat > $now + GEND_SOCIETY_AI_EDIT_SKEW || $iat < $now - GEND_SOCIETY_AI_EDIT_MAX_AGE || $exp <= $now || $exp - $iat > GEND_SOCIETY_AI_EDIT_MAX_AGE ) {
			return $refused;
		}
		$jti = is_string( $env['jti'] ?? null ) ? $env['jti'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9-]{16,64}$/', $jti ) ) {
			return $refused;
		}
		// A plain INSERT on the unique option_name: a second request with the same id fails here, even in parallel.
		if ( ! gend_society_ai_edit_claim_once( 'gend_society_ai_edit_jti_' . substr( hash( 'sha256', $jti ), 0, 40 ), $now ) ) {
			return new WP_Error( 'gend_ai_edit_replay', __( 'Not allowed.', 'gend-society' ), array( 'status' => 401 ) );
		}
		if ( ! wp_next_scheduled( 'gend_society_ai_edit_purge' ) ) {
			wp_schedule_single_event( $now + 15 * MINUTE_IN_SECONDS, 'gend_society_ai_edit_purge' );
		}

		$op = is_array( $env['op'] ?? null ) ? $env['op'] : array();
		if ( ! in_array( $op['method'] ?? '', array( 'GET', 'POST' ), true ) || ! is_string( $op['route'] ?? null ) ) {
			return $refused;
		}
		return $env;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_purge_rows' ) ) {
	/**
	 * Removes replay-guard and confirm-count rows older than the accepted window.
	 */
	function gend_society_ai_edit_purge_rows(): void {
		global $wpdb;
		$cut = time() - 2 * GEND_SOCIETY_AI_EDIT_CONFIRM_TTL;
		foreach ( array( 'gend_society_ai_edit_jti_', 'gend_society_ai_edit_cfm_' ) as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own non-autoloaded guard rows.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 2000", $wpdb->esc_like( $prefix ) . '%' ) );
			foreach ( (array) $rows as $row ) {
				if ( (int) $row->option_value < $cut ) {
					delete_option( $row->option_name );
				}
			}
		}
	}
}

if ( ! function_exists( 'gend_society_ai_edit_rest_permission' ) ) {
	/**
	 * permission_callback: rate limit, then the full verification. The verified envelope is kept for the callback.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	function gend_society_ai_edit_rest_permission( WP_REST_Request $request ) {
		if ( ! gend_society_ai_edit_rate_ok() ) {
			return new WP_Error( 'rate_limited', __( 'Too many requests.', 'gend-society' ), array( 'status' => 429 ) );
		}
		$env = gend_society_ai_edit_verify( (string) $request->get_body(), (string) $request->get_header( 'x_gend_signature' ), strtolower( (string) $request->get_header( 'x_gend_grant_mac' ) ) );
		if ( is_wp_error( $env ) ) {
			gend_society_ai_edit_log_rejection( $env->get_error_code() );
			return $env;
		}
		gend_society_ai_edit_envelope( $env );
		return true;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_envelope' ) ) {
	/**
	 * The envelope verified for this request (set only by the permission callback).
	 *
	 * @param array|null $set Envelope to keep.
	 * @return array|null
	 */
	function gend_society_ai_edit_envelope( ?array $set = null ): ?array {
		static $env = null;
		if ( null !== $set ) {
			$env = $set;
		}
		return $env;
	}
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Allowed operations
 * ------------------------------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_ai_edit_match' ) ) {
	/**
	 * Matches an operation against the allow list.
	 *
	 * @param string $method GET | POST.
	 * @param string $route  REST route, e.g. /wp/v2/pages/12.
	 * @return array|WP_Error {kind: info|list|item|create|update|media|parts|part|part_update, base?, id?, part?, write}
	 */
	function gend_society_ai_edit_match( string $method, string $route ) {
		$deny = new WP_Error( 'gend_ai_edit_route', __( 'This operation is not available to gend.me AI editing.', 'gend-society' ), array( 'status' => 403 ) );
		if ( strlen( $route ) > 300 ) {
			return $deny;
		}
		if ( '/' === $route || '' === $route ) {
			return 'GET' === $method ? array( 'kind' => 'info', 'write' => false ) : $deny;
		}
		if ( preg_match( '#^/wp/v2/(posts|pages|product)$#D', $route, $m ) ) {
			return 'GET' === $method ? array( 'kind' => 'list', 'base' => $m[1], 'write' => false ) : array( 'kind' => 'create', 'base' => $m[1], 'write' => true );
		}
		if ( preg_match( '#^/wp/v2/(posts|pages|product)/([1-9][0-9]{0,18})$#D', $route, $m ) ) {
			return 'GET' === $method ? array( 'kind' => 'item', 'base' => $m[1], 'id' => (int) $m[2], 'write' => false ) : array( 'kind' => 'update', 'base' => $m[1], 'id' => (int) $m[2], 'write' => true );
		}
		if ( '/wp/v2/media' === $route ) {
			return 'GET' === $method ? array( 'kind' => 'media', 'write' => false ) : $deny;
		}
		if ( preg_match( '#^/wp/v2/(template-parts|templates)$#D', $route, $m ) ) {
			return 'GET' === $method ? array( 'kind' => 'parts', 'base' => $m[1], 'write' => false ) : $deny;
		}
		if ( preg_match( '#^/wp/v2/(template-parts|templates)/([A-Za-z0-9_.\-]+//[A-Za-z0-9_.\-]+)$#D', $route, $m ) ) {
			return 'GET' === $method ? array( 'kind' => 'part', 'base' => $m[1], 'part' => $m[2], 'write' => false ) : array( 'kind' => 'part_update', 'base' => $m[1], 'part' => $m[2], 'write' => true );
		}
		return $deny;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_post_type' ) ) {
	/**
	 * REST base => post type.
	 *
	 * @param string $base posts | pages | product.
	 */
	function gend_society_ai_edit_post_type( string $base ): string {
		return array(
			'posts'   => 'post',
			'pages'   => 'page',
			'product' => 'product',
		)[ $base ] ?? '';
	}
}

if ( ! function_exists( 'gend_society_ai_edit_clean_query' ) ) {
	/**
	 * Only known query arguments, with safe values.
	 *
	 * @param mixed $query Query from the envelope.
	 */
	function gend_society_ai_edit_clean_query( $query ): array {
		$query = is_array( $query ) ? $query : array();
		$out   = array();
		$enum  = array(
			'context'    => array( 'view', 'edit' ),
			'status'     => array( 'any', 'draft', 'pending', 'publish', 'private', 'future' ),
			'orderby'    => array( 'date', 'modified', 'title', 'id', 'menu_order', 'relevance', 'slug' ),
			'order'      => array( 'asc', 'desc' ),
			'media_type' => array( 'image', 'video', 'audio', 'application', 'text' ),
		);
		foreach ( $enum as $k => $allowed ) {
			if ( isset( $query[ $k ] ) && is_string( $query[ $k ] ) && in_array( $query[ $k ], $allowed, true ) ) {
				$out[ $k ] = $query[ $k ];
			}
		}
		if ( isset( $query['per_page'] ) && is_numeric( $query['per_page'] ) ) {
			$out['per_page'] = max( 1, min( 100, (int) $query['per_page'] ) );
		}
		if ( isset( $query['page'] ) && is_numeric( $query['page'] ) ) {
			$out['page'] = max( 1, min( 100, (int) $query['page'] ) );
		}
		foreach ( array( 'search', 'slug' ) as $k ) {
			if ( isset( $query[ $k ] ) && is_string( $query[ $k ] ) && strlen( $query[ $k ] ) <= 200 ) {
				$out[ $k ] = sanitize_text_field( $query[ $k ] );
			}
		}
		if ( isset( $query['_fields'] ) && is_string( $query['_fields'] ) && preg_match( '/^[a-z0-9_.,]{1,300}$/', $query['_fields'] ) ) {
			$out['_fields'] = $query['_fields'];
		}
		return $out;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_clean_body' ) ) {
	/**
	 * Only the fields a write may set.
	 *
	 * @param array $match Matched operation.
	 * @param mixed $body  Body from the envelope.
	 * @return array|WP_Error
	 */
	function gend_society_ai_edit_clean_body( array $match, $body ) {
		$body = is_array( $body ) ? $body : array();
		$out  = array();
		$keys = in_array( $match['kind'], array( 'create', 'update' ), true ) ? array( 'title', 'content', 'excerpt', 'status' ) : array( 'content' );
		foreach ( $keys as $k ) {
			if ( isset( $body[ $k ] ) && is_string( $body[ $k ] ) ) {
				$out[ $k ] = $body[ $k ];
			}
		}
		if ( isset( $out['status'] ) && ! in_array( $out['status'], array( 'draft', 'pending', 'publish', 'private', 'future' ), true ) ) {
			return new WP_Error( 'gend_ai_edit_status', __( 'That status is not available to gend.me AI editing.', 'gend-society' ), array( 'status' => 400 ) );
		}
		if ( ! $out ) {
			return new WP_Error( 'gend_ai_edit_empty', __( 'Nothing to save.', 'gend-society' ), array( 'status' => 400 ) );
		}
		return $out;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_active_tokens' ) ) {
	/**
	 * What in some HTML can run code or load outside code: whole <script> blocks, event handler attributes,
	 * script URLs (after entity decoding, whitespace removed), srcdoc, object/embed/base/meta/link tags, and the
	 * number of <style> blocks plus @import / expression(). Counted per kind.
	 *
	 * @param string $html HTML.
	 * @return array<string,int>
	 */
	function gend_society_ai_edit_active_tokens( string $html ): array {
		$tokens = array();
		$closed = preg_match_all( '#<script\b[^>]*>.*?</script\s*>#is', $html, $m );
		foreach ( (array) $m[0] as $block ) {
			$tokens[] = 'script:' . md5( $block );
		}
		$open = preg_match_all( '#<script\b#i', $html );
		for ( $i = (int) $closed; $i < (int) $open; $i++ ) {
			$tokens[] = 'script-unclosed';
		}
		if ( preg_match_all( '#[\s/"\']on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', $html, $m ) ) {
			foreach ( $m[0] as $attr ) {
				$tokens[] = 'on:' . md5( strtolower( trim( $attr, " \t\n\r\0\x0B/\"'" ) ) );
			}
		}
		$flat = strtolower( (string) preg_replace( '/[\x00-\x20]+/', '', html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		foreach ( array( 'javascript:', 'vbscript:', 'data:text/html', 'data:image/svg+xml', '@import', 'expression(' ) as $needle ) {
			for ( $i = substr_count( $flat, $needle ); $i > 0; $i-- ) {
				$tokens[] = $needle;
			}
		}
		$tags = preg_match_all( '#(?:<(object|embed|base|meta|link|applet|frame|frameset|portal)\b|\ssrcdoc\s*=)#i', $html, $m );
		if ( $tags ) {
			foreach ( $m[0] as $t ) {
				$tokens[] = 'tag:' . strtolower( trim( $t, " \t\n\r<=" ) );
			}
		}
		for ( $i = preg_match_all( '#<style\b#i', $html ); $i > 0; $i-- ) {
			$tokens[] = 'style';
		}
		return array_count_values( $tokens );
	}
}

if ( ! function_exists( 'gend_society_ai_edit_active_added' ) ) {
	/**
	 * True when $new has anything active that $old did not have (a change may keep or remove, never add).
	 *
	 * @param string $old Old HTML.
	 * @param string $new New HTML.
	 */
	function gend_society_ai_edit_active_added( string $old, string $new ): bool {
		$before = gend_society_ai_edit_active_tokens( $old );
		foreach ( gend_society_ai_edit_active_tokens( $new ) as $token => $n ) {
			if ( $n > ( $before[ $token ] ?? 0 ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_current' ) ) {
	/**
	 * The stored state a write would change: {live, text} or a WP_Error. live = visitors can see it now.
	 *
	 * @param array $match Matched operation.
	 * @return array|WP_Error
	 */
	function gend_society_ai_edit_current( array $match ) {
		if ( 'create' === $match['kind'] ) {
			return array(
				'live' => false,
				'text' => '',
			);
		}
		if ( 'update' === $match['kind'] ) {
			$post = get_post( (int) $match['id'] );
			if ( ! $post || gend_society_ai_edit_post_type( $match['base'] ) !== $post->post_type ) {
				return new WP_Error( 'rest_post_invalid_id', __( 'Invalid post ID.', 'gend-society' ), array( 'status' => 404 ) );
			}
			return array(
				'live' => in_array( $post->post_status, array( 'publish', 'future', 'private' ), true ) || '' !== (string) $post->post_password,
				'text' => $post->post_title . "\n" . $post->post_excerpt . "\n" . $post->post_content,
			);
		}
		$type = 'templates' === $match['base'] ? 'wp_template' : 'wp_template_part';
		$tpl  = function_exists( 'get_block_template' ) ? get_block_template( (string) $match['part'], $type ) : null;
		if ( ! $tpl ) {
			return new WP_Error( 'rest_template_not_found', __( 'No template with that id.', 'gend-society' ), array( 'status' => 404 ) );
		}
		return array(
			'live' => true, // a header, footer or template changes every page that uses it.
			'text' => (string) $tpl->content,
		);
	}
}

if ( ! function_exists( 'gend_society_ai_edit_confirm_ok' ) ) {
	/**
	 * The member's Confirm on gend.me, as signed into the envelope: a pending id, clicked within 15 minutes, used for
	 * at most 3 writes (the save and an undo when the check after it fails; reads do not count).
	 *
	 * @param array $env Envelope.
	 * @param int   $now Time.
	 */
	function gend_society_ai_edit_confirm_ok( array $env, int $now = 0 ): bool {
		$now = $now > 0 ? $now : time();
		$c   = is_array( $env['confirm'] ?? null ) ? $env['confirm'] : array();
		$id  = is_string( $c['id'] ?? null ) ? $c['id'] : '';
		$at  = is_int( $c['at'] ?? null ) ? $c['at'] : 0;
		if ( ! preg_match( '/^[a-z0-9]{12,40}$/', $id ) || $at <= 0 || $at > $now + GEND_SOCIETY_AI_EDIT_SKEW || $at < $now - GEND_SOCIETY_AI_EDIT_CONFIRM_TTL ) {
			return false;
		}
		for ( $n = 1; $n <= GEND_SOCIETY_AI_EDIT_CONFIRM_MAX; $n++ ) {
			if ( gend_society_ai_edit_claim_once( 'gend_society_ai_edit_cfm_' . $id . '_' . $n, $now ) ) {
				return true;
			}
		}
		return false;
	}
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Running an operation
 * ------------------------------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_ai_edit_run' ) ) {
	/**
	 * Runs one verified envelope. Returns {status, data} for the transport, or a WP_Error for a refusal.
	 *
	 * @param array $env Verified envelope.
	 * @return array|WP_Error
	 */
	function gend_society_ai_edit_run( array $env ) {
		$op     = (array) $env['op'];
		$method = (string) $op['method'];
		$match  = gend_society_ai_edit_match( $method, (string) $op['route'] );
		if ( is_wp_error( $match ) ) {
			return $match;
		}
		$level = gend_society_ai_edit_level();
		if ( $match['write'] && 'edit' !== $level ) {
			return new WP_Error( 'gend_ai_edit_read_only', __( 'This site allows gend.me AI to read only.', 'gend-society' ), array( 'status' => 403 ) );
		}
		if ( 'info' === $match['kind'] ) {
			return array(
				'status' => 200,
				'data'   => array(
					'name'        => get_bloginfo( 'name' ),
					'description' => get_bloginfo( 'description' ),
					'url'         => home_url( '/' ),
					'home'        => home_url( '/' ),
				),
			);
		}
		if ( in_array( $match['kind'], array( 'list', 'item', 'create', 'update' ), true ) && ! post_type_exists( gend_society_ai_edit_post_type( $match['base'] ) ) ) {
			return new WP_Error( 'rest_no_route', __( 'This site has no such content type.', 'gend-society' ), array( 'status' => 404 ) );
		}

		$body = null;
		if ( $match['write'] ) {
			$body = gend_society_ai_edit_clean_body( $match, $op['body'] ?? null );
			if ( is_wp_error( $body ) ) {
				return $body;
			}
			$current = gend_society_ai_edit_current( $match );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			// Live = visitors see it now, or the write would make it visible: that needs the member's Confirm.
			$going_live = isset( $body['status'] ) && in_array( $body['status'], array( 'publish', 'private', 'future' ), true );
			if ( ( $current['live'] || $going_live ) && ! gend_society_ai_edit_confirm_ok( $env ) ) {
				return new WP_Error( 'gend_ai_edit_confirm_required', __( 'This change affects what visitors see, so it needs the member\'s Confirm on gend.me first.', 'gend-society' ), array( 'status' => 428 ) );
			}
			$new = ( $body['title'] ?? '' ) . "\n" . ( $body['excerpt'] ?? '' ) . "\n" . ( $body['content'] ?? '' );
			if ( gend_society_ai_edit_active_added( (string) $current['text'], $new ) ) {
				return new WP_Error( 'gend_ai_edit_active_content', __( 'Not saved: the change adds a script, event handler, embed or <style> block. Keep the existing ones as they are and use inline styles.', 'gend-society' ), array( 'status' => 422 ) );
			}
			if ( 'create' === $match['kind'] && ( $owner = gend_society_ai_edit_owner_id() ) > 0 ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found -- compact.
				$body['author'] = $owner; // new content belongs to the site's owner, not to the AI user.
			}
		}

		$uid = gend_society_ai_edit_user_id();
		if ( $uid <= 0 ) {
			return new WP_Error( 'gend_ai_edit_user', __( 'The gend.me AI user could not be prepared on this site.', 'gend-society' ), array( 'status' => 500 ) );
		}

		$prev = get_current_user_id();
		// The flag goes on BEFORE the switch: wp_set_current_user() runs kses_init(), which decides from the user's
		// unfiltered_html whether saves are filtered. With the flag off at that moment, existing scripts were stripped.
		gend_society_ai_edit_acting( true );
		wp_set_current_user( $uid );
		try {
			// Existing scripts survive a save only with unfiltered_html (single site). Where WordPress withholds it
			// (multisite), a save of a page that has any would strip them: refuse instead of breaking the page.
			if ( $match['write'] && ! current_user_can( 'unfiltered_html' ) && gend_society_ai_edit_active_tokens( (string) $current['text'] ) ) {
				return new WP_Error( 'gend_ai_edit_would_strip', __( 'Not saved: this site would strip the page\'s scripts on save. Edit it in WordPress instead.', 'gend-society' ), array( 'status' => 409 ) );
			}
			$req = new WP_REST_Request( $method, (string) $op['route'] );
			$req->set_query_params( gend_society_ai_edit_clean_query( $op['query'] ?? array() ) );
			if ( null !== $body ) {
				$req->set_body_params( $body );
			}
			$res  = rest_do_request( $req );
			$data = rest_get_server()->response_to_data( $res, false );
			return array(
				'status' => (int) $res->get_status(),
				'data'   => $data,
			);
		} finally {
			gend_society_ai_edit_acting( false );
			wp_set_current_user( $prev ); // runs kses_init() again for the previous user.
		}
	}
}

if ( ! function_exists( 'gend_society_ai_edit_rest_handle' ) ) {
	/**
	 * The route callback: runs the envelope the permission callback verified and logs it.
	 *
	 * @param WP_REST_Request $request Request (its body was verified; nothing is read from it again).
	 * @return WP_REST_Response|WP_Error
	 */
	function gend_society_ai_edit_rest_handle( WP_REST_Request $request ) {
		unset( $request );
		$env = gend_society_ai_edit_envelope();
		if ( ! is_array( $env ) ) {
			return new WP_Error( 'gend_ai_edit_refused', __( 'Not allowed.', 'gend-society' ), array( 'status' => 401 ) );
		}
		$out = gend_society_ai_edit_run( $env );
		gend_society_ai_edit_log( $env, $out );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return new WP_REST_Response(
			array(
				'ok'     => $out['status'] >= 200 && $out['status'] < 300,
				'status' => $out['status'],
				'data'   => $out['data'],
			),
			200
		);
	}
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Audit log (this site's own copy; gend.me keeps its own)
 * ------------------------------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_ai_edit_log_add' ) ) {
	/**
	 * Adds one entry to the ring buffer.
	 *
	 * @param array $entry Entry.
	 */
	function gend_society_ai_edit_log_add( array $entry ): void {
		$log   = get_option( 'gend_society_ai_edit_log', array() );
		$log   = is_array( $log ) ? $log : array();
		$log[] = $entry;
		update_option( 'gend_society_ai_edit_log', array_slice( $log, -GEND_SOCIETY_AI_EDIT_LOG_MAX ), false );
		/**
		 * Fires after a gend.me AI editing call was logged on this site.
		 *
		 * @param array $entry {t, who, op, target, result, confirm}.
		 */
		do_action( 'gend_society_ai_edit_logged', $entry );
	}
}

if ( ! function_exists( 'gend_society_ai_edit_log' ) ) {
	/**
	 * Logs a verified call: who on gend.me, what, which item, the result and the Confirm id. Never content or keys.
	 *
	 * @param array          $env Envelope.
	 * @param array|WP_Error $out Result.
	 */
	function gend_society_ai_edit_log( array $env, $out ): void {
		$actor = is_array( $env['actor'] ?? null ) ? $env['actor'] : array();
		$op    = (array) $env['op'];
		$route = (string) $op['route'];
		gend_society_ai_edit_log_add(
			array(
				't'       => time(),
				'who'     => array(
					'id'   => (int) ( $actor['id'] ?? 0 ),
					'name' => mb_substr( sanitize_text_field( (string) ( $actor['name'] ?? '' ) ), 0, 80 ),
				),
				'op'      => ( 'GET' === $op['method'] ? 'read' : 'write' ) . ' ' . mb_substr( sanitize_text_field( $route ), 0, 160 ),
				'result'  => is_wp_error( $out ) ? 'refused: ' . $out->get_error_code() : 'HTTP ' . (int) $out['status'],
				'confirm' => is_array( $env['confirm'] ?? null ) ? sanitize_key( (string) ( $env['confirm']['id'] ?? '' ) ) : '',
			)
		);
	}
}

if ( ! function_exists( 'gend_society_ai_edit_log_rejection' ) ) {
	/**
	 * Logs a refused (unverified) request, at most once a minute so a flood cannot push real entries out.
	 *
	 * @param string $code Error code.
	 */
	function gend_society_ai_edit_log_rejection( string $code ): void {
		if ( 'gend_ai_edit_off' === $code ) {
			return;
		}
		$last = (int) get_option( 'gend_society_ai_edit_last_reject', 0 );
		if ( time() - $last < 60 ) {
			return;
		}
		update_option( 'gend_society_ai_edit_last_reject', time(), false );
		gend_society_ai_edit_log_add(
			array(
				't'       => time(),
				'who'     => array(
					'id'   => 0,
					'name' => '',
				),
				'op'      => 'unverified request',
				'result'  => 'refused: ' . sanitize_key( $code ),
				'confirm' => '',
			)
		);
	}
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Turning access on / off with gend.me
 * ------------------------------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_ai_edit_hub_call' ) ) {
	/**
	 * Signed call to gend.me's install route ai-edit (install token + this install's Ed25519 key).
	 *
	 * @param array $body action, level, sealed_key.
	 * @return array{status:int, data:mixed}
	 */
	function gend_society_ai_edit_hub_call( array $body ): array {
		if ( ! function_exists( 'gend_society_connect_identity' ) || ! function_exists( 'gend_society_portal_connect_install_endpoint' ) ) {
			return array(
				'status' => 0,
				'data'   => null,
			);
		}
		$body['ts']    = time();
		$body['nonce'] = bin2hex( random_bytes( 16 ) );
		ksort( $body );
		$body['sig'] = gend_society_connect_sign( 'gend-ai-edit-grant|' . gend_society_connect_canonical_json( $body ) );
		$response    = wp_remote_post(
			gend_society_portal_connect_install_endpoint( 'ai-edit' ),
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . (string) get_option( 'gend_society_install_token', '' ),
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
				),
				'body'        => wp_json_encode( $body ),
			)
		);
		return array(
			'status' => is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response ),
			'data'   => is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true ),
		);
	}
}

if ( ! function_exists( 'gend_society_ai_edit_grant' ) ) {
	/**
	 * Turns access on (or changes the level). A new grant key is made when there is none (or on rotate), sealed to
	 * gend.me's key (X25519 from its Ed25519 signing key) so only gend.me can open it.
	 *
	 * @param string $level  read | edit.
	 * @param bool   $rotate Make a new key even if one exists.
	 * @return true|WP_Error
	 */
	function gend_society_ai_edit_grant( string $level, bool $rotate = false ) {
		if ( ! in_array( $level, array( 'read', 'edit' ), true ) ) {
			return new WP_Error( 'level', __( 'Unknown access level.', 'gend-society' ) );
		}
		$pub = base64_decode( (string) get_option( 'gend_society_gend_pubkey', '' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- stored public key.
		if ( '' === (string) get_option( 'gend_society_install_token', '' ) || ! is_string( $pub ) || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $pub ) ) {
			return new WP_Error( 'not_connected', __( 'Connect this site to gend.me first.', 'gend-society' ) );
		}
		$fresh = $rotate || '' === gend_society_ai_edit_key_raw();
		if ( $rotate ) {
			gend_society_ai_edit_forget(); // the old key stops working here before anything else happens.
		}
		$key  = $fresh ? random_bytes( 32 ) : gend_society_ai_edit_key_raw();
		$body = array(
			'action' => $fresh ? 'grant' : 'level',
			'level'  => $level,
		);
		if ( $fresh ) {
			$body['sealed_key'] = base64_encode( sodium_crypto_box_seal( $key, sodium_crypto_sign_ed25519_pk_to_curve25519( $pub ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- sealed key transport.
			$body['kid']        = substr( hash( 'sha256', $key ), 0, 12 );
		}
		$res = gend_society_ai_edit_hub_call( $body );
		if ( 200 !== $res['status'] || empty( $res['data']['ok'] ) ) {
			if ( $fresh ) {
				sodium_memzero( $key );
			}
			$msg = is_array( $res['data'] ) && isset( $res['data']['message'] ) && is_string( $res['data']['message'] ) ? sanitize_text_field( $res['data']['message'] ) : __( 'gend.me did not answer.', 'gend-society' );
			return new WP_Error( 'hub', sprintf( /* translators: %s: message */ __( 'gend.me did not accept the change: %s', 'gend-society' ), $msg ) );
		}
		if ( $fresh ) {
			update_option( 'gend_society_ai_edit_key', base64_encode( $key ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- key material.
			update_option( 'gend_society_ai_edit_kid', substr( hash( 'sha256', $key ), 0, 12 ), false );
			sodium_memzero( $key );
		}
		update_option( 'gend_society_ai_edit_level', $level, false );
		update_option(
			'gend_society_ai_edit_granted',
			array(
				'at' => time(),
				'by' => get_current_user_id(),
			),
			false
		);
		gend_society_ai_edit_user_id();
		return true;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_revoke' ) ) {
	/**
	 * Turns access off: the key is deleted here first (effective at once), then gend.me is told to drop its copy.
	 *
	 * @return bool Whether gend.me confirmed.
	 */
	function gend_society_ai_edit_revoke(): bool {
		gend_society_ai_edit_forget();
		$res = gend_society_ai_edit_hub_call( array( 'action' => 'revoke' ) );
		return 200 === $res['status'];
	}
}

/* ---------------------------------------------------------------------------------------------------------------------
 * Settings > gend.me AI access
 * ------------------------------------------------------------------------------------------------------------------- */

if ( ! function_exists( 'gend_society_ai_edit_admin_menu' ) ) {
	/**
	 * Settings page (administrators only).
	 */
	function gend_society_ai_edit_admin_menu(): void {
		add_options_page( __( 'gend.me AI access', 'gend-society' ), __( 'gend.me AI access', 'gend-society' ), 'manage_options', 'gend-ai-access', 'gend_society_ai_edit_render_page' );
	}
}

if ( ! function_exists( 'gend_society_ai_edit_handle_save' ) ) {
	/**
	 * admin-post gend_society_ai_edit_save: level change, rotate or turn off. manage_options + nonce.
	 */
	function gend_society_ai_edit_handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'gend-society' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'gend_society_ai_edit_save' );
		$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$level  = isset( $_POST['level'] ) ? sanitize_key( wp_unslash( $_POST['level'] ) ) : 'off';
		$notice = 'saved';
		if ( 'rotate' === $do ) {
			$r      = gend_society_ai_edit_grant( 'off' === gend_society_ai_edit_level() ? 'read' : gend_society_ai_edit_level(), true );
			$notice = is_wp_error( $r ) ? 'error' : 'rotated';
		} elseif ( 'off' === $level ) {
			$notice = gend_society_ai_edit_revoke() ? 'off' : 'off_local';
		} else {
			$r      = gend_society_ai_edit_grant( $level );
			$notice = is_wp_error( $r ) ? 'error' : 'saved';
		}
		wp_safe_redirect( add_query_arg( 'gs_ai_notice', $notice, admin_url( 'options-general.php?page=gend-ai-access' ) ) );
		exit;
	}
}

if ( ! function_exists( 'gend_society_ai_edit_render_page' ) ) {
	/**
	 * The page: what it does, who can use it, the level, Rotate, and the last calls.
	 */
	function gend_society_ai_edit_render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$conn   = get_option( 'gend_society_connection', array() );
		$group  = is_array( $conn ) && ! empty( $conn['group']['name'] ) ? (string) $conn['group']['name'] : __( 'your gend.me business group', 'gend-society' );
		$level  = gend_society_ai_edit_level();
		$kid    = (string) get_option( 'gend_society_ai_edit_kid', '' );
		$log    = array_reverse( (array) get_option( 'gend_society_ai_edit_log', array() ) );
		$notice = isset( $_GET['gs_ai_notice'] ) ? sanitize_key( wp_unslash( $_GET['gs_ai_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$texts  = array(
			'saved'     => __( 'Saved.', 'gend-society' ),
			'rotated'   => __( 'New key made. The old one no longer works.', 'gend-society' ),
			'off'       => __( 'Turned off. gend.me can no longer read or edit this site.', 'gend-society' ),
			'off_local' => __( 'Turned off on this site (gend.me could not be reached to drop its copy, but this site refuses every call now).', 'gend-society' ),
			'error'     => __( 'gend.me did not accept the change. Nothing was turned on; try again.', 'gend-society' ),
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'gend.me AI access', 'gend-society' ) . '</h1>';
		if ( isset( $texts[ $notice ] ) ) {
			echo '<div class="notice ' . ( 'error' === $notice ? 'notice-error' : 'notice-success' ) . '"><p>' . esc_html( $texts[ $notice ] ) . '</p></div>';
		}
		if ( '' === (string) get_option( 'gend_society_install_token', '' ) ) {
			echo '<p>' . esc_html__( 'Connect this site to gend.me first. Then you can let the gend.me chat and the gend.me Claude connector work on its pages.', 'gend-society' ) . '</p></div>';
			return;
		}
		/* translators: %s: business group name */
		echo '<p>' . esc_html( sprintf( __( 'Owners and admins of %s on gend.me can ask the gend.me chat (Leo) or their Claude connector to read and edit this site\'s posts, pages, products, header, footer and templates. Nothing else: no plugins, themes, users, settings, deletions or payments.', 'gend-society' ), $group ) ) . '</p>';
		echo '<p>' . esc_html__( 'Drafts and edits to drafts save at once. Publishing, changing anything already published, and the header, footer or templates only happen after a person clicks Confirm on gend.me; this site checks that too. Changes are made by a separate user, "gend.me AI", that cannot sign in.', 'gend-society' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="gend_society_ai_edit_save" />';
		wp_nonce_field( 'gend_society_ai_edit_save' );
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Access', 'gend-society' ) . '</legend>';
		foreach ( array(
			'off'  => __( 'Off: gend.me cannot read or edit this site', 'gend-society' ),
			'read' => __( 'Read only', 'gend-society' ),
			'edit' => __( 'Read and edit (live changes wait for Confirm)', 'gend-society' ),
		) as $value => $label ) {
			echo '<p><label><input type="radio" name="level" value="' . esc_attr( $value ) . '" ' . checked( $level, $value, false ) . ' /> ' . esc_html( $label ) . '</label></p>';
		}
		echo '</fieldset>';
		submit_button( __( 'Save', 'gend-society' ), 'primary', 'submit', false );
		if ( 'off' !== $level ) {
			echo ' <button type="submit" class="button" name="do" value="rotate">' . esc_html__( 'Make a new key', 'gend-society' ) . '</button>';
			/* translators: %s: key id */
			echo '<p class="description">' . esc_html( sprintf( __( 'Key id %s. Turning access off deletes the key on this site at once.', 'gend-society' ), $kid ) ) . '</p>';
		}
		echo '</form>';
		echo '<h2>' . esc_html__( 'Last calls from gend.me', 'gend-society' ) . '</h2>';
		if ( ! $log ) {
			echo '<p>' . esc_html__( 'None yet.', 'gend-society' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'When', 'gend-society' ) . '</th><th>' . esc_html__( 'Who on gend.me', 'gend-society' ) . '</th><th>' . esc_html__( 'What', 'gend-society' ) . '</th><th>' . esc_html__( 'Result', 'gend-society' ) . '</th><th>' . esc_html__( 'Confirm', 'gend-society' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $log, 0, 50 ) as $row ) {
			$row = (array) $row;
			$who = (array) ( $row['who'] ?? array() );
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) ( $row['t'] ?? 0 ) ) ) . '</td><td>' . esc_html( (string) ( $who['name'] ?? '' ) . ( ! empty( $who['id'] ) ? ' (#' . (int) $who['id'] . ')' : '' ) ) . '</td><td><code>' . esc_html( (string) ( $row['op'] ?? '' ) ) . '</code></td><td>' . esc_html( (string) ( $row['result'] ?? '' ) ) . '</td><td>' . esc_html( (string) ( $row['confirm'] ?? '' ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
