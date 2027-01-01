<?php
/**
 * Free build (wordpress.org): move to the full GenD Society plugin when the membership includes dashboards.
 *
 * What happens, in order:
 *   1. The site is connected to gend.me (inc/connect-flow.php) and reads its membership through the install
 *      routes it already uses (inc/plan-access.php). A site on the free "Connected" plan stays on this plugin.
 *   2. When gend.me reports a dashboard plan (the owner chose a membership on the business group, a group plan
 *      is inherited, or a trial started), this file downloads the full plugin from updates.gend.me, checks the
 *      sha256 and the Ed25519 signature against the two public keys pinned below (the same keys the full
 *      plugin's own updater pins in inc/self-update.php; bin/build-dist.js fails if they differ), and installs it
 *      with core's Plugin_Upgrader.
 *   3. It swaps the active plugin entry from this plugin to gend-society/gend-society.php. The two builds share
 *      their code, so the full plugin is never loaded in the same request as this one: it starts on the next
 *      request and removes this plugin's folder (inc/app-takeover.php). The connection, the Theme Builder work
 *      and the Content Campaigns data stay: both builds use the same option names and tables.
 *
 * When it runs: on the Connect page (the page polls while it is open), on an administrator's wp-admin request
 * (at most every ten minutes), and on WP-Cron twice a day. Automatic switching is on by default and is the
 * site owner's choice: Connect page, "Switch automatically". With it off, the Connect page shows an
 * "Install the full plugin" button instead, and nothing is downloaded until it is clicked.
 *
 * Nothing here can be triggered from outside the site: there is no REST route and no inbound token. The AJAX
 * and admin-post actions need manage_options and a nonce.
 *
 * Manifest: core tier, needs standalone + wporg; never in the full build (bin/dist/full.exclude).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_APP_FULL_PLUGIN  = 'gend-society/gend-society.php';
const GEND_SOCIETY_APP_FEED         = 'https://updates.gend.me/gend-society/gend-society.json';
const GEND_SOCIETY_APP_FEED_PREFIX  = 'https://updates.gend.me/gend-society/';
const GEND_SOCIETY_APP_STATE_OPTION = 'gend_society_app_upgrade_state';
const GEND_SOCIETY_APP_CRON         = 'gend_society_app_upgrade_check';

/**
 * Public keys the full plugin's package must be signed with (base64 Ed25519). Keep in step with
 * gend_society_update_public_keys() in inc/self-update.php: bin/build-dist.js compares the two lists.
 *
 * @return array<string,string>
 */
function gend_society_app_upgrade_keys(): array {
	return array(
		'gs-2026a' => '6F/D+8itgJ+LPaP9GVWQHVLtnjYkY66kdx43IpSKmZA=', // active
		'gs-2026b' => '9enPHQi5acjA0A9O8eVt4/79gITSosfVI/j5CgJgCEs=', // backup
	);
}

/**
 * Where the signed manifest of the full plugin is read from. The address can be pointed at a mirror in
 * wp-config.php (GEND_SOCIETY_APP_FEED_URL); the package is still only accepted with a pinned signature.
 *
 * @return array{manifest:string,prefix:string}
 */
function gend_society_app_upgrade_feed(): array {
	$manifest = GEND_SOCIETY_APP_FEED;
	$prefix   = GEND_SOCIETY_APP_FEED_PREFIX;
	if ( defined( 'GEND_SOCIETY_APP_FEED_URL' ) && is_string( GEND_SOCIETY_APP_FEED_URL ) && '' !== GEND_SOCIETY_APP_FEED_URL ) {
		$manifest = GEND_SOCIETY_APP_FEED_URL;
		$prefix   = trailingslashit( dirname( $manifest ) );
	}
	return array(
		'manifest' => $manifest,
		'prefix'   => $prefix,
	);
}

/**
 * Is automatic switching on? Default yes; the owner turns it off on the Connect page.
 */
function gend_society_app_upgrade_auto(): bool {
	return '0' !== (string) get_option( 'gend_society_app_auto_upgrade', '1' );
}

/**
 * Last recorded outcome.
 *
 * @return array{status?:string,message?:string,at?:int,version?:string}
 */
