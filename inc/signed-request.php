<?php
/**
 * GenD Society: verification of requests signed by the paired gend.me hub.
 *
 * gend.me signs the raw JSON body of a request with its Ed25519 key and sends the
 * detached signature in the X-Gend-Signature header. This file is the single
 * verifier for every inbound signed rail (support access, member access,
 * dashboard access, agents).
 *
 * Security 2027-01-02. A body gend.me had signed for one site could be replayed
 * to another site that trusted the same hub key: the install id was only checked
 * when the receiving site had one, and the aud / jti fields gend.me stamps since
 * 2026-11-14 were never verified. A site of the hub network with no install id
 * (the hub's own main site) therefore accepted any body the hub had ever signed
 * within the five-minute window. The verifier now requires, in this order:
 *   1. the signature verifies against the stored hub public key;
 *   2. the hub's own main site is never a receiver (it is the signer);
 *   3. issued_at is inside the replay window;
 *   4. aud names this site (its host, or host + path for a path-based site);
 *   5. jti is present and has not been seen inside the window (single use);
 *   6. the site has an install id and the body carries the same one. A launched
 *      sub-site of the hub network that verifies with the network key and has no
 *      install id of its own is accepted on aud alone.
 * A body without aud, jti or install_id is refused: gend.me has sent all three
 * on every signed rail since 2026-11-14 (agent-provision-bridge.php) and since
 * the 2027-01-02 fix on the support-access rail (gdc-self-hosted-handshake.php).
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'GEND_SOCIETY_SIGNED_REQUEST_TTL' ) ) {
	define( 'GEND_SOCIETY_SIGNED_REQUEST_TTL', 5 * MINUTE_IN_SECONDS );
}

if ( ! function_exists( 'gend_society_signed_request_verify' ) ) {
	/**
	 * Verify a hub-signed REST request. Returns the decoded payload on success.
	 *
	 * @param \WP_REST_Request $request The request (raw body + X-Gend-Signature header).
	 * @return array|\WP_Error
	 */
	function gend_society_signed_request_verify( \WP_REST_Request $request ) {

		$body      = (string) $request->get_body();
		$signature = (string) $request->get_header( 'x_gend_signature' );

		if ( $body === '' || $signature === '' ) {
			return new \WP_Error( 'missing_signature', __( 'Missing signature header.', 'gend-society' ), array( 'status' => 401 ) );
		}

		// 2. The hub signs these requests; its own main site never receives them.
		if ( is_multisite() && is_main_site() && function_exists( 'gend_society_is_hub' ) && gend_society_is_hub() ) {
			return new \WP_Error( 'not_a_receiver', __( 'This site does not accept signed requests.', 'gend-society' ), array( 'status' => 403 ) );
		}

		// Public key: this site's own, else (launched sub-site of the hub network) the main site's.
		$pub_b64     = (string) get_option( 'gend_society_gend_pubkey', '' );
		$network_key = false;
		if ( '' === $pub_b64 && is_multisite() && ! is_main_site() && function_exists( 'gend_society_is_hub' ) && gend_society_is_hub() ) {
			$pub_b64     = (string) get_blog_option( get_main_site_id(), 'gend_society_gend_pubkey', '' );
			$network_key = '' !== $pub_b64;
		}
		if ( $pub_b64 === '' ) {
			return new \WP_Error( 'not_paired', __( 'This site has not been paired with gend.me.', 'gend-society' ), array( 'status' => 412 ) );
		}

		$pub = base64_decode( $pub_b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- stored gend.me Ed25519 public key, strict decode.
		$sig = base64_decode( $signature, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Ed25519 signature of the request, strict decode.
		if ( ! is_string( $pub ) || strlen( $pub ) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ) {
			return new \WP_Error( 'bad_pubkey', __( 'Stored gend.me public key is invalid.', 'gend-society' ), array( 'status' => 500 ) );
		}
		if ( ! is_string( $sig ) || strlen( $sig ) !== SODIUM_CRYPTO_SIGN_BYTES ) {
			return new \WP_Error( 'bad_signature', __( 'Signature is not a valid Ed25519 detached signature.', 'gend-society' ), array( 'status' => 401 ) );
		}

		// 1. Signature.
		try {
			$verified = sodium_crypto_sign_verify_detached( $sig, $body, $pub );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'verify_failed', $e->getMessage(), array( 'status' => 401 ) );
		}
		if ( ! $verified ) {
			return new \WP_Error( 'verify_failed', __( 'Signature did not verify.', 'gend-society' ), array( 'status' => 401 ) );
		}

		$payload = json_decode( $body, true );
		if ( ! is_array( $payload ) ) {
			return new \WP_Error( 'bad_json', __( 'Body is not valid JSON.', 'gend-society' ), array( 'status' => 400 ) );
		}

		// 3. Replay window.
		$issued_at = isset( $payload['issued_at'] ) ? (int) $payload['issued_at'] : 0;
		$now       = time();
		if ( $issued_at <= 0 || $issued_at > $now + MINUTE_IN_SECONDS || $issued_at < $now - GEND_SOCIETY_SIGNED_REQUEST_TTL ) {
			return new \WP_Error( 'replay', __( 'Request is outside the accepted issued_at window.', 'gend-society' ), array( 'status' => 401 ) );
		}

		// 4. Audience: the body names the one site it was issued for.
		$aud = isset( $payload['aud'] ) && is_string( $payload['aud'] ) ? $payload['aud'] : '';
		if ( ! gend_society_signed_request_audience_is_this_site( $aud ) ) {
			return new \WP_Error( 'wrong_site', __( 'This request was not issued for this site.', 'gend-society' ), array( 'status' => 401 ) );
		}

		// 5. Single use.
		$jti = isset( $payload['jti'] ) && is_string( $payload['jti'] ) ? trim( $payload['jti'] ) : '';
		if ( $jti === '' || strlen( $jti ) > 128 ) {
			return new \WP_Error( 'missing_jti', __( 'Request has no usable jti.', 'gend-society' ), array( 'status' => 401 ) );
		}
		if ( ! gend_society_signed_request_jti_claim( $jti ) ) {
			return new \WP_Error( 'replay', __( 'This request was already used.', 'gend-society' ), array( 'status' => 401 ) );
		}

		// 6. Install id.
		$expected_install = (string) get_option( 'gend_society_install_id', '' );
		$given_install    = isset( $payload['install_id'] ) && is_scalar( $payload['install_id'] ) ? (string) $payload['install_id'] : '';
		if ( $expected_install !== '' ) {
			if ( $given_install === '' || ! hash_equals( $expected_install, $given_install ) ) {
				return new \WP_Error( 'install_mismatch', __( 'install_id does not match this site.', 'gend-society' ), array( 'status' => 401 ) );
			}
		} elseif ( ! $network_key ) {
			return new \WP_Error( 'no_install_id', __( 'This site has no install id; connect it to gend.me again before it can accept signed requests.', 'gend-society' ), array( 'status' => 412 ) );
		}

		return $payload;
	}
}