function gend_society_app_upgrade_status(): array {
	$state = get_option( GEND_SOCIETY_APP_STATE_OPTION, array() );
	return is_array( $state ) ? $state : array();
}

/**
 * Record an outcome (not autoloaded).
 *
 * @param string $status  checking | waiting | failed | installed.
 * @param string $message Plain text.
 * @param array  $extra   Extra fields.
 */
function gend_society_app_upgrade_record( string $status, string $message = '', array $extra = array() ): void {
	update_option(
		GEND_SOCIETY_APP_STATE_OPTION,
		array_merge(
			array(
				'status'  => $status,
				'message' => $message,
				'at'      => time(),
			),
			$extra
		),
		false
	);
}

/**
 * Does the site's gend.me membership include dashboards?
 *
 * gend.me reports where the effective dashboard plan comes from: 'connected' is the free connection with
 * nothing bought; 'site', 'group' and 'override' are a real dashboard plan (trials included).
 *
 * @param bool $force Ask gend.me now instead of using the cached answer.
 * @return array{entitled:bool,state:string,plan:string,source:string}
 */
function gend_society_app_upgrade_entitlement( bool $force = false ): array {
	$out = array(
		'entitled' => false,
		'state'    => 'not_connected',
		'plan'     => '',
		'source'   => 'connected',
	);
	if ( ! function_exists( 'gend_society_app_connected' ) || ! gend_society_app_connected() || ! function_exists( 'gend_society_plan_view_model' ) ) {
		return $out;
	}
	if ( function_exists( 'gend_society_remote_allowed' ) && ! gend_society_remote_allowed( 'plan' ) ) {
		$out['state'] = 'no_consent';
		return $out;
	}
	if ( $force && function_exists( 'gend_society_plan_invalidate_all' ) ) {
		gend_society_plan_invalidate_all();
	}
	$vm            = gend_society_plan_view_model( $force );
	$out['state']  = (string) ( $vm['state'] ?? 'unreachable' );
	$out['plan']   = (string) ( $vm['plan']['name'] ?? '' );
	$out['source'] = (string) ( $vm['source'] ?? 'connected' );
	if ( 'ok' === $out['state'] && in_array( $out['source'], array( 'site', 'group', 'override' ), true ) && '' !== (string) ( $vm['plan']['slug'] ?? '' ) ) {
		$out['entitled'] = true;
	}
	return $out;
}

/**
 * Verify a downloaded package: sha256 from the manifest, then the detached Ed25519 signature over
 * "gend-society|<version>|<sha256>" with a pinned key (the same message inc/self-update.php verifies).
 *
 * @param string $file     Local zip.
 * @param array  $manifest Manifest fields.
 * @return true|WP_Error
 */
function gend_society_app_upgrade_verify( string $file, array $manifest ) {
	$bad      = new WP_Error( 'gend_society_app_manifest', __( 'The download was refused: its manifest is incomplete.', 'gend-society' ) );
	$expected = isset( $manifest['sha256'] ) && is_string( $manifest['sha256'] ) ? strtolower( $manifest['sha256'] ) : '';
	$version  = isset( $manifest['version'] ) && is_string( $manifest['version'] ) ? $manifest['version'] : '';
	$key_id   = isset( $manifest['key_id'] ) && is_string( $manifest['key_id'] ) ? $manifest['key_id'] : '';
	$sig_b64  = isset( $manifest['signature'] ) && is_string( $manifest['signature'] ) ? $manifest['signature'] : '';
	if ( 1 !== preg_match( '/^[0-9a-f]{64}$/', $expected ) || 1 !== preg_match( '/^\d+\.\d+\.\d+$/', $version ) || '' === $key_id || '' === $sig_b64 ) {
		return $bad;
	}
	if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
		return new WP_Error( 'gend_society_app_sodium', __( 'The download was refused: this server cannot check signatures (the sodium extension is missing).', 'gend-society' ) );
	}
	$actual = is_readable( $file ) ? hash_file( 'sha256', $file ) : false;
	if ( ! is_string( $actual ) || ! hash_equals( $expected, strtolower( $actual ) ) ) {
		return new WP_Error( 'gend_society_app_sha256', __( 'The download was refused: checksum mismatch.', 'gend-society' ) );
	}
	$keys = gend_society_app_upgrade_keys();
	// base64_decode() only decodes the pinned public key and the detached signature (binary values carried as text); nothing decoded is executed.
	$pk = isset( $keys[ $key_id ] ) ? base64_decode( $keys[ $key_id ], true ) : false; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- pinned Ed25519 public key.
	if ( ! is_string( $pk ) || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $pk ) ) {
		return new WP_Error( 'gend_society_app_key', __( 'The download was refused: unknown signing key.', 'gend-society' ) );
	}
	$sig = base64_decode( $sig_b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- detached Ed25519 signature.
	if ( ! is_string( $sig ) || SODIUM_CRYPTO_SIGN_BYTES !== strlen( $sig ) ) {
		return new WP_Error( 'gend_society_app_signature', __( 'The download was refused: bad signature.', 'gend-society' ) );
	}
	try {
		$ok = sodium_crypto_sign_verify_detached( $sig, 'gend-society|' . $version . '|' . $expected, $pk );
	} catch ( \Throwable $e ) {
		$ok = false;
	}
	return true === $ok ? true : new WP_Error( 'gend_society_app_signature', __( 'The download was refused: bad signature.', 'gend-society' ) );
}

/**
 * Download, verify and unpack the full plugin into wp-content/plugins/gend-society. Does not activate it.
 *
 * @return string|WP_Error Installed version.
 */
function gend_society_app_upgrade_install() {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	$target = WP_PLUGIN_DIR . '/' . GEND_SOCIETY_APP_FULL_PLUGIN;
	if ( is_readable( $target ) ) {
		$data = get_file_data( $target, array( 'version' => 'Version' ) );
		return '' !== (string) $data['version'] ? (string) $data['version'] : '0';
	}

	$feed = gend_society_app_upgrade_feed();
	$res  = wp_remote_get(
		$feed['manifest'],
		array(
			'timeout' => 20,
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'gend_society_app_feed', __( 'The full plugin could not be fetched from gend.me. It will be tried again.', 'gend-society' ) );
	}
	$manifest = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) || ! is_array( $manifest )
		|| ! isset( $manifest['package'] ) || ! is_string( $manifest['package'] ) || 0 !== strpos( $manifest['package'], $feed['prefix'] ) ) {
		return new WP_Error( 'gend_society_app_feed', __( 'The full plugin could not be fetched from gend.me. It will be tried again.', 'gend-society' ) );
	}

	$tmp = download_url( $manifest['package'], 300 );
	if ( is_wp_error( $tmp ) ) {
		return new WP_Error( 'gend_society_app_download', __( 'The full plugin could not be downloaded. It will be tried again.', 'gend-society' ) );
	}
	$verified = gend_society_app_upgrade_verify( $tmp, $manifest );
	if ( is_wp_error( $verified ) ) {
		wp_delete_file( $tmp );
		return $verified;
	}

	$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
	$result   = $upgrader->install( $tmp );
	if ( file_exists( $tmp ) ) {
		wp_delete_file( $tmp );
	}
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	if ( true !== $result || ! is_readable( $target ) ) {
		return new WP_Error( 'gend_society_app_unpack', __( 'The full plugin could not be unpacked. Check that WordPress may write to the plugins folder.', 'gend-society' ) );
	}
	wp_clean_plugins_cache( true );
	return (string) $manifest['version'];
}

/**
 * Swap the active plugin entry from this plugin to the full one. Nothing is loaded here.
 *
 * @return bool
 */
function gend_society_app_upgrade_switch(): bool {
	$self = plugin_basename( GEND_SOCIETY_FILE );
	$full = GEND_SOCIETY_APP_FULL_PLUGIN;

	if ( is_multisite() ) {
		$network = (array) get_site_option( 'active_sitewide_plugins', array() );
		if ( isset( $network[ $self ] ) ) {
			unset( $network[ $self ] );
			$network[ $full ] = time();
			update_site_option( 'active_sitewide_plugins', $network );
			return true;
		}
	}
	$active = array_values( array_diff( (array) get_option( 'active_plugins', array() ), array( $self, $full ) ) );
	$active[] = $full;
	sort( $active );
	update_option( 'active_plugins', $active );
	return in_array( $full, (array) get_option( 'active_plugins', array() ), true );
}