if ( ! function_exists( 'gend_society_signed_request_audience_is_this_site' ) ) {
	/**
	 * Does an aud value name this site? gend.me sends the target host in lower case;
	 * a full URL (with or without scheme) and a host + path for a path-based site are
	 * accepted too. Ports and trailing slashes are ignored.
	 *
	 * @param string $aud The aud field of the signed body.
	 * @return bool
	 */
	function gend_society_signed_request_audience_is_this_site( $aud ) {
		$aud = strtolower( trim( (string) $aud ) );
		if ( $aud === '' ) {
			return false;
		}
		$aud  = untrailingslashit( preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $aud ) );
		$home = strtolower( (string) home_url( '/' ) );
		$host = (string) wp_parse_url( $home, PHP_URL_HOST );
		$path = untrailingslashit( (string) wp_parse_url( $home, PHP_URL_PATH ) );
		if ( $host === '' ) {
			return false;
		}
		$accepted = array( $host, $host . $path );
		$aud_host = preg_replace( '#:\d+(?=/|$)#', '', $aud, 1 ); // drop a port
		return in_array( $aud_host, $accepted, true );
	}
}

if ( ! function_exists( 'gend_society_signed_request_jti_claim' ) ) {
	/**
	 * Mark a jti as used for the replay window. False when it was already used.
	 *
	 * @param string $jti The jti field of the signed body.
	 * @return bool
	 */
	function gend_society_signed_request_jti_claim( $jti ) {
		$key = 'gs_sigreq_' . md5( (string) $jti );
		$ttl = GEND_SOCIETY_SIGNED_REQUEST_TTL + 2 * MINUTE_IN_SECONDS;
		// On a network the claim is network-wide: path-based sub-sites share one host, so an aud of
		// that host alone must not let a body accepted by one sub-site be replayed to another.
		if ( is_multisite() ) {
			if ( false !== get_site_transient( $key ) ) {
				return false;
			}
			set_site_transient( $key, 1, $ttl );
			return true;
		}
		if ( false !== get_transient( $key ) ) {
			return false;
		}
		set_transient( $key, 1, $ttl );
		return true;
	}
}