/**
 * Run the whole switch once. Safe to call from a page request, AJAX or WP-Cron.
 *
 * @return array{ok:bool,message:string,redirect:string}
 */
function gend_society_app_upgrade_run(): array {
	$fail = static function ( string $message ): array {
		gend_society_app_upgrade_record( 'failed', $message );
		return array(
			'ok'       => false,
			'message'  => $message,
			'redirect' => '',
		);
	};

	if ( get_transient( 'gend_society_app_upgrade_lock' ) ) {
		return array(
			'ok'       => false,
			'message'  => __( 'The switch is already running.', 'gend-society' ),
			'redirect' => '',
		);
	}
	set_transient( 'gend_society_app_upgrade_lock', 1, 5 * MINUTE_IN_SECONDS );

	$entitlement = gend_society_app_upgrade_entitlement( true );
	if ( ! $entitlement['entitled'] ) {
		delete_transient( 'gend_society_app_upgrade_lock' );
		gend_society_app_upgrade_record( 'waiting', '' );
		return array(
			'ok'       => false,
			'message'  => __( 'gend.me does not show a membership with dashboards for this site yet.', 'gend-society' ),
			'redirect' => '',
		);
	}

	$version = gend_society_app_upgrade_install();
	if ( is_wp_error( $version ) ) {
		delete_transient( 'gend_society_app_upgrade_lock' );
		return $fail( $version->get_error_message() );
	}

	// The hand-over note the full plugin reads on its first load (inc/app-takeover.php).
	update_option(
		'gend_society_app_handover',
		array(
			'from'         => plugin_basename( GEND_SOCIETY_FILE ),
			'from_dir'     => basename( dirname( GEND_SOCIETY_FILE ) ),
			'from_version' => GEND_SOCIETY_VERSION,
			'to_version'   => $version,
			'plan'         => $entitlement['plan'],
			'at'           => time(),
			'done'         => 0,
		),
		false
	);

	if ( ! gend_society_app_upgrade_switch() ) {
		delete_option( 'gend_society_app_handover' );
		delete_transient( 'gend_society_app_upgrade_lock' );
		return $fail( __( 'The full plugin is installed but could not be switched on. Activate "GenD Society" on the Plugins screen.', 'gend-society' ) );
	}

	wp_clear_scheduled_hook( GEND_SOCIETY_APP_CRON );
	gend_society_app_upgrade_record( 'installed', '', array( 'version' => $version ) );
	delete_transient( 'gend_society_app_upgrade_lock' );

	// A full plugin without the hand-over module (an older release) cannot remove this folder: do it here, last.
	if ( ! is_readable( WP_PLUGIN_DIR . '/gend-society/inc/app-takeover.php' ) ) {
		add_action( 'shutdown', 'gend_society_app_upgrade_remove_self', PHP_INT_MAX );
	}

	return array(
		'ok'       => true,
		'message'  => __( 'The full GenD Society plugin is installed.', 'gend-society' ),
		'redirect' => admin_url( 'index.php?gend_society_welcome=1' ),
	);
}

/**
 * shutdown: remove this plugin's own folder after a switch to a full plugin that cannot do it. No data is
 * removed (uninstall.php is not run): the full plugin uses the same options and tables.
 */
function gend_society_app_upgrade_remove_self(): void {
	$dir = dirname( GEND_SOCIETY_FILE );
	if ( 'gend-society' === basename( $dir ) || 0 !== strpos( wp_normalize_path( $dir ), wp_normalize_path( WP_PLUGIN_DIR ) . '/' ) ) {
		return;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	global $wp_filesystem;
	if ( WP_Filesystem() && $wp_filesystem ) {
		$wp_filesystem->delete( $dir, true );
	}
}

/*
 * -------------------------------------------------------------------------
 * Triggers
 * ---------------------------------------------------------------------- */

add_action( 'init', 'gend_society_app_upgrade_schedule' );
/**
 * Twice a day on WP-Cron while connected with automatic switching on.
 */
function gend_society_app_upgrade_schedule(): void {
	$wanted    = function_exists( 'gend_society_app_connected' ) && gend_society_app_connected() && gend_society_app_upgrade_auto();
	$scheduled = wp_next_scheduled( GEND_SOCIETY_APP_CRON );
	if ( $wanted && ! $scheduled ) {
		wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'twicedaily', GEND_SOCIETY_APP_CRON );
	} elseif ( ! $wanted && $scheduled ) {
		wp_clear_scheduled_hook( GEND_SOCIETY_APP_CRON );
	}
}

add_action( GEND_SOCIETY_APP_CRON, 'gend_society_app_upgrade_cron' );
/**
 * WP-Cron: switch when the membership is there.
 */
function gend_society_app_upgrade_cron(): void {
	if ( ! gend_society_app_upgrade_auto() || gend_society_app_upgrade_backing_off() ) {
		return;
	}
	if ( gend_society_app_upgrade_entitlement( true )['entitled'] ) {
		gend_society_app_upgrade_run();
	}
}

/**
 * After a failure, automatic attempts wait an hour (the buttons on the Connect page still work).
 */
function gend_society_app_upgrade_backing_off(): bool {
	$state = gend_society_app_upgrade_status();
	return isset( $state['status'], $state['at'] ) && 'failed' === $state['status'] && ( time() - (int) $state['at'] ) < HOUR_IN_SECONDS;
}

add_action( 'admin_init', 'gend_society_app_upgrade_admin_check', 20 );
/**
 * An administrator's ordinary wp-admin page: look at most every ten minutes, and switch when the membership
 * is there. Skipped on AJAX, on the Connect page (it has its own live check) and while a form is being posted.
 */
function gend_society_app_upgrade_admin_check(): void {
	if ( wp_doing_ajax() || wp_doing_cron() || ! current_user_can( 'manage_options' ) || ! gend_society_app_upgrade_auto()
		|| 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared to a literal.
		return;
	}
	if ( ! function_exists( 'gend_society_app_connected' ) || ! gend_society_app_connected() || gend_society_app_upgrade_backing_off() ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing only.
	$page     = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	$returned = ! empty( $_GET['gs_plan_refresh'] );
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	if ( GEND_SOCIETY_APP_CONNECT_PAGE === $page && ! $returned ) {
		return;
	}
	if ( ! $returned && get_transient( 'gend_society_app_upgrade_looked' ) ) {
		return;
	}
	set_transient( 'gend_society_app_upgrade_looked', 1, 10 * MINUTE_IN_SECONDS );
	if ( ! gend_society_app_upgrade_entitlement( $returned )['entitled'] ) {
		return;
	}
	$result = gend_society_app_upgrade_run();
	if ( $result['ok'] && '' !== $result['redirect'] ) {
		wp_safe_redirect( $result['redirect'] );
		exit;
	}
}

add_action( 'wp_ajax_gend_society_app_upgrade_check', 'gend_society_app_upgrade_ajax_check' );
/**
 * Connect page poll: is the membership there? Read-only.
 */
function gend_society_app_upgrade_ajax_check(): void {
	check_ajax_referer( 'gend_society_app_upgrade', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'gend-society' ) ), 403 );
	}
	$e = gend_society_app_upgrade_entitlement( true );
	wp_send_json_success(
		array(
			'entitled' => $e['entitled'],
			'state'    => $e['state'],
			'plan'     => $e['plan'],
			'auto'     => gend_society_app_upgrade_auto(),
		)
	);
}

add_action( 'wp_ajax_gend_society_app_upgrade_run', 'gend_society_app_upgrade_ajax_run' );
/**
 * Connect page: run the switch (the page calls this once the poll says the membership is there, or the
 * owner clicks "Install the full plugin").
 */
function gend_society_app_upgrade_ajax_run(): void {
	check_ajax_referer( 'gend_society_app_upgrade', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'install_plugins' ) ) {
		wp_send_json_error( array( 'message' => __( 'Not allowed.', 'gend-society' ) ), 403 );
	}
	$result = gend_society_app_upgrade_run();
	if ( $result['ok'] ) {
		wp_send_json_success( $result );
	}
	wp_send_json_error( $result );
}

add_action( 'admin_post_gend_society_app_auto_upgrade', 'gend_society_app_upgrade_save_auto' );
/**
 * Connect page: save the "Switch automatically" choice.
 */
function gend_society_app_upgrade_save_auto(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'gend-society' ), 403 );
	}
	check_admin_referer( 'gend_society_app_auto_upgrade' );
	update_option( 'gend_society_app_auto_upgrade', empty( $_POST['auto'] ) ? '0' : '1', false );
	wp_safe_redirect( gend_society_app_connect_page_url() );
	exit;
}

/*
 * -------------------------------------------------------------------------
 * Connect page: the membership panel
 * ---------------------------------------------------------------------- */

/**
 * The membership panel on the Connect page (connected sites).
 *
 * @param array $status Last recorded outcome.
 */
function gend_society_app_upgrade_panel( array $status ): void {
	$e      = gend_society_app_upgrade_entitlement();
	$auto   = gend_society_app_upgrade_auto();
	$plan   = '' !== $e['plan'] ? $e['plan'] : __( 'Connected (free)', 'gend-society' );
	$failed = isset( $status['status'] ) && 'failed' === $status['status'];
	?>
	<div class="gend-app-plan" data-gend-app-upgrade data-entitled="<?php echo $e['entitled'] ? '1' : '0'; ?>">
		<p class="gend-app-eyebrow"><?php esc_html_e( 'Your membership', 'gend-society' ); ?></p>
		<p class="gend-app-plan-name" data-gend-app-plan><?php echo esc_html( $plan ); ?></p>
		<p class="gend-app-plan-state" data-gend-app-state role="status" aria-live="polite">
			<?php
			if ( 'ok' !== $e['state'] && 'not_connected' !== $e['state'] ) {
				esc_html_e( 'gend.me could not be reached just now. This page keeps checking.', 'gend-society' );
			} elseif ( $e['entitled'] ) {
				esc_html_e( 'Your membership includes dashboards. This site is ready for the full GenD Society plugin.', 'gend-society' );
			} else {
				esc_html_e( 'No dashboards yet. Choose a membership for this business group on gend.me; this page notices by itself.', 'gend-society' );
			}
			?>
		</p>
		<?php if ( $failed && ! empty( $status['message'] ) ) : ?>
			<p class="gend-app-plan-error"><?php echo esc_html( (string) $status['message'] ); ?></p>
		<?php endif; ?>
		<p class="gend-app-actions">
			<a class="gend-app-btn gend-app-btn--primary" href="<?php echo esc_url( gend_society_app_membership_url() ); ?>" target="_blank" rel="noopener" data-gend-app-choose><?php esc_html_e( 'Choose a membership on gend.me', 'gend-society' ); ?></a>
			<button type="button" class="gend-app-btn" data-gend-app-check><?php esc_html_e( 'Check now', 'gend-society' ); ?></button>
			<button type="button" class="gend-app-btn gend-app-btn--primary" data-gend-app-install<?php echo ( $e['entitled'] ) ? '' : ' hidden'; ?>><?php esc_html_e( 'Install the full plugin', 'gend-society' ); ?></button>
		</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gend-app-auto">
			<?php wp_nonce_field( 'gend_society_app_auto_upgrade' ); ?>
			<input type="hidden" name="action" value="gend_society_app_auto_upgrade" />
			<label>
				<input type="checkbox" name="auto" value="1"<?php checked( $auto ); ?> data-gend-app-auto />
				<?php esc_html_e( 'Switch automatically', 'gend-society' ); ?>
			</label>
			<button type="submit" class="gend-app-btn gend-app-btn--quiet"><?php esc_html_e( 'Save', 'gend-society' ); ?></button>
			<p class="gend-app-note">
				<?php esc_html_e( 'When your membership includes dashboards, this site downloads the full GenD Society plugin from updates.gend.me, checks its signature, switches to it and removes this plugin. Your connection, theme work and content stay. Untick to do it yourself with the button above.', 'gend-society' ); ?>
			</p>
		</form>
	</div>
	<?php
}
