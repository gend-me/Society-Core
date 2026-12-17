<?php
/**
 * Member Profile Header
 *
 * Replaces the Youzify member profile header + navbar on BP member pages with
 * the GenD terminal-style design: kinetic-border identity port, metrics grid,
 * and a live tab nav bar sourced from Youzify's primary nav.
 *
 * Balance data is filterable via `gdc_profile_header_balances` so other
 * plugins can swap in real meta keys without touching this file.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ─── Global Youzify dark-terminal styles (all BP pages) ───────────────────────

add_action( 'wp_enqueue_scripts', 'gend_society_enqueue_global_youzify_styles' );
function gend_society_enqueue_global_youzify_styles() {
    if ( ! function_exists( 'is_buddypress' ) || ! is_buddypress() ) return;
    wp_register_style( 'gdc-youzify-global', false, [], GEND_SOCIETY_VERSION );
    wp_enqueue_style( 'gdc-youzify-global' );
    wp_add_inline_style( 'gdc-youzify-global', gend_society_global_youzify_css() );
}

// ─── Profile-page-only styles (header component + cover) ─────────────────────

add_action( 'wp_enqueue_scripts', 'gend_society_enqueue_profile_header_styles' );
function gend_society_enqueue_profile_header_styles() {
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() ) return;
    wp_register_style( 'gdc-profile-header', false, [], GEND_SOCIETY_VERSION );
    wp_enqueue_style( 'gdc-profile-header' );
    wp_add_inline_style( 'gdc-profile-header', gend_society_profile_header_css() );

    // The DGEN top-up popup embeds the live reward-programs wallet card. We render
    // the wallet hidden on this page (see gdc_render_profile_header) so the plugin
    // binds its action buttons + parses card data at init; then the popup relocates
    // that bound node. So we need the plugin's OWN css + js + GEND_WALLET config.
    if ( ! is_user_logged_in() ) return;
    $rp_dir = WP_CONTENT_DIR . '/plugins/reward-programs/assets/';
    $rp_url = content_url( '/plugins/reward-programs/assets/' );
    if ( file_exists( $rp_dir . 'frontend-wallet.css' ) ) {
        wp_enqueue_style( 'gend-wallet-frontend', $rp_url . 'frontend-wallet.css', [], GEND_SOCIETY_VERSION . '.' . filemtime( $rp_dir . 'frontend-wallet.css' ) );
    }
    if ( file_exists( $rp_dir . 'frontend-wallet.js' ) ) {
        wp_enqueue_script( 'gend-wallet-frontend', $rp_url . 'frontend-wallet.js', [ 'jquery' ], GEND_SOCIETY_VERSION . '.' . filemtime( $rp_dir . 'frontend-wallet.js' ), true );
        wp_localize_script( 'gend-wallet-frontend', 'GEND_WALLET', [
            'ajax'  => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'gend_wallet_nonce' ),
            'i18n'  => [ 'processing' => __( 'Processing…', 'reward-programs' ) ],
        ] );
    }
}

// Source wallet for the DGEN top-up popup. Rendered ONCE, late, at body level
// and kept fully off-screen — the reward-programs JS binds it + parses card data
// at init, then the popup relocates this bound node in and out of itself. Done
// via wp_footer (not the header markup) so it cannot duplicate when Youzify fires
// its before-header hook more than once, and cannot disturb the header/menu.
add_action( 'wp_footer', 'gend_society_render_wallet_source', 5 );
function gend_society_render_wallet_source() {
    static $done = false;
    if ( $done ) return;
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() || ! bp_is_my_profile() ) return;
    if ( ! shortcode_exists( 'gend_wallet' ) ) return;
    $done = true;
    $home_style = 'position:fixed;left:-99999px;top:0;width:1px;height:1px;overflow:hidden;opacity:0;pointer-events:none;';
    if ( gend_society_wallet_source_lazy_enabled() ) {
        // 2026-12-12 speed: the wallet (~0.35 s, ~80 queries) is fetched only when the member reaches for something that
        // uses it (the DGEN header card, Commissions › Payment's DGEN card); see gend_society_wallet_source_ajax().
        echo '<div id="gdc-wallet-home" aria-hidden="true" tabindex="-1" data-gdc-wallet-lazy="1" data-nonce="' . esc_attr( wp_create_nonce( 'gdc_wallet_source' ) ) . '" style="' . esc_attr( $home_style ) . '"></div>';
        gend_society_wallet_source_lazy_script();
        return;
    }
    echo '<div id="gdc-wallet-home" aria-hidden="true" tabindex="-1" style="' . esc_attr( $home_style ) . '">'
        . do_shortcode( '[gend_wallet]' )
        . '</div>';
}

/** Whether the profile's hidden wallet loads on demand (signed-in page views only). Filter: gend_society_wallet_source_lazy. */
function gend_society_wallet_source_lazy_enabled() {
    $on = is_user_logged_in() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
    return (bool) apply_filters( 'gend_society_wallet_source_lazy', $on );
}

// The member's own wallet markup for the hidden source (it only ever shows the signed-in member's wallet).
add_action( 'wp_ajax_gdc_wallet_source', 'gend_society_wallet_source_ajax' );
function gend_society_wallet_source_ajax() {
    check_ajax_referer( 'gdc_wallet_source', 'nonce' );
    if ( ! is_user_logged_in() || ! shortcode_exists( 'gend_wallet' ) ) {
        wp_send_json_error( [ 'message' => 'unavailable' ], 403 );
    }
    nocache_headers();
    // Forms in the wallet carry _wp_http_referer: point it at the page the wallet sits on, not admin-ajax.php.
    $ref = isset( $_POST['ref'] ) ? (string) wp_unslash( $_POST['ref'] ) : '';
    if ( '' !== $ref && '/' === $ref[0] && ( ! isset( $ref[1] ) || '/' !== $ref[1] ) && false === strpbrk( $ref, "\\\r\n" ) ) {
        $_SERVER['REQUEST_URI'] = $ref;
    }
    wp_send_json_success( [ 'html' => do_shortcode( '[gend_wallet]' ) ] );
}

function gend_society_wallet_source_lazy_script() {
    ?>
<script>
(function () {
    var home = document.getElementById('gdc-wallet-home');
    if (!home || !home.hasAttribute('data-gdc-wallet-lazy')) return;
    var GATE = '[data-gdc-topup="dgen"],[data-aas-gw]'; // Store Credits opens its own store page (CFG.spendPanel)
    var busy = null;
    function runScripts(root) {
        Array.prototype.forEach.call(root.querySelectorAll('script'), function (old) {
            var t = (old.getAttribute('type') || '').toLowerCase();
            if (t && t !== 'text/javascript' && t !== 'module' && t !== 'application/javascript') return; // JSON data stays as is
            var s = document.createElement('script');
            Array.prototype.forEach.call(old.attributes, function (a) { s.setAttribute(a.name, a.value); });
            s.text = old.text;
            old.parentNode.replaceChild(s, old);
        });
    }
    function done() {
        home.removeAttribute('data-gdc-wallet-lazy');
        document.removeEventListener('pointerover', intent, true);
        document.removeEventListener('focusin', intent, true);
        document.removeEventListener('touchstart', intent, true);
        document.removeEventListener('click', onClick, true);
    }
    function load() {
        if (busy) return busy;
        var body = new URLSearchParams({ action: 'gdc_wallet_source', nonce: home.getAttribute('data-nonce') || '', ref: location.pathname + location.search });
        busy = fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.success || !j.data || typeof j.data.html !== 'string') throw new Error('wallet');
                home.innerHTML = j.data.html;
                runScripts(home);
                done();
                if (window.GendWallet && typeof window.GendWallet.init === 'function') window.GendWallet.init();
            })
            .catch(function () { busy = null; throw new Error('wallet'); });
        return busy;
    }
    window.gdcWalletSource = load;
    function intent(e) {
        if (e.target && e.target.closest && e.target.closest(GATE)) load().catch(function () {});
    }
    // A click that arrives before the wallet is in: hold it, load, then replay it on the same element.
    function onClick(e) {
        var b = e.target && e.target.closest && e.target.closest(GATE);
        if (!b || !home.hasAttribute('data-gdc-wallet-lazy')) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        if (b.getAttribute('data-gdc-wallet-wait')) return;
        b.setAttribute('data-gdc-wallet-wait', '1');
        b.style.cursor = 'progress';
        load().catch(function () { done(); }).then(function () { b.removeAttribute('data-gdc-wallet-wait'); b.style.cursor = ''; b.click(); });
    }
    document.addEventListener('pointerover', intent, true);
    document.addEventListener('focusin', intent, true);
    document.addEventListener('touchstart', intent, { capture: true, passive: true });
    document.addEventListener('click', onClick, true);
}());
</script>
    <?php
}

// ─── Wallet Top-Up purchase handler ──────────────────────────────────────────
// The three header Top-Up popups navigate (GET) to /?gdc_topup=<kind>… . We run
// on template_redirect — a FRONTEND request where WooCommerce's cart IS loaded
// (admin-post.php is admin context and never loads the cart, which is why a POST
// there lands on an empty checkout). We add the right product, then redirect to
// the normal WooCommerce checkout so the buyer pays with any configured gateway.
//   tasks → sales-team "Task Credit Top-up" product, qty = credits (grants `tasks`)
//   ai    → leo aipa-credits product (grants AI Builder Tokens)
//   dgen  → contracts-and-payments DGEN product (credits `transact` 1:1)
add_action( 'template_redirect', 'gend_society_handle_wallet_topup_purchase' );
function gend_society_handle_wallet_topup_purchase() {
    if ( empty( $_GET['gdc_topup'] ) ) return;
    $kind = sanitize_key( wp_unslash( $_GET['gdc_topup'] ) );
    if ( ! in_array( $kind, [ 'tasks', 'ai', 'dgen' ], true ) ) return;

    // Login is the real gate. The nonce is best-effort CSRF defense: this only
    // (re)populates the LOGGED-IN user's OWN cart and routes to the WooCommerce
    // checkout (payment is independently secured), so a STALE nonce — e.g. the
    // profile page sat open across a login/session rotation — must not hard-block
    // a legitimate buyer with "Security check failed". SameSite=Lax auth cookies
    // already block cross-site cookie'd requests, so the CSRF surface is minimal.
    if ( ! is_user_logged_in() ) { auth_redirect(); exit; }
    if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
        wp_safe_redirect( home_url( '/' ) ); exit;
    }

    $amount = isset( $_GET['amount'] ) ? round( (float) wp_unslash( $_GET['amount'] ), 2 ) : 0.0;
    $qty    = isset( $_GET['qty'] ) ? absint( wp_unslash( $_GET['qty'] ) ) : 0;
    $back   = wp_get_referer() ?: home_url( '/' );

    WC()->cart->empty_cart();

    if ( 'tasks' === $kind ) {
        $extra_pid = (int) apply_filters( 'aas_task_checkout_extra_credit_product_id', 0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- foreign hook from sales-team.
        $n = max( 1, $qty );
        if ( ! $extra_pid ) { wp_safe_redirect( $back ); exit; }
        $rate = 50.0;
        if ( class_exists( 'ST_Contract_Settings' ) ) {
            $cs   = ST_Contract_Settings::get();
            $rate = (float) ( $cs['credit_value'] ?? 50.0 );
        }
        // qty = number of task credits; price each at the per-credit rate.
        WC()->cart->add_to_cart( $extra_pid, $n, 0, [], [ 'gdc_topup_unit_price' => $rate, 'gdc_topup_kind' => 'tasks' ] );

    } elseif ( 'ai' === $kind && ! empty( $_GET['pkg'] ) ) {
        // AI Builder Tokens package = a variation of leo's AI Builder Tokens product
        // (Token Pricing page); leo credits its _aipa_token_package_amount on completion.
        $pkg = absint( wp_unslash( $_GET['pkg'] ) );
        if ( (int) get_post_meta( $pkg, '_aipa_token_package_amount', true ) <= 0 || 'publish' !== get_post_status( $pkg ) ) {
            wp_safe_redirect( $back ); exit;
        }
        // amount: a custom dollar amount, bought as N units at the individual token rate; leo
        // credits tokens per unit x quantity and refuses anything under its minimum at checkout.
        // qty is what desktop builds before 1.6.337 send. Capped so a typo can't build a huge order.
        $units = min( 100000, max( 1, $qty ) );
        if ( $amount > 0 && 'individual' === get_post_meta( $pkg, '_aipa_compute_tier', true ) && function_exists( 'aipa_token_custom_quote' ) ) {
            $quote = aipa_token_custom_quote( $amount );
            if ( ! $quote ) { wp_safe_redirect( $back ); exit; }
            $units = max( 1, (int) $quote['qty'] );
        }
        WC()->cart->add_to_cart( $pkg, $units );

    } elseif ( 'ai' === $kind ) {
        if ( ! class_exists( 'AIPA_Commerce' ) ) { wp_safe_redirect( $back ); exit; }
        $amt = max( 1, $amount );
        $pid = AIPA_Commerce::ensure_product();
        if ( ! $pid ) { wp_safe_redirect( $back ); exit; }
        // leo's own before_calculate_totals prices this from aipa_credit_amount.
        WC()->cart->add_to_cart( $pid, 1, 0, [], [ 'aipa_credit_amount' => $amt ] );

    } elseif ( 'dgen' === $kind ) {
        if ( ! class_exists( 'Gend_CP_DGEN_TopUp' ) ) { wp_safe_redirect( $back ); exit; }
        $amt = max( 1, $amount );
        $pid = Gend_CP_DGEN_TopUp::ensure_product();
        if ( ! $pid ) { wp_safe_redirect( $back ); exit; }
        // Gend_CP_DGEN_TopUp prices + persists + credits from this cart key.
        WC()->cart->add_to_cart( $pid, 1, 0, [], [ Gend_CP_DGEN_TopUp::CART_KEY => $amt ] );
    }

    // If the iframe pointed straight at the checkout page, the cart is now
    // populated — let it render in THIS request instead of a 302 to another full
    // WP boot (halves the embed's load time). Otherwise redirect to checkout.
    if ( function_exists( 'is_checkout' ) && is_checkout() ) {
        return;
    }
    $checkout_url = wc_get_checkout_url();
    if ( ! empty( $_GET['gend_embed'] ) ) {
        $checkout_url = add_query_arg( 'gend_embed', '1', $checkout_url );
    }
    wp_safe_redirect( $checkout_url );
    exit;
}

// ─── Header card popups: the page itself, not an iframe ─────────────────────
// Earn, Retainers and AI Builder Tokens open their page INSIDE the popup. This
// returns that page's content rendered for the signed-in member, plus the
// styles/scripts it enqueued and the footer scripts it registered, so the
// popup can mount it in place (GET /?gdc_hdr_panel=<kind>&_n=<gdc_topup nonce>).
// A frontend request (not admin-ajax) so WooCommerce and the frontend
// registrations load exactly as they do for the page.
function gend_society_header_panel_source( $kind ) {
    if ( 'ai' === $kind ) {
        $pid = function_exists( 'aipa_token_parent_id' ) ? (int) aipa_token_parent_id() : 0;
        return $pid ? [ 'post' => $pid ] : null;
    }
    if ( 'tasks' === $kind ) {
        $pid = class_exists( 'ST_Contract_Settings' ) ? (int) ( ST_Contract_Settings::get()['retainer_product_id'] ?? 0 ) : 0;
        return $pid ? [ 'post' => $pid ] : null;
    }
    if ( 'earn' === $kind ) {
        return shortcode_exists( 'affiliate_sales_dashboard' ) ? [ 'shortcode' => '[affiliate_sales_dashboard]' ] : null;
    }
    // Store Credits > Spend: the store page for spending credits (reward-programs shop-page.php).
    if ( 'store' === $kind ) {
        return shortcode_exists( 'gend_shop_spend' ) ? [ 'shortcode' => '[gend_shop_spend]' ] : null;
    }
    return null;
}

/** Published page/product URL behind a header card popup ('' when there is none). */
function gend_society_header_panel_url( $kind ) {
    $src = gend_society_header_panel_source( $kind );
    if ( empty( $src['post'] ) || 'publish' !== get_post_status( $src['post'] ) ) return '';
    return (string) get_permalink( $src['post'] );
}

add_action( 'template_redirect', 'gend_society_header_panel_render', 0 );
function gend_society_header_panel_render() {
    if ( empty( $_GET['gdc_hdr_panel'] ) ) return;
    nocache_headers();
    if ( ! is_user_logged_in() ) {
        wp_send_json_error( [ 'message' => 'Please sign in to continue.' ], 401 );
    }
    if ( ! wp_verify_nonce( isset( $_GET['_n'] ) ? sanitize_text_field( wp_unslash( $_GET['_n'] ) ) : '', 'gdc_topup' ) ) {
        wp_send_json_error( [ 'message' => 'Your session expired. Reload the page and try again.' ], 403 );
    }
    $src = gend_society_header_panel_source( sanitize_key( wp_unslash( $_GET['gdc_hdr_panel'] ) ) );
    if ( ! $src ) {
        wp_send_json_error( [ 'message' => 'This page is not available.' ], 404 );
    }
    if ( ! empty( $src['post'] ) ) {
        $p = get_post( $src['post'] );
        if ( ! $p || 'publish' !== $p->post_status ) {
            wp_send_json_error( [ 'message' => 'This page is not available.' ], 404 );
        }
        $GLOBALS['post'] = $p;
        setup_postdata( $p );
        $content = (string) $p->post_content;
    } else {
        $content = (string) $src['shortcode'];
    }

    show_admin_bar( false );
    // Anything plugins echo along the way (some print <style> on enqueue)
    // would corrupt the JSON: buffer it and throw it away.
    $ob_level = ob_get_level();
    ob_start();
    // Register + enqueue what every page gets (the profile page already has
    // those), then keep only what the content adds on top.
    do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
    $scripts = wp_scripts();
    $styles  = wp_styles();
    $q_js    = $scripts->queue;
    $q_css   = $styles->queue;
    global $wp_filter;
    $footer_before = [];
    if ( isset( $wp_filter['wp_footer'] ) ) {
        foreach ( $wp_filter['wp_footer']->callbacks as $prio => $cbs ) {
            foreach ( $cbs as $id => $cb ) $footer_before[ $prio . '|' . $id ] = true;
        }
    }

    $html = do_shortcode( shortcode_unautop( do_blocks( $content ) ) );

    // Every dependency is printed; the popup skips any tag whose id the
    // profile page already has.
    $new_css = array_values( array_diff( $styles->queue, $q_css ) );
    $new_js  = array_values( array_diff( $scripts->queue, $q_js ) );
    ob_start();
    if ( $new_css ) $styles->do_items( $new_css );
    if ( $new_js ) $scripts->do_items( $new_js );
    $assets = (string) ob_get_clean();

    // Footer scripts the content registered (the AI tokens and retainer pages
    // print their script from wp_footer because wptexturize breaks inline code).
    ob_start();
    if ( isset( $wp_filter['wp_footer'] ) ) {
        $cbs_by_prio = $wp_filter['wp_footer']->callbacks;
        ksort( $cbs_by_prio );
        foreach ( $cbs_by_prio as $prio => $cbs ) {
            foreach ( $cbs as $id => $cb ) {
                if ( isset( $footer_before[ $prio . '|' . $id ] ) ) continue;
                call_user_func_array( $cb['function'], array_slice( [ '' ], 0, (int) $cb['accepted_args'] ) );
            }
        }
    }
    $footer = (string) ob_get_clean();
    wp_reset_postdata();
    while ( ob_get_level() > $ob_level ) ob_end_clean();

    wp_send_json_success( [ 'html' => $html, 'assets' => $assets, 'footer' => $footer ] );
}

// When the checkout is loaded inside the Top-Up popup iframe (?gend_embed=1),
// strip the theme header/footer/admin-bar/chat-widget so only the checkout
// payment form shows. Scoped strictly to that query flag — never affects normal
// page loads.
add_filter( 'show_admin_bar', 'gend_society_topup_embed_hide_admin_bar' );
function gend_society_topup_embed_hide_admin_bar( $show ) {
    return empty( $_GET['gend_embed'] ) ? $show : false;
}

// Inside the embed iframe, render the CLASSIC checkout (server-rendered payment
// methods) instead of the React checkout BLOCK — the block hydrates client-side
// and reliably fails to surface payment gateways inside an iframe. Classic
// checkout prints every enabled gateway in the HTML and works in the frame.
// Short-circuit via pre_render_block so the Checkout block never executes its
// enqueue_data()/dequeue_woocommerce_core_scripts(), and keep render_block as
// belt-and-suspenders.
add_filter( 'pre_render_block', 'gend_society_topup_embed_pre_render_checkout', 10, 2 );
function gend_society_topup_embed_pre_render_checkout( $pre_render, $block ) {
    if ( empty( $_GET['gend_embed'] ) ) return $pre_render;
    if ( ! empty( $block['blockName'] ) && 'woocommerce/checkout' === $block['blockName'] ) {
        return do_shortcode( '[woocommerce_checkout]' );
    }
    return $pre_render;
}
add_filter( 'render_block', 'gend_society_topup_embed_classic_checkout', 10, 2 );
function gend_society_topup_embed_classic_checkout( $block_content, $block ) {
    if ( empty( $_GET['gend_embed'] ) ) return $block_content;
    if ( ! empty( $block['blockName'] ) && 'woocommerce/checkout' === $block['blockName'] ) {
        return do_shortcode( '[woocommerce_checkout]' );
    }
    return $block_content;
}

// Inside the embed iframe, drop the heavy site-wide frontend assets the checkout
// doesn't need (youzify ~175 refs, the LEO AI widget bundle, the gend-society
// frontend bar / template modal, BuddyPress, Woo Blocks bundle, nice-select).
// Keeps everything WooCommerce / payment-gateway / jQuery / WP-core so classic
// checkout, coupon toggle (.showcoupon), country/state selectors, and gateways
// all work reliably.
add_action( 'wp_enqueue_scripts', 'gend_society_topup_embed_trim_assets', 9999 );
// Also run right before footer scripts/styles print — the Woo blocks bundle is
// enqueued during block render (the_content), AFTER wp_enqueue_scripts, so the
// early pass alone misses it. wp_print_footer_scripts (10) prints them; we run
// at 1 to dequeue first, then restore classic checkout scripts at priority 2
// (before WC_Frontend_Scripts::localize_printed_scripts at priority 5).
add_action( 'wp_print_footer_scripts', 'gend_society_topup_embed_trim_assets', 1 );
function gend_society_topup_embed_trim_assets() {
    if ( empty( $_GET['gend_embed'] ) ) return;
    $is_embed_co = function_exists( 'is_checkout' ) && is_checkout()
        && ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-received' ) );
    $kill = [ 'youzify', 'gend-society-yz-', 'gend-society-nice-select', 'aipa-widget', 'leo-flow', 'leo-widget', 'gs-frontend-bar', 'gs-template-modal', 'gs-site-editor', 'gs-animation', 'buddypress', 'bp-' ];
    $drop_exact = [
        'wc-settings', 'wc-types', 'wc-price-format', 'wc-sanitize',
        'wc-ppcp-blocks', 'wc-ppcp-axo-block',
        'ppcp-checkout-block', 'ppcp-advanced-card-checkout-block',
    ];
    $keep = [ 'woocommerce', 'wc-', 'wc_', 'ppcp', 'paypal', 'jquery', 'wp-', 'select2', 'selectwoo', 'sourcebuster', 'stripe', 'checkout', 'dashicons' ];
    $hit  = function ( $h ) use ( $kill, $keep, $drop_exact, $is_embed_co ) {
        $h = (string) $h;
        if ( strpos( $h, 'wc-blocks' ) === 0
            || strpos( $h, 'wc-cart-checkout-' ) === 0
            || strpos( $h, 'wc-checkout-block' ) === 0
            || strpos( $h, 'blocks-checkout' ) === 0
            || in_array( $h, $drop_exact, true ) ) {
            return true;
        }
        if ( strpos( $h, 'nice-select' ) !== false ) return true;
        if ( $is_embed_co && ( strpos( $h, 'wu-' ) === 0 || $h === 'gdc-customer-shared' || $h === 'gdc-launch-modal-helpers' ) ) {
            return true;
        }
        foreach ( $keep as $k ) { if ( strpos( $h, $k ) !== false ) return false; }
        foreach ( $kill as $p ) { if ( strpos( $h, $p ) === 0 ) return true; }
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

add_action( 'wp_enqueue_scripts', 'gend_society_topup_embed_restore_classic_scripts', 10000 );
add_action( 'wp_print_footer_scripts', 'gend_society_topup_embed_restore_classic_scripts', 2 );
function gend_society_topup_embed_restore_classic_scripts() {
    if ( empty( $_GET['gend_embed'] ) ) return;
    if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) return;
    if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) ) return;
    if ( class_exists( 'WC_Frontend_Scripts' ) && ! wp_script_is( 'wc-checkout', 'registered' ) && method_exists( 'WC_Frontend_Scripts', 'load_scripts' ) ) {
        WC_Frontend_Scripts::load_scripts();
    }
    wp_enqueue_style( 'select2' );
    wp_enqueue_script( 'jquery-blockui' );
    wp_enqueue_script( 'selectWoo' );
    wp_enqueue_script( 'wc-country-select' );
    wp_enqueue_script( 'wc-address-i18n' );
    if ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-pay' ) ) {
        wp_enqueue_script( 'wc-checkout' );
    }
}

// De-duplicate the checkout payment methods on the gend.me HUB. The customer-
// container "bridge" gateways (which exist to redirect a container's checkout TO
// the hub) are also registered here and duplicate every hub-native method
// (e.g. "Pay with PayPal"/gend_paypal vs ppcp, "Pay with DGEN balance"/gend_dgen
// vs gend_dgen_hub). On the hub the bridge variants are redundant (they'd point
// the hub at itself), so drop them — leaving one clean option per method:
// ppcp (PayPal/card), gend_dgen_hub (DGEN), gend_btcpay_hub (BTC/Lightning),
// gend_evm_hub (USDC/ETH), mycred (Store Credits). Hub-only via gend_society_is_hub();
// reversible (pure filter — changes no gateway settings).
add_filter( 'woocommerce_available_payment_gateways', 'gend_society_dedupe_hub_payment_gateways', 100 );
function gend_society_dedupe_hub_payment_gateways( $gateways ) {
    if ( ! is_array( $gateways ) ) return $gateways;
    // Sub-sites run on the hub's server, but the bridge gateways are the only way they take payments.
    $is_hub = gend_society_is_hub();
    if ( ! $is_hub || ! is_main_site() ) return $gateways;
    // Container "bridge" gateways (redundant on the hub) + gend_dgen_hub: DGEN is
    // applied via the C&P wallet panel ("Apply your DGEN and/or store credit") that
    // renders above the gateways, so a separate "Pay with DGEN" gateway radio just
    // duplicates it. Store credit is likewise handled by that panel.
    $remove = [ 'gend_token', 'gend_paypal', 'gend_btcpay', 'gend_usdc', 'gend_dgen', 'gend_dgen_hub' ];
    // 2026-11-10: the wallet panel is part of the block checkout only. A pay-for-order page (gas invoices, Pay Now,
    // renewals) has none, so dropping gend_dgen_hub there left no way to pay with DGEN: keep it on those pages.
    if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
        $remove = array_diff( $remove, [ 'gend_dgen_hub' ] );
    }
    foreach ( $remove as $remove_id ) {
        unset( $gateways[ $remove_id ] );
    }
    return $gateways;
}

// Suppress the LEO/<aipa-widget> chat bubble AT THE SOURCE inside the embed —
// unhook its enqueue + footer render before they fire (on `wp`, which runs before
// wp_enqueue_scripts and wp_footer). CSS/DOM removal alone loses to the widget's
// late re-mount + inline styles, so kill it before it ever loads. Covers both
// LEO's global functions and the gend-society fallback widget.
add_action( 'wp', 'gend_society_topup_embed_kill_chat_widget' );
function gend_society_topup_embed_kill_chat_widget() {
    if ( empty( $_GET['gend_embed'] ) ) return;
    remove_action( 'wp_footer', 'aipa_widget_render_footer', 99999 );
    remove_action( 'wp_enqueue_scripts', 'aipa_widget_register_scripts', 5 );
    remove_action( 'wp_enqueue_scripts', 'aipa_widget_load_assets', 10 );
    if ( class_exists( 'Gend_Society_AI_Widget' ) ) {
        remove_action( 'wp_footer', [ 'Gend_Society_AI_Widget', 'render_footer' ], 99999 );
        remove_action( 'wp_enqueue_scripts', [ 'Gend_Society_AI_Widget', 'enqueue' ], 5 );
    }
}

add_action( 'wp_enqueue_scripts', 'gend_society_topup_embed_checkout_css', 100 );
function gend_society_topup_embed_checkout_css() {
    if ( empty( $_GET['gend_embed'] ) ) return;
    // gend_embed=1 already suppresses the gend-society frontend bar + mini-cart
    // (gs_is_embed_request). This strips the rest of the theme chrome + the AI
    // chat widget so the iframe shows ONLY the checkout. Float-bar selectors are
    // kept as belt-and-suspenders.
    $css = '
        html { margin-top: 0 !important; color-scheme: dark; }
        body { background: #0a0f1a !important; color: #e2e8f0 !important; padding: 18px !important; margin: 0 !important; font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif !important; scrollbar-width: thin; scrollbar-color: rgba(148,163,184,.34) transparent; }
        body::-webkit-scrollbar { width: 8px; height: 8px; }
        body::-webkit-scrollbar-track { background: transparent; }
        body::-webkit-scrollbar-thumb { background: rgba(148,163,184,.32); border-radius: 999px; border: 2px solid transparent; background-clip: content-box; }
        #wpadminbar, header, footer, #masthead, #colophon, .site-header, .site-footer,
        .youzify-mobile-nav, #gdc-profile-nav,
        .gs-float-menu, #gs-float-menu, #gs-front-sidebar, .gs-front-sidebar, .gs-float-dock,
        #gs-mini-cart-overlay, #gs-mini-cart-trigger,
        #gm-cc, #gm-cc-dock, .gm-cc, .gm-cc-dock, #gend-cc-consent-banner,
        aipa-widget, leo-widget, #aipa-widget, .aipa-widget, [id^="aipa-"], [class*="leo-launcher"] {
            display: none !important;
            visibility: hidden !important;
        }
        .woocommerce, .wc-block-checkout, .wp-block-woocommerce-checkout { background: transparent !important; color: #e2e8f0 !important; }
        body.woocommerce-checkout .wp-site-blocks,
        body.woocommerce-checkout main,
        body.woocommerce-checkout .entry-content { max-width: none !important; padding: 0 !important; margin: 0 !important; background: transparent !important; }

        /* ══ Notice banners & coupon toggle ══ */
        body.woocommerce-checkout .woocommerce-form-coupon-toggle,
        body.woocommerce-checkout .woocommerce-form-login-toggle,
        body.woocommerce-checkout .woocommerce-notices-wrapper { margin: 0 0 14px !important; }
        body.woocommerce-checkout :is(.wc-block-components-notice-banner, .woocommerce-info, .woocommerce-message, .woocommerce-error) {
            position: relative !important;
            display: flex !important;
            align-items: flex-start !important;
            gap: 12px !important;
            margin: 0 0 14px !important;
            padding: 13px 16px !important;
            border-radius: 14px !important;
            border: 1px solid rgba(110,193,228,.28) !important;
            border-top-width: 1px !important;
            background: linear-gradient(160deg, rgba(17,24,39,.92), rgba(10,14,24,.96)) !important;
            color: #e2e8f0 !important;
            font-size: 13.5px !important;
            line-height: 1.5 !important;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.05) !important;
            list-style: none !important;
        }
        body.woocommerce-checkout :is(.wc-block-components-notice-banner, .woocommerce-info, .woocommerce-message, .woocommerce-error)::before {
            display: none !important;
            content: none !important;
        }
        body.woocommerce-checkout .wc-block-components-notice-banner > svg {
            flex: 0 0 20px !important;
            width: 20px !important;
            height: 20px !important;
            margin: 1px 0 0 !important;
            fill: #67e8f9 !important;
            color: #67e8f9 !important;
        }
        body.woocommerce-checkout .wc-block-components-notice-banner.is-error > svg { fill: #f87171 !important; color: #f87171 !important; }
        body.woocommerce-checkout .wc-block-components-notice-banner.is-success > svg { fill: #34d399 !important; color: #34d399 !important; }
        body.woocommerce-checkout .wc-block-components-notice-banner__content { flex: 1 1 auto !important; min-width: 0 !important; padding: 0 !important; }
        body.woocommerce-checkout .woocommerce-error {
            flex-direction: column !important;
            gap: 6px !important;
            border-color: rgba(248,113,113,.48) !important;
            background: rgba(127,29,29,.26) !important;
            color: #fecaca !important;
        }
        body.woocommerce-checkout .woocommerce-error li { list-style: none !important; margin: 0 !important; padding: 0 !important; }
        body.woocommerce-checkout :is(.woocommerce-info, .wc-block-components-notice-banner) a.showcoupon,
        body.woocommerce-checkout :is(.woocommerce-info, .wc-block-components-notice-banner) a {
            color: #67e8f9 !important;
            font-weight: 700 !important;
            text-decoration: underline !important;
            text-underline-offset: 3px !important;
            cursor: pointer !important;
        }
        body.woocommerce-checkout :is(.woocommerce-info, .wc-block-components-notice-banner) a:hover { color: #a5f3fc !important; }

        /* ══ Coupon form ══ */
        body.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon {
            padding: 16px 18px !important;
            margin: 0 0 18px !important;
            border-radius: 16px !important;
            border: 1px solid rgba(110,193,228,.24) !important;
            background: rgba(13,19,33,.9) !important;
            color: #e2e8f0 !important;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.04) !important;
        }
        body.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon p:first-child { margin: 0 0 10px !important; font-size: 13px !important; color: #cbd5e1 !important; }
        body.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon .form-row-first,
        body.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon .form-row-last {
            float: none !important; width: 100% !important; margin: 0 0 10px !important; padding: 0 !important;
        }
        body.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon .form-row-last { margin-bottom: 0 !important; }
        @media (min-width: 520px) {
            body.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon:not([style*="display: none"]):not([style*="display:none"]) { display: grid !important; grid-template-columns: minmax(0,1fr) auto; gap: 10px; align-items: end; }
            body.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon > p:first-child { grid-column: 1 / -1; margin-bottom: 2px !important; }
            body.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon .form-row-first,
            body.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon .form-row-last { margin: 0 !important; }
            body.woocommerce-checkout form.checkout_coupon.woocommerce-form-coupon .clear { display: none !important; }
        }
        body.woocommerce-checkout form.checkout_coupon .input-text {
            width: 100% !important; height: 42px !important; padding: 9px 13px !important;
            border-radius: 11px !important; border: 1px solid rgba(255,255,255,.14) !important;
            background: #080d18 !important; color: #f8fafc !important; font-size: 13.5px !important; box-sizing: border-box !important;
        }
        body.woocommerce-checkout form.checkout_coupon button[name="apply_coupon"] {
            height: 42px !important; padding: 0 20px !important; border: 0 !important; border-radius: 999px !important;
            background: linear-gradient(135deg, #b608c9, #7c3aed) !important; color: #fff !important;
            font-weight: 700 !important; font-size: 13px !important; cursor: pointer !important; white-space: nowrap !important;
        }

        /* ══ Classic checkout layout: billing + order review + payment ══ */
        body.woocommerce-checkout form.checkout.woocommerce-checkout { display: block !important; width: 100% !important; margin: 0 !important; }
        body.woocommerce-checkout #customer_details { display: grid !important; grid-template-columns: minmax(0,1fr) !important; gap: 16px !important; margin: 0 0 18px !important; width: 100% !important; float: none !important; }
        body.woocommerce-checkout #customer_details .col-1,
        body.woocommerce-checkout #customer_details .col-2 { float: none !important; width: 100% !important; max-width: none !important; padding: 0 !important; margin: 0 !important; }
        body.woocommerce-checkout .woocommerce-billing-fields,
        body.woocommerce-checkout .woocommerce-shipping-fields,
        body.woocommerce-checkout .woocommerce-additional-fields {
            padding: 20px 22px !important; border-radius: 18px !important;
            background: linear-gradient(160deg, rgba(17,22,35,.92), rgba(10,14,24,.95)) !important;
            border: 1px solid rgba(255,255,255,.09) !important;
            box-shadow: inset 0 1px 0 rgba(255,255,255,.05) !important;
            color: #e2e8f0 !important;
        }
        body.woocommerce-checkout .woocommerce-shipping-fields:not(:has(input:not([type="hidden"]), select, textarea)),
        body.woocommerce-checkout .woocommerce-shipping-fields:empty { display: none !important; }
        body.woocommerce-checkout .blockUI.blockOverlay {
            background: rgba(10,15,26,.68) !important; opacity: 1 !important; backdrop-filter: blur(2px) !important; -webkit-backdrop-filter: blur(2px) !important;
        }
        body.woocommerce-checkout .woocommerce-additional-fields h3,
        body.woocommerce-checkout .woocommerce-billing-fields h3,
        body.woocommerce-checkout .woocommerce-shipping-fields h3,
        body.woocommerce-checkout #order_review_heading {
            font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif !important;
            font-size: 15px !important; font-weight: 800 !important; letter-spacing: -.01em !important;
            color: #f8fafc !important; margin: 0 0 14px !important; padding: 0 !important; text-transform: none !important;
        }
        body.woocommerce-checkout #order_review_heading { margin-top: 4px !important; }
        body.woocommerce-checkout .woocommerce-billing-fields__field-wrapper,
        body.woocommerce-checkout .woocommerce-shipping-fields__field-wrapper,
        body.woocommerce-checkout .woocommerce-additional-fields__field-wrapper {
            display: grid !important; grid-template-columns: minmax(0,1fr) !important; gap: 12px 14px !important;
        }
        @media (min-width: 560px) {
            body.woocommerce-checkout .woocommerce-billing-fields__field-wrapper { grid-template-columns: repeat(2, minmax(0,1fr)) !important; }
            body.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row { grid-column: 1 / -1 !important; }
            body.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row-first { grid-column: 1 / 2 !important; }
            body.woocommerce-checkout .woocommerce-billing-fields__field-wrapper .form-row-last { grid-column: 2 / 3 !important; }
        }
        body.woocommerce-checkout form.checkout .form-row {
            float: none !important; width: 100% !important; margin: 0 !important; padding: 0 !important;
            display: flex !important; flex-direction: column !important; gap: 6px !important;
        }
        body.woocommerce-checkout form.checkout .form-row label {
            margin: 0 !important; font-size: 11px !important; font-weight: 700 !important;
            letter-spacing: .08em !important; text-transform: uppercase !important; color: #94a3b8 !important; line-height: 1.3 !important;
        }
        body.woocommerce-checkout form.checkout .form-row label .required { color: #fb7185 !important; text-decoration: none !important; border: 0 !important; }
        body.woocommerce-checkout form.checkout .form-row .optional { color: #64748b !important; font-weight: 500 !important; text-transform: none !important; letter-spacing: 0 !important; }
        body.woocommerce-checkout form.checkout :is(input.input-text, input[type="text"], input[type="email"], input[type="tel"], input[type="password"], textarea, select) {
            width: 100% !important; min-height: 44px !important; padding: 10px 13px !important;
            border-radius: 11px !important; border: 1px solid rgba(255,255,255,.13) !important;
            background: #080d18 !important; color: #f8fafc !important; font-size: 13.5px !important;
            line-height: 1.4 !important; box-shadow: none !important; box-sizing: border-box !important; margin: 0 !important;
            transition: border-color .18s ease, box-shadow .18s ease !important;
        }
        body.woocommerce-checkout form.checkout textarea.input-text { min-height: 76px !important; resize: vertical !important; }
        body.woocommerce-checkout form.checkout :is(input.input-text, textarea, select):focus {
            outline: none !important; border-color: rgba(110,193,228,.7) !important;
            box-shadow: 0 0 0 3px rgba(110,193,228,.16) !important;
        }
        body.woocommerce-checkout form.checkout .form-row.woocommerce-invalid :is(input, select, .select2-selection--single) {
            border-color: rgba(248,113,113,.85) !important; box-shadow: 0 0 0 3px rgba(248,113,113,.16) !important;
        }
        /* Select2 / SelectWoo dark skin */
        body.woocommerce-checkout .select2-container { width: 100% !important; }
        body.woocommerce-checkout .select2-container--default .select2-selection--single {
            height: 44px !important; padding: 0 34px 0 13px !important; border-radius: 11px !important;
            border: 1px solid rgba(255,255,255,.13) !important; background: #080d18 !important;
            display: flex !important; align-items: center !important; box-shadow: none !important;
        }
        body.woocommerce-checkout .select2-container--default .select2-selection--single .select2-selection__rendered {
            color: #f8fafc !important; padding: 0 !important; line-height: 42px !important; font-size: 13.5px !important;
        }
        body.woocommerce-checkout .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 42px !important; right: 8px !important;
        }
        body.woocommerce-checkout .select2-container--default.select2-container--open .select2-selection--single {
            border-color: rgba(110,193,228,.7) !important; box-shadow: 0 0 0 3px rgba(110,193,228,.16) !important;
        }
        body.woocommerce-checkout .select2-dropdown {
            background: #0b1120 !important; border: 1px solid rgba(110,193,228,.35) !important;
            border-radius: 12px !important; color: #f8fafc !important; box-shadow: 0 22px 48px rgba(0,0,0,.75) !important; overflow: hidden !important;
        }
        body.woocommerce-checkout .select2-search--dropdown { padding: 8px !important; background: #0b1120 !important; }
        body.woocommerce-checkout .select2-search--dropdown .select2-search__field {
            background: #060a14 !important; border: 1px solid rgba(255,255,255,.15) !important;
            color: #f8fafc !important; border-radius: 8px !important; padding: 7px 10px !important;
        }
        body.woocommerce-checkout .select2-results__option { color: #cbd5e1 !important; padding: 9px 12px !important; font-size: 13px !important; background: transparent !important; }
        body.woocommerce-checkout .select2-results__option--highlighted[aria-selected],
        body.woocommerce-checkout .select2-results__option--highlighted[data-selected] {
            background: rgba(110,193,228,.18) !important; color: #fff !important;
        }
        body.woocommerce-checkout .select2-results__option[aria-selected="true"] {
            background: rgba(182,8,201,.22) !important; color: #fff !important; font-weight: 600 !important;
        }

        /* ══ Order review table ══ */
        body.woocommerce-checkout #order_review { width: 100% !important; float: none !important; }
        body.woocommerce-checkout table.shop_table.woocommerce-checkout-review-order-table {
            width: 100% !important; margin: 0 0 18px !important; border-collapse: separate !important; border-spacing: 0 !important;
            border-radius: 16px !important; border: 1px solid rgba(255,255,255,.09) !important;
            background: linear-gradient(160deg, rgba(17,22,35,.9), rgba(10,14,24,.94)) !important;
            overflow: hidden !important; color: #e2e8f0 !important;
        }
        body.woocommerce-checkout table.shop_table.woocommerce-checkout-review-order-table :is(thead, tbody, tfoot, tr) {
            background: transparent !important;
        }
        body.woocommerce-checkout table.shop_table.woocommerce-checkout-review-order-table tbody tr:nth-child(even) {
            background: rgba(255,255,255,.02) !important;
        }
        body.woocommerce-checkout table.woocommerce-checkout-review-order-table :is(th, td) {
            padding: 13px 18px !important; background: transparent !important; color: #e2e8f0 !important;
            border: 0 !important; border-bottom: 1px solid rgba(255,255,255,.07) !important;
            font-size: 13.5px !important; line-height: 1.45 !important; text-align: left !important; vertical-align: middle !important;
        }
        body.woocommerce-checkout table.woocommerce-checkout-review-order-table :is(th.product-total, td.product-total, tfoot td) {
            text-align: right !important; white-space: nowrap !important; font-weight: 700 !important;
        }
        body.woocommerce-checkout table.woocommerce-checkout-review-order-table thead th,
        body.woocommerce-checkout table.woocommerce-checkout-review-order-table thead tr {
            font-size: 11px !important; font-weight: 800 !important; letter-spacing: .12em !important;
            text-transform: uppercase !important; color: #94a3b8 !important; background: rgba(255,255,255,.03) !important;
        }
        body.woocommerce-checkout table.woocommerce-checkout-review-order-table tfoot tr:last-child,
        body.woocommerce-checkout table.woocommerce-checkout-review-order-table tfoot tr:last-child :is(th, td) {
            border-bottom: 0 !important; background: rgba(110,193,228,.07) !important; color: #fff !important; font-size: 15px !important; font-weight: 800 !important;
        }

        /* ══ Payment box & methods ══ */
        body.woocommerce-checkout #payment {
            background: linear-gradient(160deg, rgba(17,22,35,.92), rgba(10,14,24,.96)) !important;
            border: 1px solid rgba(255,255,255,.09) !important; border-radius: 18px !important;
            padding: 18px 20px !important; color: #e2e8f0 !important;
        }
        body.woocommerce-checkout #payment ul.wc_payment_methods {
            list-style: none !important; margin: 0 0 16px !important; padding: 0 !important; border: 0 !important;
            display: flex !important; flex-direction: column !important; gap: 10px !important;
        }
        body.woocommerce-checkout #payment ul.wc_payment_methods li.wc_payment_method {
            margin: 0 !important; padding: 13px 15px !important; border-radius: 13px !important;
            background: rgba(255,255,255,.025) !important; border: 1px solid rgba(255,255,255,.09) !important;
            color: #f1f5f9 !important; list-style: none !important;
        }
        body.woocommerce-checkout #payment ul.wc_payment_methods li.wc_payment_method > label {
            display: inline-flex !important; align-items: center !important; gap: 8px !important; flex-wrap: wrap !important;
            font-weight: 700 !important; font-size: 14px !important; color: #f8fafc !important; cursor: pointer !important; margin: 0 !important;
        }
        body.woocommerce-checkout #payment ul.wc_payment_methods li.wc_payment_method input.input-radio {
            accent-color: #b608c9 !important; width: 16px !important; height: 16px !important; margin: 0 6px 0 0 !important; vertical-align: middle !important;
        }
        body.woocommerce-checkout #payment div.payment_box {
            margin: 10px 0 0 !important; padding: 12px 14px !important; border-radius: 11px !important;
            background: rgba(8,13,24,.82) !important; border: 1px solid rgba(255,255,255,.08) !important;
            color: #cbd5e1 !important; font-size: 13px !important; line-height: 1.5 !important; width: 100% !important; box-sizing: border-box !important;
        }
        body.woocommerce-checkout #payment div.payment_box::before { display: none !important; content: none !important; }
        body.woocommerce-checkout #payment div.payment_box p:last-child { margin-bottom: 0 !important; }
        body.woocommerce-checkout #payment div.form-row.place-order {
            padding: 14px 0 0 !important; margin: 0 !important; border-top: 1px solid rgba(255,255,255,.08) !important;
        }
        body.woocommerce-checkout #payment .woocommerce-terms-and-conditions-wrapper,
        body.woocommerce-checkout #payment .woocommerce-privacy-policy-text {
            color: #94a3b8 !important; font-size: 12.5px !important; line-height: 1.55 !important; margin: 0 0 12px !important;
        }
        body.woocommerce-checkout #payment .woocommerce-terms-and-conditions-wrapper a,
        body.woocommerce-checkout #payment .woocommerce-privacy-policy-text a { color: #67e8f9 !important; }
        body.woocommerce-checkout #payment #place_order,
        body.woocommerce-checkout #payment button[type="submit"] {
            float: none !important; width: 100% !important; min-height: 48px !important; padding: 13px 24px !important;
            border: 0 !important; border-radius: 999px !important;
            background: linear-gradient(135deg, #b608c9, #7c3aed) !important; color: #fff !important;
            font-weight: 800 !important; font-size: 14.5px !important; letter-spacing: .01em !important;
            cursor: pointer !important; box-shadow: 0 14px 32px -12px rgba(182,8,201,.65) !important;
            transition: transform .15s ease, filter .15s ease !important;
        }
        body.woocommerce-checkout #payment #place_order:hover { filter: brightness(1.08) !important; transform: translateY(-1px) !important; }

        .woocommerce, .wc-block-checkout, .wp-block-woocommerce-checkout { background: transparent !important; }
        /* Order-pay page (Compute Gas Pay Now): light text on the dark embed */
        body.woocommerce-order-pay, body.woocommerce-order-pay #order_review,
        body.woocommerce-order-pay table.shop_table th, body.woocommerce-order-pay table.shop_table td,
        body.woocommerce-order-pay .woocommerce-privacy-policy-text, body.woocommerce-order-pay label { color: #e2e8f0 !important; }
        body.woocommerce-order-pay table.shop_table, body.woocommerce-order-pay table.shop_table th,
        body.woocommerce-order-pay table.shop_table td { border-color: rgba(255,255,255,.1) !important; background: transparent !important; }
        body.woocommerce-order-pay table.shop_table tfoot th, body.woocommerce-order-pay .order-total td { color: #fff !important; font-weight: 700; }
        body.woocommerce-order-pay .woocommerce-privacy-policy-text, body.woocommerce-order-pay .woocommerce-privacy-policy-text a { color: #94a3b8 !important; }

        /* ══ "Pay with your balance" → self-assembling futuristic dashboard ══ */
        .gend-wallet-classic {
            position: relative;
            display: flex; flex-wrap: wrap; gap: 14px 22px; align-items: flex-start;
            padding: 26px 26px 22px; margin-bottom: 22px;
            border-radius: 20px;
            background: linear-gradient(160deg, rgba(20,26,40,.92), rgba(10,14,22,.94));
            border: 1px solid rgba(137,194,224,.16);
            box-shadow: 0 22px 60px -26px rgba(0,0,0,.75), inset 0 1px 0 rgba(255,255,255,.05);
            overflow: hidden;
            opacity: 0; transform: translateY(20px) scale(.99);
            animation: gwcCardIn .7s cubic-bezier(.16,1,.3,1) forwards;
        }
        @keyframes gwcCardIn { to { opacity: 1; transform: none; } }
        /* scanning top light */
        .gend-wallet-classic::before {
            content: ""; position: absolute; left: 0; right: 0; top: 0; height: 2px;
            background: linear-gradient(90deg, transparent, #89C2E0, #b608c9, #00ff88, transparent);
            background-size: 200% 100%; animation: gwcScan 6s linear infinite; opacity: .75;
        }
        @keyframes gwcScan { from { background-position: 200% 0; } to { background-position: -200% 0; } }

        /* staggered "builds itself" entrance for each child */
        .gend-wallet-classic > * { opacity: 0; animation: gwcBuildIn .58s cubic-bezier(.22,1,.36,1) forwards; }
        .gend-wallet-classic > *:nth-child(1) { animation-delay: .18s; }
        .gend-wallet-classic > *:nth-child(2) { animation-delay: .30s; }
        .gend-wallet-classic > *:nth-child(3) { animation-delay: .44s; }
        .gend-wallet-classic > *:nth-child(4) { animation-delay: .58s; }
        .gend-wallet-classic > *:nth-child(5) { animation-delay: .72s; }
        .gend-wallet-classic > *:nth-child(6) { animation-delay: .86s; }
        @keyframes gwcBuildIn { from { opacity: 0; transform: translateY(16px) scale(.97); } to { opacity: 1; transform: none; } }

        /* header + badge */
        .gend-wallet-classic .gwc-head { flex: 0 0 100%; display: flex; align-items: center; gap: 12px; font-size: 1rem; font-weight: 900; color: #fff; letter-spacing: .4px; margin: 0; padding: 0; }
        .gend-wallet-classic .gwc-badge { width: 34px; height: 34px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; font-weight: 900; color: #0a0f1a; background: linear-gradient(135deg,#a78bfa,#7857ff); animation: gwcBadge 2.6s ease-in-out infinite; flex: 0 0 auto; }
        @keyframes gwcBadge { 0%,100% { box-shadow: 0 0 12px rgba(120,87,255,.45); } 50% { box-shadow: 0 0 26px rgba(120,87,255,.85); } }
        .gend-wallet-classic .gwc-sub { flex: 0 0 100%; width: 100%; margin: 0; padding: 0; color: #94a3b8; font-size: .85rem; line-height: 1.5; }

        /* balance rows → glowing metric tiles (DGEN green, store credit pink) */
        .gend-wallet-classic .gwc-row {
            flex: 1 1 calc(50% - 11px); min-width: 240px; box-sizing: border-box; position: relative; overflow: hidden;
            padding: 18px 20px 20px 26px !important; margin: 0 !important; border-radius: 16px;
            background: rgba(255,255,255,.025); border: 1px solid rgba(255,255,255,.08);
            transition: border-color .3s, box-shadow .3s, transform .3s; --gwc-accent: #89C2E0;
        }
        .gend-wallet-classic .gwc-row:has(input[data-type="dgen"]) { --gwc-accent: #00ff88; }
        .gend-wallet-classic .gwc-row:has(input[data-type="credit"]) { --gwc-accent: #f0598a; }
        /* accent edge bar + a soft radial glow in the tile corner */
        .gend-wallet-classic .gwc-row::before { content: ""; position: absolute; left: 0; top: 12px; bottom: 12px; width: 4px; border-radius: 0 4px 4px 0; background: var(--gwc-accent); box-shadow: 0 0 12px var(--gwc-accent); }
        .gend-wallet-classic .gwc-row::after { content: ""; position: absolute; right: -40px; top: -40px; width: 130px; height: 130px; border-radius: 50%; background: radial-gradient(circle, color-mix(in srgb, var(--gwc-accent) 22%, transparent), transparent 70%); pointer-events: none; opacity: .8; }
        .gend-wallet-classic .gwc-row:hover { transform: translateY(-3px); border-color: color-mix(in srgb, var(--gwc-accent) 55%, transparent); box-shadow: 0 0 28px -8px var(--gwc-accent); }
        .gend-wallet-classic .gwc-row-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 14px; padding: 0; position: relative; z-index: 1; }
        .gend-wallet-classic .gwc-row-title { font-weight: 800; color: #fff; font-size: .8rem; text-transform: uppercase; letter-spacing: 1.2px; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        /* the balance — the engaging metric: glowing accent chip with a live dot */
        .gend-wallet-classic .gwc-row-bal { display: inline-flex; align-items: center; gap: 7px; font-family: "Inter", sans-serif; font-size: .82rem; font-weight: 800; color: var(--gwc-accent); background: color-mix(in srgb, var(--gwc-accent) 13%, rgba(8,11,17,.6)); border: 1px solid color-mix(in srgb, var(--gwc-accent) 38%, transparent); padding: 5px 12px; border-radius: 999px; white-space: nowrap; flex: 0 0 auto; box-shadow: 0 0 18px -8px var(--gwc-accent), inset 0 0 12px -8px var(--gwc-accent); text-shadow: 0 0 10px color-mix(in srgb, var(--gwc-accent) 60%, transparent); }
        .gend-wallet-classic .gwc-row-bal::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: var(--gwc-accent); box-shadow: 0 0 8px var(--gwc-accent); animation: gwcDot 1.8s ease-in-out infinite; flex: 0 0 auto; }
        @keyframes gwcDot { 0%,100% { opacity: .4; transform: scale(.8); } 50% { opacity: 1; transform: scale(1.2); } }
        .gend-wallet-classic .gwc-ctl { display: flex; align-items: center; gap: 8px; position: relative; z-index: 1; }
        .gend-wallet-classic .gwc-cur { color: var(--gwc-accent); font-weight: 900; font-size: 1.05rem; flex: 0 0 auto; }
        .gend-wallet-classic .gwc-input { flex: 1 1 auto; min-width: 0; background: rgba(8,11,17,.72) !important; border: 1px solid rgba(255,255,255,.12) !important; color: #fff !important; border-radius: 10px; padding: 11px 13px !important; font-size: 1.05rem; font-weight: 700; transition: border-color .25s, box-shadow .25s; }
        .gend-wallet-classic .gwc-input:focus { border-color: var(--gwc-accent) !important; box-shadow: 0 0 0 3px color-mix(in srgb, var(--gwc-accent) 22%, transparent), 0 0 18px -4px var(--gwc-accent) !important; outline: none; }
        .gend-wallet-classic .gwc-btn { flex: 0 0 auto; background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.14); color: #e2e8f0; border-radius: 10px; padding: 10px 15px; font-weight: 800; font-size: .72rem; text-transform: uppercase; letter-spacing: .5px; cursor: pointer; transition: background .2s, border-color .2s, box-shadow .2s, color .2s, transform .15s; }
        .gend-wallet-classic .gwc-btn[data-act="max"]:hover { background: color-mix(in srgb, var(--gwc-accent) 22%, transparent); border-color: var(--gwc-accent); color: #fff; box-shadow: 0 0 16px -4px var(--gwc-accent); }
        .gend-wallet-classic .gwc-btn:active { transform: scale(.95); }
        .gend-wallet-classic .gwc-btn-ghost:hover { border-color: #f0598a; color: #f0598a; }

        /* remaining to pay */
        .gend-wallet-classic .gwc-due { flex: 0 0 100%; width: 100%; margin: 6px 0 0; padding: 14px 2px 0; border-top: 1px dashed rgba(255,255,255,.12); font-size: .9rem; color: #cbd5e1; font-weight: 700; }
        .gend-wallet-classic .gwc-due strong { color: #fff; font-size: 1.25rem; margin-left: 6px; text-shadow: 0 0 16px rgba(137,194,224,.45); }
        .gend-wallet-classic .gwc-covered, .gend-wallet-classic .gwc-due.gwc-covered { color: #00ff88 !important; text-shadow: 0 0 16px rgba(0,255,136,.5); }

        @media (max-width: 560px) { .gend-wallet-classic .gwc-row { flex: 0 0 100% !important; } }
        @media (prefers-reduced-motion: reduce) {
            .gend-wallet-classic, .gend-wallet-classic > *, .gend-wallet-classic::before, .gwc-badge { animation: none !important; opacity: 1 !important; transform: none !important; }
        }
    ';
    wp_register_style( 'gdc-embed-checkout', false, [], GEND_SOCIETY_VERSION );
    wp_enqueue_style( 'gdc-embed-checkout' );
    wp_add_inline_style( 'gdc-embed-checkout', $css );
}

// The AI chat widget (LEO/<aipa-widget>) sets its own inline styles and may
// portal a launcher to <body>, so CSS display:none isn't always enough inside
// the embed iframe. Hard-remove it from the DOM (and keep removing for a few
// beats in case it mounts late).
add_action( 'wp_footer', 'gend_society_topup_embed_strip_widget', 100001 );
function gend_society_topup_embed_strip_widget() {
    if ( empty( $_GET['gend_embed'] ) ) return;
    ?>
    <script>
    (function () {
        function strip() {
            document.querySelectorAll('aipa-widget, leo-widget, [id^="aipa-"], [class*="leo-launcher"], .gs-float-dock, #gs-front-sidebar, #gs-float-menu, #gm-cc, #gm-cc-dock, #gend-cc-consent-banner').forEach(function (n) {
                if (n && n.parentNode) n.parentNode.removeChild(n);
            });
            document.querySelectorAll('form.woocommerce-checkout select + .nice-select').forEach(function (ns) {
                var sel = ns.previousElementSibling;
                if (sel && sel.tagName === 'SELECT') sel.style.display = '';
                if (ns.parentNode) ns.parentNode.removeChild(ns);
            });
        }
        // Fallback: if a theme/cache strips wc-checkout handlers, ensure .showcoupon still toggles smoothly.
        document.addEventListener('click', function (e) {
            var a = e.target && e.target.closest ? e.target.closest('a.showcoupon') : null;
            if (!a) return;
            e.preventDefault();
            setTimeout(function () {
                var f = document.querySelector('form.checkout_coupon, #woocommerce-checkout-form-coupon');
                if (!f) return;
                if (window.jQuery && jQuery.fn && jQuery.fn.wc_checkout_form && f.style.display === 'none') {
                    // wc_checkout_coupons runs slideToggle cleanly when loaded; only intervene if still display:none.
                }
                if (getComputedStyle(f).display === 'none') {
                    f.style.display = 'block';
                    a.setAttribute('aria-expanded', 'true');
                    var inp = f.querySelector('#coupon_code');
                    if (inp && inp.focus) try { inp.focus(); } catch (err) {}
                } else if (!window.jQuery || !jQuery(f).is(':animated')) {
                    // Leave native slideToggle untouched when wc-checkout is driving it.
                }
            }, 60);
        });
        strip();
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', strip);
        var n = 0, t = setInterval(function () { strip(); if (++n > 12) clearInterval(t); }, 250);
    }());
    </script>
    <?php
}

// Price the task-credit top-up line at the per-credit rate (sales-team's own
// price override only registers inside its AJAX path; we add the product
// ourselves so we must set the price too). Other kinds are priced by their
// owning plugin's callback.
add_action( 'woocommerce_before_calculate_totals', 'gend_society_topup_price_task_credits', 20 );
function gend_society_topup_price_task_credits( $cart ) {
    if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;
    if ( ! is_object( $cart ) || ! method_exists( $cart, 'get_cart' ) ) return;
    foreach ( $cart->get_cart() as $item ) {
        if ( ! empty( $item['gdc_topup_unit_price'] ) && isset( $item['data'] ) && is_object( $item['data'] ) ) {
            $item['data']->set_price( (float) $item['gdc_topup_unit_price'] );
        }
    }
}

// Auto-complete the digital top-up orders on payment so credits grant instantly
// (leo's AI-credit grant only fires on `completed`; virtual orders otherwise sit
// at `processing`). tasks + DGEN grant on payment_complete already but are
// idempotent, so completing them too is safe.
add_filter( 'woocommerce_payment_complete_order_status', 'gend_society_topup_autocomplete', 10, 3 );
function gend_society_topup_autocomplete( $status, $order_id, $order ) {
    if ( ! is_a( $order, 'WC_Order' ) ) return $status;
    $extra_pid = (int) apply_filters( 'aas_task_checkout_extra_credit_product_id', 0 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- foreign hook from sales-team.
    foreach ( $order->get_items() as $item ) {
        $product = $item->get_product();
        $sku     = $product ? $product->get_sku() : '';
        $pid     = (int) $item->get_product_id();
        if ( (int) get_post_meta( (int) ( $item->get_variation_id() ?: $pid ), '_aipa_token_package_amount', true ) > 0 ) {
            return 'completed';
        }
        // Extra credits may be a variation of the retainer product (sales-team 2026-11-13).
        $vid = (int) $item->get_variation_id();
        if ( 'aipa-credits' === $sku || 'gend-dgen-topup' === $sku || ( $extra_pid && ( $pid === $extra_pid || $vid === $extra_pid ) ) ) {
            return 'completed';
        }
    }
    return $status;
}

// ─── Profile nav icons ────────────────────────────────────────────────────────
// Returns a futuristic, dashboard-style SVG icon for a given BP/Youzify nav slug.
// All icons share a unified 24×24 viewBox + currentColor stroke so they inherit
// the active/hover color treatments and stagger animation from the parent.
if ( ! function_exists( 'gend_society_get_profile_nav_icon' ) ) {
function gend_society_get_profile_nav_icon( $slug ) {
    // A chosen icon (Design Studio › Profile Pages) replaces the built-in one.
    $custom = (string) apply_filters( 'gend_society_profile_nav_icon', '', (string) $slug );
    if ( '' !== $custom ) return $custom;

    $key = strtolower( (string) $slug );

    // Aliases — collapse common variants to one canonical icon.
    static $alias = [
        'home'              => 'overview',
        'activity'          => 'overview',
        'profile-overview'  => 'overview',
        'bp-files'          => 'files',
        'portfolio'         => 'files',
        'connections'       => 'friends',
        'wallet'            => 'member-wallet',
        'wallets'           => 'member-wallet',
        'notification'      => 'notifications',
        'notify'            => 'notifications',
        'member-calendar'   => 'calendar',
        'ov-media'          => 'files',
    ];
    if ( isset( $alias[ $key ] ) ) $key = $alias[ $key ];

    static $icons = [
        // Overview / Activity — heartbeat trace
        'overview'      => '<path d="M3 12h4l2.5-7 5 14 2.5-7H21"/>',
        // Profile — node + ring
        'profile'       => '<circle cx="12" cy="9" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
        // Portfolio (Files) — 4-cell dashboard grid
        'files'         => '<rect x="3" y="3" width="7.5" height="7.5" rx="1.2"/><rect x="13.5" y="3" width="7.5" height="7.5" rx="1.2"/><rect x="3" y="13.5" width="7.5" height="7.5" rx="1.2"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.2"/>',
        // App Projects (Groups) — isometric cube stack
        'groups'        => '<path d="M12 2 3 7v10l9 5 9-5V7z"/><path d="M3 7l9 5 9-5"/><path d="M12 12v10"/>',
        // Calendar — month grid: framed page, header bar, day dots
        'calendar'      => '<rect x="3" y="4.5" width="18" height="16" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="8" y1="2.5" x2="8" y2="6.5"/><line x1="16" y1="2.5" x2="16" y2="6.5"/><circle cx="8" cy="13" r="1"/><circle cx="12" cy="13" r="1"/><circle cx="16" cy="13" r="1"/><circle cx="8" cy="17" r="1"/><circle cx="12" cy="17" r="1"/>',
        // Connections (Friends) — linked nodes triangle
        'friends'       => '<circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="12" cy="18" r="2.5"/><line x1="8" y1="7.5" x2="11" y2="15.5"/><line x1="16" y1="7.5" x2="13" y2="15.5"/><line x1="8.5" y1="6" x2="15.5" y2="6"/>',
        // Messages — chat node with signal pips
        'messages'      => '<path d="M21 12a8 8 0 0 1-12 7l-5 2 1.5-5A8 8 0 1 1 21 12z"/><circle cx="9" cy="12" r="0.9" fill="currentColor"/><circle cx="13" cy="12" r="0.9" fill="currentColor"/><circle cx="17" cy="12" r="0.9" fill="currentColor"/>',
        // Wallet — chip + slot
        'member-wallet' => '<rect x="2.5" y="6.5" width="19" height="13" rx="2"/><path d="M2.5 10.5h19"/><rect x="15" y="14" width="4" height="3" rx="0.8"/>',
        // Settings — orbital sliders
        'settings'      => '<line x1="4" y1="6" x2="20" y2="6"/><circle cx="9" cy="6" r="2"/><line x1="4" y1="12" x2="20" y2="12"/><circle cx="15" cy="12" r="2"/><line x1="4" y1="18" x2="20" y2="18"/><circle cx="8" cy="18" r="2"/>',
        // Notifications — beacon
        'notifications' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.5 21a2 2 0 0 1-3 0"/>',
        // Forums — stacked nodes
        'forums'        => '<path d="M21 12a4 4 0 0 1-4 4H9l-4 3V8a4 4 0 0 1 4-4h8a4 4 0 0 1 4 4z"/><line x1="9" y1="10" x2="17" y2="10"/><line x1="9" y1="13" x2="14" y2="13"/>',
        // Media — frame + transmission dot
        'media'         => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
        // Blogs / Posts — pulse pad
        'blogs'         => '<rect x="3" y="4" width="18" height="16" rx="2"/><line x1="7" y1="9" x2="17" y2="9"/><line x1="7" y1="13" x2="17" y2="13"/><line x1="7" y1="17" x2="13" y2="17"/>',
        // Memberships — ID badge / token card
        'memberships'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11.5" r="2.2"/><path d="M6 17a3 3 0 0 1 6 0"/><line x1="14.5" y1="10" x2="19" y2="10"/><line x1="14.5" y1="13" x2="18" y2="13"/>',
        // My Projects — kanban columns
        'projects'      => '<rect x="3" y="3" width="5" height="18" rx="1"/><rect x="10" y="3" width="5" height="12" rx="1"/><rect x="17" y="3" width="4" height="7" rx="1"/>',
        // Sales Team — chart-up + person
        'sales-team'    => '<path d="M3 17l5-5 4 4 8-9"/><polyline points="14 7 21 7 21 14"/>',
        // Referral Sales — share/branching arrows
        'referral-sales'=> '<circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><line x1="8.2" y1="10.8" x2="15.8" y2="6.2"/><line x1="8.2" y1="13.2" x2="15.8" y2="17.8"/>',
        // Invite — user with plus
        'invite'        => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20a6 6 0 0 1 12 0"/><line x1="19" y1="6" x2="19" y2="14"/><line x1="15" y1="10" x2="23" y2="10"/>',
        // Contracts (Fund) — signed document
        'invest'        => '<rect x="5" y="3" width="14" height="18" rx="2"/><line x1="8.5" y1="8" x2="15.5" y2="8"/><line x1="8.5" y1="12" x2="15.5" y2="12"/><line x1="8.5" y1="16" x2="13" y2="16"/>',
        // Connections (alias to friends visual, kept explicit for clarity)
        'connections'   => '<circle cx="6" cy="6" r="2.5"/><circle cx="18" cy="6" r="2.5"/><circle cx="12" cy="18" r="2.5"/><line x1="8" y1="7.5" x2="11" y2="15.5"/><line x1="16" y1="7.5" x2="13" y2="15.5"/><line x1="8.5" y1="6" x2="15.5" y2="6"/>',
        // Visitor tabs on another member's profile (the Overview sub-tabs; Portfolio = ov-media via the alias above)
        'ov-cover'      => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        'ov-resume'     => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h4"/>',
        'ov-social'     => '<circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.2 10.8 7.6-4.6M8.2 13.2l7.6 4.6"/>',
    ];

    $body = isset( $icons[ $key ] )
        ? $icons[ $key ]
        // Fallback — reticle (generic targeting node)
        : '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3"/><line x1="12" y1="1" x2="12" y2="4"/><line x1="12" y1="20" x2="12" y2="23"/><line x1="1" y1="12" x2="4" y2="12"/><line x1="20" y1="12" x2="23" y2="12"/>';

    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}
}

// ─── Move "Visitors" into the Connections (friends) subnav ────────────────────
// The Youzify visitors plugin registers a top-level Profile nav at slug
// `visitors`. We hide it from our primary nav (above) and add an equivalent
// subnav entry under friends. The `link` parameter points the subnav directly
// at the existing /visitors/ URL so the underlying screen function still runs.
// Removed 2026-11-06: the who-viewed add-on behind /visitors/ was removed 2026-10-28, so the tab opened a 404.
// add_action( 'bp_setup_nav', 'gend_society_visitors_to_friends_subnav', 999 );
function gend_society_visitors_to_friends_subnav() {
    if ( ! function_exists( 'bp_core_new_subnav_item' ) ) return;
    if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'friends' ) ) return;
    if ( ! bp_displayed_user_id() ) return;

    $friends_slug = function_exists( 'bp_get_friends_slug' ) ? bp_get_friends_slug() : 'friends';

    bp_core_new_subnav_item( array(
        'name'                    => __( 'Visitors', 'gend-society' ),
        'slug'                    => 'visitors',
        'parent_slug'             => $friends_slug,
        'parent_url'              => bp_displayed_user_domain() . $friends_slug . '/',
        'link'                    => bp_displayed_user_domain() . 'visitors/',
        'position'                => 90,
        'screen_function'         => '__return_true',
        'show_for_displayed_user' => true,
    ) );
}

// "Activity" appears as a tab on the App Projects page itself
// (see gs_member_groups_tabs_open() in member-profile-pages.php) instead
// of as a BP subnav entry — keeps the tab strip self-contained.

// ─── Profile photo edit: click-to-change + push to connected Web Apps ─────────
//
// Resolve every BP group this user belongs to (any role) that has a linked Web
// App container — same "connected Web App" concept used elsewhere (groups
// with a resolvable gdc_resolve_install_for_group() container), NOT scoped to
// admin-only groups: a Group Admin's own Web Apps AND an Agent's bound
// container group both need to show up here as push targets.

function gend_society_profile_connected_webapps( $user_id ) {
    $targets = [];
    if ( ! function_exists( 'groups_get_groups' ) ) {
        return $targets;
    }
    $result = groups_get_groups( [
        'user_id'     => $user_id,
        'show_hidden' => true,
        'per_page'    => 50,
    ] );
    if ( empty( $result['groups'] ) ) {
        return $targets;
    }
    // Never list the site the popup is actually open on — this file runs on
    // BOTH the hub AND every connected container (same plugin, deployed
    // everywhere), so "am I the current site" is just "does the resolved
    // Web App's host match home_url()'s host", checked wherever this renders.
    $self_host = strtolower( (string) parse_url( home_url( '/' ), PHP_URL_HOST ) );
    foreach ( $result['groups'] as $grp ) {
        $app_url = function_exists( 'psoo_get_group_app_url' ) ? psoo_get_group_app_url( $grp->id ) : '';
        if ( ! $app_url ) {
            continue; // no linked Web App on this group — nothing to push to
        }
        $target_host = strtolower( (string) parse_url( $app_url, PHP_URL_HOST ) );
        if ( $target_host !== '' && $target_host === $self_host ) {
            continue; // this IS the site being edited right now — not a push target
        }
        $targets[] = [
            'group_id' => (int) $grp->id,
            'name'     => (string) $grp->name,
        ];
    }
    return $targets;
}

/**
 * Tags for the shared profile photo / cover editor (assets/profile-media-editor.{css,js}), used by the profile
 * header and the Settings popup page. Printed once per page; returns '' if the asset is missing.
 */
function gend_society_media_editor_tags() {
    static $done = false;
    $dir = dirname( __DIR__ ) . '/assets/';
    if ( $done || ! file_exists( $dir . 'profile-media-editor.js' ) || ! file_exists( $dir . 'profile-media-editor.css' ) ) return '';
    $done = true;
    $url  = plugins_url( 'assets/', __DIR__ );
    $i18n = array(
        'choose'     => __( 'Choose a new image', 'gend-society' ),
        'zoom'       => __( 'Zoom', 'gend-society' ),
        'zoomIn'     => __( 'Zoom in', 'gend-society' ),
        'zoomOut'    => __( 'Zoom out', 'gend-society' ),
        'reset'      => __( 'Reset', 'gend-society' ),
        'filter'     => __( 'Filter', 'gend-society' ),
        'brightness' => __( 'Brightness', 'gend-society' ),
        'contrast'   => __( 'Contrast', 'gend-society' ),
        'quality'    => __( 'Image quality', 'gend-society' ),
        'cancel'     => __( 'Cancel', 'gend-society' ),
        'save'       => __( 'Save', 'gend-society' ),
        'saving'     => __( 'Saving…', 'gend-society' ),
        'close'      => __( 'Close', 'gend-society' ),
        'drag'       => __( 'Drag the picture to reposition it. Scroll, pinch or use Zoom to crop in closer.', 'gend-society' ),
        'viewOnly'   => __( 'This image cannot be edited here. Choose a new image to replace it.', 'gend-society' ),
        'empty'      => __( 'No image yet. Choose one to get started.', 'gend-society' ),
        /* translators: 1: image size in px, 2: recommended size in px */
        'small'      => __( 'This image is %1$s px, smaller than the recommended %2$s px, so it may look soft. Choose a larger image for a sharp result.', 'gend-society' ),
        /* translators: %s: size limit in MB */
        'tooBig'     => __( 'That file is too large. The limit is %s MB.', 'gend-society' ),
        'badImage'   => __( 'That file is not a readable image.', 'gend-society' ),
        'failed'     => __( 'Could not save. Please try again.', 'gend-society' ),
        'f'          => array(
            'none'  => __( 'Original', 'gend-society' ),
            'vivid' => __( 'Vivid', 'gend-society' ),
            'warm'  => __( 'Warm', 'gend-society' ),
            'cool'  => __( 'Cool', 'gend-society' ),
            'mono'  => __( 'B&W', 'gend-society' ),
            'sepia' => __( 'Sepia', 'gend-society' ),
            'fade'  => __( 'Fade', 'gend-society' ),
        ),
        'avatarTitle' => __( 'Edit profile photo', 'gend-society' ),
        'avatarRec'   => __( 'Recommended: a square image at least 600 × 600 px. JPG, PNG, WebP or GIF, up to 5 MB.', 'gend-society' ),
        'coverTitle'  => __( 'Edit cover photo', 'gend-society' ),
        'coverRec'    => __( 'Recommended: 1920 × 1080 px or larger (16:9 landscape). JPG, PNG, WebP or GIF, up to 10 MB. It fills the background behind your profile header.', 'gend-society' ),
    );
    return '<link rel="stylesheet" id="gdc-media-editor-css" href="' . esc_url( $url . 'profile-media-editor.css?ver=' . filemtime( $dir . 'profile-media-editor.css' ) ) . '">'
        . '<script>window.gdcMediaEditorI18n = ' . wp_json_encode( $i18n, JSON_HEX_TAG | JSON_HEX_AMP ) . ';</script>'
        . '<script id="gdc-media-editor-js" src="' . esc_url( $url . 'profile-media-editor.js?ver=' . filemtime( $dir . 'profile-media-editor.js' ) ) . '"></script>';
}

add_action( 'rest_api_init', 'gend_society_profile_avatar_register_routes' );
function gend_society_profile_avatar_register_routes() {
    register_rest_route( 'gs/v1', '/profile/avatar', [
        'methods'             => WP_REST_Server::CREATABLE,
        'callback'            => 'gend_society_rest_profile_avatar_update',
        'permission_callback' => function () {
            return is_user_logged_in() ? true : new WP_Error( 'gdc_auth', __( 'Authentication required.', 'gend-society' ), [ 'status' => 401 ] );
        },
    ] );
}

/**
 * REST: change the CURRENT user's own profile photo (own-profile-only — the
 * item_id is ALWAYS get_current_user_id(), never a request param, so there is
 * no cross-user edit surface) and optionally push the same image to selected
 * connected Web Apps via the existing hub->container signed-request rail.
 *
 * Body: { image_base64 (data-URI or raw base64), mime, targets?: [group_id,...] }
 *
 * @param WP_REST_Request $request Request instance.
 * @return WP_REST_Response|WP_Error
 */
function gend_society_rest_profile_avatar_update( WP_REST_Request $request ) {
    $user_id = get_current_user_id();

    $raw = (string) $request->get_param( 'image_base64' );
    if ( $raw === '' ) {
        return new WP_Error( 'gdc_avatar_bad', __( 'image_base64 is required.', 'gend-society' ), [ 'status' => 400 ] );
    }
    // Strip a data-URI prefix ("data:image/png;base64,...") if present.
    if ( strpos( $raw, 'base64,' ) !== false ) {
        $raw = substr( $raw, strpos( $raw, 'base64,' ) + 7 );
    }
    $bytes = base64_decode( $raw, true );
    if ( $bytes === false || strlen( $bytes ) === 0 ) {
        return new WP_Error( 'gdc_avatar_bad', __( 'Could not decode image data.', 'gend-society' ), [ 'status' => 400 ] );
    }
    if ( strlen( $bytes ) > 5 * MB_IN_BYTES ) {
        return new WP_Error( 'gdc_avatar_too_large', __( 'Image must be under 5MB.', 'gend-society' ), [ 'status' => 400 ] );
    }

    if ( ! function_exists( 'bp_core_avatar_handle_crop' ) ) {
        return new WP_Error( 'gdc_avatar_unavailable', __( 'Avatar handling is not available on this site.', 'gend-society' ), [ 'status' => 501 ] );
    }

    // BP_Attachment_Avatar::crop() does NOT read from an arbitrary
    // 'original_file' path despite the docblock — it reconstructs an expected
    // path as {bp_core_avatar_upload_path()}/avatars/{item_id}/{basename(...)}
    // and bails with file_exists() false if the file isn't already sitting
    // there (confirmed against the live BP source). So the staged file must
    // be written directly into that exact folder, not a generic WP temp path.
    $avatar_dir = trailingslashit( bp_core_avatar_upload_path() ) . 'avatars/' . $user_id;
    if ( ! file_exists( $avatar_dir ) && ! wp_mkdir_p( $avatar_dir ) ) {
        return new WP_Error( 'gdc_avatar_write_failed', __( 'Could not prepare the avatar folder.', 'gend-society' ), [ 'status' => 500 ] );
    }
    $ext  = 'jpg';
    $info = @getimagesizefromstring( $bytes );
    if ( $info && isset( $info['mime'] ) && $info['mime'] === 'image/png' ) {
        $ext = 'png';
    }
    $staged = trailingslashit( $avatar_dir ) . 'orig-' . time() . '-' . wp_generate_password( 6, false ) . '.' . $ext;
    if ( file_put_contents( $staged, $bytes ) === false ) {
        return new WP_Error( 'gdc_avatar_write_failed', __( 'Could not stage the uploaded image.', 'gend-society' ), [ 'status' => 500 ] );
    }

    $dims = @getimagesize( $staged );
    if ( ! $dims || empty( $dims[0] ) || empty( $dims[1] ) ) {
        @unlink( $staged );
        return new WP_Error( 'gdc_avatar_bad_image', __( 'That file is not a readable image.', 'gend-society' ), [ 'status' => 400 ] );
    }

    // Centered square crop — there is no interactive cropper in this popup, so
    // this is the best default (avoids a stretched/off-center result).
    $side   = min( (int) $dims[0], (int) $dims[1] );
    $crop_x = (int) ( ( (int) $dims[0] - $side ) / 2 );
    $crop_y = (int) ( ( (int) $dims[1] - $side ) / 2 );

    // crop() unlinks the staged original itself on success; the failure path
    // below cleans it up on a bail.
    $cropped = bp_core_avatar_handle_crop( [
        'object'        => 'user',
        'item_id'       => $user_id,
        'original_file' => $staged,
        'crop_w'        => $side,
        'crop_h'        => $side,
        'crop_x'        => $crop_x,
        'crop_y'        => $crop_y,
    ] );

    if ( ! $cropped ) {
        // crop() only unlinks the staged file on its OWN success path — clean
        // up ourselves on an early bail so nothing orphans in the avatars dir.
        @unlink( $staged );
        return new WP_Error( 'gdc_avatar_crop_failed', __( 'Could not process that image.', 'gend-society' ), [ 'status' => 500 ] );
    }

    $avatar_url = add_query_arg( 'v', time(), bp_core_fetch_avatar( [ 'item_id' => $user_id, 'type' => 'full', 'html' => false ] ) );

    // ── Optional: push the same image to selected connected Web Apps ──────────
    $requested_targets = (array) $request->get_param( 'targets' );
    $allowed_targets    = wp_list_pluck( gend_society_profile_connected_webapps( $user_id ), 'group_id' );
    $push_results       = [];

    if ( ! empty( $requested_targets ) && function_exists( 'gdc_resolve_install_for_group' ) && function_exists( 'gdc_agent_remote_post' ) ) {
        $user = get_userdata( $user_id );
        foreach ( $requested_targets as $gid ) {
            $gid = (int) $gid;
            // Only push to groups this user actually belongs to with a linked
            // Web App — never trust a group_id the client happens to send.
            if ( ! in_array( $gid, $allowed_targets, true ) ) {
                $push_results[] = [ 'group_id' => $gid, 'ok' => false, 'error' => 'not a connected Web App for this account' ];
                continue;
            }
            $c = gdc_resolve_install_for_group( $gid );
            if ( is_wp_error( $c ) ) {
                $push_results[] = [ 'group_id' => $gid, 'ok' => false, 'error' => $c->get_error_message() ];
                continue;
            }
            $res = gdc_agent_remote_post( $c['base_url'], 'wp-json/gs/v1/agent/avatar', [
                'install_id'   => $c['install_id'],
                'email'        => $user ? $user->user_email : '',
                'login_hint'   => $user ? $user->user_login : '',
                'image_base64' => base64_encode( $bytes ),
            ] );
            if ( is_wp_error( $res ) ) {
                $push_results[] = [ 'group_id' => $gid, 'ok' => false, 'error' => $res->get_error_message() ];
            } else {
                $push_results[] = [ 'group_id' => $gid, 'ok' => true ];
            }
        }
    }

    return new WP_REST_Response( [
        'ok'          => true,
        'avatar_url'  => $avatar_url,
        'push_results'=> $push_results,
    ], 200 );
}

// ─── Connected group: Compute Gas owed + Gas Station earnings ────────────────
// Owed  = the group's web app GAS usage not yet paid, on the same rules as the
//         monthly usage billing (vendor-app-manager gdc-gas-usage-billing.php):
//         unbilled 'recorded' ledger rows of the group/site minus the Leo and
//         contract rows (prepaid elsewhere), plus the viewer's unpaid usage orders.
//         Pay Now bills the rows on demand into a usage order (gend_society_gas_pay_now).
// Earned = owner_amount on ledger rows served by devices of the group's device
//         owners (psoo_group_device_owner_uids: group admins, + super admins for
//         the hub group), paid out in DGEN.
function gend_society_profile_group_gas_site_id( $group_id ) {
    global $wpdb;
    $group_id = (int) $group_id;
    if ( $group_id <= 0 || ! is_multisite() ) return 0;
    $blog = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT blog_id FROM {$wpdb->blogmeta} WHERE meta_key = 'gdc_bp_group_id' AND meta_value = %s ORDER BY blog_id ASC LIMIT 1",
        (string) $group_id
    ) );
    if ( $blog <= 0 && function_exists( 'groups_get_groupmeta' ) ) {
        $blog = (int) groups_get_groupmeta( $group_id, 'gdc_site_id', true );
    }
    return ( $blog > 0 && get_blog_details( $blog ) ) ? $blog : 0;
}

/**
 * The group's unbilled GAS ledger rows, on the monthly billing's rules: status
 * 'recorded' (and not yet tagged with a billing key), on the group's site or
 * group, minus the excluded key prefixes (Leo: prepaid in Leo Tokens; contract:
 * settled by the contract).
 *
 * @return array[] id, idempotency_key, task_id, sales_amount
 */
function gend_society_gas_billable_rows( $group_id ) {
    global $wpdb;
    $ledger   = $wpdb->base_prefix . 'gdc_gas_ledger';
    $group_id = (int) $group_id;
    if ( $group_id <= 0 || $ledger !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ledger ) ) ) {
        return array();
    }
    $site_id = gend_society_profile_group_gas_site_id( $group_id );
    $where   = "status = 'recorded' AND ( group_id = %d" . ( $site_id > 0 ? ' OR site_id = %d' : '' ) . ' )';
    $args    = $site_id > 0 ? array( $group_id, $site_id ) : array( $group_id );
    if ( function_exists( '\\WP_Ultimo\\Integrations\\gdc_gas_usage_has_billing_columns' )
        && \WP_Ultimo\Integrations\gdc_gas_usage_has_billing_columns() ) {
        $where .= " AND billing_key = ''";
    }
    $prefixes = function_exists( '\\WP_Ultimo\\Integrations\\gdc_gas_usage_excluded_prefixes' )
        ? \WP_Ultimo\Integrations\gdc_gas_usage_excluded_prefixes()
        : array( 'leo' => array( 'aipa-', 'gasrun-' ), 'contract' => array( 'contract-' ) );
    foreach ( (array) $prefixes as $list ) {
        foreach ( (array) $list as $p ) {
            if ( '' === (string) $p ) continue;
            $where .= ' AND idempotency_key NOT LIKE %s';
            $args[] = $wpdb->esc_like( (string) $p ) . '%';
        }
    }
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, idempotency_key, task_id, sales_amount FROM {$ledger} WHERE {$where} ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $args
    ), ARRAY_A );
    return (array) $rows;
}

/** The user's GAS usage orders that still need payment (vendor-app-manager's unpaid list). */
function gend_society_gas_unpaid_orders( $user_id ) {
    $user_id = (int) $user_id;
    $list    = $user_id > 0 ? get_user_meta( $user_id, 'gdc_gas_usage_unpaid', true ) : array();
    $out     = array();
    if ( ! is_array( $list ) || ! function_exists( 'wc_get_order' ) ) return $out;
    foreach ( array_keys( $list ) as $oid ) {
        $o = wc_get_order( (int) $oid );
        if ( $o && (int) $o->get_customer_id() === $user_id && '' !== (string) $o->get_meta( '_gdc_gas_usage_period' ) && $o->needs_payment() ) {
            $out[] = $o;
        }
    }
    return $out;
}

/**
 * Pay Now: returns the pay link for the group's outstanding Compute Gas. An
 * unpaid usage order is reused; otherwise the billable rows are billed right
 * away into a new usage order through vendor-app-manager's own billing
 * functions (same carrier line, stamps, ledger marks, audit row and unpaid
 * tracking as the monthly run; no invoice email, the member is paying now).
 */
add_action( 'wp_ajax_gend_society_gas_pay_now', 'gend_society_gas_pay_now' );

/**
 * Boot veil: the member profile stays hidden for the first moments of a page load and fades in once the page is styled,
 * instead of showing half-built panels, unstyled text and images popping in. Pure-CSS failsafe: it is visible after 3.2 s
 * whatever the script does. Popups and embedded tab frames (?gdc_tab_only) are not veiled.
 */
add_action( 'wp_head', function () {
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() || ! empty( $_GET['gdc_tab_only'] ) ) return;
    ?>
    <style id="gdc-boot-veil">
        html:not(.gdc-ready) body.bp-user #youzify { opacity: 0; animation: gdcVeilFailsafe .01s linear 3.2s forwards; }
        body.bp-user #youzify { transition: opacity .5s cubic-bezier(.22,1,.36,1); }
        html.gdc-ready body.bp-user #youzify { opacity: 1; }
        @keyframes gdcVeilFailsafe { to { opacity: 1; } }
        html:not(.gdc-ready) body.bp-user::before { content: ""; position: fixed; z-index: 99998; top: 50%; left: 50%; width: 38px; height: 38px; margin: -19px 0 0 -19px; border-radius: 50%; border: 3px solid rgba(255,255,255,.1); border-top-color: #b608c9; animation: gdcPjaxSpin .8s linear infinite, gdcVeilFailsafeHide .01s linear 3.2s forwards; pointer-events: none; }
        @keyframes gdcVeilFailsafeHide { to { opacity: 0; } }
        @media (prefers-reduced-motion: reduce) { body.bp-user #youzify { transition: none; } }
    </style>
    <script>
    (function () {
        var d = document.documentElement, done = false;
        function fin() { if (done) return; done = true; requestAnimationFrame(function () { requestAnimationFrame(function () { d.classList.add('gdc-ready'); }); }); }
        document.addEventListener('DOMContentLoaded', function () {
            var f = document.fonts && document.fonts.ready;
            if (f && f.then) f.then(fin, fin); else fin();
        });
        setTimeout(fin, 2500);
    })();
    </script>
    <?php
}, 1 );

/** Live unread-notification count for the profile nav bell (own profile only: it is the logged-in user's own count). */
/** Connect button label for a BuddyPress friendship status (viewer -> displayed member). */
function gend_society_connect_label( $status ) {
    switch ( $status ) {
        case 'is_friend':         return __( 'Connected', 'gend-society' );
        case 'pending':           return __( 'Requested', 'gend-society' );
        case 'awaiting_response': return __( 'Accept', 'gend-society' );
        default:                  return __( '+ Connect', 'gend-society' );
    }
}

// Profile header Connect button: not connected -> send a request, own pending request -> cancel it,
// their request -> accept it. Connected stays as is (removing a connection lives on the Connections screen).
add_action( 'wp_ajax_gend_society_profile_connect', function () {
    check_ajax_referer( 'gs_profile_connect', 'nonce' );
    $me     = get_current_user_id();
    $target = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
    if ( ! $me || ! $target || $target === $me || ! get_userdata( $target ) ) {
        wp_send_json_error( array( 'message' => __( 'That member could not be found.', 'gend-society' ) ), 400 );
    }
    if ( ! function_exists( 'bp_is_active' ) || ! bp_is_active( 'friends' ) || ! function_exists( 'friends_check_friendship_status' ) ) {
        wp_send_json_error( array( 'message' => __( 'Connections are turned off.', 'gend-society' ) ), 400 );
    }
    $status = (string) friends_check_friendship_status( $me, $target );
    $next   = $status;
    $ok     = true;
    $chat   = false;
    if ( 'not_friends' === $status ) {
        $ok   = (bool) friends_add_friend( $me, $target );
        $next = 'pending';
        $note = isset( $_POST['note'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) ) : '';
        if ( $ok && '' !== $note ) {
            $chat = gend_society_connect_note_send( $me, $target, mb_substr( $note, 0, 500 ) );
        }
    } elseif ( 'pending' === $status ) {
        $ok   = (bool) friends_withdraw_friendship( $me, $target );
        $next = 'not_friends';
    } elseif ( 'awaiting_response' === $status ) {
        $ok   = (bool) friends_accept_friendship( friends_get_friendship_id( $target, $me ) );
        $next = 'is_friend';
    }
    if ( ! $ok ) {
        wp_send_json_error( array( 'message' => __( 'That did not work. Please try again.', 'gend-society' ) ), 500 );
    }
    wp_send_json_success( array( 'status' => $next, 'label' => gend_society_connect_label( $next ), 'chat' => $chat ) );
} );

/* ── Connection request notes (2026-11-07) ─────────────────────────────────
   Kept on the recipient (user meta gs_connect_notes [initiator id => [note, t]]) while the request is pending, and
   sent to them as a chat message (BuddyPress private message, which the chat widget shows). */
function gend_society_connect_notes( $user_id ) {
    $notes = get_user_meta( (int) $user_id, 'gs_connect_notes', true );
    return is_array( $notes ) ? $notes : array();
}
function gend_society_connect_note( $recipient, $initiator ) {
    $notes = gend_society_connect_notes( $recipient );
    return isset( $notes[ (int) $initiator ]['note'] ) ? (string) $notes[ (int) $initiator ]['note'] : '';
}
function gend_society_connect_note_forget( $recipient, $initiator ) {
    $notes = gend_society_connect_notes( $recipient );
    if ( ! isset( $notes[ (int) $initiator ] ) ) return;
    unset( $notes[ (int) $initiator ] );
    $notes ? update_user_meta( (int) $recipient, 'gs_connect_notes', $notes ) : delete_user_meta( (int) $recipient, 'gs_connect_notes' );
}
/** Saves the note and sends it to the recipient's chat; true when the chat message went out. */
function gend_society_connect_note_send( $from, $to, $note ) {
    $notes          = gend_society_connect_notes( $to );
    $notes[ $from ] = array( 'note' => $note, 't' => time() );
    update_user_meta( $to, 'gs_connect_notes', array_slice( $notes, -50, null, true ) );
    if ( ! function_exists( 'messages_new_message' ) || ! bp_is_active( 'messages' ) ) return false;
    $sender   = get_userdata( $from );
    $requests = add_query_arg( 'gs_req', (int) $from, trailingslashit( bp_core_get_user_domain( $to ) . bp_get_friends_slug() ) . 'requests/' );
    $content  = esc_html( $note ) . "\n\n" . sprintf(
        /* translators: 1: member name, 2: link to the Requests page. */
        __( '%1$s sent you a connection request. %2$s', 'gend-society' ),
        esc_html( $sender ? $sender->display_name : '' ),
        '<a href="' . esc_url( $requests ) . '">' . esc_html__( 'Accept or decline', 'gend-society' ) . '</a>'
    );
    $thread = messages_new_message( array(
        'sender_id'  => $from,
        'recipients' => array( $to ),
        'subject'    => __( 'Connection request', 'gend-society' ),
        'content'    => $content,
    ) );
    return $thread && ! is_wp_error( $thread );
}
// The note goes once the request is answered or withdrawn.
add_action( 'friends_friendship_accepted', function ( $id, $initiator, $friend ) { gend_society_connect_note_forget( $friend, $initiator ); }, 10, 3 );
add_action( 'friends_friendship_rejected', function ( $id, $friendship ) { if ( is_object( $friendship ) ) gend_society_connect_note_forget( $friendship->friend_user_id, $friendship->initiator_user_id ); }, 10, 2 );
add_action( 'friends_friendship_withdrawn', function ( $id, $friendship ) { if ( is_object( $friendship ) ) gend_society_connect_note_forget( $friendship->friend_user_id, $friendship->initiator_user_id ); }, 10, 2 );

// Chat (and the BuddyPress message screen): a connection request message shows as a request card, with Accept /
// Reject while it is pending for the viewer, otherwise its outcome. Runs last (99): BuddyPress kses at priority 1
// would strip the card, so it is built from the finished paragraphs.
add_filter( 'bp_get_the_thread_message_content', 'gend_society_connect_chat_card', 99 );
function gend_society_connect_chat_card( $content ) {
    $content = (string) $content;
    if ( false === strpos( $content, 'gs_req=' ) || ! preg_match( '/[?&](?:amp;|#038;)?gs_req=(\d+)/', $content, $m ) ) return $content;
    $from   = (int) $m[1];
    $viewer = get_current_user_id();
    $sender = get_userdata( $from );
    if ( ! $sender || ! $viewer || ! function_exists( 'friends_check_friendship_status' ) ) return $content;
    // The note is every paragraph before the closing "sent you a connection request" one.
    $text  = preg_replace( '#<br\s*/?>#i', "\n", $content );
    $parts = ( preg_match_all( '#<p[^>]*>(.*?)</p>#s', $text, $pm ) && count( $pm[1] ) > 1 ) ? $pm[1] : preg_split( "/\r?\n\r?\n/", trim( $text ) );
    $note  = count( $parts ) > 1 ? trim( html_entity_decode( wp_strip_all_tags( implode( "\n\n", array_slice( $parts, 0, -1 ) ) ), ENT_QUOTES, 'UTF-8' ) ) : '';
    $mine   = ( $viewer === $from );
    $status = $mine ? '' : (string) friends_check_friendship_status( $viewer, $from );
    $avatar = function_exists( 'bp_core_fetch_avatar' ) ? bp_core_fetch_avatar( array( 'item_id' => $from, 'type' => 'thumb', 'html' => false ) ) : get_avatar_url( $from );
    $out  = '<div class="gs-cc" data-gs-cc="' . $from . '">';
    $out .= '<div class="gs-cc__who"><img src="' . esc_url( $avatar ) . '" alt=""><div><strong>' . esc_html( $sender->display_name ) . '</strong><span>'
          . esc_html( $mine ? __( 'You sent a connection request', 'gend-society' ) : __( 'wants to connect with you', 'gend-society' ) ) . '</span></div></div>';
    if ( '' !== $note ) {
        $out .= '<div class="gs-cc__note">' . str_replace( array( "\r\n", "\n" ), '<br>', esc_html( $note ) ) . '</div>';
    }
    if ( 'awaiting_response' === $status ) {
        $out .= '<div class="gs-cc__acts"><button type="button" class="gs-cc__btn is-accept" data-gs-cc-act="accept" data-gs-cc-from="' . $from . '">' . esc_html__( 'Accept', 'gend-society' ) . '</button>'
              . '<button type="button" class="gs-cc__btn" data-gs-cc-act="decline" data-gs-cc-from="' . $from . '">' . esc_html__( 'Reject', 'gend-society' ) . '</button></div>';
    } else {
        if ( $mine ) {
            $state = __( 'Sent', 'gend-society' );
        } elseif ( 'is_friend' === $status ) {
            $state = __( 'You are connected', 'gend-society' );
        } else {
            $state = __( 'This request is no longer pending', 'gend-society' );
        }
        $out .= '<div class="gs-cc__state' . ( 'is_friend' === $status ? ' is-ok' : '' ) . '">' . esc_html( $state ) . '</div>';
    }
    return $out . '</div>';
}

// The chat card buttons (the chat widget is on every page for signed-in members).
add_action( 'wp_footer', function () {
    if ( ! is_user_logged_in() ) return;
    ?>
    <style id="gs-cc-css">
    .gs-cc { display: flex; flex-direction: column; gap: 10px; min-width: 220px; max-width: 320px; padding: 14px; border-radius: 14px; border: 1px solid rgba(182,8,201,.35); background: radial-gradient(120% 90% at 0% 0%, rgba(182,8,201,.18), transparent 60%), #0d1420; color: #e8edf5 !important; text-align: left; box-shadow: 0 10px 30px -14px rgba(0,0,0,.8); }
    .gs-cc .gs-cc__who { display: flex; align-items: center; gap: 10px; }
    .gs-cc .gs-cc__who img { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; flex: 0 0 40px; border: 2px solid rgba(182,8,201,.55); }
    .gs-cc .gs-cc__who strong { display: block; font-weight: 800; font-size: .92rem; }
    .gs-cc .gs-cc__who span { display: block; font-size: .76rem; opacity: .75; }
    .gs-cc .gs-cc__note { padding: 9px 12px; border-left: 3px solid #b608c9; border-radius: 10px; background: rgba(182,8,201,.12); font-size: .88rem; line-height: 1.45; }
    .gs-cc .gs-cc__acts { display: flex; gap: 8px; }
    .gs-cc .gs-cc__btn { flex: 1; padding: 8px 14px; border-radius: 10px; border: 1px solid rgba(255,255,255,.18); background: rgba(255,255,255,.06); color: #fff !important; font: 800 .72rem/1 Inter, system-ui, sans-serif; letter-spacing: .8px; text-transform: uppercase; cursor: pointer; transition: filter .15s, transform .15s; }
    .gs-cc .gs-cc__btn.is-accept { border: 0; background: linear-gradient(135deg, #b608c9, #8b5cf6); box-shadow: 0 8px 20px -10px rgba(182,8,201,.9); }
    .gs-cc .gs-cc__btn:hover { filter: brightness(1.12); transform: translateY(-1px); }
    .gs-cc .gs-cc__btn[disabled] { opacity: .55; pointer-events: none; }
    .gs-cc .gs-cc__state { font-size: .78rem; font-weight: 800; opacity: .8; }
    .gs-cc .gs-cc__state.is-ok { color: #34d399 !important; opacity: 1; }
    </style>
    <script id="gs-cc-js">
    (function () {
        if (window.__gsCcBound) return;
        window.__gsCcBound = true;
        var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
        var nonce = <?php echo wp_json_encode( wp_create_nonce( 'gs_bar_notif' ) ); ?>;
        var done = <?php echo wp_json_encode( array( 'accept' => __( 'You are connected', 'gend-society' ), 'decline' => __( 'Request rejected', 'gend-society' ) ) ); ?>;
        document.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('[data-gs-cc-act]');
            if (!b) return;
            e.preventDefault();
            e.stopPropagation();
            var card = b.closest('.gs-cc'), acts = b.parentNode, act = b.getAttribute('data-gs-cc-act');
            acts.querySelectorAll('button').forEach(function (x) { x.disabled = true; });
            var fd = new FormData();
            fd.append('action', 'gend_society_connect_respond'); fd.append('nonce', nonce);
            fd.append('user_id', b.getAttribute('data-gs-cc-from')); fd.append('do', act);
            fetch(ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
                var s = document.createElement('div');
                s.className = 'gs-cc__state' + (j && j.success && act === 'accept' ? ' is-ok' : '');
                s.textContent = j && j.success ? done[act] : ((j && j.data && j.data.message) || 'That did not work.');
                acts.replaceWith(s);
                // Every other copy of this card on the page (chat + Requests page) follows.
                document.querySelectorAll('.gs-cc[data-gs-cc="' + card.getAttribute('data-gs-cc') + '"] .gs-cc__acts').forEach(function (o) { o.replaceWith(s.cloneNode(true)); });
            }).catch(function () { acts.querySelectorAll('button').forEach(function (x) { x.disabled = false; }); });
        }, true);
    })();
    </script>
    <?php
}, 50 );

// Requests page: the note under each request.
add_action( 'bp_friend_requests_item', function () {
    if ( ! function_exists( 'bp_get_member_user_id' ) ) return;
    $note = gend_society_connect_note( bp_loggedin_user_id(), bp_get_member_user_id() );
    if ( '' === $note ) return;
    echo '<blockquote class="gs-connect-note" style="margin:12px auto 0;max-width:280px;padding:10px 14px;border-left:3px solid #b608c9;border-radius:10px;background:rgba(182,8,201,.08);color:#dbe2ee;font-size:.86rem;line-height:1.45;text-align:left;white-space:pre-line">' . esc_html( $note ) . '</blockquote>';
} );

// Accept / decline a request from the top-right menu notification list (only requests sent to you).
add_action( 'wp_ajax_gend_society_connect_respond', function () {
    check_ajax_referer( 'gs_bar_notif', 'nonce' );
    $me        = get_current_user_id();
    $initiator = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
    $do        = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
    if ( ! $me || ! $initiator || ! in_array( $do, array( 'accept', 'decline' ), true ) || ! function_exists( 'friends_check_friendship_status' ) ) {
        wp_send_json_error( array( 'message' => __( 'That request could not be found.', 'gend-society' ) ), 400 );
    }
    if ( 'awaiting_response' !== friends_check_friendship_status( $me, $initiator ) ) {
        wp_send_json_error( array( 'message' => __( 'That request is no longer pending.', 'gend-society' ) ), 409 );
    }
    $fid = (int) friends_get_friendship_id( $initiator, $me );
    $ok  = 'accept' === $do ? friends_accept_friendship( $fid ) : friends_reject_friendship( $fid );
    if ( ! $ok ) {
        wp_send_json_error( array( 'message' => __( 'That did not work. Please try again.', 'gend-society' ) ), 500 );
    }
    if ( function_exists( 'bp_notifications_mark_notifications_by_item_id' ) ) {
        bp_notifications_mark_notifications_by_item_id( $me, $initiator, 'friends', 'friendship_request', false, 0 );
    }
    wp_send_json_success( array( 'done' => $do ) );
} );

add_action( 'wp_ajax_gend_society_notif_count', function () {
    check_ajax_referer( 'gdc_notif_count', 'nonce' );
    $uid   = get_current_user_id();
    $count = ( $uid && function_exists( 'bp_notifications_get_unread_notification_count' ) ) ? (int) bp_notifications_get_unread_notification_count( $uid ) : 0;
    wp_send_json_success( array( 'count' => $count ) );
} );
function gend_society_gas_pay_now() {
    check_ajax_referer( 'gend_society_gas_pay' );
    $group_id = isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0;
    $r        = gend_society_gas_pay_now_core( get_current_user_id(), $group_id, 'the member profile' );
    if ( is_wp_error( $r ) ) {
        $data = $r->get_error_data();
        wp_send_json_error( array( 'message' => $r->get_error_message() ), is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400 );
    }
    wp_send_json_success( $r );
}

/**
 * Pay Now, shared by the profile header (AJAX) and the desktop app's Gas Station
 * (REST gdc-gas/v1/me/membership/{id}/pay-now). Returns { pay_url, amount, order_id }
 * or a WP_Error with an HTTP status in its data.
 *
 * @param int    $uid      The paying user (must be the group's admin).
 * @param int    $group_id The group whose compute gas is paid.
 * @param string $source   Where the payment was started, for the order note.
 * @return array|WP_Error
 */
function gend_society_gas_pay_now_core( $uid, $group_id, $source = 'the member profile' ) {
    $uid      = (int) $uid;
    $group_id = (int) $group_id;
    if ( ! $uid || ! $group_id || ! function_exists( 'groups_is_user_admin' ) || ! groups_is_user_admin( $uid, $group_id ) ) {
        return new WP_Error( 'gas_pay_forbidden', 'Only a group admin can pay this group\'s compute gas.', array( 'status' => 403 ) );
    }
    $ns = '\\WP_Ultimo\\Integrations\\';
    foreach ( array( 'gdc_gas_usage_create_order', 'gdc_gas_usage_mark_rows', 'gdc_gas_usage_install_schema', 'gdc_gas_usage_log_reserve', 'gdc_gas_usage_sum' ) as $fn ) {
        if ( ! function_exists( $ns . $fn ) ) {
            return new WP_Error( 'gas_pay_unavailable', 'Compute Gas billing is not available right now.', array( 'status' => 503 ) );
        }
    }

    global $wpdb;
    $lock = 'gs_gas_pay_' . $uid;
    if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) {
        return new WP_Error( 'gas_pay_busy', 'Another payment is being prepared. Try again in a moment.', array( 'status' => 409 ) );
    }
    try {
        // An unpaid usage order already exists: pay that one first.
        $unpaid = gend_society_gas_unpaid_orders( $uid );
        if ( $unpaid ) {
            $o = $unpaid[0];
            return array( 'pay_url' => $o->get_checkout_payment_url(), 'amount' => wc_format_decimal( $o->get_total(), 2 ), 'order_id' => $o->get_id() );
        }

        if ( ! \WP_Ultimo\Integrations\gdc_gas_usage_install_schema() ) {
            return new WP_Error( 'gas_pay_unavailable', 'Compute Gas billing is not ready yet.', array( 'status' => 503 ) );
        }
        $rows = gend_society_gas_billable_rows( $group_id );
        $ids  = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
        if ( ! $ids ) {
            return new WP_Error( 'gas_pay_nothing', 'There is no compute gas to pay.', array( 'status' => 400 ) );
        }
        $total  = \WP_Ultimo\Integrations\gdc_gas_usage_sum( $ids );
        $peg    = function_exists( $ns . 'gdc_gas_to_cad_peg' ) ? (float) \WP_Ultimo\Integrations\gdc_gas_to_cad_peg() : 1.0;
        $amount = round( (float) $total * $peg, 2 );
        if ( $amount < 0.01 ) {
            return new WP_Error( 'gas_pay_small', 'The balance is under 0.01; it rolls into next month.', array( 'status' => 400 ) );
        }
        $breakdown = array();
        foreach ( $rows as $r ) {
            $tk = (string) $r['task_id'];
            $breakdown[ $tk ]['n']   = (int) ( $breakdown[ $tk ]['n'] ?? 0 ) + 1;
            $breakdown[ $tk ]['gas'] = (float) ( $breakdown[ $tk ]['gas'] ?? 0 ) + (float) $r['sales_amount'];
        }
        $period = wp_date( 'Y-m' );
        $key    = 'now:' . $uid . ':' . $group_id . ':' . time();
        $entry  = array(
            'rows'       => count( $ids ),
            'ledger_ids' => $ids,
            'total_gas'  => $total,
            'amount'     => $amount,
            'detail'     => 'Pay Now from ' . $source . ' (group ' . $group_id . ')',
        );
        if ( ! \WP_Ultimo\Integrations\gdc_gas_usage_log_reserve( $key, $period, $uid, $entry, 'creating' ) ) {
            return new WP_Error( 'gas_pay_failed', 'Could not prepare the payment. Try again.', array( 'status' => 500 ) );
        }
        $order = \WP_Ultimo\Integrations\gdc_gas_usage_create_order( $uid, $period, $key, $entry, $breakdown );
        if ( is_wp_error( $order ) || ! $order ) {
            $msg = is_wp_error( $order ) ? $order->get_error_message() : 'order not created';
            \WP_Ultimo\Integrations\gdc_gas_usage_log_update( $key, array( 'outcome' => 'error', 'detail' => $msg ) );
            return new WP_Error( 'gas_pay_failed', 'Could not create the payment order.', array( 'status' => 500 ) );
        }
        $oid = (int) $order->get_id();
        \WP_Ultimo\Integrations\gdc_gas_usage_log_update( $key, array( 'order_id' => $oid, 'outcome' => 'ordered', 'charge' => 'pay-now' ) );
        $marked = \WP_Ultimo\Integrations\gdc_gas_usage_mark_rows( $ids, $key, $oid );
        $order->update_meta_data( '_gdc_gas_usage_collected', gmdate( 'Y-m-d H:i:s' ) ); // paid by the member now: no invoice email / auto-charge
        $order->update_meta_data( '_gdc_gas_usage_group_id', $group_id );
        $order->add_order_note( sprintf( 'Billed on demand from the Pay Now button in %s (group %d); %d of %d ledger rows marked.', $source, $group_id, $marked, count( $ids ) ) );
        $order->save();
        if ( function_exists( $ns . 'gdc_gas_usage_track_unpaid' ) ) {
            \WP_Ultimo\Integrations\gdc_gas_usage_track_unpaid( $order );
        }
        return array( 'pay_url' => $order->get_checkout_payment_url(), 'amount' => wc_format_decimal( $order->get_total(), 2 ), 'order_id' => $oid );
    } finally {
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
    }
}

function gend_society_profile_gas_amount( $v, $unit ) {
    $v = (float) $v;
    $d = ( $v > 0 && $v < 0.01 ) ? 4 : 2;
    return number_format( $v, $d ) . ' ' . $unit;
}

function gend_society_profile_group_gas( $group_id, $group_url ) {
    global $wpdb;
    $ledger    = $wpdb->base_prefix . 'gdc_gas_ledger';
    $group_url = trailingslashit( (string) $group_url );
    $out = array(
        'owed'          => 0.0,
        'can_pay'       => false,
        'owed_label'    => gend_society_profile_gas_amount( 0, 'GAS' ),
        'owed_sub'      => 'No compute gas used yet',
        'pay_url'       => $group_url . 'compute-gas/',
        'pay_title'     => '',
        'earned_label'  => gend_society_profile_gas_amount( 0, 'DGEN' ),
        'devices_label' => 'No devices connected',
        'stations_url'  => $group_url . 'compute-gas/gas-stations/',
    );
    if ( $ledger !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ledger ) ) ) {
        return $out;
    }

    // Owed.
    $unbilled = 0.0;
    foreach ( gend_society_gas_billable_rows( $group_id ) as $row ) {
        $unbilled += (float) $row['sales_amount'];
    }
    $pending = 0.0;
    foreach ( gend_society_gas_unpaid_orders( get_current_user_id() ) as $order ) {
        $pending += (float) $order->get_total();
    }
    $out['owed']       = $unbilled + $pending;
    $out['owed_label'] = gend_society_profile_gas_amount( $out['owed'], 'GAS' );
    $out['can_pay']    = function_exists( '\\WP_Ultimo\\Integrations\\gdc_gas_usage_create_order' )
        && ( $pending > 0 || round( $unbilled, 2 ) >= 0.01 );
    if ( $pending > 0 ) {
        $out['owed_sub'] = 'Invoice ready to pay';
    } elseif ( $unbilled > 0 && ! $out['can_pay'] ) {
        $out['owed_sub'] = 'Under 0.01 - rolls into next month';
    } elseif ( $unbilled > 0 ) {
        $out['owed_sub'] = 'Pay now, or it is billed on the 1st';
    } elseif ( gend_society_profile_group_gas_site_id( $group_id ) > 0 ) {
        $out['owed_sub'] = 'All compute gas paid';
    }

    // Earned.
    $owners = function_exists( 'psoo_group_device_owner_uids' )
        ? array_values( array_filter( array_map( 'intval', (array) psoo_group_device_owner_uids( $group_id ) ) ) )
        : array();
    if ( $owners ) {
        $in     = implode( ',', array_fill( 0, count( $owners ), '%d' ) );
        $earned = (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(owner_amount), 0) FROM %i WHERE station_user_id IN ($in)", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            array_merge( array( $ledger ), $owners )
        ) );
        $out['earned_label'] = gend_society_profile_gas_amount( $earned, 'DGEN' );
        if ( function_exists( 'psoo_device_get_records' ) ) {
            $devices = 0;
            $online  = 0;
            foreach ( $owners as $owner_id ) {
                foreach ( (array) psoo_device_get_records( $owner_id ) as $record ) {
                    $devices++;
                    if ( function_exists( 'psoo_device_online' ) && psoo_device_online( $record ) ) $online++;
                }
            }
            if ( $devices > 0 ) {
                $out['devices_label'] = sprintf( '%d device%s connected · %d online', $devices, 1 === $devices ? '' : 's', $online );
            }
        }
    }
    return $out;
}

// ─── Render header ────────────────────────────────────────────────────────────
// Hook into youzify_profile_before_header (fires before the <header> element)
// so our section renders first. The original header + navbar are hidden via CSS.

// ─── Profile tab bar items ─────────────────────────────────────────────────
// The tabs the header's nav bar shows, in order (shared with the Profile Menu
// block of inc/profile-styling.php so both always list the same tabs).
function gend_society_profile_header_nav_items( $user_id ) {
    // ── Nav ───────────────────────────────────────────────────────────────────
    $nav_items         = function_exists( 'gend_sn_profile_primary_nav' )
                          ? (array) gend_sn_profile_primary_nav() : [];

    // Apply requested society stylings modifications to the nav array
    foreach ( $nav_items as $index => $item ) {
        // Show the groups tab as "Apps" (owner 2026-11-14; was "Projects", "App Projects", originally "Groups"). Its count
        // badge moved to Apps → My Projects (gend_society_apps_count(): owned app memberships + app groups joined).
        if ( $item->slug === 'groups' ) {
            $item->name = esc_html__( 'Apps', 'gend-society' );
        }
    }

    // Remove "Society" + "Visitors" + "Activity" from the primary nav.
    // Visitors → moved under Connections by gdc_visitors_to_friends_subnav()
    // Activity → moved under App Projects (groups) by gdc_activity_to_groups_subnav()
    foreach ( $nav_items as $index => $item ) {
        if ( $item->slug === 'society' || strpos( strip_tags( $item->name ), 'Society' ) !== false ) {
            unset( $nav_items[ $index ] );
            continue;
        }
        if ( $item->slug === 'visitors' || strpos( strip_tags( $item->name ), 'Visitors' ) !== false ) {
            unset( $nav_items[ $index ] );
            continue;
        }
        if ( $item->slug === 'activity' ) {
            unset( $nav_items[ $index ] );
            continue;
        }
        // Remove the "Files"/"Portfolio" (media) tab — its sub-tabs now live
        // under the Overview tab. The underlying media component/route stays
        // registered so the Overview Media iframe (/media/?gdc_tab_only=1) still
        // resolves; we only drop the visible nav entry.
        if ( $item->slug === 'files' || $item->slug === 'bp-files' || $item->slug === 'media'
             || strpos( strip_tags( $item->name ), 'Files' ) !== false
             || strpos( strip_tags( $item->name ), 'Portfolio' ) !== false ) {
            unset( $nav_items[ $index ] );
        }
    }

    // Portfolio (Files/media) tab removed above — just re-index.
    $nav_items = array_values( $nav_items );

    // ── Messages + Settings are GONE from the nav ─────────────────────────
    // (they used to be re-added here from the raw BP nav). Messages is
    // dropped outright; Settings moved onto the profile photo hover as a
    // gear icon (top-left) that opens the settings screen in a POPUP —
    // see the avatar markup below. Defensively strip both in case another
    // layer injected them into the Youzify primary nav.
    foreach ( $nav_items as $index => $item ) {
        if ( in_array( $item->slug, [ 'messages', 'settings' ], true ) ) {
            unset( $nav_items[ $index ] );
        }
    }
    $nav_items = array_values( $nav_items );

    // ── Insert "Invest" right after Connections (friends) ──────────────────────
    // Guarantees placement regardless of where Youzify orders the registered tab.
    if ( bp_is_my_profile() ) {
        $invest_obj = (object) [
            'name' => 'Commissions',
            'slug' => 'invest',
            'link' => trailingslashit( bp_displayed_user_domain() ) . 'invest/',
        ];
        // Drop any pre-existing invest entry to avoid duplicates, then re-insert.
        foreach ( $nav_items as $i => $it ) {
            if ( isset( $it->slug ) && $it->slug === 'invest' ) { unset( $nav_items[ $i ] ); }
        }
        $nav_items  = array_values( $nav_items );
        $insert_at  = count( $nav_items );
        foreach ( $nav_items as $i => $it ) {
            if ( isset( $it->slug ) && ( $it->slug === 'friends'
                 || stripos( strip_tags( (string) $it->name ), 'Connection' ) !== false ) ) {
                $insert_at = $i + 1;
                break;
            }
        }
        array_splice( $nav_items, $insert_at, 0, [ $invest_obj ] );
    }

    // ── Canonical nav order (desktop AND phone base order): Overview,
    // App Projects (groups), Contracts (invest), Calendar, Connections
    // (friends), Wallet. Anything unlisted keeps its relative order after.
    $gdc_nav_order = [ 'overview' => 1, 'groups' => 2, 'invest' => 3, 'member-calendar' => 4, 'friends' => 5, 'member-wallet' => 6 ];
    $gdc_nav_pos   = 0;
    foreach ( $nav_items as $it ) {
        // Stable sort: remember each item's source index as the tiebreaker.
        $it->_src = $gdc_nav_pos++;
    }
    usort( $nav_items, function ( $a, $b ) use ( $gdc_nav_order ) {
        $oa = $gdc_nav_order[ $a->slug ] ?? 99;
        $ob = $gdc_nav_order[ $b->slug ] ?? 99;
        return ( $oa - $ob ) ?: ( $a->_src - $b->_src );
    } );

    // ── Calendar + Connections moved under Projects → My Projects (tabs right of My Tasks, own profile — see
    // inc/profile-board-tabs.php). Their routes stay (the tabs frame them), only the top-nav items go.
    $nav_items = array_values( array_filter( $nav_items, function ( $it ) {
        return ! in_array( isset( $it->slug ) ? $it->slug : '', array( 'member-calendar', 'friends' ), true );
    } ) );

    // ── Another member's profile: the Overview sub-tabs (Cover, Resume, Social, Portfolio) ARE the menu
    // (user decision 2026-11-06). Each link opens that sub-tab on the Overview page; on the Overview page itself
    // gend_society_overview_tabs_assets() switches the panel in place. Slugs ov-<sub-tab key>.
    if ( ! bp_is_my_profile() ) {
        $gs_ov_url = trailingslashit( bp_displayed_user_domain() );
        foreach ( $nav_items as $it ) {
            if ( isset( $it->slug ) && 'overview' === $it->slug && ! empty( $it->link ) ) { $gs_ov_url = $it->link; break; }
        }
        $gs_ov_tabs = array(
            'cover'  => __( 'Cover', 'gend-society' ),
            'resume' => __( 'Resume', 'gend-society' ),
            'media'  => __( 'Portfolio', 'gend-society' ), // Social removed (owner 2026-11-14)
        );
        $nav_items = array();
        foreach ( $gs_ov_tabs as $gs_ov_key => $gs_ov_label ) {
            $nav_items[] = (object) array(
                'name' => $gs_ov_label,
                'slug' => 'ov-' . $gs_ov_key,
                'link' => $gs_ov_url . '#' . ( 'media' === $gs_ov_key ? 'portfolio' : $gs_ov_key ),
            );
        }
    }

    // Profile Styling (inc/profile-styling.php): saved labels, order and hidden tabs.
    $nav_items = (array) apply_filters( 'gend_society_profile_nav_items', $nav_items, $user_id );

    return $nav_items;
}

add_action( 'youzify_profile_before_header', 'gend_society_render_profile_header', 1 );
function gend_society_render_profile_header() {
    if ( ! function_exists( 'bp_is_user' ) || ! bp_is_user() ) return;

    $user_id        = (int) bp_displayed_user_id();
    $current_id     = (int) get_current_user_id();
    $is_own_profile = ( $current_id > 0 && $current_id === $user_id );

    // ── Identity ──────────────────────────────────────────────────────────────
    $avatar_url   = bp_core_fetch_avatar( [
        'item_id' => $user_id,
        'type'    => 'full',
        'html'    => false,
    ] );
    $display_name = bp_get_displayed_user_fullname();

    // AI Agent accounts (role=ai_agent / _aipa_is_agent meta) have no BP member
    // type of their own, so this always fell through to the 'MEMBER' default —
    // check gs_user_is_agent() FIRST so an agent's own profile reads AGENT.
    $is_agent_user   = function_exists( 'gend_society_user_is_agent' ) && gend_society_user_is_agent( $user_id );
    $member_type     = function_exists( 'bp_get_member_type' ) ? bp_get_member_type( $user_id ) : false;
    $member_type_obj = ( $member_type && function_exists( 'bp_get_member_type_object' ) )
                        ? bp_get_member_type_object( $member_type ) : null;
    $auth_label      = $is_agent_user
                        ? 'AGENT'
                        : ( $member_type_obj
                            ? strtoupper( $member_type_obj->labels['singular_name'] )
                            : 'MEMBER' );

    // ── Live balance data ─────────────────────────────────────────────────────
    $has_mycred = function_exists( 'mycred_get_users_balance' );

    $task_credits = $has_mycred
        ? (int) mycred_get_users_balance( $user_id, 'tasks' )
        : 0;

    $ai_tokens = round( (float) get_user_meta( $user_id, 'aipa_credits', true ), 1 );

    $dgen_balance = $has_mycred
        ? (int) mycred_get_users_balance( $user_id, 'transact' )
        : 0;

    $store_credits = $has_mycred
        ? (float) mycred_get_users_balance( $user_id, 'mycred_default' )
        : 0.0;

    // Card order: DGEN Coins, AI Builder Tokens, Task Services, Store
    // Credits (stagger follows position so the entrance animation stays
    // left-to-right).
    $balances = apply_filters( 'gend_society_profile_header_balances', [
        [
            'label'       => 'DGEN Coins',
            'flag'        => 'CAD',
            'value'       => number_format( $dgen_balance ),
            'color'       => 'var(--gph-green)',
            'stagger'     => 2,
            'topup'       => 'earn',
            'topup_label' => 'Earn',
        ],
        [
            'label'   => 'AI Builder Tokens',
            'value'   => number_format( $ai_tokens, 1 ),
            'color'   => 'var(--gph-blue)',
            'stagger' => 3,
            'topup'   => 'ai',
        ],
        [
            'label'       => 'Task Services',
            'value'       => number_format( $task_credits ),
            'color'       => 'var(--gph-magenta)',
            'stagger'     => 4,
            'topup'       => 'tasks',
            'topup_label' => 'Retainers',
        ],
        [
            'label'       => 'Store Credits',
            'flag'        => 'CAD',
            'value'       => '$' . number_format( $store_credits, 2 ),
            'color'       => 'var(--gph-red)',
            'stagger'     => 5,
            'topup'       => 'store',
            'topup_label' => 'Spend',
        ],
    ], $user_id );

    // ── Top-Up wiring ───────────────────────────────────────────────────────
    // Top-Up buttons render only on the viewer's OWN profile (you top up your
    // own wallet). Each card's button launches its own surface:
    //   tasks → the sales-team [task_balance_checkout] modal (pick task qty /
    //           upgrade retainer) — reused verbatim via a hidden trigger.
    //   ai    → a futuristic popup → the existing aipa_buy_credits payment flow.
    //   dgen  → a futuristic DGEN sales page → the new gend_buy_dgen checkout.
    $task_topup_pid = 0;
    if ( class_exists( 'ST_Contract_Settings' ) ) {
        $cs_topup       = ST_Contract_Settings::get();
        $task_topup_pid = (int) ( $cs_topup['retainer_product_id'] ?? 0 );
    }
    // AI Builder Tokens packages, priced on leo's Token Pricing page (variations
    // of the AI Builder Tokens product). Empty where leo's packages don't exist.
    $ai_packages = [];
    $ai_custom   = null; // The individual token rate: bought as a chosen amount, never listed as a pack.
    if ( function_exists( 'aipa_token_packages' ) ) {
        foreach ( aipa_token_packages() as $pk ) {
            if ( $pk['tokens'] <= 0 || $pk['price'] <= 0 ) continue;
            if ( 'individual' === get_post_meta( $pk['id'], '_aipa_compute_tier', true ) ) {
                $ai_custom = [
                    'id'     => (int) $pk['id'],
                    'tokens' => (int) $pk['tokens'],
                    'price'  => (float) $pk['price'],
                    'min'    => function_exists( 'aipa_token_custom_min' ) ? (float) aipa_token_custom_min() : 1.0,
                ];
                continue;
            }
            $pk_label = $pk['parent'] ? (string) get_post_meta( $pk['id'], 'attribute_package', true ) : '';
            $ai_packages[] = [
                'id'     => (int) $pk['id'],
                'label'  => '' !== $pk_label ? $pk_label : (string) $pk['name'],
                'tokens' => (int) $pk['tokens'],
                'price'  => (float) $pk['price'],
            ];
        }
    }
    // Which top-up surfaces are actually wired up on this install.
    $topup_enabled = [
        'tasks' => ( $task_topup_pid > 0 ),
        'ai'    => class_exists( 'AIPA_Commerce' ) || ! empty( $ai_packages ),
        // DGEN purchase is hub-only; the product/credit hook lives in C&P.
        'dgen'  => class_exists( 'Gend_CP_DGEN_TopUp' ),
        // Store credits → "Spend" opens the shop (any WooCommerce store).
        'store' => class_exists( 'WooCommerce' ),
        // DGEN Coins → "Earn" opens the viewer's own affiliate dashboard
        // (reward-programs' bare [affiliate_sales_dashboard] embed page).
        'earn'  => function_exists( 'gend_wallet_affiliate_embed_url' ) && shortcode_exists( 'affiliate_sales_dashboard' ),
    ];

    // ── Linked application row ────────────────────────────────────────────────
    $memberships_url = home_url( '/my-account/memberships/' );
    $linked_app = apply_filters( 'gend_society_profile_linked_app', [
        'label' => get_user_meta( $user_id, '_gdc_linked_app_name', true ) ?: 'LINKED WEB APPLICATION',
        'id'    => get_user_meta( $user_id, '_gdc_member_id', true )
                    ?: ( '#GEN-' . str_pad( $user_id, 4, '0', STR_PAD_LEFT ) ),
        'url'   => $memberships_url,
    ], $user_id );

    // ── Most recent admin group ───────────────────────────────────────────────
    // Shows the most recently active group where the user is admin.
    // "View Site" uses the group's psoo linked app URL if set, else memberships.
    $admin_group        = null;
    $admin_group_app    = '';
    $admin_group_avatar = '';
    $admin_group_url    = '';

    if ( function_exists( 'groups_get_groups' ) && function_exists( 'groups_is_user_admin' ) ) {
        $result = groups_get_groups( [
            'user_id'     => $user_id,
            'show_hidden' => true,
            'per_page'    => 30,
            'orderby'     => 'last_activity',
            'order'       => 'DESC',
        ] );
        if ( ! empty( $result['groups'] ) ) {
            foreach ( $result['groups'] as $grp ) {
                if ( ! groups_is_user_admin( $user_id, $grp->id ) ) continue;
                // Owner 2026-11-26: the private personal workspace is not a hub (it has no web app; its Details fell
                // back to the legacy popup of the member's first membership).
                if ( function_exists( 'groups_get_groupmeta' ) && groups_get_groupmeta( $grp->id, '_gend_personal_workspace' ) ) continue;
                $admin_group        = $grp;
                $admin_group_app    = ( function_exists( 'psoo_get_group_app_url' ) && psoo_get_group_app_url( $grp->id ) )
                                        ? psoo_get_group_app_url( $grp->id )
                                        : $memberships_url;
                $admin_group_avatar = bp_core_fetch_avatar( [
                    'item_id' => $grp->id,
                    'object'  => 'group',
                    'type'    => 'thumb',
                    'html'    => false,
                ] );
                $admin_group_url = function_exists( 'bp_get_group_permalink' )
                    ? bp_get_group_permalink( $grp )
                    : home_url( trailingslashit( bp_get_groups_root_slug() . '/' . $grp->slug ) );
                break;
            }
        }
    }
    $admin_group_gas = ( $admin_group && $is_own_profile )
        ? gend_society_profile_group_gas( (int) $admin_group->id, $admin_group_url )
        : null;

    // ── Action buttons ────────────────────────────────────────────────────────
    $msg_url       = '';
    $friend_text   = '';
    $friend_status = '';
    if ( ! $is_own_profile && $current_id > 0 ) {
        if ( bp_is_active( 'messages' ) ) {
            $msg_url = bp_loggedin_user_domain()
                . bp_get_messages_slug()
                . '/compose/?r=' . bp_get_displayed_user_username();
        }
        if ( bp_is_active( 'friends' ) && function_exists( 'friends_check_friendship_status' ) ) {
            $friend_status = (string) friends_check_friendship_status( $current_id, $user_id );
            $friend_text   = gend_society_connect_label( $friend_status );
        }
    }

    // ── Nav ── (tab bar items: gend_society_profile_header_nav_items(), below)
    $nav_items = gend_society_profile_header_nav_items( $user_id );

    // The gear popup target (own profile only) — chrome-stripped for the
    // iframe via the existing ?gdc_tab_only=1 mechanism.
    $gdc_settings_popup_url = '';
    if ( $is_own_profile && function_exists( 'bp_get_settings_slug' ) ) {
        $gdc_settings_popup_args = array( 'gdc_tab_only' => '1' );
        // inc/member-settings-popup.php serves the designed settings page for ?gdc_set; without it the plain BuddyPress screens load.
        if ( function_exists( 'gend_society_settings_ui_active' ) ) $gdc_settings_popup_args['gdc_set'] = '1';
        $gdc_settings_popup_url = add_query_arg( $gdc_settings_popup_args, trailingslashit( bp_displayed_user_domain() . bp_get_settings_slug() ) );
    }

    $current_component = bp_current_component();

    // ── Cover photo ───────────────────────────────────────────────────────────
    // Use a real <div> with inline background-image — CSS custom properties
    // are unreliable as url() carriers across browsers.
    $cover_url = function_exists( 'bp_attachments_get_attachment' )
        ? bp_attachments_get_attachment( 'url', [ 'object_dir' => 'members', 'item_id' => $user_id ] )
        : '';

    // Fallback to Youzify's configured default cover image
    if ( ! $cover_url && function_exists( 'gend_sn_option' ) ) {
        $cover_url = gend_sn_option( 'youzify_default_profiles_cover', '' );
    }

    // Final fallback: Youzify's built-in pattern cover (always exists)
    if ( ! $cover_url && function_exists( 'gend_sn_default_profile_cover' ) ) {
        $cover_url = gend_sn_default_profile_cover();
    }

    ?>
    <?php if ( $cover_url ) : ?>
    <style id="gdc-cover-style">.gdc-profile-uplink::before { background-image: url("<?php echo esc_url( $cover_url ); ?>"); }</style>
    <?php endif; ?>
    <section class="gdc-profile-uplink">

        <!-- Cinematic boot sequence: light sweep + top bloom (pure CSS, plays once) -->
        <div class="gdc-boot-fx" aria-hidden="true"></div>
        <?php if ( $is_own_profile ) : ?>
        <button type="button" id="gdc-cover-edit-btn" class="gdc-cover-edit-btn">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg>
            <span><?php esc_html_e( 'Change cover photo', 'gend-society' ); ?></span>
        </button>
        <?php endif; ?>

        <div class="gdc-profile-hub">

            <!-- ── 1. Identity Port ───────────────────────────────────── -->
            <div class="gdc-identity-wrap gdc-stagger-1">
                <div class="gdc-kbx" style="--kbx-color: var(--gph-magenta)">
                    <div class="gdc-identity-inner">
                        <?php if ( $is_own_profile ) : ?>
                        <button type="button" id="gdc-avatar-edit-btn" class="gdc-avatar-btn" title="<?php esc_attr_e( 'Change profile photo', 'gend-society' ); ?>">
                            <img src="<?php echo esc_url( $avatar_url ); ?>"
                                 alt="<?php echo esc_attr( $display_name ); ?>"
                                 class="gdc-avatar" id="gdc-avatar-img">
                            <span class="gdc-avatar-edit-overlay" aria-hidden="true">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg>
                            </span>
                        </button>
                        <?php else : ?>
                        <img src="<?php echo esc_url( $avatar_url ); ?>"
                             alt="<?php echo esc_attr( $display_name ); ?>"
                             class="gdc-avatar">
                        <?php endif; ?>
                        <h1 class="gdc-identity-name"><?php echo esc_html( $display_name ); ?></h1>
                        <p class="gdc-identity-auth">AUTHORIZATION: <?php echo esc_html( $auth_label ); ?></p>
                        <?php
                        // Always render the actions row (carrying the id schedule-meeting.js
                        // targets FIRST) so the "Schedule Meeting" button can mount by the
                        // avatar on the member's OWN calendar/profile too — not only when the
                        // Message/Connect links (non-own profile) are present.
                        ?>
                        <div id="gs-profile-actions" class="gdc-identity-actions">
                            <?php if ( $msg_url ) : ?>
                            <a href="<?php echo esc_url( $msg_url ); ?>" class="gdc-action-btn" data-gs-chat-user="<?php echo (int) $user_id; ?>" data-user-name="<?php echo esc_attr( $display_name ); ?>" data-user-avatar="<?php echo esc_url( $avatar_url ); ?>">Message</a>
                            <?php endif; ?>
                            <?php if ( $friend_text ) : ?>
                            <button type="button" class="gdc-action-btn gdc-action-btn--connect" data-gs-connect="<?php echo (int) $user_id; ?>" data-status="<?php echo esc_attr( $friend_status ); ?>"><?php echo esc_html( $friend_text ); ?></button>
                            <?php endif; ?>
                        </div>
                        <?php if ( $msg_url || $friend_text ) : ?>
                        <script>
                        /* Message -> chat widget thread with this member; Connect -> send / cancel / accept a connection request. */
                        (function () {
                            if (window.__gsProfileActionsBound) return;
                            window.__gsProfileActionsBound = true;
                            var ajax  = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
                            var nonce = <?php echo wp_json_encode( wp_create_nonce( 'gs_profile_connect' ) ); ?>;
                            document.addEventListener('click', function (ev) {
                                var m = ev.target.closest && ev.target.closest('[data-gs-chat-user]');
                                if (m && typeof window.emChatOpenUser === 'function') {
                                    ev.preventDefault();
                                    window.emChatOpenUser({ user_id: parseInt(m.getAttribute('data-gs-chat-user'), 10) || 0, display_name: m.getAttribute('data-user-name') || '', avatar_url: m.getAttribute('data-user-avatar') || '' });
                                    return;
                                }
                                var b = ev.target.closest && ev.target.closest('[data-gs-connect]');
                                if (!b || b.disabled) return;
                                ev.preventDefault();
                                var st = b.getAttribute('data-status');
                                if (st === 'is_friend') return;
                                if (st === 'pending' && !window.confirm(<?php echo wp_json_encode( __( 'Cancel your connection request?', 'gend-society' ) ); ?>)) return;
                                if (st === 'not_friends' || st === '') { notePopup(b); return; }
                                send(b, '');
                            });
                            // "+ Connect": a popup to add a note, which goes to their chat with the request.
                            function notePopup(b) {
                                var name = <?php echo wp_json_encode( $display_name ); ?>;
                                var ov = document.createElement('div');
                                ov.className = 'gs-cn-overlay';
                                ov.innerHTML = '<div class="gs-cn-box" role="dialog" aria-modal="true" aria-labelledby="gs-cn-title">' +
                                    '<button type="button" class="gs-cn-x" aria-label="Close">&times;</button>' +
                                    '<div class="gs-cn-head"><img alt="" src="' + <?php echo wp_json_encode( esc_url( $avatar_url ) ); ?> + '"><div><h3 id="gs-cn-title"></h3><p></p></div></div>' +
                                    '<label class="gs-cn-lbl" for="gs-cn-note"></label>' +
                                    '<textarea id="gs-cn-note" maxlength="500" rows="4"></textarea>' +
                                    '<div class="gs-cn-foot"><span class="gs-cn-count">0 / 500</span><button type="button" class="gs-cn-cancel"></button><button type="button" class="gs-cn-send"></button></div></div>';
                                ov.querySelector('h3').textContent = <?php echo wp_json_encode( __( 'Connect with', 'gend-society' ) ); ?> + ' ' + name;
                                ov.querySelector('.gs-cn-head p').textContent = <?php echo wp_json_encode( __( 'Add a note and it arrives in their chat with your request.', 'gend-society' ) ); ?>;
                                ov.querySelector('.gs-cn-lbl').textContent = <?php echo wp_json_encode( __( 'Note (optional)', 'gend-society' ) ); ?>;
                                ov.querySelector('textarea').placeholder = <?php echo wp_json_encode( __( 'Hi! I would like to connect because…', 'gend-society' ) ); ?>;
                                ov.querySelector('.gs-cn-cancel').textContent = <?php echo wp_json_encode( __( 'Cancel', 'gend-society' ) ); ?>;
                                ov.querySelector('.gs-cn-send').textContent = <?php echo wp_json_encode( __( 'Send request', 'gend-society' ) ); ?>;
                                var ta = ov.querySelector('textarea'), cnt = ov.querySelector('.gs-cn-count');
                                ta.addEventListener('input', function () { cnt.textContent = ta.value.length + ' / 500'; });
                                function shut() { ov.classList.remove('is-open'); document.removeEventListener('keydown', onKey); setTimeout(function () { ov.remove(); }, 200); }
                                function onKey(e) { if (e.key === 'Escape') shut(); }
                                ov.addEventListener('click', function (e) { if (e.target === ov) shut(); });
                                ov.querySelector('.gs-cn-x').addEventListener('click', shut);
                                ov.querySelector('.gs-cn-cancel').addEventListener('click', shut);
                                ov.querySelector('.gs-cn-send').addEventListener('click', function () { shut(); send(b, ta.value); });
                                document.addEventListener('keydown', onKey);
                                document.body.appendChild(ov);
                                requestAnimationFrame(function () { ov.classList.add('is-open'); ta.focus(); });
                            }
                            function send(b, note) {
                                var was = b.textContent;
                                b.disabled = true; b.classList.add('is-busy');
                                var fd = new FormData();
                                fd.append('action', 'gend_society_profile_connect'); fd.append('nonce', nonce); fd.append('user_id', b.getAttribute('data-gs-connect')); fd.append('note', note || '');
                                fetch(ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
                                    if (!j || !j.success) throw new Error((j && j.data && j.data.message) || '');
                                    b.setAttribute('data-status', j.data.status); b.textContent = j.data.label;
                                }).catch(function (e) {
                                    b.textContent = was;
                                    window.alert(e.message || <?php echo wp_json_encode( __( 'That did not work. Please try again.', 'gend-society' ) ); ?>);
                                }).then(function () { b.disabled = false; b.classList.remove('is-busy'); });
                            }
                        })();
                        </script>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if ( $is_own_profile ) :
                $gdc_avatar_targets = gend_society_profile_connected_webapps( $user_id );
                $gdc_cover_custom   = function_exists( 'bp_attachments_get_attachment' )
                    ? (string) bp_attachments_get_attachment( 'url', [ 'object_dir' => 'members', 'item_id' => $user_id ] ) : '';
                echo gend_society_media_editor_tags(); // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in the helper
            ?>
            <?php if ( ! empty( $gdc_avatar_targets ) ) : ?>
            <!-- Shown inside the photo editor while it is open. -->
            <div hidden><div id="gdc-avatar-targets" class="gdc-avatar-modal-targets">
                <p class="gdc-avatar-modal-targets-label"><?php esc_html_e( 'Also update on connected Web Apps:', 'gend-society' ); ?></p>
                <?php foreach ( $gdc_avatar_targets as $t ) : ?>
                <label class="gdc-avatar-target-row">
                    <input type="checkbox" class="gdc-avatar-target-cb" value="<?php echo esc_attr( $t['group_id'] ); ?>">
                    <span><?php echo esc_html( $t['name'] ); ?></span>
                </label>
                <?php endforeach; ?>
            </div></div>
            <?php endif; ?>
            <script>
            /* Profile photo + cover: the shared editor (assets/profile-media-editor.js). */
            (function () {
                var headerImg = document.getElementById('gdc-avatar-img');
                var coverUrl  = <?php echo wp_json_encode( $gdc_cover_custom ? $gdc_cover_custom : (string) $cover_url ); ?>;
                function bust(u) { return u + (u.indexOf('?') < 0 ? '?' : '&') + 'v=' + Date.now(); }
                function L(k) { return (window.gdcMediaEditorI18n || {})[k] || ''; }
                function bind(id, fn) {
                    var b = document.getElementById(id);
                    if (b) { b.addEventListener('click', function (e) { e.preventDefault(); if (window.gdcMediaEditor) { fn(); } }); }
                }
                bind('gdc-avatar-edit-btn', function () {
                    window.gdcMediaEditor.open({
                        kind: 'avatar', title: L('avatarTitle'), rec: L('avatarRec'),
                        current: headerImg ? headerImg.currentSrc || headerImg.src : '',
                        outW: 600, outH: 600, recW: 600, recH: 600, maxBytes: 5 * 1048576,
                        extra: document.getElementById('gdc-avatar-targets'),
                        // gs/v1/profile/avatar also pushes the photo to the ticked web apps.
                        save: function (out, q) {
                            var targets = Array.prototype.slice.call(document.querySelectorAll('.gdc-avatar-target-cb:checked')).map(function (cb) { return cb.value; });
                            return fetch(<?php echo wp_json_encode( esc_url_raw( rest_url( 'gs/v1/profile/avatar' ) ) ); ?>, {
                                method: 'POST', credentials: 'same-origin',
                                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?> },
                                body: JSON.stringify({ image_base64: out.toDataURL('image/jpeg', q), targets: targets })
                            }).then(function (res) { return res.json().then(function (d) { return { ok: res.ok, d: d }; }); })
                              .then(function (r) {
                                if (!r.ok || !r.d || r.d.ok === false) { throw new Error((r.d && r.d.message) || 'save_failed'); }
                                if (headerImg && r.d.avatar_url) { headerImg.src = r.d.avatar_url; }
                            });
                        }
                    });
                });
                bind('gdc-cover-edit-btn', function () {
                    window.gdcMediaEditor.open({
                        kind: 'cover', title: L('coverTitle'), rec: L('coverRec'), current: coverUrl,
                        outW: 1920, outH: 1080, recW: 1920, recH: 1080, maxBytes: 10 * 1048576,
                        // BuddyPress' own cover upload (members get 1920x1080, see member-settings-popup.php).
                        save: function (out, q) {
                            return new Promise(function (ok, no) {
                                out.toBlob(function (b) { b ? ok(b) : no(new Error('save_failed')); }, 'image/jpeg', q);
                            }).then(function (blob) {
                                var fd = new FormData();
                                fd.append('action', 'bp_cover_image_upload');
                                fd.append('bp_params[object]', 'user');
                                fd.append('bp_params[item_id]', <?php echo (int) $user_id; ?>);
                                fd.append('_wpnonce', <?php echo wp_json_encode( wp_create_nonce( 'bp-uploader' ) ); ?>);
                                fd.append('file', blob, 'cover.jpg');
                                return fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: fd, credentials: 'same-origin' });
                            }).then(function (r) { return r.json(); }).then(function (j) {
                                if (!j || !j.success || !j.data || !j.data.url) {
                                    throw new Error((j && j.data && (j.data.message || j.data.feedback)) || 'save_failed');
                                }
                                coverUrl = bust(j.data.url);
                                var st = document.getElementById('gdc-cover-style');
                                if (!st) { st = document.createElement('style'); st.id = 'gdc-cover-style'; document.head.appendChild(st); }
                                st.textContent = '.gdc-profile-uplink::before { background-image: url("' + coverUrl.replace(/["\\]/g, '') + '"); }';
                            });
                        }
                    });
                });
            })();
            </script>
            <style>
            .gdc-avatar-btn { position: relative; display: block; border: none; background: none; padding: 0; cursor: pointer; }
            .gdc-avatar-edit-overlay { position: absolute; right: 4px; bottom: 4px; width: 30px; height: 30px; border-radius: 50%; background: rgba(0,0,0,.65); border: 1px solid rgba(255,255,255,.35); color: #fff; display: flex; align-items: center; justify-content: center; opacity: 0; transition: opacity .15s ease; }
            .gdc-avatar-btn:hover .gdc-avatar-edit-overlay, .gdc-avatar-btn:focus-visible .gdc-avatar-edit-overlay { opacity: 1; }
            /* Settings gear — top-LEFT of the avatar on hover; opens the
               settings POPUP (the Settings nav tab is gone). */
            .gdc-avatar-settings-overlay { position: absolute; left: 4px; top: 4px; width: 30px; height: 30px; border-radius: 50%; background: rgba(0,0,0,.65); border: 1px solid rgba(255,255,255,.35); color: #fff; display: flex; align-items: center; justify-content: center; opacity: 0; transition: opacity .15s ease, transform .15s ease; cursor: pointer; }
            .gdc-avatar-btn:hover .gdc-avatar-settings-overlay,
            .gdc-avatar-settings-overlay:focus { opacity: 1; }
            .gdc-avatar-settings-overlay:hover { transform: rotate(30deg); background: rgba(182,8,201,.6); }
            /* Change cover photo: shows at the top of the header while it is hovered (always on touch screens). */
            .gdc-profile-uplink .gdc-cover-edit-btn { position: absolute; top: 18px; left: 50%; z-index: 5; transform: translate(-50%, -6px); display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; border-radius: 999px; border: 1px solid rgba(255,255,255,.3); background: rgba(8,11,17,.62); -webkit-backdrop-filter: blur(8px); backdrop-filter: blur(8px); color: #fff; font: 600 13px/1.2 'Inter', system-ui, sans-serif; letter-spacing: .01em; cursor: pointer; opacity: 0; pointer-events: none; transition: opacity .18s ease, transform .18s ease, background .15s ease, border-color .15s ease; }
            .gdc-profile-uplink:hover .gdc-cover-edit-btn, .gdc-profile-uplink .gdc-cover-edit-btn:focus-visible { opacity: 1; pointer-events: auto; transform: translate(-50%, 0); }
            .gdc-profile-uplink .gdc-cover-edit-btn:hover { background: rgba(182,8,201,.55); border-color: rgba(255,255,255,.5); }
            .gdc-profile-uplink .gdc-cover-edit-btn:focus-visible { outline: 2px solid #89C2E0; outline-offset: 2px; }
            @media (hover: none) { .gdc-profile-uplink .gdc-cover-edit-btn { opacity: 1; pointer-events: auto; transform: translate(-50%, 0); padding: 7px 12px; } }
            @media (prefers-reduced-motion: reduce) { .gdc-profile-uplink .gdc-cover-edit-btn { transition: none; } }
            .gdc-avatar-modal-targets-label { font-size: 12px; color: rgba(255,255,255,.66); margin: 0 0 6px; }
            .gdc-avatar-target-row { display: flex; align-items: center; gap: 8px; padding: 5px 0; font-size: 13px; color: #fff; cursor: pointer; }
            .gdc-avatar-modal-targets { max-height: 132px; overflow-y: auto; }
            </style>
            <?php endif; ?>

            <!-- ── 2. Metrics Port ────────────────────────────────────── -->
            <div class="gdc-metrics-port">

                <?php if ( $admin_group ) : ?>
                <!-- Most recent admin group with a linked app -->
                <div class="gdc-kbx gdc-stagger-3" style="--kbx-color: var(--gph-magenta)">
                    <div class="gdc-admin-group-row">
                        <?php if ( $admin_group_avatar ) : ?>
                        <img src="<?php echo esc_url( $admin_group_avatar ); ?>"
                             alt="<?php echo esc_attr( $admin_group->name ); ?>"
                             class="gdc-admin-group-avatar">
                        <?php endif; ?>
                        <div class="gdc-admin-group-info">
                            <a href="<?php echo esc_url( $admin_group_url ); ?>"
                               class="gdc-admin-group-name"><?php echo esc_html( $admin_group->name ); ?></a>
                            <span class="gdc-admin-group-role">Group Admin</span>
                        </div>
                        <?php // Button order: Hub → Details → View Site. ?>
                        <a href="<?php echo esc_url( $admin_group_url ); ?>"
                           class="gdc-action-btn gdc-hub-btn"
                           style="background:rgba(110,193,228,.16);color:#9ddcff;border:1px solid rgba(110,193,228,.4);">Hub</a>
                        <?php
                        // Details button — surfaced when the viewer is the
                        // group's creator (membership owner). Opens the
                        // existing /my-account/memberships/ detail popup
                        // INLINE on the profile page by fetching the
                        // gdc_membership_modal AJAX endpoint (which already
                        // renders the popup HTML for the memberships
                        // index page) and injecting it into a body-portaled
                        // overlay container.
                        $current_uid  = get_current_user_id();
                        $is_owner     = $current_uid && $admin_group && isset($admin_group->creator_id) && (int) $admin_group->creator_id === $current_uid;
                        $details_mid  = 0;
                        // 2026-11-24: this card's own web app (the group's site), not the customer's first membership.
                        if ($is_owner && function_exists('gdc_member_dashboard_membership_for_group')) {
                            $details_mid = gdc_member_dashboard_membership_for_group((int) $admin_group->id);
                        }
                        // The new dashboard popup, loaded in place (no frame of the whole My Account page, which was
                        // slow and then opened the legacy card on top).
                        $details_popup = ($details_mid && function_exists('gdc_member_dashboard_popup'))
                            ? gdc_member_dashboard_popup($details_mid, 'gdc-action-btn gdc-details-btn', __('Details', 'gend-society'), 'margin-left:8px;background:rgba(182,8,201,.2);color:#fff;border:1px solid rgba(224,107,255,.55);cursor:pointer;')
                            : '';
                        if ('' !== $details_popup) {
                            echo $details_popup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by gdc_member_dashboard_popup().
                            $details_mid = 0; // the legacy frame below is not needed
                        } elseif (!$details_mid && $is_owner && function_exists('wu_get_current_customer')) {
                            $cust = wu_get_current_customer();
                            if ($cust && method_exists($cust, 'get_memberships')) {
                                $mems = (array) $cust->get_memberships();
                                if (!empty($mems)) {
                                    $first_mem = reset($mems);
                                    if ($first_mem && method_exists($first_mem, 'get_id')) {
                                        $details_mid = (int) $first_mem->get_id();
                                    }
                                }
                            }
                        }
                        // Owner 2026-11-26: the legacy membership popup is retired; only the new dashboard popup above opens.
                        $details_mid = 0;
                        if ($details_mid) {
                            $details_nonce = wp_create_nonce('gdc_membership_modal');
                            $details_ajax  = admin_url('admin-ajax.php');
                            ?>
                            <button type="button"
                                    class="gdc-action-btn gdc-details-btn"
                                    data-gdc-open-details="1"
                                    data-membership-id="<?php echo esc_attr($details_mid); ?>"
                                    data-nonce="<?php echo esc_attr($details_nonce); ?>"
                                    data-ajax="<?php echo esc_attr($details_ajax); ?>"
                                    style="margin-left:8px;background:rgba(120,87,255,.18);color:#c4b5fd;border:1px solid rgba(167,139,250,.35);cursor:pointer;">Details</button>
                            <script>
                            (function(){
                              if (window.__gdcProfileDetailsBound) return;
                              window.__gdcProfileDetailsBound = true;

                              document.addEventListener('click', function(ev){
                                var btn = ev.target && ev.target.closest && ev.target.closest('[data-gdc-open-details="1"]');
                                if (!btn) return;
                                ev.preventDefault();
                                var mid = btn.getAttribute('data-membership-id') || '';
                                if (!mid) return;

                                var existing = document.getElementById('gdc-profile-details-overlay');
                                if (existing) { existing.remove(); }

                                // Iframe the /my-account/memberships/ page with a
                                // query arg that auto-opens the requested
                                // membership's detail modal. The same modal +
                                // tabs + buttons + checkout popup the user gets
                                // when visiting the page directly — no
                                // re-rendering, no re-implementing.
                                var memUrl = '<?php echo esc_js( wc_get_account_endpoint_url('memberships') ); ?>';
                                var sep = memUrl.indexOf('?') === -1 ? '?' : '&';
                                var iframeUrl = memUrl + sep + 'gdc_open_modal=' + encodeURIComponent(mid);

                                var overlay = document.createElement('div');
                                overlay.id = 'gdc-profile-details-overlay';
                                overlay.style.cssText = 'position:fixed;inset:0;z-index:2147483600;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(2,8,23,.85);backdrop-filter:blur(6px);';
                                overlay.addEventListener('click', function(e){ if (e.target === overlay) overlay.remove(); });

                                var dialog = document.createElement('div');
                                dialog.style.cssText = 'position:relative;width:min(1200px,100%);height:min(92vh,1000px);background:#0a1019;border-radius:20px;overflow:hidden;box-shadow:0 60px 160px rgba(0,0,0,.6),0 0 0 1px rgba(148,163,184,.2);display:flex;flex-direction:column;';

                                var closeBtn = document.createElement('button');
                                closeBtn.type = 'button';
                                closeBtn.textContent = '×';
                                closeBtn.style.cssText = 'position:absolute;top:14px;right:14px;background:rgba(15,23,42,.85);color:#f1f5f9;border:1px solid rgba(148,163,184,.3);width:34px;height:34px;border-radius:999px;cursor:pointer;font-size:20px;line-height:1;z-index:2;';
                                closeBtn.addEventListener('click', function(){ overlay.remove(); });
                                dialog.appendChild(closeBtn);

                                var iframe = document.createElement('iframe');
                                iframe.src = iframeUrl;
                                iframe.setAttribute('title', 'Membership details');
                                iframe.style.cssText = 'border:0;width:100%;flex:1;background:#0a1019;';
                                dialog.appendChild(iframe);

                                overlay.appendChild(dialog);
                                document.body.appendChild(overlay);
                              });
                            })();
                            </script>
                            <?php
                        }
                        ?>
                        <a href="<?php echo esc_url( $admin_group_app ); ?>"
                           class="gdc-action-btn gdc-view-site-btn"
                           style="margin-left:8px;"
                           target="_blank" rel="noopener">View Site</a>
                    </div>
                    <?php if ( $admin_group_gas ) : ?>
                    <div class="gdc-group-gas">
                        <div class="gdc-group-gas__stat gdc-group-gas__stat--owed">
                            <div class="gdc-group-gas__text">
                                <span class="gdc-group-gas__label">Gas Owed</span>
                                <span class="gdc-group-gas__value"><?php echo esc_html( $admin_group_gas['owed_label'] ); ?></span>
                                <span class="gdc-group-gas__sub"><?php echo esc_html( $admin_group_gas['owed_sub'] ); ?></span>
                            </div>
                            <?php if ( $admin_group_gas['can_pay'] ) : ?>
                            <button type="button" class="gdc-group-gas__btn"
                                    data-gdc-gas-pay="<?php echo (int) $admin_group->id; ?>">Pay Now</button>
                            <?php elseif ( $admin_group_gas['owed'] > 0 ) : ?>
                            <a href="<?php echo esc_url( $admin_group_gas['pay_url'] ); ?>"
                               class="gdc-group-gas__btn gdc-group-gas__btn--ghost">Details</a>
                            <?php else : ?>
                            <span class="gdc-group-gas__btn is-done">Paid Up</span>
                            <?php endif; ?>
                        </div>
                        <div class="gdc-group-gas__stat gdc-group-gas__stat--earned">
                            <div class="gdc-group-gas__text">
                                <span class="gdc-group-gas__label">Gas Station Earnings</span>
                                <span class="gdc-group-gas__value"><?php echo esc_html( $admin_group_gas['earned_label'] ); ?></span>
                                <span class="gdc-group-gas__sub"><?php echo esc_html( $admin_group_gas['devices_label'] ); ?></span>
                            </div>
                            <a href="<?php echo esc_url( $admin_group_gas['stations_url'] ); ?>"
                               class="gdc-group-gas__btn gdc-group-gas__btn--ghost">Devices</a>
                        </div>
                        <p class="gdc-group-gas__info">
                            <span>1 GAS = $1 CAD. One invoice on the 1st for the month before. A desktop or server you connect earns 70% of the gas for the jobs it runs.</span>
                            <a href="<?php echo esc_url( home_url( '/hosting/' ) ); ?>" target="_blank" rel="noopener">How gas is billed</a>
                            <a href="<?php echo esc_url( home_url( '/grow/blockchain/gas-station/' ) ); ?>" target="_blank" rel="noopener">Earn with a Gas Station</a>
                            <a href="<?php echo esc_url( home_url( '/grow/blockchain/managed-server-hosting/' ) ); ?>" target="_blank" rel="noopener">Run on your own server</a>
                        </p>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Balance grid -->
                <div class="gdc-balance-grid">
                    <?php foreach ( $balances as $b ) :
                        $b_topup = ( $is_own_profile && ! empty( $b['topup'] ) && ! empty( $topup_enabled[ $b['topup'] ] ) )
                            ? $b['topup'] : '';
                    ?>
                    <div class="gdc-kbx gdc-stagger-<?php echo (int) $b['stagger']; ?>"
                         style="--kbx-color: <?php echo esc_attr( $b['color'] ); ?>">
                        <div class="gdc-node-content">
                            <div class="gdc-node-label"><?php echo esc_html( $b['label'] ); if ( ! empty( $b['flag'] ) && class_exists( 'Gend_CP_Price_Oracle' ) ) echo Gend_CP_Price_Oracle::flag_html( $b['flag'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                            <div class="gdc-node-value" style="color: <?php echo esc_attr( $b['color'] ); ?>">
                                <?php echo esc_html( $b['value'] ); ?>
                            </div>
                            <?php if ( $b_topup ) : ?>
                            <button type="button"
                                    class="gdc-topup-btn gdc-topup-btn--<?php echo esc_attr( $b_topup ); ?>"
                                    data-gdc-topup="<?php echo esc_attr( $b_topup ); ?>"
                                    style="--gph-accent: <?php echo esc_attr( $b['color'] ); ?>;">
                                <span class="gdc-topup-btn__plus" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                </span>
                                <span class="gdc-topup-btn__label"><?php echo esc_html( $b['topup_label'] ?? 'Top Up' ); ?></span>
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

            </div><!-- .gdc-metrics-port -->

        </div><!-- .gdc-profile-hub -->

        <!-- ── 3. Nav Bar ────────────────────────────────────────────── -->
        <?php
        // Hide the in-page profile tab strip when:
        //   - viewer has no WP-admin (edit_posts) access
        //   - they're on their OWN profile
        //   - the social plugin is active (so the sidebar already mirrors these tabs)
        // Backend-access users always see the strip; non-backend users still see
        // it on OTHER members' profiles, where the sidebar is "their" menu.
        // Shown to every member on every profile, their own included (user decision 2026-10-15).
        $gs_hide_profile_nav = (bool) apply_filters( 'gend_society_hide_profile_nav', false );
        ?>
        <?php if ( ! $gs_hide_profile_nav ) : ?>
        <nav class="gdc-profile-nav" id="gdc-profile-nav" aria-label="Profile navigation">
            <div class="gdc-profile-nav-inner">
                <?php foreach ( $nav_items as $i => $item ) :
                    // Visitor tabs (ov-*) open an Overview sub-tab; Cover is the one showing when the Overview loads.
                    $gs_ov     = ( 0 === strpos( (string) $item->slug, 'ov-' ) ) ? substr( $item->slug, 3 ) : '';
                    $is_active = $gs_ov ? ( 'overview' === $current_component && 'cover' === $gs_ov ) : ( $current_component === $item->slug );
                    // 2026-12-15: an item can say itself whether it is open (gend.me's Sales and Contracts share the Apps page).
                    if ( isset( $item->active ) ) $is_active = (bool) $item->active;
                ?>
                <a href="<?php echo esc_url( $item->link ); ?>"<?php echo $gs_ov ? ' data-gs-ov="' . esc_attr( $gs_ov ) . '"' : ''; ?>
                   class="gdc-nav-item gdc-nav-item--<?php echo sanitize_html_class( $item->slug ); ?><?php echo $is_active ? ' gdc-nav-item--active' : ''; ?>"
                   style="--gdc-nav-i: <?php echo (int) $i; ?>">
                    <span class="gdc-nav-icon" aria-hidden="true"><?php echo gend_society_get_profile_nav_icon( $item->slug ); ?></span>
                    <span class="gdc-nav-text"><?php echo wp_kses( $item->name, [ 'span' => [ 'class' => true ] ] ); ?></span>
                </a>
                <?php endforeach; ?>
                <?php if ( $is_own_profile ) :
                    $gdc_notif_url   = ( function_exists( 'bp_is_active' ) && bp_is_active( 'notifications' ) && function_exists( 'bp_get_notifications_slug' ) )
                        ? add_query_arg( 'gdc_tab_only', '1', trailingslashit( bp_displayed_user_domain() . bp_get_notifications_slug() ) ) : '';
                    $gdc_notif_count = ( $gdc_notif_url && function_exists( 'bp_notifications_get_unread_notification_count' ) )
                        ? (int) bp_notifications_get_unread_notification_count( $user_id ) : 0;
                    $gdc_tool_i      = count( $nav_items );
                ?>
                <?php if ( $gdc_notif_url ) : ?>
                <button type="button" class="gdc-nav-item gdc-nav-tool gdc-nav-tool--notifications" id="gdc-nav-notifications"
                        data-popup-url="<?php echo esc_attr( $gdc_notif_url ); ?>" data-popup-title="<?php esc_attr_e( 'Notifications', 'gend-society' ); ?>"
                        title="<?php esc_attr_e( 'Notifications', 'gend-society' ); ?>" aria-label="<?php esc_attr_e( 'Notifications', 'gend-society' ); ?>"
                        style="--gdc-nav-i: <?php echo (int) $gdc_tool_i; ?>">
                    <span class="gdc-nav-icon" aria-hidden="true"><?php echo gend_society_get_profile_nav_icon( 'notifications' ); ?><span class="gdc-nav-badge" id="gdc-nav-notif-count" data-count="<?php echo (int) $gdc_notif_count; ?>" <?php echo $gdc_notif_count ? '' : 'hidden'; ?>><?php echo $gdc_notif_count > 99 ? '99+' : (int) $gdc_notif_count; ?></span></span>
                    <span class="gdc-nav-text"><?php esc_html_e( 'Alerts', 'gend-society' ); ?></span>
                </button>
                <?php endif; ?>
                <?php
                // Calendar (owner 2026-12-01): moved out of Apps' tab row to an icon between notifications and settings.
                $gdc_cal_url = function_exists( 'gend_society_calendar_profile_screen' )
                    ? add_query_arg( array( 'gdc_tab_only' => '1', 'gs_embed' => 'calendar' ), trailingslashit( bp_displayed_user_domain() ) . 'member-calendar/' ) : '';
                if ( $gdc_cal_url ) : ?>
                <button type="button" class="gdc-nav-item gdc-nav-tool gdc-nav-tool--calendar" id="gdc-nav-calendar"
                        data-popup-url="<?php echo esc_attr( $gdc_cal_url ); ?>" data-popup-title="<?php esc_attr_e( 'Calendar', 'gend-society' ); ?>"
                        title="<?php esc_attr_e( 'Calendar', 'gend-society' ); ?>" aria-label="<?php esc_attr_e( 'Calendar', 'gend-society' ); ?>"
                        style="--gdc-nav-i: <?php echo (int) $gdc_tool_i; ?>">
                    <span class="gdc-nav-icon" aria-hidden="true"><?php echo gend_society_get_profile_nav_icon( 'calendar' ); ?></span>
                    <span class="gdc-nav-text"><?php esc_html_e( 'Calendar', 'gend-society' ); ?></span>
                </button>
                <?php endif; ?>
                <?php if ( ! empty( $gdc_settings_popup_url ) ) : ?>
                <button type="button" class="gdc-nav-item gdc-nav-tool gdc-nav-tool--settings" id="gdc-nav-settings"
                        data-popup-url="<?php echo esc_attr( $gdc_settings_popup_url ); ?>" data-popup-title="<?php esc_attr_e( 'Profile settings', 'gend-society' ); ?>"
                        title="<?php esc_attr_e( 'Settings', 'gend-society' ); ?>" aria-label="<?php esc_attr_e( 'Settings', 'gend-society' ); ?>"
                        style="--gdc-nav-i: <?php echo (int) $gdc_tool_i + 1; ?>">
                    <span class="gdc-nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h0a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h0a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v0a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg></span>
                    <span class="gdc-nav-text"><?php esc_html_e( 'Settings', 'gend-society' ); ?></span>
                </button>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </nav>
        <?php endif; ?>

    </section>

    <?php if ( $is_own_profile ) : ?>
    <script>
    /* Settings + Notifications popups (nav tools) and the live notification counter. */
    (function () {
        if (window.gdcNavToolsBound) return;
        window.gdcNavToolsBound = true;
        var ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
        var nonce = <?php echo wp_json_encode( wp_create_nonce( 'gdc_notif_count' ) ); ?>;

        function setCount(n) {
            var b = document.getElementById('gdc-nav-notif-count');
            if (!b) return;
            n = parseInt(n, 10) || 0;
            b.dataset.count = n;
            b.textContent = n > 99 ? '99+' : n;
            b.hidden = n < 1;
        }
        function refreshCount() {
            if (document.hidden || !document.getElementById('gdc-nav-notif-count')) return;
            var fd = new FormData();
            fd.append('action', 'gend_society_notif_count');
            fd.append('nonce', nonce);
            fetch(ajax, { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (j) { if (j && j.success) setCount(j.data.count); })
                .catch(function () {});
        }
        setInterval(refreshCount, 60000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) refreshCount(); });

        function openPopup(btn) {
            var old = document.getElementById('gdc-profile-settings-overlay');
            if (old) old.remove();
            var overlay = document.createElement('div');
            overlay.id = 'gdc-profile-settings-overlay';
            overlay.className = 'gdc-popup-overlay';
            overlay.setAttribute('role', 'dialog');
            overlay.setAttribute('aria-modal', 'true');
            overlay.setAttribute('aria-label', btn.getAttribute('data-popup-title') || '');
            var dialog = document.createElement('div');
            dialog.className = 'gdc-popup-dialog';
            var bar = document.createElement('div');
            bar.className = 'gdc-popup-bar';
            var ttl = document.createElement('span');
            ttl.className = 'gdc-popup-title';
            ttl.textContent = btn.getAttribute('data-popup-title') || '';
            var close = document.createElement('button');
            close.type = 'button';
            close.className = 'gdc-popup-close';
            close.setAttribute('aria-label', 'Close');
            close.textContent = '×';
            var loader = document.createElement('div');
            loader.className = 'gdc-popup-loader';
            var frame = document.createElement('iframe');
            frame.setAttribute('title', btn.getAttribute('data-popup-title') || '');
            frame.className = 'gdc-popup-frame';
            frame.addEventListener('load', function () { if (!frame.getAttribute('src')) return; loader.classList.add('is-done'); frame.classList.add('is-ready'); });
            var changed = false;
            function onMsg(e) { if (e.origin === location.origin && e.data && e.data.gdcSettings === 'changed') changed = true; }
            window.addEventListener('message', onMsg);
            function shut() {
                overlay.classList.remove('is-open');
                document.body.style.overflow = '';
                document.removeEventListener('keydown', onKey);
                window.removeEventListener('message', onMsg);
                if (changed) { location.reload(); return; }
                setTimeout(function () { overlay.remove(); }, 200);
                refreshCount();
            }
            function onKey(e) { if (e.key === 'Escape') shut(); }
            close.addEventListener('click', shut);
            overlay.addEventListener('click', function (e) { if (e.target === overlay) shut(); });
            document.addEventListener('keydown', onKey);
            bar.appendChild(ttl);
            bar.appendChild(close);
            dialog.appendChild(bar);
            dialog.appendChild(loader);
            dialog.appendChild(frame);
            overlay.appendChild(dialog);
            document.body.appendChild(overlay);
            document.body.style.overflow = 'hidden';
            frame.src = btn.getAttribute('data-popup-url') || '';
            requestAnimationFrame(function () { overlay.classList.add('is-open'); close.focus(); });
        }
        document.addEventListener('click', function (e) {
            var btn = e.target.closest && e.target.closest('.gdc-nav-tool');
            if (btn) { e.preventDefault(); openPopup(btn); }
        });
        // #gs-settings (the top-right menu Settings link from other pages) opens the settings popup.
        function settingsFromHash() {
            if (location.hash !== '#gs-settings') return;
            var sb = document.getElementById('gdc-nav-settings');
            if (!sb) return;
            try { history.replaceState(null, '', location.pathname + location.search); } catch (err) {}
            openPopup(sb);
        }
        settingsFromHash();
        window.addEventListener('hashchange', settingsFromHash);
    })();
    </script>
    <?php endif; ?>

    <?php if ( $is_own_profile ) :
        $gdc_task_credit_rate = 50.0;
        if ( class_exists( 'ST_Contract_Settings' ) ) {
            $cs_rate              = ST_Contract_Settings::get();
            $gdc_task_credit_rate = (float) ( $cs_rate['credit_value'] ?? 50.0 );
        }
    ?>
    <!-- ── Top-Up popups ───────────────────────────────────────────────────
         Each header Top-Up button opens a futuristic popup to pick an amount,
         then navigates (GET) to gdc_handle_wallet_topup_purchase (template_
         redirect) which adds the right product to the cart and sends the buyer
         to the normal WooCommerce checkout (any configured store gateway).    -->
    <script id="gdc-topup">
    (function () {
        if ( window.__gdcTopupBound ) return;
        window.__gdcTopupBound = true;

        var CFG = <?php echo wp_json_encode( [
            'tasks'       => ! empty( $topup_enabled['tasks'] ),
            'ai'          => ! empty( $topup_enabled['ai'] ),
            'dgen'        => ! empty( $topup_enabled['dgen'] ),
            'store'       => ! empty( $topup_enabled['store'] ),
            'earn'        => ! empty( $topup_enabled['earn'] ),
            'earnUrl'     => ! empty( $topup_enabled['earn'] ) ? gend_wallet_affiliate_embed_url() : '',
            'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
            'gasNonce'    => wp_create_nonce( 'gend_society_gas_pay' ),
            'shopUrl'     => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ),
            'hasWalletCard' => (bool) ( $is_own_profile && shortcode_exists( 'gend_wallet' ) ),
            'sym'         => function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$',
            'taskBalance' => (float) $task_credits,
            'aiBalance'   => (float) $ai_tokens,
            'aiPackages'  => $ai_packages,
            'aiCustom'    => $ai_custom,
            'dgenBalance' => (float) $dgen_balance,
            'storeBalance'=> (float) $store_credits,
            'creditValue' => (float) $gdc_task_credit_rate,
            'retainerUrl' => ( $task_topup_pid && function_exists( 'get_permalink' ) ) ? ( get_permalink( $task_topup_pid ) ?: '' ) : '',
            'checkoutUrl' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/checkout/' ),
            'panelUrl'    => home_url( '/' ),
            'aiPageUrl'   => gend_society_header_panel_url( 'ai' ),
            'storeType'   => 'mycred_default',
            'spendPanel'  => shortcode_exists( 'gend_shop_spend' ),
            'nonce'       => wp_create_nonce( 'gdc_topup' ),
        ] ); ?>;

        // Point the iframe STRAIGHT at the checkout with the top-up params: the
        // template_redirect handler populates the cart on that same request and
        // lets the checkout render (one WP boot, no 302 round-trip).
        function buyUrlFor(kind, params) {
            var b = CFG.checkoutUrl;
            var u = b + (b.indexOf('?') === -1 ? '?' : '&') +
                'gdc_topup=' + encodeURIComponent(kind) + '&_n=' + encodeURIComponent(CFG.nonce) + '&gend_embed=1';
            for (var k in params) { if (params.hasOwnProperty(k)) u += '&' + k + '=' + encodeURIComponent(params[k]); }
            return u;
        }
        var ACCENT = { tasks: 'var(--gph-magenta)', ai: 'var(--gph-blue)', dgen: 'var(--gph-green)' };

        // Swap the popup for an embedded secure-checkout view (real WC checkout
        // with live payment methods, same-origin iframe).
        function goCheckout(kind, params) {
            var url = buyUrlFor(kind, params);
            var accent = ACCENT[kind] || 'var(--gph-blue)';
            var d = el('div', 'gdc-tp-dialog gdc-tp-dialog--checkout');
            d.style.setProperty('--gph-accent', accent);
            d.appendChild(el('div', 'gdc-tp-scan'));
            var close = el('button', 'gdc-tp-close', '&times;');
            close.type = 'button'; close.setAttribute('aria-label', 'Close');
            close.addEventListener('click', closeOverlay);
            d.appendChild(close);
            var bar = el('div', 'gdc-tp-cobar', '<span class="gdc-tp-cobar__dot"></span> Secure Checkout');
            d.appendChild(bar);
            var loading = el('div', 'gdc-tp-loading', '<div class="gdc-tp-spinner"></div><p class="gdc-tp-loadmsg">Preparing your secure checkout&hellip;</p>');
            d.appendChild(loading);
            // Cycle reassuring messages so the load feels active (the hub render
            // takes a few seconds).
            var msgs = ['Preparing your secure checkout…', 'Loading payment methods…', 'Encrypting your connection…', 'Almost ready…'];
            var mp = loading.querySelector('.gdc-tp-loadmsg'), mi = 0;
            var cyc = setInterval(function () { mi = (mi + 1) % msgs.length; if (mp) mp.textContent = msgs[mi]; }, 1400);
            var frame = el('iframe', 'gdc-tp-frame');
            frame.setAttribute('title', 'Secure checkout');
            frame.setAttribute('allow', 'payment *');
            frame.addEventListener('load', function () { clearInterval(cyc); loading.style.display = 'none'; frame.classList.add('is-loaded'); });
            frame.src = url;
            d.appendChild(frame);
            var fb = el('div', 'gdc-tp-foot', 'Trouble loading? <a href="' + url + '" target="_blank" rel="noopener">Open checkout in a new tab &rarr;</a>');
            d.appendChild(fb);
            mount(d, accent);
        }

        // ── Store Credits → Spend: a big cinematic popup that embeds /shop ──
        // Same-origin, so we reach into the iframe to (a) strip the site chrome
        // we don't want in the embed and (b) scroll-reveal each product.

        // Hide the top header (logo + hamburger) and the bottom-right chat bubble,
        // and the bottom-left profile orb — but KEEP the floating cart.
        function styleShopEmbed(frame) {
            var doc, win;
            try { win = frame.contentWindow; doc = frame.contentDocument || win.document; } catch (e) { return; }
            if (!doc || !doc.head) return;
            if (!doc.getElementById('gdc-shop-embed')) {
                var css = doc.createElement('style');
                css.id = 'gdc-shop-embed';
                css.textContent =
                    /* top header: gend.me logo (top-left) + hamburger (top-right) */
                    '#main-3d-header,.header-anchor-wrap{display:none!important;}' +
                    /* AI / chat widget bubble (bottom-right) */
                    'aipa-widget,leo-widget,[class*="leo-launcher"],[class*="chat-launcher"],' +
                    '[id*="chat-launcher"],[class*="cf-launcher"],[id*="cf-launcher"],' +
                    '[class*="chat-widget"],[id*="chat-widget"]{display:none!important;}' +
                    'html,body{margin-top:0!important;padding-top:0!important;}';
                doc.head.appendChild(css);
            }
            // The profile orb is a fixed/sticky launcher carrying a user avatar,
            // sitting by the cart. Hide it; never touch anything cart-related.
            function sweep() {
                var nodes;
                try { nodes = doc.querySelectorAll('body > *, body > * > *'); } catch (e) { return; }
                Array.prototype.forEach.call(nodes, function (n) {
                    var cs;
                    try { cs = win.getComputedStyle(n); } catch (e) { return; }
                    if (!cs || (cs.position !== 'fixed' && cs.position !== 'sticky')) return;
                    var key = (n.id || '') + ' ' + (n.className && n.className.toString ? n.className.toString() : '');
                    if (/cart/i.test(key)) return;                       // keep the cart
                    var img = n.querySelector && n.querySelector('img');
                    var isProfile = /profile|account|avatar|user-orb|gs-user/i.test(key) ||
                        (img && /avatar|gravatar|\/uploads\/avatars|user-photo|profile/i.test(img.getAttribute('src') || ''));
                    if (isProfile) n.style.setProperty('display', 'none', 'important');
                });
            }
            sweep(); setTimeout(sweep, 800); setTimeout(sweep, 2200);    // catch late mounts
        }

        // The shop is same-origin, so once it loads we reach into the iframe and
        // give every product a staggered scroll-reveal as it enters view.
        function injectShopReveal(frame) {
            var doc, win;
            try { win = frame.contentWindow; doc = frame.contentDocument || win.document; } catch (e) { return; }
            if (!doc || !doc.head) return;
            var st = doc.createElement('style');
            st.textContent =
                '.gdc-reveal{opacity:0;transform:translateY(34px) scale(0.985);' +
                'transition:opacity .7s cubic-bezier(.16,1,.3,1),transform .7s cubic-bezier(.16,1,.3,1);will-change:opacity,transform;}' +
                '.gdc-reveal.gdc-in{opacity:1;transform:none;}' +
                '@media (prefers-reduced-motion: reduce){.gdc-reveal{opacity:1!important;transform:none!important;transition:none!important;}}';
            doc.head.appendChild(st);
            var sel = 'ul.products li.product, li.product, .wc-block-grid__product, ' +
                      '.products .product, .wp-block-woocommerce-product-template li, .wc-block-product';
            var items = doc.querySelectorAll(sel);
            if (!items.length) return;
            var IO = win.IntersectionObserver || window.IntersectionObserver;
            if (!IO) { Array.prototype.forEach.call(items, function (it) { it.classList.add('gdc-reveal', 'gdc-in'); }); return; }
            var io = new IO(function (entries) {
                entries.forEach(function (en) {
                    if (!en.isIntersecting) return;
                    var idx = +(en.target.getAttribute('data-gdc-i') || 0);
                    en.target.style.transitionDelay = (Math.min(idx, 6) * 0.07) + 's';
                    en.target.classList.add('gdc-in');
                    io.unobserve(en.target);
                });
            }, { threshold: 0.06 });
            Array.prototype.forEach.call(items, function (it, i) {
                it.classList.add('gdc-reveal');
                it.setAttribute('data-gdc-i', i % 8);
                io.observe(it);
            });
        }

        function openShop() {
            var accent = 'var(--gph-red)';
            var d = el('div', 'gdc-tp-dialog gdc-tp-dialog--shop');
            d.style.setProperty('--gph-accent', accent);
            d.appendChild(el('div', 'gdc-tp-scan'));
            var close = el('button', 'gdc-tp-close', '&times;');
            close.type = 'button'; close.setAttribute('aria-label', 'Close');
            close.addEventListener('click', closeOverlay);
            d.appendChild(close);
            var bar = el('div', 'gdc-tp-cobar',
                '<span class="gdc-tp-cobar__dot"></span> Spend Store Credits &middot; ' +
                '<strong style="color:var(--gph-accent)">' + CFG.sym + fmt(CFG.storeBalance) + '</strong> available');
            d.appendChild(bar);
            var loading = el('div', 'gdc-tp-loading', '<div class="gdc-tp-spinner"></div><p class="gdc-tp-loadmsg">Opening the shop&hellip;</p>');
            d.appendChild(loading);
            var msgs = ['Opening the shop…', 'Loading the latest products…', 'Applying your store credit…', 'Almost ready…'];
            var mp = loading.querySelector('.gdc-tp-loadmsg'), mi = 0;
            var cyc = setInterval(function () { mi = (mi + 1) % msgs.length; if (mp) mp.textContent = msgs[mi]; }, 1400);
            var frame = el('iframe', 'gdc-tp-frame gdc-tp-frame--shop');
            frame.setAttribute('title', 'Shop');

            // Reveal as soon as the shop's DOM is PARSED — don't wait for the
            // full `load` (which blocks on every image + the chat widget bundle,
            // ~15-20s on a heavy WP page). Same-origin lets us watch readyState.
            var revealed = false, poll, hard;
            function reveal() {
                if (revealed) return; revealed = true;
                clearInterval(cyc); clearInterval(poll); clearTimeout(hard);
                loading.style.display = 'none';
                frame.classList.add('is-loaded');
                styleShopEmbed(frame);
                injectShopReveal(frame);
            }
            poll = setInterval(function () {
                var rs;
                try { rs = frame.contentDocument && frame.contentDocument.readyState; } catch (e) { rs = null; }
                if (rs === 'interactive' || rs === 'complete') reveal();
            }, 150);
            frame.addEventListener('load', reveal);           // fallback / cross-origin
            hard = setTimeout(reveal, 12000);                 // never hang the loader
            frame.src = CFG.shopUrl;
            d.appendChild(frame);
            var fb = el('div', 'gdc-tp-foot', 'Store credit applies at checkout &middot; <a href="' + CFG.shopUrl + '" target="_blank" rel="noopener">Open the shop in a new tab &rarr;</a>');
            d.appendChild(fb);
            mount(d, accent);
        }

        // ── Store Credits → Spend: the wallet's own Spend tab (search, category
        // chips, products these credits can pay for). The wallet only offers
        // Spend for a held balance; with none, the shop opens as before. ─
        function openSpend() {
            // 2026-11-15: the store page itself (balance, how credits are used, what to buy), mounted in the popup.
            if (CFG.spendPanel) {
                return openPage({
                    kind: 'store',
                    accent: 'var(--gph-red)',
                    bar: 'Spend Store Credits &middot; <strong style="color:var(--gph-accent)">' + CFG.sym + fmt(CFG.storeBalance) + '</strong> available',
                    loading: 'Opening the store&hellip;',
                    foot: 'Store credits come off your total at checkout &middot; <a href="' + CFG.shopUrl + '" target="_blank" rel="noopener">Open the store in a new tab &rarr;</a>'
                });
            }
            var GW = window.GendWallet;
            if (GW && typeof GW.openModal === 'function' && typeof GW.actions === 'function' && GW.actions(CFG.storeType).indexOf('spend') !== -1) {
                closeOverlay();
                document.dispatchEvent(new Event('gdc:release-tilt'));
                return GW.openModal(CFG.storeType, 'spend');
            }
            return openShop();
        }

        // Big iframe popup for Gas Pay Now (checkout).
        function openFramePopup(o) {
            var d = el('div', 'gdc-tp-dialog gdc-tp-dialog--shop');
            d.style.setProperty('--gph-accent', o.accent);
            d.appendChild(el('div', 'gdc-tp-scan'));
            var close = el('button', 'gdc-tp-close', '&times;');
            close.type = 'button'; close.setAttribute('aria-label', 'Close');
            close.addEventListener('click', closeOverlay);
            d.appendChild(close);
            d.appendChild(el('div', 'gdc-tp-cobar', '<span class="gdc-tp-cobar__dot"></span> ' + o.bar));
            var loading = el('div', 'gdc-tp-loading', '<div class="gdc-tp-spinner"></div><p class="gdc-tp-loadmsg">' + o.loading + '</p>');
            d.appendChild(loading);
            var frame = el('iframe', 'gdc-tp-frame gdc-tp-frame--shop');
            frame.setAttribute('title', o.title);
            var revealed = false, poll, hard;
            function reveal() {
                if (revealed) return; revealed = true;
                clearInterval(poll); clearTimeout(hard);
                loading.style.display = 'none';
                frame.classList.add('is-loaded');
                if (o.onReveal) o.onReveal(frame);
            }
            // Wait for the real page, not the iframe's initial about:blank.
            poll = setInterval(function () {
                var rs;
                try {
                    rs = frame.contentWindow.location.href !== 'about:blank' && frame.contentDocument.readyState;
                } catch (e) { rs = null; }
                if (rs === 'interactive' || rs === 'complete') reveal();
            }, 150);
            frame.addEventListener('load', function () {
                reveal();
                if (o.onReveal) o.onReveal(frame);   // re-run once everything has mounted
            });
            hard = setTimeout(reveal, 12000);
            frame.src = o.url;
            d.appendChild(frame);
            var fb = el('div', 'gdc-tp-foot', o.foot);
            d.appendChild(fb);
            mount(d, o.accent);
            return fb;
        }

        // ── Page popups (Earn / Retainers / AI Builder Tokens) ───────────
        // The page's own content is rendered by the hub (?gdc_hdr_panel=) and
        // mounted straight into a box with the styles/scripts it needs — no
        // iframe. Each page exists once per document: the header popups and the
        // wallet's Buy tab (window.gdcPagePanel) move the same node between them,
        // so its script runs once and its element ids never repeat.
        var PAGES = {};    // header dialog shell per kind
        var CONTENT = {};  // kind -> { node, ready: Promise }
        function panelUrl(kind) {
            var b = CFG.panelUrl;
            return b + (b.indexOf('?') === -1 ? '?' : '&') + 'gdc_hdr_panel=' + encodeURIComponent(kind) + '&_n=' + encodeURIComponent(CFG.nonce);
        }
        // Re-create a parsed <script> so the browser runs it (external ones in order).
        function runScript(n, replace) {
            return new Promise(function (res) {
                var s = document.createElement('script');
                Array.prototype.forEach.call(n.attributes, function (a) { s.setAttribute(a.name, a.value); });
                if (n.src) {
                    s.async = false;
                    s.onload = s.onerror = function () { res(); };
                } else {
                    s.text = n.textContent;
                }
                if (replace) n.parentNode.replaceChild(s, n); else document.body.appendChild(s);
                if (!n.src) res();
            });
        }
        // Add the tags in `markup` in order. Assets this page already has (same
        // id) are skipped; `always` runs every script (the page's own boot code).
        function addAssets(markup, always) {
            var t = document.createElement('template');
            t.innerHTML = markup || '';
            var nodes = Array.prototype.filter.call(t.content.childNodes, function (n) { return n.nodeType === 1; });
            return nodes.reduce(function (p, n) {
                return p.then(function () {
                    if (!always && n.id && document.getElementById(n.id)) return;
                    if (n.tagName === 'LINK' || n.tagName === 'STYLE') { document.head.appendChild(n); return; }
                    if (n.tagName === 'SCRIPT') return runScript(n, false);
                });
            }, Promise.resolve());
        }
        // Scripts inside the content itself (innerHTML never runs them).
        function runInline(box) {
            return Array.prototype.reduce.call(box.querySelectorAll('script'), function (p, n) {
                return p.then(function () { return runScript(n, true); });
            }, Promise.resolve());
        }
        function playMedia(box) {
            Array.prototype.forEach.call(box.querySelectorAll('video[autoplay]'), function (v) {
                try { var pr = v.play(); if (pr && pr.catch) pr.catch(function () {}); } catch (e) {}
            });
        }
        // Mount page `kind` into `box` (which must be in the document). Resolves
        // once its scripts ran; rejects with the reason it could not load.
        function mountPage(box, kind) {
            var c = CONTENT[kind];
            if (c) { box.appendChild(c.node); playMedia(c.node); return c.ready; }
            var node = el('div', 'gdc-page-content gdc-page-content--' + kind);
            box.appendChild(node);
            c = CONTENT[kind] = { node: node };
            // Its scripts look their markup up in the document: if the box was
            // closed before they ran, drop this copy and start again next time.
            function attached() { if (!node.isConnected) throw new Error('closed'); }
            c.ready = fetch(panelUrl(kind), { credentials: 'same-origin', cache: 'no-store' })
                .then(function (r) { return r.json().catch(function () { return null; }); })
                .then(function (res) {
                    if (!res || !res.success || !res.data) throw new Error((res && res.data && res.data.message) || 'Could not load this page.');
                    attached();
                    node.innerHTML = res.data.html || '';
                    return addAssets(res.data.assets, false)
                        .then(function () { attached(); return runInline(node); })
                        .then(function () { attached(); return addAssets(res.data.footer, true); })
                        .then(function () {
                            if (typeof window.aasInitDashboards === 'function') { try { window.aasInitDashboards(); } catch (e) {} }
                        });
                })
                .catch(function (err) {
                    if (CONTENT[kind] === c) delete CONTENT[kind];
                    if (node.parentNode) node.parentNode.removeChild(node);
                    throw err;
                });
            return c.ready;
        }
        window.gdcPagePanel = { mount: mountPage };

        function openPage(o) {
            var d = PAGES[o.kind];
            if (!d) {
                d = el('div', 'gdc-tp-dialog gdc-tp-dialog--page');
                d.style.setProperty('--gph-accent', o.accent);
                d.appendChild(el('div', 'gdc-tp-scan'));
                var close = el('button', 'gdc-tp-close', '&times;');
                close.type = 'button'; close.setAttribute('aria-label', 'Close');
                close.addEventListener('click', closeOverlay);
                d.appendChild(close);
                d.appendChild(el('div', 'gdc-tp-cobar', '<span class="gdc-tp-cobar__dot"></span> ' + o.bar));
                d.appendChild(el('div', 'gdc-tp-loading', '<div class="gdc-tp-spinner"></div><p class="gdc-tp-loadmsg"></p>'));
                d.appendChild(el('div', 'gdc-tp-pagebody gdc-tp-pagebody--' + o.kind));
                d.appendChild(el('div', 'gdc-tp-foot', o.foot));
                PAGES[o.kind] = d;
            }
            var body = d.querySelector('.gdc-tp-pagebody');
            var loading = d.querySelector('.gdc-tp-loading');
            mount(d, o.accent);
            var cached = CONTENT[o.kind];
            if (!(cached && cached.node.parentNode === body && body.classList.contains('is-loaded'))) {
                body.classList.remove('is-loaded');
                loading.style.display = '';
                loading.innerHTML = '<div class="gdc-tp-spinner"></div><p class="gdc-tp-loadmsg">' + o.loading + '</p>';
            }
            mountPage(body, o.kind).then(function () {
                loading.style.display = 'none';
                body.classList.add('is-loaded');
            }, function (err) {
                if (!d.isConnected || (err && err.message === 'closed')) return;
                var p = loading.querySelector('.gdc-tp-loadmsg');
                var sp = loading.querySelector('.gdc-tp-spinner');
                if (sp) sp.remove();
                if (p) p.textContent = (err && err.message) || 'Could not load this page.';
            });
            return d.querySelector('.gdc-tp-foot');
        }

        // ── DGEN Coins → Earn: the viewer's affiliate (commissions) dashboard ─
        function openEarn() {
            openPage({
                kind: 'earn',
                accent: 'var(--gph-green)',
                bar: 'Earn DGEN Coins &middot; your referral links, team and commissions',
                loading: 'Loading your affiliate dashboard&hellip;',
                foot: 'Commissions are paid out in DGEN &middot; <a href="' + CFG.earnUrl + '" target="_blank" rel="noopener">Open in a new tab &rarr;</a>'
            });
        }

        // ── Task Services → Retainers: the retainer plans product page, with
        // the one-off task-credit purchase kept one click away. ─
        function openRetainers() {
            if (!CFG.retainerUrl) return openTasks();
            var fb = openPage({
                kind: 'tasks',
                accent: 'var(--gph-magenta)',
                bar: 'Task Services Retainers &middot; <strong style="color:var(--gph-accent)">' + fmt(CFG.taskBalance) + '</strong> credits available',
                loading: 'Loading retainer plans&hellip;',
                foot: 'Need a one-off request? <a href="#" data-gdc-buy-credits="1">Buy individual Human-in-the-loop credits &rarr;</a>'
            });
            var a = fb && fb.querySelector('[data-gdc-buy-credits]');
            if (a && !a.__gdcBound) {
                a.__gdcBound = true;
                a.addEventListener('click', function (e) { e.preventDefault(); openTasks(); });
            }
        }

        // ── AI Builder Tokens → Top Up: the AI Builder Tokens page (the same
        // content as the wallet's Buy tab for this point type). ─
        function openAIPage() {
            openPage({
                kind: 'ai',
                accent: 'var(--gph-blue)',
                bar: 'AI Builder Tokens &middot; <strong style="color:var(--gph-accent)">' + fmt(CFG.aiBalance) + '</strong> tokens available',
                loading: 'Loading AI Builder Tokens&hellip;',
                foot: 'Tokens are credited as soon as payment completes &middot; <a href="' + CFG.aiPageUrl + '" target="_blank" rel="noopener">Open this page on its own &rarr;</a>'
            });
        }

        // ── Gas Owed → Pay Now: bill the balance now, pay it in a checkout popup ─
        function openGasPay(btn) {
            var label = btn.textContent;
            btn.disabled = true; btn.textContent = 'Preparing…';
            var body = new URLSearchParams({ action: 'gend_society_gas_pay_now', _ajax_nonce: CFG.gasNonce, group_id: btn.getAttribute('data-gdc-gas-pay') || '' });
            fetch(CFG.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    btn.disabled = false; btn.textContent = label;
                    if (!res || !res.success || !res.data || !res.data.pay_url) {
                        alert((res && res.data && res.data.message) || 'Could not prepare the payment. Try again.');
                        return;
                    }
                    var url = res.data.pay_url + (res.data.pay_url.indexOf('?') === -1 ? '?' : '&') + 'gend_embed=1';
                    openFramePopup({
                        accent: 'var(--gph-red)',
                        url: url,
                        title: 'Pay Compute Gas',
                        bar: 'Pay Compute Gas &middot; <strong style="color:var(--gph-accent)">' + CFG.sym + fmt(parseFloat(res.data.amount) || 0) + '</strong> CAD',
                        loading: 'Preparing your secure checkout&hellip;',
                        foot: 'Secure checkout &middot; <a href="' + res.data.pay_url + '" target="_blank" rel="noopener">Open checkout in a new tab &rarr;</a>'
                    });
                    // Refresh the balance once the popup closes.
                    window.__gdcTpOnClose = function () { location.reload(); };
                })
                .catch(function () {
                    btn.disabled = false; btn.textContent = label;
                    alert('Could not prepare the payment. Try again.');
                });
        }
        document.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('[data-gdc-gas-pay]');
            if (!b || b.disabled) return;
            e.preventDefault();
            openGasPay(b);
        });

        // ── Helpers ──────────────────────────────────────────────────────
        function el(tag, cls, html) {
            var n = document.createElement(tag);
            if (cls) n.className = cls;
            if (html != null) n.innerHTML = html;
            return n;
        }
        function fmt(n) {
            return (Math.round(n * 100) / 100).toLocaleString(undefined, { maximumFractionDigits: 2 });
        }
        function closeOverlay() {
            var o = document.getElementById('gdc-topup-overlay');
            // Return the (bound) wallet node to its hidden home so it survives the
            // overlay removal and stays wired for the next open.
            if (o) {
                var w = o.querySelector('.gend-wallet');
                var home = document.getElementById('gdc-wallet-home');
                if (w && home) home.appendChild(w);
                o.classList.add('is-closing');
                setTimeout(function(){ o.remove(); }, 220);
            }
            document.removeEventListener('keydown', onEsc);
            if (window.__gdcTpOnClose) { var cb = window.__gdcTpOnClose; window.__gdcTpOnClose = null; cb(); }
            // Release the body scroll-lock taken in mount().
            document.documentElement.classList.remove('gdc-tp-lock');
        }
        function onEsc(e) { if (e.key === 'Escape') closeOverlay(); }

        // Mounts a dialog node inside a fresh body-portaled overlay.
        function mount(dialog, accent) {
            closeOverlay();
            // Ease any header card that was mid-hover back to flat — otherwise the
            // overlay swallows its pointerout and it stays frozen/tilted (oversized)
            // behind the modal, bleeding through the glass and adding page scrollbars.
            document.dispatchEvent(new Event('gdc:release-tilt'));
            // Lock the page so the (tall) dialog scrolls itself, not the page.
            document.documentElement.classList.add('gdc-tp-lock');
            var overlay = el('div');
            overlay.id = 'gdc-topup-overlay';
            overlay.className = 'gdc-tp-overlay';
            if (accent) overlay.style.setProperty('--gph-accent', accent);
            overlay.addEventListener('click', function (e) { if (e.target === overlay) closeOverlay(); });
            overlay.appendChild(dialog);
            document.body.appendChild(overlay);
            // Force reflow so the entrance transition runs.
            void overlay.offsetWidth;
            overlay.classList.add('is-open');
            document.addEventListener('keydown', onEsc);
        }

        // Builds the shared dialog shell. `rows` is an array of HTMLElements that
        // animate in one after another ("builds itself").
        function dialog(accent, rows) {
            var d = el('div', 'gdc-tp-dialog');
            d.style.setProperty('--gph-accent', accent);
            var scan = el('div', 'gdc-tp-scan'); d.appendChild(scan);
            var close = el('button', 'gdc-tp-close', '&times;');
            close.type = 'button';
            close.setAttribute('aria-label', 'Close');
            close.addEventListener('click', closeOverlay);
            d.appendChild(close);
            rows.forEach(function (r, i) {
                r.classList.add('gdc-tp-row');
                r.style.setProperty('--i', i);
                d.appendChild(r);
            });
            return d;
        }

        // Amount selector shared by the AI + DGEN popups. Returns {node, get}.
        function amountField(picks, unit, onChange) {
            var wrap = el('div', 'gdc-tp-amount');
            var chips = el('div', 'gdc-tp-chips');
            var custom = el('input', 'gdc-tp-custom');
            custom.type = 'number'; custom.min = '1'; custom.step = '1';
            custom.placeholder = 'Custom amount';
            var state = { val: picks[1] || picks[0] || 50 };

            function select(v) {
                state.val = v;
                Array.prototype.forEach.call(chips.children, function (c) {
                    c.classList.toggle('is-active', parseFloat(c.dataset.v) === v);
                });
                if (parseFloat(custom.value) !== v) custom.value = '';
                onChange && onChange(state.val);
            }
            picks.forEach(function (v) {
                var c = el('button', 'gdc-tp-chip', fmt(v) + ' <small>' + unit + '</small>');
                c.type = 'button'; c.dataset.v = v;
                c.addEventListener('click', function () { select(v); });
                chips.appendChild(c);
            });
            custom.addEventListener('input', function () {
                var v = parseFloat(custom.value);
                if (!isNaN(v) && v > 0) {
                    state.val = v;
                    Array.prototype.forEach.call(chips.children, function (c) { c.classList.remove('is-active'); });
                    onChange && onChange(state.val);
                }
            });
            wrap.appendChild(chips);
            wrap.appendChild(custom);
            // default selection
            setTimeout(function () { select(state.val); }, 0);
            return { node: wrap, get: function () { return state.val; } };
        }

        function cta(label, accent, onClick) {
            var b = el('button', 'gdc-tp-cta', '<span>' + label + '</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>');
            b.type = 'button';
            b.addEventListener('click', onClick);
            return b;
        }

        // ── AI Builder Tokens ──────────────────────────────────────────────
        function openAI() {
            var head = el('div', 'gdc-tp-head',
                '<span class="gdc-tp-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2a4 4 0 0 1 4 4c1.5.5 3 1.8 3 4a4 4 0 0 1-1 2.6A4 4 0 0 1 16 22H8a4 4 0 0 1-2-7.4A4 4 0 0 1 5 12c0-2.2 1.5-3.5 3-4a4 4 0 0 1 4-4z"/><circle cx="9" cy="11" r="1" fill="currentColor"/><circle cx="15" cy="11" r="1" fill="currentColor"/></svg></span>' +
                '<div><h2>Top Up AI Builder Tokens</h2><p class="gdc-tp-tag">Fuel every build, edit, and generation with more tokens.</p></div>');
            var bal = el('div', 'gdc-tp-balance', 'Current balance &middot; <strong>' + fmt(CFG.aiBalance) + '</strong> tokens');
            var totalRow = el('div', 'gdc-tp-total', '');
            var foot = el('div', 'gdc-tp-foot', 'Secure checkout &middot; billed in CAD &middot; tokens credited instantly on payment.');
            var pkgs = CFG.aiPackages || [];
            if (pkgs.length) {
                // Packages + prices come from the Token Pricing page (AI Builder Tokens variations).
                var money = function (n) { return Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
                // CFG.sym is an HTML entity (&#36;); decode it for textContent.
                var symTxt = (function () { var x = document.createElement('textarea'); x.innerHTML = CFG.sym; return x.value; })();
                var pkgLabel = el('div', 'gdc-tp-label', 'Choose a package');
                var chips = el('div', 'gdc-tp-chips gdc-tp-chips--pkg');
                var chosen = null;
                var customAmt = null;
                var pick = function (p, chip) {
                    chosen = p;
                    if (customAmt) customAmt.value = '';
                    Array.prototype.forEach.call(chips.children, function (c) { c.classList.toggle('is-active', c === chip); });
                    totalRow.innerHTML = 'Total <strong>' + CFG.sym + money(p.price) + '</strong> <small>' +
                        CFG.sym + money(p.price / p.tokens * 1000) + ' / 1,000 tokens</small>';
                };
                pkgs.forEach(function (p, i) {
                    var c = el('button', 'gdc-tp-chip');
                    c.type = 'button';
                    var name = el('span', 'gdc-tp-pkg-name'); name.textContent = p.label;
                    var price = el('small'); price.textContent = 'tokens \u00b7 ' + symTxt + money(p.price);
                    c.appendChild(name);
                    c.appendChild(document.createTextNode(fmt(p.tokens) + ' '));
                    c.appendChild(price);
                    c.addEventListener('click', function () { pick(p, c); });
                    chips.appendChild(c);
                    if (i === 0) setTimeout(function () { pick(p, c); }, 0);
                });
                // Your own amount: priced at the individual token rate. The total here is for the buyer; the hub works it out.
                if (CFG.aiCustom) {
                    customAmt = el('input', 'gdc-tp-custom');
                    customAmt.type = 'number'; customAmt.min = String(CFG.aiCustom.min); customAmt.step = '1';
                    customAmt.placeholder = 'Or enter your own amount';
                    customAmt.setAttribute('aria-label', 'Amount to spend');
                    customAmt.addEventListener('input', function () {
                        var v = parseFloat(customAmt.value);
                        if (isNaN(v)) return;
                        Array.prototype.forEach.call(chips.children, function (c) { c.classList.remove('is-active'); });
                        if (v < CFG.aiCustom.min) {
                            chosen = null;
                            totalRow.innerHTML = 'Minimum <strong>' + CFG.sym + money(CFG.aiCustom.min) + '</strong>';
                            return;
                        }
                        chosen = { custom: v };
                        totalRow.innerHTML = 'Total <strong>' + CFG.sym + money(v) + '</strong> <small>' +
                            fmt(Math.round(v / CFG.aiCustom.price) * CFG.aiCustom.tokens) + ' tokens</small>';
                    });
                }
                var goPkg = cta('Continue to Secure Checkout', 'var(--gph-blue)', function () {
                    if (!chosen) return;
                    if (chosen.custom) goCheckout('ai', { pkg: CFG.aiCustom.id, amount: chosen.custom });
                    else goCheckout('ai', { pkg: chosen.id });
                });
                var aiRows = customAmt ? [head, bal, pkgLabel, chips, customAmt, totalRow, goPkg, foot] : [head, bal, pkgLabel, chips, totalRow, goPkg, foot];
                mount(dialog('var(--gph-blue)', aiRows), 'var(--gph-blue)');
                return;
            }
            var amtLabel = el('div', 'gdc-tp-label', 'How many tokens would you like?');
            function paint(v) { totalRow.innerHTML = 'Total <strong>' + CFG.sym + fmt(v) + '</strong> <small>' + CFG.sym + '1.00 / token</small>'; }
            var amt = amountField([500, 1000, 2500, 5000], 'tok', paint);
            var go = cta('Continue to Secure Checkout', 'var(--gph-blue)', function () {
                goCheckout('ai', { amount: Math.max(1, Math.round(amt.get())) });
            });
            mount(dialog('var(--gph-blue)', [head, bal, amtLabel, amt.node, totalRow, go, foot]), 'var(--gph-blue)');
        }

        // ── DGEN Balance — sales page ───────────────────────────────────────
        function openDGEN() {
            var head = el('div', 'gdc-tp-head',
                '<span class="gdc-tp-badge">&#127464;&#127462;</span>' +
                '<div><h2>Buy DGEN</h2><p class="gdc-tp-tag">Your in-network currency. <strong>1 DGEN = ' + CFG.sym + '1.00 CAD.</strong></p></div>');
            var bal = el('div', 'gdc-tp-balance', 'Current balance &middot; <strong>' + fmt(CFG.dgenBalance) + '</strong> DGEN');
            var benefits = el('div', 'gdc-tp-benefits',
                '<div class="gdc-tp-benefit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><line x1="5" y1="19" x2="19" y2="5"/></svg><span><strong>0% transaction fees</strong>Spend DGEN anywhere on the network, fee-free.</span></div>' +
                '<div class="gdc-tp-benefit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l5-5 4 4 8-9"/><polyline points="14 7 21 7 21 14"/></svg><span><strong>Earns Hold-Accelerator interest</strong>Held DGEN accrues yDGEN yield automatically.</span></div>' +
                '<div class="gdc-tp-benefit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="12" rx="2"/><path d="M7 8V6a5 5 0 0 1 10 0v2"/></svg><span><strong>Works across gend.me</strong>Use DGEN to pay for services, tasks and AI anywhere on the network.</span></div>');
            var amtLabel = el('div', 'gdc-tp-label', 'Buy as many DGEN as you like');
            var totalRow = el('div', 'gdc-tp-total', '');
            function paint(v) { totalRow.innerHTML = 'Total <strong>' + CFG.sym + fmt(v) + '</strong> <small>' + fmt(v) + ' DGEN</small>'; }
            var amt = amountField([50, 100, 250, 500, 1000], 'DGEN', paint);
            var go = cta('Continue to Secure Checkout', 'var(--gph-green)', function () {
                goCheckout('dgen', { amount: Math.max(1, Math.round(amt.get())) });
            });
            var foot = el('div', 'gdc-tp-foot', 'Pay with card, crypto, or any store gateway &middot; DGEN credited on payment.');
            var rows = [];
            // The live wallet card (balance + Exchange/Transfer/Withdraw/Spend/
            // History, fully functional) sits at the very top with its own
            // staggered entrance. We relocate the page's bound .gend-wallet node
            // into this placeholder so its action buttons keep working.
            var walletSlot = null;
            if (CFG.hasWalletCard) { walletSlot = el('div', 'gdc-tp-walletcard'); rows.push(walletSlot); }
            rows.push(head, bal, benefits, amtLabel, amt.node, totalRow, go, foot);
            var dlg = dialog('var(--gph-green)', rows);
            if (CFG.hasWalletCard) dlg.classList.add('gdc-tp-dialog--wallet');
            mount(dlg, 'var(--gph-green)');
            // Move the bound wallet into the popup (after it is in the DOM).
            if (walletSlot) {
                var home = document.getElementById('gdc-wallet-home');
                var w = home && home.querySelector('.gend-wallet');
                if (w) { walletSlot.appendChild(w); }
            }
        }

        // ── Task Credits — pick how many credits to buy (or upgrade retainer) ─
        function openTasks() {
            var rate = CFG.creditValue || 50;
            var head = el('div', 'gdc-tp-head',
                '<span class="gdc-tp-badge"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3 8-8"/><path d="M21 12v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h11"/></svg></span>' +
                '<div><h2>Top Up Human-in-the-loop Credits</h2><p class="gdc-tp-tag">On-demand dev support — 1 credit covers one request (CSS / code / feature, up to 30 min).</p></div>');
            var bal = el('div', 'gdc-tp-balance', 'Current balance &middot; <strong>' + fmt(CFG.taskBalance) + '</strong> credits');
            var amtLabel = el('div', 'gdc-tp-label', 'How many Human-in-the-loop credits would you like?');
            var totalRow = el('div', 'gdc-tp-total', '');
            function paint(v) { totalRow.innerHTML = 'Total <strong>' + CFG.sym + fmt(v * rate) + '</strong> <small>' + fmt(v) + ' &times; ' + CFG.sym + fmt(rate) + '</small>'; }
            var amt = amountField([1, 5, 10, 25], 'credits', paint);
            var go = cta('Continue to Secure Checkout', 'var(--gph-magenta)', function () {
                goCheckout('tasks', { qty: Math.max(1, Math.round(amt.get())) });
            });
            var rows = [head, bal, amtLabel, amt.node, totalRow, go];
            if (CFG.retainerUrl) {
                var alt = el('div', 'gdc-tp-alt', 'Prefer a monthly plan? <a href="' + CFG.retainerUrl + '">Upgrade your retainer &rarr;</a>');
                rows.push(alt);
            }
            rows.push(el('div', 'gdc-tp-foot', 'Secure checkout &middot; credits added to your wallet on payment.'));
            mount(dialog('var(--gph-magenta)', rows), 'var(--gph-magenta)');
        }

        // ── Delegate clicks from the header buttons ─────────────────────────
        document.addEventListener('click', function (e) {
            var btn = e.target.closest && e.target.closest('[data-gdc-topup]');
            if (!btn) return;
            e.preventDefault();
            var kind = btn.getAttribute('data-gdc-topup');
            if (kind === 'earn' && CFG.earn) return openEarn();
            if (kind === 'tasks' && CFG.tasks) return openRetainers();
            if (kind === 'ai' && CFG.ai) return CFG.aiPageUrl ? openAIPage() : openAI();
            if (kind === 'dgen' && CFG.dgen) return openDGEN();
            if (kind === 'store' && CFG.store) return openSpend();
        });

        // The embedded wallet card's action buttons (Exchange/Transfer/Withdraw/
        // Spend/History) → open the wallet modal directly via the reward-programs
        // exposed API. Robust regardless of whether the relocated jQuery binding
        // survived the move into the popup. Capture-phase + stopPropagation so it
        // fires exactly once even if the wallet's own handler also moved in.
        document.addEventListener('click', function (e) {
            var b = e.target.closest && e.target.closest('.gdc-tp-walletcard [data-modal-action]');
            if (!b) return;
            e.preventDefault();
            e.stopPropagation();
            if (window.GendWallet && typeof window.GendWallet.openModal === 'function') {
                window.GendWallet.openModal(
                    b.getAttribute('data-point-type') || 'transact',
                    b.getAttribute('data-modal-action') || 'overview'
                );
            }
        }, true);
    }());
    </script>
    <?php endif; ?>

    <!-- ── Sub-nav icon injector ───────────────────────────────────────────
         BP's sub-navs (Friendships/Requests, Inbox/Sent/Compose, General/
         Notifications/Account, etc.) are rendered by core templates, so we
         enhance them client-side: detect each <li>, derive its slug from the
         BP-generated id (`{component}-{slug}-li`), and prepend a futuristic
         icon chip that matches the primary-nav styling. Re-runs after BP's
         AJAX tab switches so newly-rendered sub-navs get treated too. ── -->
    <script id="gdc-subnav-icons">
    (function () {
        if ( window.__gdcSubnavBound ) return;
        window.__gdcSubnavBound = true;

        var ICONS = {
            // Friends / Connections
            'my-friends':         '<circle cx="9" cy="10" r="3"/><circle cx="17" cy="12" r="2.5"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M14 19a5 5 0 0 1 8 0"/>',
            'friendships':        '<circle cx="9" cy="10" r="3"/><circle cx="17" cy="12" r="2.5"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M14 19a5 5 0 0 1 8 0"/>',
            'requests':           '<circle cx="9" cy="8" r="3.5"/><path d="M3 20a6 6 0 0 1 12 0"/><line x1="18" y1="7" x2="18" y2="13"/><line x1="15" y1="10" x2="21" y2="10"/>',
            'invitations':        '<circle cx="9" cy="8" r="3.5"/><path d="M3 20a6 6 0 0 1 12 0"/><line x1="18" y1="7" x2="18" y2="13"/><line x1="15" y1="10" x2="21" y2="10"/>',
            'visitors':           '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',

            // Messages
            'inbox':              '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5 4h14l3 8v7a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-7z"/>',
            'sentbox':            '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
            'sent':               '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
            'compose':            '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4z"/>',
            'notices':            '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.5 21a2 2 0 0 1-3 0"/>',
            'starred':            '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',

            // Activity
            'just-me':            '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'personal':           '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'mentions':           '<circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8"/>',
            'favorites':          '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
            'favourites':         '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
            'groups':             '<path d="M12 2 3 7v10l9 5 9-5V7z"/><path d="M3 7l9 5 9-5"/><path d="M12 12v10"/>',

            // Groups (My Groups subnav)
            'my-groups':          '<path d="M12 2 3 7v10l9 5 9-5V7z"/><path d="M3 7l9 5 9-5"/><path d="M12 12v10"/>',
            'invites':            '<rect x="2" y="5" width="20" height="14" rx="2"/><polyline points="22 7 12 13 2 7"/>',
            'pending':            '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>',

            // Profile
            'public':             '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'edit':               '<path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4z"/>',
            'change-avatar':      '<circle cx="12" cy="13" r="4"/><path d="M5 8h2l1.5-3h7L17 8h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-9a2 2 0 0 1 2-2z"/>',
            'change-cover-image': '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',
            'change-cover':       '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>',

            // Settings
            'general':            '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
            'notifications':      '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.5 21a2 2 0 0 1-3 0"/>',
            'capabilities':       '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
            'delete-account':     '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-2 14a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/>',
            'export':             '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
            'data':               '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v6c0 1.7 4 3 9 3s9-1.3 9-3V5"/><path d="M3 11v6c0 1.7 4 3 9 3s9-1.3 9-3v-6"/>',

            // Visitors plugin subnav (Recent / Analytics / History)
            'recent':             '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>',
            'analytics':          '<polyline points="3 17 9 11 13 15 21 7"/><polyline points="14 7 21 7 21 14"/>',
            'history':            '<path d="M3 12a9 9 0 1 0 3-6.7"/><polyline points="3 4 3 9 8 9"/><polyline points="12 7 12 12 15 14"/>',

            // Wallet subnavs (myCred / store credits / history)
            'transactions':       '<polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
            'transfer':           '<polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
            'orders':             '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/>',
            'downloads':          '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',

            // Forum (bbPress)
            'topics':             '<path d="M21 12a4 4 0 0 1-4 4H9l-4 3V8a4 4 0 0 1 4-4h8a4 4 0 0 1 4 4z"/>',
            'replies':            '<polyline points="9 17 4 12 9 7"/><path d="M20 18v-2a4 4 0 0 0-4-4H4"/>',
            'subscriptions':      '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/>',
            'engagements':        '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>',
        };

        function makeIcon(slug) {
            var body = ICONS[slug] || '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3"/>';
            return '<span class="gdc-subnav-icon" aria-hidden="true">' +
                '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">' +
                body + '</svg></span>';
        }

        // Extract canonical slug from a BP subnav <li>.
        // BP ids follow `{component}-{slug}-li` (sometimes
        // `{component}-{slug}-personal-li`). Falls back to the last
        // non-empty URL segment.
        function slugFromLi(li) {
            var id = li.id || '';
            // Strip trailing -li
            var s = id.replace(/-li$/, '');
            // Strip leading component prefix — split at first dash
            var dash = s.indexOf('-');
            if (dash > 0) s = s.substring(dash + 1);
            // Some BP nav ids end with `-personal` — drop it
            s = s.replace(/-personal$/, '');
            if (s) return s;

            var a = li.querySelector('a');
            if (!a) return '';
            var href = (a.getAttribute('href') || '').replace(/[\?#].*$/, '').replace(/\/+$/,'');
            var parts = href.split('/');
            return parts[parts.length - 1] || '';
        }

        function inject(scope) {
            scope = scope || document;
            // Target every BP subnav container we know about
            var selectors = [
                '#subnav.item-list-tabs li',
                '.item-body nav.bp-navs li',
                '.item-body .bp-navs li',
                '.youzify-tabs-nav li',
                'div.item-list-tabs.no-ajax li'
            ];
            var lis = scope.querySelectorAll(selectors.join(','));

            // Stagger index per subnav container, not per page
            var counters = new WeakMap();
            lis.forEach(function (li) {
                // Skip the main profile nav (already iconified server-side)
                if (li.closest('.gdc-profile-nav')) return;
                var a = li.querySelector('a');
                if (!a) return;
                if (a.querySelector('.gdc-subnav-icon')) return;

                var slug = slugFromLi(li);
                a.insertAdjacentHTML('afterbegin', makeIcon(slug));

                // Stagger relative to parent UL so each subnav animates fresh
                var parent = li.parentElement || li;
                var i = counters.get(parent) || 0;
                li.style.setProperty('--gdc-subnav-i', i);
                counters.set(parent, i + 1);
            });
        }

        function run() { inject(document); }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', run);
        } else {
            run();
        }

        // BP swaps subnav contents over AJAX; re-inject after a short beat
        document.addEventListener('click', function (e) {
            if (e.target.closest('#subnav a, .item-body .bp-navs a, .youzify-tabs-nav a')) {
                setTimeout(run, 250);
                setTimeout(run, 800);
            }
        });

        // Observe DOM mutations inside the BP item body (covers
        // ajax-replaced content where the click may originate elsewhere).
        var body = document.querySelector('#item-body, .youzify-page-main-content');
        if (body && window.MutationObserver) {
            var mo = new MutationObserver(function () { run(); });
            mo.observe(body, { childList: true, subtree: true });
        }
    }());
    </script>
    <!-- ── Mobile subnav → land on the content, not the header ──────────
         The Connections subnav tabs (Friendships / Requests / Visitors)
         are `no-ajax` full page loads, so selecting one reloads the page
         at the very top — the visitor then has to scroll past the whole
         header again. On phones we flag the click in sessionStorage and,
         on the destination page, jump straight to the top of the content
         (the subnav pills), so the selected tab and its list are what you
         land on. Two passes (60ms + 500ms) absorb late layout shifts. -->
    <script id="gdc-subnav-scroll">
    (function () {
        if (window.__gdcSubnavScrollBound) return;
        window.__gdcSubnavScrollBound = true;

        var mq  = window.matchMedia && window.matchMedia('(max-width: 720px)');
        var KEY = 'gdcSubnavScroll';

        document.addEventListener('click', function (e) {
            if (!mq || !mq.matches) return;
            var a = e.target.closest('#subnav.item-list-tabs a');
            if (!a) return;
            try { sessionStorage.setItem(KEY, '1'); } catch (err) { /* private mode */ }
        }, true);

        function land() {
            var target = document.getElementById('subnav') ||
                         document.getElementById('buddypress');
            if (!target) return;
            var y = target.getBoundingClientRect().top + window.pageYOffset - 12;
            window.scrollTo(0, Math.max(0, y));
        }
        function maybeLand() {
            var flagged = null;
            try {
                flagged = sessionStorage.getItem(KEY);
                sessionStorage.removeItem(KEY);
            } catch (err) { /* private mode */ }
            if (!flagged || !mq || !mq.matches) return;
            setTimeout(land, 60);
            setTimeout(land, 500);
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', maybeLand);
        } else {
            maybeLand();
        }
    }());
    </script>
    <!-- ── Mobile SPA navigation (PJAX) ─────────────────────────────────
         On phones, tapping a profile menu chip (or a content sub-tab that
         is a real link) fetches the destination page in the background and
         swaps ONLY the content column (main.youzify-page-main-content),
         leaving the header untouched — no full reload, no header entrance
         replay — then smooth-scrolls to the top of the new content.
         New stylesheets/styles/scripts the destination page needs are
         diffed in (by URL for external, content-hash for inline) and the
         destination page's own scripts run in document order. Any failure
         at any step falls back to a normal full navigation. -->
    <script id="gdc-nav-pjax">
    (function () {
        if (window.__gdcNavPjax) return;
        window.__gdcNavPjax = true;

        var mq = window.matchMedia && window.matchMedia('(max-width: 720px)');
        var CONTENT_SEL = 'main.youzify-page-main-content, .youzify-page-main-content';
        var busy = false;
        var didPjax = false;
        // Desktop too (2026-10-17): every width swaps only the content. A tab already shown in this page's lifetime
        // is a normal load instead (plugins that init on page load only — e.g. the PM board — would come back empty).
        var visited = {};
        visited[location.pathname] = 1;
        var serverBodyClasses = (document.body.className || '').split(/\s+/).filter(Boolean);
        var LAND_KEY = 'gdcNavLand';

        // Put the profile menu at the top of the screen (just under the fixed site header).
        function headerOffset() {
            var h = document.querySelector('#main-3d-header, .header-anchor-wrap, header.site-header');
            if (!h) return 0;
            var cs = getComputedStyle(h), r = h.getBoundingClientRect();
            return (cs.position === 'fixed' || cs.position === 'sticky') && r.bottom > 0 && r.bottom < 220 ? r.bottom : 0;
        }
        function navTop() {
            var nav = document.getElementById('gdc-profile-nav');
            if (!nav) return null;
            return Math.max(0, nav.getBoundingClientRect().top + window.pageYOffset - headerOffset() - 6);
        }
        // A full load that came from a menu click lands on the menu, not on the profile header.
        (function landAfterLoad() {
            var flagged = null;
            try { flagged = sessionStorage.getItem(LAND_KEY); sessionStorage.removeItem(LAND_KEY); } catch (err) {}
            if (!flagged) return;
            try { if ('scrollRestoration' in history) history.scrollRestoration = 'manual'; } catch (err) {}
            function go() { var y = navTop(); if (y !== null) window.scrollTo(0, y); }
            go();
            document.addEventListener('DOMContentLoaded', go);
            window.addEventListener('load', function () { go(); setTimeout(go, 400); });
        }());

        // ── In-memory page cache: bouncing between menu items is instant.
        // Entries refresh in the background after a cache-hit swap.
        var CACHE_TTL = 5 * 60 * 1000;
        var CACHE_MAX = 8;
        var cache = {};
        var cacheKeys = [];
        function cachePut(href, text) {
            if (!cache[href]) {
                cacheKeys.push(href);
                if (cacheKeys.length > CACHE_MAX) { delete cache[cacheKeys.shift()]; }
            }
            cache[href] = { text: text, ts: Date.now() };
        }

        function hashStr(str) {
            var h = 0, i;
            for (i = 0; i < str.length; i++) { h = ((h << 5) - h + str.charCodeAt(i)) | 0; }
            return 'h' + h;
        }

        // ── Loading feedback: slim top progress bar + a centred pill so a
        // tap visibly does something the instant it lands.
        var progBar = null, progPill = null;
        function progress(on) {
            if (!progBar) {
                progBar = document.createElement('div');
                progBar.id = 'gdc-pjax-progress';
                document.body.appendChild(progBar);
                progPill = document.createElement('div');
                progPill.id = 'gdc-pjax-spinner';
                progPill.innerHTML = '<span class="dot" aria-hidden="true"></span><span>Loading</span>';
                document.body.appendChild(progPill);
            }
            progBar.classList.toggle('is-on', !!on);
            progPill.classList.toggle('is-on', !!on);
        }

        function linkFrom(e) {
            var a = e.target.closest && e.target.closest('a.gdc-nav-item, #subnav.item-list-tabs a, a.gs-tab-link');
            if (!a || !a.href) return null;
            if (a.target && a.target !== '_self') return null;
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return null;
            var url;
            try { url = new URL(a.href, location.href); } catch (err) { return null; }
            if (url.origin !== location.origin) return null;
            if (url.pathname.indexOf('/members/') !== 0) return null;
            return url;
        }

        function markActive(url) {
            // 2026-12-15: items that share a page (gend.me's Sales and Contracts open on the Apps page) differ by ?gsv=.
            var gsv = url.searchParams.get('gsv') || '';
            document.querySelectorAll('.gdc-nav-item:not(.gdc-nav-tool)').forEach(function (it) {
                var on = false;
                try {
                    var u = new URL(it.href, location.href), p = u.pathname;
                    on = p.length > 1 && url.pathname.indexOf(p) === 0 && (u.searchParams.get('gsv') || '') === gsv;
                } catch (err) { /* leave off */ }
                it.classList.toggle('gdc-nav-item--active', on);
            });
        }

        // Execute an ordered list of scripts. External src entries block the
        // chain until loaded (preserves lib → init order); inline entries
        // with a target node are recreated IN PLACE inside the swapped
        // content (so they re-bind fresh DOM on every visit), others append
        // to <head>.
        function runScripts(list, done) {
            var i = 0;
            (function next() {
                if (i >= list.length) { done(); return; }
                var item = list[i++];
                var s = document.createElement('script');
                if (item.type) s.type = item.type;
                if (item.src) {
                    s.src = item.src;
                    s.onload = next;
                    s.onerror = next;
                    document.head.appendChild(s);
                    return;
                }
                s.textContent = item.text;
                try {   // one broken inline script must not stop the rest of the page's scripts
                    if (item.node && item.node.parentNode) {
                        item.node.parentNode.replaceChild(s, item.node);
                    } else {
                        document.head.appendChild(s);
                    }
                } catch (err) { if (window.console) console.warn('[gdc-nav-pjax] script failed', err); }
                next();
            })();
        }

        function doSwap(html, url, push) {
            var content = document.querySelector(CONTENT_SEL);
            if (!content) { location.assign(url.href); return; }
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var fresh = doc.querySelector(CONTENT_SEL);
            if (!fresh) { location.assign(url.href); return; }

            var seenSrc = {};
            document.querySelectorAll('script[src]').forEach(function (s) { seenSrc[s.src] = 1; });
            var haveCss = {};
            document.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (l) { haveCss[l.href] = 1; });
            var haveStyle = {};
            document.querySelectorAll('style').forEach(function (st) { haveStyle[hashStr(st.textContent || '')] = 1; });

            // 1. Stylesheets + style blocks the destination page adds.
            doc.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (l) {
                if (haveCss[l.href]) return;
                var n = document.createElement('link');
                n.rel = 'stylesheet';
                n.href = l.href;
                document.head.appendChild(n);
            });
            doc.querySelectorAll('style').forEach(function (st) {
                var k = hashStr(st.textContent || '');
                if (haveStyle[k]) return;
                haveStyle[k] = 1;
                var n = document.createElement('style');
                n.textContent = st.textContent;
                document.head.appendChild(n);
            });

            // 2. Swap the content column (embedded <script> clones stay inert
            //    until step 3 recreates them).
            var imported = document.importNode(fresh, true);
            content.parentNode.replaceChild(imported, content);
            var importedScripts = imported.querySelectorAll('script');

            // 3. Build the ordered script list from the fetched page:
            //    external src — once per session (dedupe); inline — EVERY
            //    visit (they bind the freshly swapped DOM; house scripts are
            //    guarded so re-runs are safe). Content-internal inline
            //    scripts execute in place inside the new content.
            var list = [];
            var contentIdx = 0;
            doc.querySelectorAll('script').forEach(function (s) {
                var inContent = fresh.contains(s);
                var target = null;
                if (inContent) { target = importedScripts[contentIdx] || null; contentIdx++; }
                // Data blocks (JSON, ld+json, importmap, templates) are not code: the swapped DOM already carries them.
                var type = (s.getAttribute('type') || '').toLowerCase().trim();
                if (type && type !== 'module' && !/(java|ecma)script/.test(type)) return;
                if (s.src) {
                    if (seenSrc[s.src]) return;
                    seenSrc[s.src] = 1;
                    list.push({ src: s.src, type: type === 'module' ? 'module' : '' });
                    return;
                }
                var text = s.textContent || '';
                if (!text) return;
                list.push({ text: text, node: target, type: type === 'module' ? 'module' : '' });
            });

            document.title = doc.title || document.title;
            // Server body classes (component / action) — CSS on several tabs is scoped by them.
            var freshBody = (doc.body && doc.body.className || '').split(/\s+/).filter(Boolean);
            serverBodyClasses.forEach(function (c) { if (freshBody.indexOf(c) === -1) document.body.classList.remove(c); });
            freshBody.forEach(function (c) { document.body.classList.add(c); });
            serverBodyClasses = freshBody;
            visited[url.pathname] = 1;
            markActive(url);
            didPjax = true;
            if (push) { history.pushState({ gdcPjax: 1 }, '', url.href); }

            runScripts(list, function () {
                busy = false;
                progress(false);
                // Re-arm stateful widgets that only bind on document.ready
                // (e.g. the wallet point-type popups). Each init is idempotent.
                try {
                    if (window.GendWallet && typeof window.GendWallet.init === 'function') {
                        window.GendWallet.init();
                    }
                } catch (err) { /* widget absent — fine */ }
                try { document.dispatchEvent(new CustomEvent('gdc:pjax-load', { detail: { url: url.href } })); } catch (err) {}
                // Land with the profile menu at the top of the screen — never back on the profile header.
                // Re-assert once after late scripts.
                function landAt() {
                    var y = navTop();
                    return y === null ? imported.getBoundingClientRect().top + window.pageYOffset - 10 : y;
                }
                window.scrollTo({ top: Math.max(0, landAt()), behavior: 'smooth' });
                window.setTimeout(function () {
                    var y = Math.max(0, landAt());
                    if (Math.abs(window.pageYOffset - y) > 80) {
                        window.scrollTo(0, y);
                    }
                }, 950);
            });
        }

        function fetchPage(url, timeoutMs) {
            var ctrl = ('AbortController' in window) ? new AbortController() : null;
            var timer = ctrl ? window.setTimeout(function () { ctrl.abort(); }, timeoutMs) : null;
            return fetch(url.href, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'gdc-pjax' },
                signal: ctrl ? ctrl.signal : undefined
            }).then(function (r) {
                if (timer) { window.clearTimeout(timer); }
                if (!r.ok) { throw new Error('http ' + r.status); }
                return r.text();
            }, function (e) {
                if (timer) { window.clearTimeout(timer); }
                throw e;
            });
        }

        function navigate(url, push) {
            if (busy) return;
            busy = true;
            var content = document.querySelector(CONTENT_SEL);
            if (!content || !window.DOMParser || !window.fetch) { location.assign(url.href); return; }

            // Immediate feedback: chip highlights + progress UI + content dims
            // before any network work.
            markActive(url);
            progress(true);
            content.style.transition = 'opacity 0.22s ease';
            content.style.opacity = '0.35';

            var hit = cache[url.href];
            if (hit && (Date.now() - hit.ts) < CACHE_TTL) {
                // Instant swap from cache. No background revalidate — these
                // pages cost the server 8-10s each to render, so within the
                // TTL the cached copy is the copy.
                try { doSwap(hit.text, url, push); } catch (err) { location.assign(url.href); }
                return;
            }

            fetchPage(url, 35000)
                .then(function (html) {
                    cachePut(url.href, html);
                    doSwap(html, url, push);
                })
                .catch(function () { try { sessionStorage.setItem(LAND_KEY, '1'); } catch (err) {} location.assign(url.href); });
        }

        document.addEventListener('click', function (e) {
            var url = linkFrom(e);
            if (!url) return;
            if (visited[url.pathname] && url.pathname !== location.pathname) {
                // shown before in this page's lifetime: normal load, landing on the menu
                try { sessionStorage.setItem(LAND_KEY, '1'); } catch (err) {}
                return;
            }
            if (url.pathname === location.pathname && !url.search && !url.hash) {
                e.preventDefault();
                var y0 = navTop(); if (y0 !== null) window.scrollTo({ top: y0, behavior: 'smooth' });
                return;
            }
            e.preventDefault();
            e.stopPropagation();
            // Clear the full-reload scroll flag — PJAX handles the landing.
            try { sessionStorage.removeItem('gdcSubnavScroll'); } catch (err) {}
            navigate(url, true);
        }, true);

        // History traversal after a PJAX swap: a clean reload is the only
        // state we can guarantee, so take it.
        window.addEventListener('popstate', function () {
            if (didPjax) { location.reload(); }
        });
    }());
    </script>
    <!-- ── Popup vs floating-chrome guard (phones) ──────────────────────
         While any large fixed overlay (membership Details modal, PM task
         modals, ready overlay, …) is visible, tag the body element with
         gdc-popup-open — CSS hides the floating Society menu / dock /
         chat so they can never sit on top of a popup's close button.
         Detection is geometric (fixed, visible, covers most of the
         viewport), so new popups are covered automatically. -->
    <script id="gdc-popup-chrome">
    (function () {
        if (window.__gdcPopupChrome) return;
        window.__gdcPopupChrome = true;

        var mq = window.matchMedia && window.matchMedia('(max-width: 720px)');
        var timer = null;

        function overlayOpen() {
            var candidates = document.querySelectorAll(
                '[class*="modal"], [class*="overlay"], [class*="popup"], [class*="drawer"], dialog[open]'
            );
            for (var i = 0; i < candidates.length; i++) {
                var el = candidates[i];
                // Skip the chrome itself and our own PJAX-hidden bits.
                if (el.closest('.gs-float-dock, .gs-front-sidebar, .em-chat-widget')) continue;
                var cs = getComputedStyle(el);
                if (cs.position !== 'fixed') continue;
                if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) === 0) continue;
                var r = el.getBoundingClientRect();
                if (r.width >= window.innerWidth * 0.7 && r.height >= window.innerHeight * 0.5) {
                    return true;
                }
            }
            return false;
        }

        function sync() {
            if (!mq || !mq.matches) {
                document.body.classList.remove('gdc-popup-open');
                return;
            }
            var open = overlayOpen();
            document.body.classList.toggle('gdc-popup-open', open);
            // While open, poll so the chrome returns as soon as the popup
            // closes by any means (Escape, backdrop, its own JS).
            if (open && !timer) {
                timer = window.setInterval(function () {
                    if (!overlayOpen()) {
                        document.body.classList.remove('gdc-popup-open');
                        window.clearInterval(timer);
                        timer = null;
                    }
                }, 600);
            }
        }

        document.addEventListener('click', function () { window.setTimeout(sync, 150); }, true);
        document.addEventListener('keyup', function (e) { if (e.key === 'Escape') window.setTimeout(sync, 150); });
    }());
    </script>
    <script id="gdc-kbx-tilt">
    (function () {
        if (window.__gdcKbxTilt) return;        // bind once per page
        window.__gdcKbxTilt = true;

        var reduce = window.matchMedia &&
                     window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduce) return;

        var SEL  = '.gdc-profile-uplink .gdc-kbx';
        var MAX  = 7;        // max pitch / yaw in degrees — restrained = elegant
        var LERP = 0.12;     // easing factor; lower = silkier, longer glide
        var active = new Map();
        var raf = null;

        function glareFor(el) {
            var g = el.querySelector(':scope > .gdc-kbx-glare');
            if (!g) {
                g = document.createElement('i');
                g.className = 'gdc-kbx-glare';
                el.appendChild(g);
            }
            return g;
        }
        function stateFor(el) {
            var s = active.get(el);
            if (!s) {
                s = {
                    cur: { rx: 0, ry: 0, mx: 50, my: 50, lift: 0 },
                    tgt: { rx: 0, ry: 0, mx: 50, my: 50, lift: 0 },
                    glare: glareFor(el)
                };
                active.set(el, s);
            }
            return s;
        }

        function loop() {
            raf = null;
            var running = false;
            active.forEach(function (s, el) {
                var c = s.cur, t = s.tgt;
                c.rx   += (t.rx   - c.rx)   * LERP;
                c.ry   += (t.ry   - c.ry)   * LERP;
                c.mx   += (t.mx   - c.mx)   * LERP;
                c.my   += (t.my   - c.my)   * LERP;
                c.lift += (t.lift - c.lift) * LERP;

                // settled at rest → clean up so the resting neon spin returns
                if (t.lift === 0 && c.lift < 0.003 &&
                    Math.abs(c.rx) < 0.02 && Math.abs(c.ry) < 0.02) {
                    el.classList.remove('gdc-kbx--live');
                    el.style.removeProperty('transform');
                    el.style.removeProperty('box-shadow');
                    el.style.removeProperty('--kbx-lift');
                    el.style.removeProperty('--kbx-mx');
                    el.style.removeProperty('--kbx-my');
                    s.glare.style.opacity = '0';
                    active.delete(el);
                    return;
                }
                running = true;

                var lift = c.lift;
                // !important so the tilt beats the gdcKbxEnter entrance animation,
                // which (with fill: forwards) otherwise outranks inline transform
                // in the cascade and silently flattens the metrics/balance cards.
                el.style.setProperty('transform',
                    'perspective(1100px) rotateX(' + c.rx.toFixed(3) + 'deg) rotateY(' +
                    c.ry.toFixed(3) + 'deg) translateZ(0) scale(' +
                    (1 + 0.026 * lift).toFixed(4) + ')', 'important');
                el.style.setProperty('box-shadow',
                    '0 ' + (30 * lift).toFixed(1) + 'px ' + (66 * lift).toFixed(1) +
                    'px -24px color-mix(in srgb, var(--kbx-color, var(--gph-blue)) 70%, transparent)');
                el.style.setProperty('--kbx-mx', c.mx.toFixed(2) + '%');
                el.style.setProperty('--kbx-my', c.my.toFixed(2) + '%');
                el.style.setProperty('--kbx-lift', lift.toFixed(3));
                s.glare.style.opacity = lift.toFixed(3);
            });
            if (running) raf = requestAnimationFrame(loop);
        }
        function kick() { if (!raf) raf = requestAnimationFrame(loop); }

        // When a top-up popup opens, ease every active card back to rest so none
        // freeze mid-tilt behind the modal (the overlay eats their pointerout).
        document.addEventListener('gdc:release-tilt', function () {
            active.forEach(function (s) {
                s.tgt.rx = 0; s.tgt.ry = 0; s.tgt.mx = 50; s.tgt.my = 50; s.tgt.lift = 0;
            });
            kick();
        });

        document.addEventListener('pointermove', function (e) {
            if (e.pointerType === 'touch') return;
            // Don't tilt while a popup is open (its overlay sits above the header).
            if (document.getElementById('gdc-topup-overlay')) return;
            var el = e.target.closest && e.target.closest(SEL);
            if (!el) return;
            var r = el.getBoundingClientRect();
            var px = (e.clientX - r.left) / r.width;
            var py = (e.clientY - r.top) / r.height;
            px = px < 0 ? 0 : px > 1 ? 1 : px;
            py = py < 0 ? 0 : py > 1 ? 1 : py;
            var s = stateFor(el);
            s.tgt.ry   = (px - 0.5) * 2 * MAX;
            s.tgt.rx   = -(py - 0.5) * 2 * MAX;
            s.tgt.mx   = px * 100;
            s.tgt.my   = py * 100;
            s.tgt.lift = 1;
            if (!el.classList.contains('gdc-kbx--live')) el.classList.add('gdc-kbx--live');
            kick();
        }, { passive: true });

        document.addEventListener('pointerout', function (e) {
            var el = e.target.closest && e.target.closest(SEL);
            if (!el) return;
            // moving between children of the same box — stay live
            if (e.relatedTarget && el.contains(e.relatedTarget)) return;
            var s = active.get(el);
            if (!s) return;
            s.tgt.rx = 0; s.tgt.ry = 0;     // ease the tilt flat
            s.tgt.mx = 50; s.tgt.my = 50;   // drift the glow back to centre
            s.tgt.lift = 0;                 // fade glow + sheen out
            kick();
        }, { passive: true });
    }());
    </script>
    <?php
}

// ─── CSS ──────────────────────────────────────────────────────────────────────

function gend_society_profile_header_css() {
    return '
/* ── Hide original Youzify header + navbar on member profile pages ────── */
.youzify.youzify-profile #youzify-profile-header,
.youzify.youzify-profile #youzify-profile-navmenu,
.youzify.youzify-profile .youzify-profile-navmenu,
.youzify.youzify-profile .youzify-open-nav {
    display: none !important;
}
/* Youzify also injects a phone-only "Menu" dropdown (.youzify-mobile-nav)
   above the content on member pages — a third navigation surface that
   duplicates our chip grid + pill trays. bp-user scoping keeps it alive on
   group pages, where we have not replaced it. */
body.bp-user .youzify-mobile-nav,
body.bp-user .youzify-inline-mobile-nav {
    display: none !important;
}

/* ── Popups must beat the floating Society chrome ─────────────────────
   The floating menu / dock / chat sit at z-index ~1000002. Popups that
   shipped with lower z-indexes ended up underneath them, putting the
   floating buttons on top of popup close controls. Raise the known-low
   overlays, and (below) a body.gdc-popup-open class set by JS hides the
   floating chrome entirely while any large fixed overlay is visible on
   a phone. */
.gdc-ready-overlay,
.psoo-seq-modal {
    z-index: 1000000005 !important;
}
@media (max-width: 720px) {
    body.gdc-popup-open .gs-float-menu,
    body.gdc-popup-open .gs-float-dock,
    body.gdc-popup-open .gs-front-sidebar,
    body.gdc-popup-open .em-chat-widget,
    body.gdc-popup-open .gs-mini-cart-overlay {
        display: none !important;
    }
}

/* ── SPA navigation loading feedback ──────────────────────────────────
   Slim indeterminate bar across the very top plus a centred glass pill,
   both shown the instant a profile menu tap is intercepted, so the tap
   always visibly does something while the next screen loads. */
#gdc-pjax-progress {
    position: fixed;
    top: 0; left: 0; right: 0;
    height: 3px;
    z-index: 2000000000;
    background: linear-gradient(90deg, transparent, #b608c9, #89C2E0, transparent);
    background-size: 50% 100%;
    background-repeat: no-repeat;
    animation: gdcPjaxSlide 1s linear infinite;
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.15s ease;
}
#gdc-pjax-progress.is-on { opacity: 1; }
@keyframes gdcPjaxSlide {
    from { background-position: -60% 0; }
    to   { background-position: 160% 0; }
}
#gdc-pjax-spinner {
    position: fixed;
    top: 42%; left: 50%;
    transform: translate(-50%, -50%);
    z-index: 2000000000;
    display: none;
    align-items: center;
    gap: 10px;
    padding: 12px 22px;
    border-radius: 999px;
    background: rgba(11,14,20,0.88);
    border: 1px solid rgba(182,8,201,0.45);
    color: #fff;
    font-family: "Inter", sans-serif;
    font-size: 0.68rem;
    font-weight: 800;
    letter-spacing: 1.4px;
    text-transform: uppercase;
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    box-shadow: 0 0 28px rgba(182,8,201,0.3);
    pointer-events: none;
}
#gdc-pjax-spinner.is-on { display: flex; }
#gdc-pjax-spinner .dot {
    width: 15px; height: 15px;
    border-radius: 50%;
    border: 2px solid rgba(255,255,255,0.22);
    border-top-color: #b608c9;
    animation: gdcPjaxSpin 0.7s linear infinite;
    flex: 0 0 auto;
}
@keyframes gdcPjaxSpin { to { transform: rotate(360deg); } }

/* ── Design tokens scoped to our header ──────────────────────────────── */
.gdc-profile-uplink {
    --gph-bg:      #0b0e14;
    --gph-glass:   rgba(255,255,255,0.03);
    --gph-border:  rgba(255,255,255,0.1);
    --gph-green:   #00ff88;
    --gph-blue:    #89C2E0;
    --gph-magenta: #b608c9;
    --gph-red:     #cc0000;
}

/* ── Section wrapper ─────────────────────────────────────────────────── */
.gdc-profile-uplink {
    background: var(--gph-bg);
    font-family: "Inter", sans-serif;
    color: #fff;
    padding: 80px 20px 0;
    position: relative;
    overflow: hidden;
    isolation: isolate;
}

/* ── Cover photo background (glassmorphic) ───────────────────────────────
   ::before = the actual Youzify cover image, kept vivid (the glass frosting
              is done by the ::after backdrop-filter, not by pre-blurring this)
   ::after  = the frosted-glass sheet: a translucent tint + backdrop blur that
              turns the live cover image into glassmorphism behind the content
   ─────────────────────────────────────────────────────────────────────── */
.gdc-profile-uplink::before {
    content: "";
    position: absolute;
    inset: 0;
    background-size: cover;
    background-position: center center;
    background-repeat: no-repeat;
    /* Sticky/parallax: the cover stays fixed to the viewport as the header
       scrolls, rather than stretching over the full content height. The
       section overflow:hidden clips it to the header bounds. (No transform
       here — a transform on the element would break fixed attachment.) */
    background-attachment: fixed;
    filter: brightness(0.98) saturate(1.35) contrast(1.04);
    transform: none;
    z-index: -2;
    pointer-events: none;
    /* Cinematic backdrop boot: focus-pull rising out of black (opacity + blur
       only, so fixed attachment is never disturbed). */
    animation: gdcCoverIn 1.2s cubic-bezier(0.22,1,0.36,1) both;
}
@keyframes gdcCoverIn {
    from { opacity: 0; }
    to   { opacity: 1; }
}
/* background-attachment: fixed is unreliable on mobile — fall back to scroll */
@media (max-width: 768px) {
    .gdc-profile-uplink::before { background-attachment: scroll; }
}

/* ══ CINEMATIC HEADER ENTRANCE ════════════════════════════════════════════
   One choreographed "power-on": the whole section fades up while the cover
   zooms into focus, a light bar sweeps across, and a glow blooms from the top
   before the cards cascade in (see the per-element keyframes further down).
   ═══════════════════════════════════════════════════════════════════════ */
.gdc-profile-uplink {
    animation: gdcUplinkIn 1s ease both;
}
@keyframes gdcUplinkIn { from { opacity: 0; } to { opacity: 1; } }

/* Boot FX layer — sits above content; pure light, no pointer capture */
.gdc-boot-fx {
    position: absolute;
    inset: 0;
    z-index: 2;
    pointer-events: none;
    overflow: hidden;
    mix-blend-mode: screen;
}
/* The sweeping light bar */
.gdc-boot-fx::before {
    content: "";
    position: absolute;
    top: -20%;
    bottom: -20%;
    width: 45%;
    left: -60%;
    background: linear-gradient(
        100deg,
        transparent 0%,
        rgba(137,194,224,0.00) 18%,
        rgba(255,255,255,0.14) 50%,
        rgba(182,8,201,0.10) 70%,
        transparent 100%
    );
    filter: blur(8px);
    transform: skewX(-12deg);
    animation: gdcSweep 1.6s cubic-bezier(0.5,0,0.2,1) 0.25s both;
}
@keyframes gdcSweep {
    0%   { left: -60%; opacity: 0; }
    18%  { opacity: 1; }
    100% { left: 125%; opacity: 0; }
}
/* The top bloom that swells then settles */
.gdc-boot-fx::after {
    content: "";
    position: absolute;
    inset: 0;
    background: radial-gradient(130% 80% at 50% 0%,
                rgba(137,194,224,0.20), transparent 60%);
    opacity: 0;
    animation: gdcBloom 2.4s ease-out 0.1s both;
}
@keyframes gdcBloom { 0% { opacity: 0; } 28% { opacity: 1; } 100% { opacity: 0; } }

/* Respect reduced-motion: skip the whole boot sequence, show everything settled */
@media (prefers-reduced-motion: reduce) {
    .gdc-profile-uplink,
    .gdc-profile-uplink::before,
    .gdc-profile-uplink::after,
    .gdc-identity-wrap,
    .gdc-metrics-port .gdc-kbx,
    .gdc-balance-grid .gdc-kbx {
        animation: none !important;
        opacity: 1 !important;
        transform: none !important;
        filter: none !important;
    }
    .gdc-profile-uplink::before { filter: brightness(0.98) saturate(1.35) contrast(1.04) !important; transform: none !important; background-size: cover !important; }
    .gdc-boot-fx { display: none !important; }
}
.gdc-profile-uplink::after {
    content: "";
    position: absolute;
    inset: 0;
    /* Translucent tint — light enough to read the cover through the glass,
       deepening toward the bottom where the content sits, for legibility. */
    background: linear-gradient(
        165deg,
        rgba(18,24,38,0.10) 0%,
        rgba(11,14,20,0.26) 52%,
        rgba(8,11,17,0.52) 100%
    );
    /* The glassmorphism: frost the live cover image behind this sheet. */
    -webkit-backdrop-filter: blur(9px) saturate(1.45);
            backdrop-filter: blur(9px) saturate(1.45);
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.06); /* crisp glass top edge */
    z-index: -1;
    pointer-events: none;
    /* Cinematic beat: the cover is glimpsed sharp, then the frost rolls in. */
    animation: gdcGlassIn 1.9s cubic-bezier(0.16,1,0.3,1) 0.35s both;
}
/* Covers show exactly as uploaded so call-to-action covers read (owner 2026-11-06): no frosted sheet, tint or colour filter. */
.gdc-profile-uplink::after { display: none !important; }
.gdc-profile-uplink::before { filter: none !important; }
@keyframes gdcGlassIn {
    from {
        opacity: 0;
        -webkit-backdrop-filter: blur(0) saturate(1);
                backdrop-filter: blur(0) saturate(1);
    }
    to {
        opacity: 1;
        -webkit-backdrop-filter: blur(9px) saturate(1.45);
                backdrop-filter: blur(9px) saturate(1.45);
    }
}

/* ── Two-column layout ───────────────────────────────────────────────── */
.gdc-profile-hub {
    max-width: 1400px;
    margin: 0 auto;
    display: grid;
    grid-template-columns: 320px 1fr;
    gap: 40px;
    perspective: 2000px;
}
@media (max-width: 1100px) {
    .gdc-profile-hub { grid-template-columns: 1fr; }
    .gdc-balance-grid { grid-template-columns: 1fr 1fr; }
}

/* ══ KINETIC BORDER BOX ══════════════════════════════════════════════════
   Creates the rotating conic-gradient border effect.
   ::before  = the spinning light track
   ::after   = the dark glass mask that sits over it, leaving a 1-2px rim
   ═══════════════════════════════════════════════════════════════════════ */
.gdc-kbx {
    position: relative;
    background: var(--gph-bg);
    border-radius: 30px;
    z-index: 1;
    overflow: hidden;
    padding: 1px;
}
/* Spinning light track */
.gdc-kbx::before {
    content: "";
    position: absolute;
    z-index: -1;
    inset: -50%;
    background: conic-gradient(
        from 0deg,
        transparent 0%,
        transparent 25%,
        var(--kbx-color, var(--gph-blue)) 50%,
        transparent 75%,
        transparent 100%
    );
    animation: gdcBorderScan 4s linear infinite;
}
/* Glass mask — covers ::before leaving a 1-2 px glowing rim */
.gdc-kbx::after {
    content: "";
    position: absolute;
    inset: 2px;
    background: var(--gph-bg);
    border-radius: 28px;
    z-index: -1;
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
}
@keyframes gdcBorderScan {
    from { transform: rotate(0deg); }
    to   { transform: rotate(360deg); }
}

/* ══ 3D POINTER-FOLLOW HOVER ═══════════════════════════════════════════════
   On hover the spinning conic rim hands off to a parallax 3D tilt that
   eases toward the cursor (damped per-frame in JS, never snapping), plus a
   pointer-anchored rim glow and a glass sheen that drifts across the surface.
   JS drives transform / box-shadow inline and these custom props:
     --kbx-mx / --kbx-my  glow + sheen origin (%)
     --kbx-lift           0..1 hover intensity (eases in on enter, out on exit)
   ═══════════════════════════════════════════════════════════════════════ */
.gdc-kbx {
    transform-style: preserve-3d;
    will-change: transform;
    backface-visibility: hidden;
}
.gdc-kbx.gdc-kbx--live { z-index: 4; }
/* Hand the spinning conic track over to a soft pointer-anchored rim glow.
   opacity is tied to --kbx-lift so the glow eases in/out with the tilt. */
.gdc-kbx.gdc-kbx--live::before {
    animation: none;
    inset: 0;
    opacity: var(--kbx-lift, 1);
    background: radial-gradient(
        300px circle at var(--kbx-mx, 50%) var(--kbx-my, 50%),
        var(--kbx-color, var(--gph-blue)) 0%,
        color-mix(in srgb, var(--kbx-color, var(--gph-blue)) 45%, transparent) 26%,
        transparent 62%
    );
}
/* Glass sheen — a soft specular highlight on the card surface that the
   pointer drags around, sold as light catching glass. Injected by JS. */
.gdc-kbx-glare {
    position: absolute;
    inset: 0;
    border-radius: inherit;
    pointer-events: none;
    z-index: 3;
    opacity: 0;
    background: radial-gradient(
        420px circle at var(--kbx-mx, 50%) var(--kbx-my, 50%),
        rgba(255,255,255,0.18) 0%,
        rgba(255,255,255,0.06) 20%,
        transparent 48%
    );
    mix-blend-mode: screen;
}
@media (prefers-reduced-motion: reduce) {
    .gdc-kbx.gdc-kbx--live { transform: none !important; box-shadow: none !important; }
    .gdc-kbx.gdc-kbx--live::before { animation: gdcBorderScan 4s linear infinite; opacity: 1; }
    .gdc-kbx-glare { display: none; }
}

/* ══ 1. IDENTITY PORT ════════════════════════════════════════════════════
   3D entrance: swings in from the left.
   ═══════════════════════════════════════════════════════════════════════ */
.gdc-identity-wrap {
    opacity: 0;
    transform: perspective(1600px) rotateY(-24deg) translateX(-70px) translateZ(-160px);
    filter: blur(12px);
    animation: gdcPortEnter 1.4s cubic-bezier(0.16,1,0.3,1) forwards;
}
@keyframes gdcPortEnter {
    to {
        opacity: 1;
        transform: perspective(1600px) rotateY(0) translateX(0) translateZ(0);
        filter: blur(0);
    }
}
/* The inner card inside the kinetic box */
.gdc-identity-inner {
    padding: 40px 20px;
    text-align: center;
    background: rgba(255,255,255,0.02);
    height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    box-sizing: border-box;
    border-radius: 28px;
}
.gdc-avatar {
    width: 150px;
    height: 150px;
    border-radius: 50%;
    border: 2px solid var(--gph-magenta);
    margin-bottom: 20px;
    box-shadow: 0 0 30px rgba(182,8,201,0.2);
    object-fit: cover;
}
.gdc-identity-name {
    margin: 0;
    font-size: 1.6rem;
    font-weight: 900;
    color: #fff;
}
.gdc-identity-auth {
    color: var(--gph-blue);
    font-family: monospace;
    font-size: 0.7rem;
    letter-spacing: 2px;
    margin: 6px 0 0;
}
.gdc-identity-actions {
    display: flex;
    gap: 10px;
    margin-top: 30px;
    flex-wrap: wrap;
    justify-content: center;
}
.gdc-action-btn {
    background: rgba(255,255,255,0.05);
    border: 1px solid var(--gph-border);
    color: #fff !important;
    padding: 10px 20px;
    border-radius: 12px;
    text-decoration: none !important;
    font-size: 0.7rem;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: 1px;
    transition: border-color 0.3s, background 0.3s;
}
.gdc-action-btn:hover {
    border-color: var(--gph-green);
    background: rgba(0,255,136,0.1);
}
button.gdc-action-btn { font-family: inherit; line-height: inherit; cursor: pointer; }
.gdc-action-btn--connect[data-status="is_friend"] { border-color: rgba(0,255,136,0.45); color: var(--gph-green) !important; cursor: default; }
.gdc-action-btn--connect[data-status="pending"] { border-style: dashed; }
.gdc-action-btn--connect[data-status="awaiting_response"] { border-color: var(--gph-magenta); background: rgba(182,8,201,0.18); }
.gdc-action-btn--connect.is-busy { opacity: 0.6; pointer-events: none; }
.gs-cn-overlay { position: fixed; inset: 0; z-index: 2147483600; display: flex; align-items: center; justify-content: center; padding: 18px; background: rgba(3,6,12,0.72); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); opacity: 0; transition: opacity 0.2s ease; font-family: Inter, system-ui, sans-serif; }
.gs-cn-overlay.is-open { opacity: 1; }
.gs-cn-box { position: relative; width: min(480px, 100%); padding: 22px; border-radius: 20px; border: 1px solid rgba(255,255,255,0.14); background: radial-gradient(120% 80% at 0% 0%, rgba(182,8,201,0.16), transparent 60%), #0d1420; box-shadow: 0 40px 120px -20px rgba(0,0,0,0.85); color: #e8edf5; transform: translateY(12px) scale(0.98); transition: transform 0.3s cubic-bezier(0.22,1,0.36,1); }
.gs-cn-overlay.is-open .gs-cn-box { transform: none; }
.gs-cn-x { position: absolute; top: 12px; right: 12px; width: 32px; height: 32px; border-radius: 50%; border: 1px solid rgba(255,255,255,0.16); background: rgba(255,255,255,0.05); color: #e8edf5; font-size: 18px; line-height: 1; cursor: pointer; }
.gs-cn-head { display: flex; align-items: center; gap: 14px; margin: 0 30px 18px 0; }
.gs-cn-head img { width: 54px; height: 54px; border-radius: 50%; object-fit: cover; border: 2px solid rgba(182,8,201,0.6); }
.gs-cn-head h3 { margin: 0; font-size: 1.05rem; font-weight: 800; color: #fff; }
.gs-cn-head p { margin: 3px 0 0; font-size: 0.8rem; color: #8e9ab0; }
.gs-cn-lbl { display: block; margin-bottom: 6px; font-size: 0.68rem; font-weight: 800; letter-spacing: 1px; text-transform: uppercase; color: #aeb8cb; }
.gs-cn-box textarea { width: 100%; box-sizing: border-box; padding: 12px 14px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.12); background: rgba(255,255,255,0.04); color: #e8edf5; font: 500 0.92rem/1.5 Inter, system-ui, sans-serif; resize: vertical; outline: none; }
.gs-cn-box textarea:focus { border-color: rgba(182,8,201,0.7); box-shadow: 0 0 0 3px rgba(182,8,201,0.18); }
.gs-cn-foot { display: flex; align-items: center; gap: 10px; margin-top: 16px; }
.gs-cn-count { margin-right: auto; font-size: 0.74rem; color: #8e9ab0; }
.gs-cn-cancel, .gs-cn-send { padding: 10px 18px; border-radius: 999px; font: 800 0.78rem Inter, system-ui, sans-serif; letter-spacing: 0.5px; cursor: pointer; border: 1px solid rgba(255,255,255,0.16); background: rgba(255,255,255,0.06); color: #e8edf5; }
.gs-cn-send { border: 0; background: linear-gradient(135deg, #b608c9, #8b5cf6); color: #fff; box-shadow: 0 12px 30px -12px rgba(182,8,201,0.8); }
.gdc-action-btn--connect:hover {
    border-color: var(--gph-blue);
    background: rgba(137,194,224,0.1);
}

/* ══ 2. METRICS PORT — kinetic boxes have staggered slide-up entrances ═══
   ═══════════════════════════════════════════════════════════════════════ */
.gdc-metrics-port {
    display: flex;
    flex-direction: column;
    justify-content: center; /* centre the metrics block against the taller identity column */
    gap: 25px;
}
/* Entrance animation applied to the kinetic boxes in the metrics column —
   each card lifts out of depth and pulls into focus (parent perspective does
   not reach grandchildren, so the perspective() lives in the transform). */
.gdc-metrics-port .gdc-kbx,
.gdc-balance-grid .gdc-kbx {
    opacity: 0;
    transform: perspective(1600px) translateY(64px) translateZ(-150px) rotateX(14deg);
    filter: blur(9px);
    animation: gdcKbxEnter 1.15s cubic-bezier(0.16,1,0.3,1) forwards;
}
@keyframes gdcKbxEnter {
    to { opacity: 1; transform: none; filter: blur(0); }
}

/* Stagger delays — applied to any element that needs them */
.gdc-stagger-1 { animation-delay: 0.2s; }
.gdc-stagger-2 { animation-delay: 0.4s; }
.gdc-stagger-3 { animation-delay: 0.6s; }
.gdc-stagger-4 { animation-delay: 0.8s; }
.gdc-stagger-5 { animation-delay: 1.0s; }

/* Linked-app row */
.gdc-linked-app-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px 40px;
    text-decoration: none !important;
    transition: background 0.25s;
    border-radius: 28px;
}
.gdc-linked-app-row:hover {
    background: rgba(137,194,224,0.06);
}
.gdc-linked-app-label {
    font-weight: 900;
    letter-spacing: 1px;
    font-size: 0.8rem;
    color: #fff;
}
.gdc-linked-app-id {
    font-family: monospace;
    color: var(--gph-blue);
    font-size: 0.8rem;
}

/* ── Admin group row ─────────────────────────────────────────────────── */
.gdc-admin-group-row {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 16px 24px;
}
.gdc-admin-group-avatar {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    object-fit: cover;
    flex-shrink: 0;
    border: 1px solid rgba(182,8,201,0.4);
}
.gdc-admin-group-info {
    display: flex;
    flex-direction: column;
    gap: 3px;
    flex: 1;
    min-width: 0;
}
.gdc-admin-group-name {
    color: #fff !important;
    font-weight: 800;
    font-size: 0.85rem;
    text-decoration: none !important;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    transition: color 0.2s;
}
.gdc-admin-group-name:hover { color: var(--gph-magenta) !important; }
.gdc-admin-group-role {
    font-family: monospace;
    font-size: 0.6rem;
    color: var(--gph-magenta);
    text-transform: uppercase;
    letter-spacing: 1px;
}
.gdc-view-site-btn {
    flex-shrink: 0;
    border-color: rgba(137,194,224,0.35) !important;
    color: var(--gph-blue) !important;
}
.gdc-view-site-btn:hover {
    border-color: var(--gph-blue) !important;
    background: rgba(137,194,224,0.1) !important;
}

/* ── Connected group: Gas Owed / Gas Station Earnings ────────────────── */
.gdc-group-gas {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
    padding: 0 24px 18px;
}
.gdc-group-gas__stat {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 16px;
    border-radius: 16px;
    background: rgba(255,255,255,0.03);
    border: 1px solid rgba(255,255,255,0.08);
    --gas-accent: var(--gph-red);
}
.gdc-group-gas__stat--earned { --gas-accent: var(--gph-green); }
.gdc-group-gas__text { display: flex; flex-direction: column; gap: 2px; flex: 1; min-width: 0; }
.gdc-group-gas__label {
    font-family: monospace;
    font-size: 0.6rem;
    letter-spacing: 1.4px;
    text-transform: uppercase;
    color: #94a3b8;
}
.gdc-group-gas__value {
    font-size: 1.15rem;
    font-weight: 900;
    color: var(--gas-accent);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.gdc-group-gas__sub { font-size: 0.62rem; color: #64748b; }
.gdc-group-gas__btn {
    flex-shrink: 0;
    padding: 8px 14px;
    border-radius: 999px;
    border: 1px solid var(--gas-accent);
    background: rgba(255,255,255,0.04);
    color: var(--gas-accent) !important;
    font-family: "Inter", sans-serif;
    font-size: 0.6rem;
    font-weight: 900;
    letter-spacing: 1.2px;
    text-transform: uppercase;
    text-decoration: none !important;
    line-height: 1;
    transition: background 0.25s, color 0.2s, box-shadow 0.3s, transform 0.3s;
}
button.gdc-group-gas__btn { cursor: pointer; }
button.gdc-group-gas__btn[disabled] { opacity: .6; cursor: progress; }
a.gdc-group-gas__btn:hover,
a.gdc-group-gas__btn:focus-visible,
button.gdc-group-gas__btn:not([disabled]):hover,
button.gdc-group-gas__btn:focus-visible {
    background: var(--gas-accent);
    color: #06080d !important;
    transform: translateY(-2px);
    box-shadow: 0 12px 26px -10px var(--gas-accent);
    outline: none;
}
.gdc-group-gas__btn--ghost { border-color: rgba(255,255,255,0.18); color: #cbd5e1 !important; }
.gdc-group-gas__info { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px; margin: 0; padding: 0 4px; font-size: 0.68rem; line-height: 1.5; color: #7c8aa0; }
.gdc-group-gas__info span { flex: 1 1 320px; min-width: 0; }
.gdc-group-gas__info a { color: #89c2e0 !important; font-weight: 700; text-decoration: none !important; white-space: nowrap; border-bottom: 1px solid rgba(137,194,224,0.35); }
.gdc-group-gas__info a:hover, .gdc-group-gas__info a:focus-visible { color: #fff !important; border-bottom-color: #fff; outline: none; }
.gdc-group-gas__btn.is-done { border-color: rgba(0,255,136,0.35); color: var(--gph-green) !important; cursor: default; }
@media (max-width: 720px) {
    .gdc-group-gas { grid-template-columns: 1fr; padding: 0 16px 16px; }
}

/* Balance grid */
.gdc-balance-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
}
.gdc-node-content {
    padding: 30px 20px;
    text-align: center;
}
.gdc-node-label {
    font-family: monospace;
    font-size: 0.65rem;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 10px;
}
.gdc-node-value {
    font-size: 1.6rem;
    font-weight: 950;
    line-height: 1;
}

/* ══ 3. NAV BAR — fades in after the cards ════════════════════════════════
   ═══════════════════════════════════════════════════════════════════════ */
.gdc-profile-nav {
    margin-top: 60px;
    border-top: 1px solid var(--gph-border);
    /* Near-solid glass: covers show unfrosted now (2026-11-06), so the menu carries its own backing. */
    background: rgba(8,11,17,0.86);
    -webkit-backdrop-filter: blur(14px) saturate(1.2);
            backdrop-filter: blur(14px) saturate(1.2);
    opacity: 0;
    animation: gdcNavReveal 0.4s ease forwards 0.2s;
}
@keyframes gdcNavReveal {
    to { opacity: 1; }
}
.gdc-profile-nav-inner {
    max-width: 1400px;
    margin: 0 auto;
    display: flex;
    flex-wrap: wrap;                            /* wrap before scrolling */
    justify-content: space-between;             /* distribute across the row */
    align-items: center;
    column-gap: clamp(6px, 1vw, 18px);
    row-gap: 0;
    padding: 0 20px;
    overflow-x: hidden;                         /* never produce a scrollbar */
    scrollbar-width: none;
}
.gdc-profile-nav-inner::-webkit-scrollbar { display: none; }
.gdc-nav-item {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 22px 0;
    color: #64748b;
    text-decoration: none !important;
    font-weight: 900;
    font-size: clamp(0.62rem, 0.72vw, 0.75rem);
    letter-spacing: 1.4px;
    text-transform: uppercase;
    white-space: nowrap;
    border-bottom: 2px solid transparent;
    transition: color 0.25s, border-color 0.25s, transform 0.3s;
    opacity: 0;
    transform: translateY(14px);
    animation: gdcNavItemEnter 0.55s cubic-bezier(0.22,1,0.36,1) forwards;
    animation-delay: calc(0.3s + var(--gdc-nav-i, 0) * 0.05s);
}
@keyframes gdcNavItemEnter {
    to { opacity: 1; transform: none; }
}
.gdc-nav-item:hover {
    color: rgba(255,255,255,0.85);
}
.gdc-nav-item--active {
    color: var(--gph-magenta);
    border-bottom-color: var(--gph-magenta);
}

/* ══ Nav item icon — futuristic dashboard chip ════════════════════════════
   Each icon sits in a glass plate with a thin border and powers on a beat
   after its parent <a> appears (double-stagger). The plate color-shifts
   on hover and lights up magenta with a pulsing beacon when active.
   ═══════════════════════════════════════════════════════════════════════ */
.gdc-nav-icon {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    border-radius: 8px;
    background: rgba(255,255,255,0.025);
    border: 1px solid rgba(255,255,255,0.09);
    color: #64748b;
    flex-shrink: 0;
    transition:
        color 0.3s ease,
        background 0.3s ease,
        border-color 0.3s ease,
        transform 0.3s cubic-bezier(0.22,1,0.36,1),
        box-shadow 0.3s ease;
    opacity: 0;
    transform: scale(0.45) rotate(-12deg);
    animation: gdcNavIconPower 0.55s cubic-bezier(0.34,1.56,0.64,1) forwards;
    animation-delay: calc(0.4s + var(--gdc-nav-i, 0) * 0.05s);
}
.gdc-nav-icon svg {
    width: 14px;
    height: 14px;
    display: block;
    filter: drop-shadow(0 0 4px currentColor);
    opacity: 0.92;
}
@keyframes gdcNavIconPower {
    to { opacity: 1; transform: none; }
}

/* Scan-line sweep — fires once during the icon power-on */
.gdc-nav-icon::before {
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
    animation: gdcNavIconScan 0.9s ease-out forwards;
    animation-delay: calc(0.55s + var(--gdc-nav-i, 0) * 0.05s);
}
@keyframes gdcNavIconScan {
    0%   { opacity: 0;   background-position:  220% 0; }
    20%  { opacity: 0.9; }
    100% { opacity: 0;   background-position: -120% 0; }
}

/* Hover — icon lifts and switches to the blue terminal color */
.gdc-nav-item:hover .gdc-nav-icon {
    color: var(--gph-blue);
    border-color: rgba(137,194,224,0.45);
    background: rgba(137,194,224,0.08);
    transform: translateY(-2px);
    box-shadow:
        0 0 14px rgba(137,194,224,0.25),
        inset 0 0 6px rgba(137,194,224,0.15);
}

/* Active — magenta glow with a live beacon dot */
.gdc-nav-item--active .gdc-nav-icon {
    color: var(--gph-magenta);
    background: rgba(182,8,201,0.12);
    border-color: rgba(182,8,201,0.45);
    box-shadow:
        0 0 18px rgba(182,8,201,0.35),
        inset 0 0 8px rgba(182,8,201,0.22);
}
.gdc-nav-item--active .gdc-nav-icon::after {
    content: "";
    position: absolute;
    top: 3px;
    right: 3px;
    width: 4px;
    height: 4px;
    border-radius: 50%;
    background: var(--gph-magenta);
    box-shadow: 0 0 6px var(--gph-magenta);
    animation: gdcNavBeacon 1.6s ease-in-out infinite;
}
@keyframes gdcNavBeacon {
    0%, 100% { opacity: 0.35; transform: scale(0.8); }
    50%      { opacity: 1;    transform: scale(1.15); }
}

/* Honor reduced-motion preference */
@media (prefers-reduced-motion: reduce) {
    .gdc-nav-item,
    .gdc-nav-icon,
    .gdc-nav-icon::before,
    .gdc-nav-item--active .gdc-nav-icon::after {
        animation: none !important;
        opacity: 1 !important;
        transform: none !important;
    }
}

/* ══ Bigger, centred main nav (desktop + tablet) ═════════════════════════
   With four items (Overview / Projects / Contracts / Wallet) spreading them edge to edge left wide gaps; they now sit
   as a centred group with larger labels and icon chips. Phones keep the chip grid below.
   ═══════════════════════════════════════════════════════════════════════ */
@media (min-width: 721px) {
    .gdc-profile-nav-inner {
        justify-content: center;
        column-gap: clamp(28px, 4.5vw, 72px);
    }
    .gdc-profile-nav .gdc-nav-item {
        gap: 12px;
        padding: 24px 4px;
        font-size: clamp(0.85rem, 1vw, 1.02rem);
        letter-spacing: 1.8px;
        border-bottom-width: 3px;
    }
    .gdc-profile-nav .gdc-nav-icon { width: 38px; height: 38px; border-radius: 11px; }
    .gdc-profile-nav .gdc-nav-icon svg { width: 19px; height: 19px; }
}

/* ══ Mobile — switch nav to a 4-col chip grid ════════════════════════════
   Each item becomes a vertical glass card with the icon on top and the
   label below. Active items glow magenta. Count badges become corner
   bubbles. Touch targets are sized for thumbs (≥36px icon, ≥74px chip).
   ═══════════════════════════════════════════════════════════════════════ */
@media (max-width: 720px) {
    /* Tighten the surrounding header on phones */
    .gdc-profile-uplink     { padding: 40px 12px 0; }
    .gdc-profile-hub        { gap: 22px; }
    .gdc-identity-inner     { padding: 28px 16px; }
    .gdc-avatar             { width: 110px; height: 110px; }
    .gdc-identity-name      { font-size: 1.3rem; }
    /* Balance cards (Task Credits / AI Builder Tokens / DGEN Balance /
       Store Credits) are hidden on phones -- the header stays identity-only
       on small screens; balances remain reachable on desktop. */
    .gdc-balance-grid       { display: none !important; }

    /* Nav wrapper — sits as a dashboard tray below the cards */
    .gdc-profile-nav {
        margin-top: 28px;
        background: rgba(8,11,17,0.86);
        padding: 14px 12px 18px;
        border-top: 1px solid var(--gph-border);
        border-radius: 16px 16px 0 0;
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
    }
    .gdc-profile-nav-inner {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        column-gap: 8px;
        row-gap: 10px;
        padding: 0;
        max-width: none;
        flex-wrap: initial;
        justify-content: initial;
    }

    /* Each item is a tappable chip */
    .gdc-nav-item {
        position: relative;
        flex-direction: column;
        align-items: center;
        justify-content: flex-start;
        gap: 7px;
        padding: 11px 4px;
        min-height: 78px;
        background: rgba(255,255,255,0.025);
        border: 1px solid rgba(255,255,255,0.07);
        border-radius: 12px;
        border-bottom-width: 1px;            /* override desktop bottom-border accent */
        font-size: 0.6rem;
        letter-spacing: 0.6px;
        line-height: 1.15;
        text-align: center;
        color: #94a3b8;
        transition:
            background 0.25s ease,
            border-color 0.25s ease,
            transform 0.15s ease,
            box-shadow 0.25s ease;
    }
    .gdc-nav-item:active {
        transform: scale(0.96);
    }
    .gdc-nav-item--active {
        background: rgba(182,8,201,0.1);
        border-color: rgba(182,8,201,0.45);
        box-shadow:
            0 0 16px rgba(182,8,201,0.20),
            inset 0 0 12px rgba(182,8,201,0.08);
        color: #fff;
    }

    /* Larger, thumb-friendly icon plate */
    .gdc-nav-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
    }
    .gdc-nav-icon svg {
        width: 17px;
        height: 17px;
    }
    /* The active beacon dot needs to sit on the larger plate */
    .gdc-nav-item--active .gdc-nav-icon::after {
        top: 4px;
        right: 4px;
    }

    /* Label wraps to a max of 2 lines */
    .gdc-nav-text {
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        white-space: normal;
        word-break: break-word;
        max-width: 100%;
    }

    /* Count badge becomes a corner bubble. BP emits class "no-count" instead
       of "count" when the number is 0 (the Messages tab does this) -- style
       both so the Messages bubble matches App Projects / Connections. */
    .gdc-nav-item .count,
    .gdc-nav-item .no-count {
        position: absolute;
        top: 6px;
        right: 6px;
        margin-left: 0;
        padding: 1px 5px;
        min-width: 16px;
        background: rgba(182,8,201,0.85);
        border-color: rgba(182,8,201,0.6);
        color: #fff;
        font-size: 0.52rem;
        line-height: 1.45;
        z-index: 2;
        box-shadow: 0 0 8px rgba(182,8,201,0.4);
    }
    .gdc-nav-item--active .count,
    .gdc-nav-item--active .no-count {
        background: var(--gph-magenta);
        color: #fff;
    }

    /* Phone menu order — matches the canonical PHP sort: Overview,
       App Projects, Calendar, Connections, Contracts, Wallet. Grid
       auto-placement honors the order property; anything unlisted lands
       after (default order 99). */
    .gdc-nav-item                  { order: 99; }
    .gdc-nav-item--overview        { order: 1; }
    .gdc-nav-item--groups          { order: 2; }
    .gdc-nav-item--member-calendar { order: 3; }
    .gdc-nav-item--friends         { order: 4; }
    .gdc-nav-item--invest          { order: 5; }
    .gdc-nav-item--member-wallet   { order: 6; }
}

/* Phones/tablets: the header grid single auto column grew to its widest content (518px on a 390px screen) and the cards
   were clipped. Every track and child may shrink; rows and labels wrap. */
.gdc-profile-hub > *, .gdc-metrics-port > *, .gdc-identity-inner > * { min-width: 0; }
@media (max-width: 1100px) {
    .gdc-profile-hub { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 720px) {
    .gdc-identity-wrap, .gdc-metrics-port { width: 100%; max-width: 100%; }
    .gdc-identity-auth { letter-spacing: 1px; font-size: 0.62rem; overflow-wrap: anywhere; }
    .gdc-admin-group-row { flex-wrap: wrap; gap: 10px; }
    .gdc-admin-group-row .gdc-action-btn { flex: 1 1 0; min-width: 0; text-align: center; }
    .gdc-admin-group-info { flex: 1 1 calc(100% - 64px); min-width: 0; }
    .gdc-group-gas { grid-template-columns: minmax(0, 1fr); }
    /* own profile: 4 tabs + Alerts + Settings = 6 chips, two rows of three (labels never break mid-word) */
    .gdc-profile-nav-inner:has(.gdc-nav-tool) { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .gdc-nav-text { word-break: normal; overflow-wrap: normal; hyphens: none; }
}

/* Very narrow phones — drop to 3 columns to keep labels readable */
@media (max-width: 380px) {
    .gdc-profile-nav-inner {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .gdc-nav-item {
        min-height: 82px;
        font-size: 0.62rem;
    }
}

/* ══ Chat sidebar open ═══════════════════════════════════════════════════
   The chat takes 440px off the page but media queries still see the whole
   screen, so these breakpoints are the usual ones plus 440: page 1100 and
   under, page 720 and under, page 560 and under. The sidebar needs a screen
   of 900 or more, so the phone rules above never apply with it open.
   ═══════════════════════════════════════════════════════════════════════ */
@media (max-width: 1540px) {
    html.gend-uc-sidebar .gdc-profile-uplink    { padding: 64px 16px 0; }
    html.gend-uc-sidebar .gdc-profile-hub       { grid-template-columns: 200px minmax(0, 1fr); gap: 16px; }
    html.gend-uc-sidebar .gdc-identity-inner    { padding: 24px 12px; justify-content: center; }
    html.gend-uc-sidebar .gdc-avatar            { width: 96px; height: 96px; margin-bottom: 14px; }
    html.gend-uc-sidebar .gdc-identity-name     { font-size: 1.2rem; }
    html.gend-uc-sidebar .gdc-identity-auth     { font-size: 0.6rem; letter-spacing: 1.2px; }
    html.gend-uc-sidebar .gdc-identity-actions  { margin-top: 14px; }
    html.gend-uc-sidebar .gdc-metrics-port      { gap: 14px; }
    html.gend-uc-sidebar .gdc-admin-group-row   { flex-wrap: wrap; gap: 8px 10px; padding: 12px 16px; }
    html.gend-uc-sidebar .gdc-admin-group-info  { flex: 1 1 calc(100% - 60px); }
    html.gend-uc-sidebar .gdc-admin-group-row .gdc-action-btn {
        flex: 1 1 0;
        min-width: 0;
        padding: 8px 6px;
        text-align: center;
        font-size: 0.62rem;
        letter-spacing: 0.6px;
        white-space: nowrap;
    }
    html.gend-uc-sidebar .gdc-group-gas         { gap: 8px; padding: 0 16px 14px; }
    html.gend-uc-sidebar .gdc-group-gas__stat   { flex-wrap: wrap; gap: 8px; padding: 10px 12px; min-width: 0; }
    html.gend-uc-sidebar .gdc-group-gas__text   { flex: 1 1 100%; }
    html.gend-uc-sidebar .gdc-group-gas__value  { font-size: 1rem; }
    html.gend-uc-sidebar .gdc-balance-grid      { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
    html.gend-uc-sidebar .gdc-node-content      { padding: 16px 6px; }
    html.gend-uc-sidebar .gdc-node-label        { font-size: 0.56rem; letter-spacing: 0.6px; margin-bottom: 8px; }
    html.gend-uc-sidebar .gdc-node-value        { font-size: clamp(0.95rem, 1.5vw, 1.25rem); overflow-wrap: anywhere; }
    html.gend-uc-sidebar .gdc-topup-btn         { margin-top: 10px; padding: 6px 10px 6px 8px; font-size: 0.56rem; letter-spacing: 0.6px; }
    html.gend-uc-sidebar .gdc-profile-nav       { margin-top: 20px; }
    html.gend-uc-sidebar .gdc-profile-nav-inner { column-gap: 8px; justify-content: space-between; padding: 0 8px; }
    html.gend-uc-sidebar .gdc-profile-nav .gdc-nav-item { gap: 8px; padding: 12px 2px; font-size: 0.72rem; letter-spacing: 1px; }
    html.gend-uc-sidebar .gdc-profile-nav .gdc-nav-icon { width: 28px; height: 28px; border-radius: 8px; }
    html.gend-uc-sidebar .gdc-profile-nav .gdc-nav-icon svg { width: 15px; height: 15px; }
}
@media (max-width: 1160px) {
    html.gend-uc-sidebar .gdc-profile-hub       { grid-template-columns: minmax(0, 1fr); gap: 12px; }
    html.gend-uc-sidebar .gdc-identity-inner    { flex-direction: row; flex-wrap: wrap; gap: 4px 14px; padding: 12px 16px; text-align: left; justify-content: flex-start; }
    html.gend-uc-sidebar .gdc-avatar            { width: 56px; height: 56px; margin-bottom: 0; }
    html.gend-uc-sidebar .gdc-identity-actions  { margin-top: 0; }
    html.gend-uc-sidebar .gdc-profile-nav-inner { display: grid; grid-template-columns: repeat(auto-fit, minmax(96px, 1fr)); gap: 6px; padding: 8px; }
    html.gend-uc-sidebar .gdc-profile-nav .gdc-nav-item { flex-direction: column; gap: 5px; padding: 8px 2px; font-size: 0.62rem; letter-spacing: 0.6px; }
}
@media (max-width: 1000px) {
    html.gend-uc-sidebar .gdc-group-gas         { grid-template-columns: minmax(0, 1fr); }
    html.gend-uc-sidebar .gdc-group-gas__text   { flex: 1 1 0; }
    html.gend-uc-sidebar .gdc-balance-grid      { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

/* Count badge inside nav items (e.g. "Groups 5"). Also match BP class
   "no-count" (emitted when the number is 0, e.g. Messages with no unread)
   so every nav number gets the same pill treatment. */
.gdc-nav-item .count,
.gdc-nav-item .no-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-left: 7px;
    padding: 1px 7px;
    background: rgba(255,255,255,0.07);
    border: 1px solid rgba(255,255,255,0.12);
    border-radius: 20px;
    font-size: 0.6rem;
    font-weight: 700;
    color: rgba(255,255,255,0.4);
    letter-spacing: 0.5px;
    vertical-align: middle;
    line-height: 1.6;
}
.gdc-nav-item--active .count,
.gdc-nav-item--active .no-count {
    background: rgba(182,8,201,0.15);
    border-color: rgba(182,8,201,0.35);
    color: var(--gph-magenta);
}


/* ══ Nav tools: Notifications + Settings (own profile) ═══════════════════ */
button.gdc-nav-tool { background: none; border-left: 0; border-right: 0; border-top: 0; font-family: inherit; cursor: pointer; appearance: none; -webkit-appearance: none; }
.gdc-nav-tool .gdc-nav-text { display: none; }
@media (min-width: 721px) {
    .gdc-nav-tool { margin-left: clamp(0px, 1vw, 12px); }
    .gdc-nav-tool:first-of-type, .gdc-nav-item:not(.gdc-nav-tool) + .gdc-nav-tool { margin-left: clamp(12px, 2.5vw, 40px); padding-left: clamp(12px, 2vw, 32px); border-left: 1px solid var(--gph-border); }
}
.gdc-nav-tool:hover .gdc-nav-icon, .gdc-nav-tool:focus-visible .gdc-nav-icon { color: var(--gph-blue); border-color: rgba(137,194,224,0.45); background: rgba(137,194,224,0.08); transform: translateY(-2px); }
.gdc-nav-tool:focus-visible { outline: 2px solid var(--gph-blue); outline-offset: 2px; border-radius: 10px; }
.gdc-nav-badge { position: absolute; top: -7px; right: -7px; min-width: 18px; height: 18px; padding: 0 5px; box-sizing: border-box; display: inline-flex; align-items: center; justify-content: center; border-radius: 999px; background: var(--gph-magenta); color: #fff; font-size: 0.62rem; font-weight: 800; letter-spacing: 0; line-height: 1; box-shadow: 0 0 10px rgba(182,8,201,0.6), 0 0 0 2px #0b0e14; }
.gdc-nav-badge[hidden] { display: none; }
.gdc-nav-tool--notifications .gdc-nav-badge:not([hidden]) { animation: gdcBadgePop 0.35s cubic-bezier(0.34,1.56,0.64,1); }
@keyframes gdcBadgePop { from { transform: scale(0.4); opacity: 0; } to { transform: none; opacity: 1; } }
.gdc-nav-icon { overflow: visible; }
@media (max-width: 720px) {
    .gdc-nav-tool .gdc-nav-text { display: -webkit-box; }
    .gdc-nav-badge { top: -5px; right: -5px; }
}
@media (max-width: 380px) { .gdc-nav-tool .gdc-nav-text { font-size: 0.56rem; } }

/* Popups (settings / notifications): glass dialog, fades in, content shows once loaded */
.gdc-popup-overlay { position: fixed; inset: 0; z-index: 2147483600; display: flex; align-items: center; justify-content: center; padding: 20px; background: rgba(2,8,23,.85); -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px); opacity: 0; transition: opacity .2s ease; }
.gdc-popup-overlay.is-open { opacity: 1; }
.gdc-popup-dialog { position: relative; width: min(1100px, 100%); height: min(90vh, 900px); height: min(90dvh, 900px); background: #0a1019; border-radius: 20px; overflow: hidden; box-shadow: 0 60px 160px rgba(0,0,0,.6), 0 0 0 1px rgba(148,163,184,.2); display: flex; flex-direction: column; transform: translateY(14px) scale(.985); transition: transform .25s cubic-bezier(.22,1,.36,1); }
.gdc-popup-overlay.is-open .gdc-popup-dialog { transform: none; }
.gdc-popup-bar { flex: 0 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 14px 10px 20px; border-bottom: 1px solid rgba(255,255,255,.08); background: rgba(255,255,255,.02); position: relative; z-index: 3; }
.gdc-popup-title { color: #e2e8f0; font: 800 .78rem/1 Inter, sans-serif; letter-spacing: 1.6px; text-transform: uppercase; }
.gdc-popup-close { flex: 0 0 auto; width: 36px; height: 36px; border-radius: 999px; cursor: pointer; background: rgba(15,23,42,.85); color: #f1f5f9; border: 1px solid rgba(148,163,184,.3); font-size: 20px; line-height: 1; }
.gdc-popup-close:hover { background: rgba(182,8,201,.6); }
.gdc-popup-frame { border: 0; width: 100%; flex: 1; background: #0a1019; opacity: 0; transition: opacity .25s ease; }
.gdc-popup-frame.is-ready { opacity: 1; }
.gdc-popup-loader { position: absolute; inset: 57px 0 0 0; display: flex; align-items: center; justify-content: center; z-index: 2; background: #0a1019; transition: opacity .25s ease; }
.gdc-popup-loader::before { content: ""; width: 34px; height: 34px; border-radius: 50%; border: 3px solid rgba(255,255,255,.12); border-top-color: var(--gph-magenta, #b608c9); animation: gdcPjaxSpin .8s linear infinite; }
.gdc-popup-loader.is-done { opacity: 0; pointer-events: none; }
@media (max-width: 720px) {
    .gdc-popup-overlay { padding: 0; align-items: flex-end; }
    .gdc-popup-dialog { width: 100%; height: 94vh; height: 94dvh; border-radius: 20px 20px 0 0; }
}
@media (prefers-reduced-motion: reduce) { .gdc-popup-overlay, .gdc-popup-dialog, .gdc-popup-frame, .gdc-popup-loader { transition: none; } .gdc-nav-badge { animation: none !important; } }

/* ══════════════════════════════════════════════════════════════════════
   YOUZIFY CONTENT SECTIONS — dark terminal aesthetic
   Overrides Youzify CSS custom properties so the cascade handles most
   elements automatically, then targets structural components directly.
   ══════════════════════════════════════════════════════════════════════ */

/* ── Page-level background ───────────────────────────────────────────── */
body.youzify-profile-page,
.youzify.youzify-profile,
#youzify,
#youzify-bp {
    background: #080b11 !important;
}

/* ── Youzify CSS custom-property overrides ───────────────────────────── */
.youzify.youzify-profile {
    --yzfy-body-color:                 #080b11;
    --yzfy-primary-color:              #e2e8f0;
    --yzfy-secondary-color:            #94a3b8;
    --yzfy-text-color:                 #cbd5e1;
    --yzfy-subtext-color:              #64748b;
    --yzfy-heading-color:              #ffffff;
    --yzfy-card-bg-color:              rgba(11,14,20,0.8);
    --yzfy-card-secondary-bg-color:    rgba(255,255,255,0.04);
    --yzfy-primary-border-color:       rgba(255,255,255,0.08);
    --yzfy-icon-color:                 #89C2E0;
    --yzfy-icon-bg-color:              rgba(137,194,224,0.1);
    --yzfy-button-bg-color:            rgba(255,255,255,0.06);
    --yzfy-button-text-color:          #e2e8f0;
    --yzfy-tab-text-color:             #ffffff;
    --yzfy-tab-bg-color:               rgba(255,255,255,0.06);
    --yzfy-shadow-color:               rgba(0,0,0,0.5);
    --yzfy-option-input-bg-color:      #0b0e14;
    --yzfy-option-input-color:         #cbd5e1;
    --yzfy-notice-primary-bg-color:    rgba(255,255,255,0.04);
    --yzfy-notice-primary-text-color:  #cbd5e1;
    --yzfy-menu-link-color:            #94a3b8;
    --yzfy-menu-icons-color:           #89C2E0;
}

/* ── Main content + sidebar layout ──────────────────────────────────── */
.youzify.youzify-profile .youzify-page-main-content,
.youzify.youzify-profile .youzify-content {
    background: transparent;
    padding-top: 0;
}
.youzify.youzify-profile .youzify-main-column {
    background: transparent;
    width: 100% !important;
    max-width: 100% !important;
    flex: 0 0 100% !important;
}
.youzify.youzify-profile .youzify-sidebar-column {
    display: none !important;
}

/* ── Widget cards ────────────────────────────────────────────────────── */
.youzify.youzify-profile .youzify-widget {
    background: rgba(11,14,20,0.75) !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    border-radius: 16px !important;
    box-shadow: 0 4px 32px rgba(0,0,0,0.4) !important;
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    overflow: hidden;
    margin-bottom: 20px;
}
.youzify.youzify-profile .youzify-widget-head {
    background: rgba(255,255,255,0.03) !important;
    border-bottom: 1px solid rgba(255,255,255,0.07) !important;
    padding: 14px 20px !important;
}
.youzify.youzify-profile .youzify-widget-title {
    color: #fff !important;
    font-family: monospace !important;
    font-size: 0.65rem !important;
    font-weight: 700 !important;
    letter-spacing: 2px !important;
    text-transform: uppercase !important;
    margin: 0 !important;
}
.youzify.youzify-profile .youzify-widget-content {
    background: transparent !important;
    color: #cbd5e1;
    padding: 16px 20px;
}

/* ── Activity stream ─────────────────────────────────────────────────── */
.youzify.youzify-profile #activity-stream .activity-list > li,
.youzify.youzify-profile .activity-list > li {
    background: rgba(11,14,20,0.7) !important;
    border: 1px solid rgba(255,255,255,0.07) !important;
    border-radius: 14px !important;
    box-shadow: none !important;
    margin-bottom: 14px;
}
.youzify.youzify-profile .activity-content,
.youzify.youzify-profile .activity-header {
    background: transparent !important;
}
.youzify.youzify-profile .activity-header p,
.youzify.youzify-profile .activity-header a {
    color: #94a3b8 !important;
}
.youzify.youzify-profile .activity-content .activity-inner p,
.youzify.youzify-profile .activity-content .activity-inner {
    color: #cbd5e1 !important;
}

/* Activity post box */
.youzify.youzify-profile .activity-update-form,
.youzify.youzify-profile #whats-new-form {
    background: rgba(11,14,20,0.75) !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    border-radius: 14px !important;
    padding: 16px !important;
}
.youzify.youzify-profile #whats-new {
    background: rgba(255,255,255,0.04) !important;
    border: 1px solid rgba(255,255,255,0.1) !important;
    color: #e2e8f0 !important;
    border-radius: 8px;
}
.youzify.youzify-profile #whats-new::placeholder { color: #64748b !important; }

/* ── Generic list items (friends, groups tab, etc.) ─────────────────── */
.youzify.youzify-profile .youzify-list-item,
.youzify.youzify-profile ul.item-list > li {
    background: rgba(255,255,255,0.02) !important;
    border: 1px solid rgba(255,255,255,0.07) !important;
    border-radius: 12px !important;
    color: #cbd5e1 !important;
    margin-bottom: 10px;
}
.youzify.youzify-profile ul.item-list > li:hover {
    background: rgba(255,255,255,0.04) !important;
    border-color: rgba(137,194,224,0.25) !important;
}
.youzify.youzify-profile .item-list .item-title a,
.youzify.youzify-profile .item-list .item-meta {
    color: #e2e8f0 !important;
}
.youzify.youzify-profile .item-list .item-meta { color: #64748b !important; }

/* ── Connections / Members grid ──────────────────────────────────────── */
.youzify.youzify-profile .member-listing .list-wrap,
.youzify.youzify-profile #members-list .list-wrap {
    background: transparent;
}

/* ── Groups tab ─────────────────────────────────────────────────────── */
.youzify.youzify-profile #groups-list .list-wrap,
.youzify.youzify-profile .group-listing .list-wrap {
    background: transparent;
}

/* ── Profile fields / xprofile ───────────────────────────────────────── */
.youzify.youzify-profile .bp-profile-section,
.youzify.youzify-profile #profile-edit-form .editfield {
    background: rgba(255,255,255,0.02);
    border: 1px solid rgba(255,255,255,0.07);
    border-radius: 10px;
    padding: 14px 18px;
    margin-bottom: 10px;
}
.youzify.youzify-profile .bp-profile-section dt,
.youzify.youzify-profile .bp-profile-section label {
    color: #64748b !important;
    font-size: 0.65rem;
    letter-spacing: 1.5px;
    text-transform: uppercase;
    font-family: monospace;
}
.youzify.youzify-profile .bp-profile-section dd,
.youzify.youzify-profile .bp-profile-section p {
    color: #e2e8f0 !important;
}

/* ── Tabs (sub-tabs inside sections) ─────────────────────────────────── */
.youzify.youzify-profile .item-body nav.bp-navs ul li a,
.youzify.youzify-profile .youzify-tabs-nav a {
    color: #64748b !important;
    border-bottom-color: transparent !important;
    display: inline-flex !important;
    align-items: center;
    gap: 9px;
}
.youzify.youzify-profile .item-body nav.bp-navs ul li.current a,
.youzify.youzify-profile .youzify-tabs-nav a.selected {
    color: #b608c9 !important;
    border-bottom-color: #b608c9 !important;
}

/* ══ Sub-nav icon chips — matched to primary-nav futuristic style ════════
   JS injects <span class="gdc-subnav-icon"><svg/></span> as the first child
   of each BP/Youzify subnav link. Each chip is smaller (22px vs 26px) so
   it lives comfortably inside the existing subnav row, and powers on with
   its own per-container stagger via --gdc-subnav-i.
   ═══════════════════════════════════════════════════════════════════════ */
.gdc-subnav-icon {
    position: relative;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border-radius: 6px;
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
    transform: scale(0.45) rotate(-10deg);
    animation: gdcSubnavPower 0.45s cubic-bezier(0.34,1.56,0.64,1) forwards;
    animation-delay: calc(0.12s + var(--gdc-subnav-i, 0) * 0.06s);
}
.gdc-subnav-icon svg {
    width: 12px;
    height: 12px;
    display: block;
    filter: drop-shadow(0 0 3px currentColor);
    opacity: 0.92;
}
@keyframes gdcSubnavPower {
    to { opacity: 1; transform: none; }
}

/* Scan-line sweep — fires once during the icon power-on */
.gdc-subnav-icon::before {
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
    animation: gdcSubnavScan 0.8s ease-out forwards;
    animation-delay: calc(0.28s + var(--gdc-subnav-i, 0) * 0.06s);
}
@keyframes gdcSubnavScan {
    0%   { opacity: 0;   background-position:  220% 0; }
    20%  { opacity: 0.85; }
    100% { opacity: 0;   background-position: -120% 0; }
}

/* Hover — blue terminal lift */
.item-list-tabs li a:hover .gdc-subnav-icon,
nav.bp-navs li a:hover .gdc-subnav-icon,
.youzify-tabs-nav a:hover .gdc-subnav-icon {
    color: #89C2E0;
    border-color: rgba(137,194,224,0.45);
    background: rgba(137,194,224,0.08);
    transform: translateY(-1px);
    box-shadow:
        0 0 12px rgba(137,194,224,0.22),
        inset 0 0 5px rgba(137,194,224,0.12);
}

/* Active / current — magenta with beacon dot */
.item-list-tabs li.current .gdc-subnav-icon,
.item-list-tabs li.selected .gdc-subnav-icon,
nav.bp-navs li.current .gdc-subnav-icon,
nav.bp-navs li.selected .gdc-subnav-icon,
.youzify-tabs-nav a.selected .gdc-subnav-icon,
.youzify-tabs-nav a.current .gdc-subnav-icon {
    color: #b608c9;
    background: rgba(182,8,201,0.12);
    border-color: rgba(182,8,201,0.45);
    box-shadow:
        0 0 14px rgba(182,8,201,0.32),
        inset 0 0 6px rgba(182,8,201,0.20);
}
.item-list-tabs li.current .gdc-subnav-icon::after,
.item-list-tabs li.selected .gdc-subnav-icon::after,
nav.bp-navs li.current .gdc-subnav-icon::after,
nav.bp-navs li.selected .gdc-subnav-icon::after,
.youzify-tabs-nav a.selected .gdc-subnav-icon::after,
.youzify-tabs-nav a.current .gdc-subnav-icon::after {
    content: "";
    position: absolute;
    top: 2px;
    right: 2px;
    width: 3px;
    height: 3px;
    border-radius: 50%;
    background: #b608c9;
    box-shadow: 0 0 5px #b608c9;
    animation: gdcSubnavBeacon 1.6s ease-in-out infinite;
}
@keyframes gdcSubnavBeacon {
    0%, 100% { opacity: 0.35; transform: scale(0.8); }
    50%      { opacity: 1;    transform: scale(1.15); }
}

/* Reduced-motion guard */
@media (prefers-reduced-motion: reduce) {
    .gdc-subnav-icon,
    .gdc-subnav-icon::before,
    .gdc-subnav-icon::after {
        animation: none !important;
        opacity: 1 !important;
        transform: none !important;
    }
}

/* Mobile — slightly larger chip for thumb taps */
@media (max-width: 720px) {
    .gdc-subnav-icon { width: 26px; height: 26px; border-radius: 8px; }
    .gdc-subnav-icon svg { width: 14px; height: 14px; }
}

/* ── Mobile: Connections content tabs → enclosed pill buttons ─────────────
   On phones the Connections subnav (Friendships / Requests / Visitors) and
   the Visitors screen subnav (Recent / Analytics / History) become a glass
   tray of fully-enclosed pill buttons that WRAP, so every tab stays visible
   — no horizontal squeeze or cut-off. The Order By filter drops onto its
   own full-width row under the pills. The #subnav id in these selectors
   outranks every Youzify item-list-tabs rule regardless of order. */
@media (max-width: 720px) {
    body.friends div.item-list-tabs#subnav,
    body.messages div.item-list-tabs#subnav,
    body.groups div.item-list-tabs#subnav,
    body.visitors div.item-list-tabs#subnav {
        /* Youzify hides #subnav entirely at phone widths (its mobile Menu
           dropdown replaced it, which we removed) — force it visible so the
           pill tray below is the mobile navigation. */
        display: block !important;
        background: transparent !important;
        border: 0 !important;
        box-shadow: none !important;
        padding: 0 !important;
        margin: 0 0 16px !important;
        height: auto !important;
        overflow: visible !important;
    }
    body.friends div.item-list-tabs#subnav ul,
    body.messages div.item-list-tabs#subnav ul,
    body.groups div.item-list-tabs#subnav ul,
    body.visitors div.item-list-tabs#subnav ul {
        display: flex !important;
        flex-wrap: wrap !important;
        gap: 8px !important;
        align-items: stretch !important;
        margin: 0 !important;
        padding: 10px !important;
        background: rgba(0,0,0,0.45) !important;
        border: 1px solid rgba(255,255,255,0.1) !important;
        border-radius: 16px !important;
        backdrop-filter: blur(14px);
        -webkit-backdrop-filter: blur(14px);
        height: auto !important;
        overflow: visible !important;
    }
    body.friends div.item-list-tabs#subnav ul li,
    body.messages div.item-list-tabs#subnav ul li,
    body.groups div.item-list-tabs#subnav ul li,
    body.visitors div.item-list-tabs#subnav ul li {
        float: none !important;
        display: block !important;
        flex: 1 1 auto;
        margin: 0 !important;
        padding: 0 !important;
        border: 0 !important;
        background: transparent !important;
        max-width: 100%;
    }
    body.friends div.item-list-tabs#subnav ul li a,
    body.messages div.item-list-tabs#subnav ul li a,
    body.groups div.item-list-tabs#subnav ul li a,
    body.visitors div.item-list-tabs#subnav ul li a {
        display: flex !important;
        width: 100% !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 8px !important;
        padding: 11px 14px !important;
        border-radius: 999px !important;
        background: rgba(255,255,255,0.035) !important;
        border: 1px solid rgba(255,255,255,0.12) !important;
        color: #94a3b8 !important;
        font-size: 0.68rem !important;
        font-weight: 800 !important;
        letter-spacing: 0.6px !important;
        text-transform: uppercase !important;
        line-height: 1.1 !important;
        text-decoration: none !important;
        white-space: nowrap !important;
        transition: background 0.25s ease, border-color 0.25s ease, color 0.25s ease, box-shadow 0.25s ease;
    }
    body.friends div.item-list-tabs#subnav ul li a i,
    body.messages div.item-list-tabs#subnav ul li a i,
    body.groups div.item-list-tabs#subnav ul li a i,
    body.visitors div.item-list-tabs#subnav ul li a i {
        font-size: 0.8rem !important;
        line-height: 1 !important;
    }
    body.friends div.item-list-tabs#subnav ul li a:active,
    body.messages div.item-list-tabs#subnav ul li a:active,
    body.groups div.item-list-tabs#subnav ul li a:active,
    body.visitors div.item-list-tabs#subnav ul li a:active {
        transform: scale(0.97);
    }
    body.friends div.item-list-tabs#subnav ul li.current a,
    body.messages div.item-list-tabs#subnav ul li.current a,
    body.friends div.item-list-tabs#subnav ul li.selected a,
    body.messages div.item-list-tabs#subnav ul li.selected a,
    body.groups div.item-list-tabs#subnav ul li.current a,
    body.groups div.item-list-tabs#subnav ul li.selected a,
    body.visitors div.item-list-tabs#subnav ul li.current a,
    body.visitors div.item-list-tabs#subnav ul li.selected a {
        background: rgba(182,8,201,0.14) !important;
        border-color: rgba(182,8,201,0.5) !important;
        color: #fff !important;
        box-shadow:
            0 0 16px rgba(182,8,201,0.22),
            inset 0 0 12px rgba(182,8,201,0.08) !important;
    }
    /* Count bubbles inside the pills keep the header-chip look */
    body.friends div.item-list-tabs#subnav ul li a span.count,
    body.messages div.item-list-tabs#subnav ul li a span.count,
    body.friends div.item-list-tabs#subnav ul li a span.no-count,
    body.messages div.item-list-tabs#subnav ul li a span.no-count,
    body.groups div.item-list-tabs#subnav ul li a span.count,
    body.groups div.item-list-tabs#subnav ul li a span.no-count,
    body.visitors div.item-list-tabs#subnav ul li a span.count,
    body.visitors div.item-list-tabs#subnav ul li a span.no-count {
        background: rgba(182,8,201,0.85) !important;
        border: 1px solid rgba(182,8,201,0.6) !important;
        border-radius: 20px !important;
        color: #fff !important;
        padding: 1px 6px !important;
        font-size: 0.58rem !important;
        line-height: 1.45 !important;
    }
    /* Order By filter — its own full-width row under the pills */
    body.friends div.item-list-tabs#subnav ul li.filter,
    body.messages div.item-list-tabs#subnav ul li.filter,
    body.groups div.item-list-tabs#subnav ul li.filter,
    body.visitors div.item-list-tabs#subnav ul li.filter {
        flex: 1 1 100% !important;
        display: flex !important;
        align-items: center !important;
        gap: 8px !important;
        margin-top: 2px !important;
    }
    body.friends div.item-list-tabs#subnav ul li.filter label,
    body.messages div.item-list-tabs#subnav ul li.filter label,
    body.groups div.item-list-tabs#subnav ul li.filter label,
    body.visitors div.item-list-tabs#subnav ul li.filter label {
        color: #64748b !important;
        font-size: 0.66rem !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        letter-spacing: 0.5px !important;
        margin: 0 !important;
        white-space: nowrap;
    }
    body.friends div.item-list-tabs#subnav ul li.filter select,
    body.messages div.item-list-tabs#subnav ul li.filter select,
    body.groups div.item-list-tabs#subnav ul li.filter select,
    body.visitors div.item-list-tabs#subnav ul li.filter select {
        flex: 1 1 auto !important;
        width: auto !important;
        max-width: 100% !important;
    }

    /* Connections page: menus are centered, content-sized buttons — not
       full-width bars. Later in the sheet than the shared pill rules, so
       these win for body.friends. */
    body.friends div.item-list-tabs#subnav ul { justify-content: center !important; }
    body.friends div.item-list-tabs#subnav ul li:not(.filter) {
        flex: 0 1 auto !important;
        width: auto !important;
        min-width: 0 !important;
    }
    body.friends div.item-list-tabs#subnav ul li:not(.filter) a {
        width: auto !important;
        padding: 10px 18px !important;
    }
}

/* ── Pagination ──────────────────────────────────────────────────────── */
.youzify.youzify-profile .pagination-links a,
.youzify.youzify-profile .pagination-links span {
    background: rgba(255,255,255,0.04) !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    color: #94a3b8 !important;
    border-radius: 8px;
}
.youzify.youzify-profile .pagination-links .current {
    background: rgba(182,8,201,0.15) !important;
    border-color: rgba(182,8,201,0.35) !important;
    color: #b608c9 !important;
}

/* ── Buttons (generic WP buttons in content) ─────────────────────────── */
.youzify.youzify-profile .generic-button a,
.youzify.youzify-profile .generic-button button {
    background: rgba(255,255,255,0.06) !important;
    border: 1px solid rgba(255,255,255,0.12) !important;
    color: #e2e8f0 !important;
    border-radius: 10px;
    transition: border-color 0.2s, background 0.2s;
}
.youzify.youzify-profile .generic-button a:hover,
.youzify.youzify-profile .generic-button button:hover {
    background: rgba(137,194,224,0.1) !important;
    border-color: rgba(137,194,224,0.4) !important;
}

/* ── No-content states ───────────────────────────────────────────────── */
.youzify.youzify-profile .bp-feedback.info,
.youzify.youzify-profile .youzify-no-data {
    background: rgba(255,255,255,0.02) !important;
    border: 1px dashed rgba(255,255,255,0.1) !important;
    border-radius: 12px;
    color: #64748b !important;
}

/* ══════════════════════════════════════════════════════════════════════════
   TOP-UP — card buttons + futuristic "builds itself" popups
   ══════════════════════════════════════════════════════════════════════════ */

/* Visually-hidden launch hosts (task-checkout trigger + POST forms). Kept in
   the DOM + programmatically clickable; never shown. */
.gdc-topup-hidden-host {
    position: absolute !important;
    width: 1px; height: 1px;
    margin: -1px; padding: 0; border: 0;
    overflow: hidden; clip: rect(0 0 0 0); clip-path: inset(50%);
    white-space: nowrap;
}

/* ── Card "Top Up" button — powers on a beat after its card ─────────────── */
.gdc-topup-btn {
    margin-top: 14px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 15px 7px 11px;
    border-radius: 999px;
    border: 1px solid var(--gph-accent, var(--gph-blue));
    background: rgba(255,255,255,0.04);
    color: var(--gph-accent, var(--gph-blue));
    cursor: pointer;
    font-family: "Inter", sans-serif;
    font-size: 0.62rem;
    font-weight: 900;
    line-height: 1;
    letter-spacing: 1.3px;
    text-transform: uppercase;
    transition: transform 0.35s cubic-bezier(0.34,1.56,0.64,1),
                padding 0.35s cubic-bezier(0.34,1.56,0.64,1),
                font-size 0.3s cubic-bezier(0.22,1,0.36,1),
                letter-spacing 0.3s ease,
                gap 0.3s ease,
                box-shadow 0.3s ease, background 0.25s ease, color 0.2s ease;
    opacity: 0;
    transform: translateY(10px) scale(0.94);
    animation: gdcTpBtnIn 0.55s cubic-bezier(0.34,1.56,0.64,1) forwards;
}
@keyframes gdcTpBtnIn { to { opacity: 1; transform: none; } }
/* Stagger each button to land just after its card has slid in. */
.gdc-stagger-2 .gdc-topup-btn { animation-delay: 1.00s; }
.gdc-stagger-3 .gdc-topup-btn { animation-delay: 1.15s; }
.gdc-stagger-4 .gdc-topup-btn { animation-delay: 1.30s; }
.gdc-stagger-5 .gdc-topup-btn { animation-delay: 1.45s; }
/* Hover: grow the real type + padding (crisp, not a blurry scale) for a
   bigger, easier-to-read pill that lifts and glows on its accent colour. */
.gdc-topup-btn:hover,
.gdc-topup-btn:focus-visible {
    background: var(--gph-accent, var(--gph-blue));
    color: #06080d;
    transform: translateY(-3px);
    padding: 10px 21px 10px 16px;
    gap: 8px;
    font-size: 0.76rem;
    letter-spacing: 1.7px;
    box-shadow: 0 16px 34px -10px var(--gph-accent, var(--gph-blue)),
                0 0 24px -4px var(--gph-accent, var(--gph-blue));
    outline: none;
}
.gdc-topup-btn:active { transform: translateY(-1px) scale(0.97); }
.gdc-topup-btn__plus { display: inline-flex; }
.gdc-topup-btn__plus svg {
    width: 12px; height: 12px; display: block;
    transition: transform 0.4s cubic-bezier(0.34,1.56,0.64,1);
}
.gdc-topup-btn:hover .gdc-topup-btn__plus svg,
.gdc-topup-btn:focus-visible .gdc-topup-btn__plus svg {
    transform: rotate(90deg) scale(1.18);
}

/* ── Overlay ─────────────────────────────────────────────────────────────── */
.gdc-tp-overlay {
    /* The popup is portaled to <body>, OUTSIDE .gdc-profile-uplink, so the brand
       tokens must be (re)declared here or var(--gph-accent) resolves to nothing
       and the CTA loses its fill. */
    --gph-magenta: #b608c9;
    --gph-blue:    #89C2E0;
    --gph-green:   #00ff88;
    position: fixed;
    inset: 0;
    z-index: 2147483646;            /* above the floating AI chat bubble */
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(2,6,14,0.78);
    -webkit-backdrop-filter: blur(8px);
    backdrop-filter: blur(8px);
    opacity: 0;
    transition: opacity 0.22s ease;
    font-family: "Inter", sans-serif;
}
.gdc-tp-overlay.is-open { opacity: 1; }
.gdc-tp-overlay.is-closing { opacity: 0; }
/* While a popup is open, lock the page so only the dialog scrolls (and the
   header behind it cannot add stray scrollbars). */
html.gdc-tp-lock { overflow: hidden !important; }

/* ── Dialog — slides + scales in; children stagger after it ─────────────── */
.gdc-tp-dialog {
    --gph-accent: #89C2E0;
    position: relative;
    width: min(460px, 100%);
    max-height: 92vh;
    overflow-x: hidden;
    overflow-y: auto;
    padding: 30px 28px 24px;
    border-radius: 24px;
    border: 1px solid rgba(255,255,255,0.08);
    background: linear-gradient(165deg, #0d1320 0%, #080b12 100%);
    /* Accent-tinted bloom + inner glow ties each popup to its card colour */
    box-shadow: 0 40px 120px rgba(0,0,0,0.6),
                0 0 0 1px rgba(255,255,255,0.03),
                inset 0 1px 0 rgba(255,255,255,0.04),
                inset 0 0 60px -30px var(--gph-accent),
                0 30px 90px -45px var(--gph-accent);
    color: #e2e8f0;
    opacity: 0;
    transform: translateY(28px) scale(0.94);
    filter: blur(6px);
    transition: transform 0.5s cubic-bezier(0.16,1,0.3,1),
                opacity 0.45s ease,
                filter 0.5s ease;
}
.gdc-tp-overlay.is-open .gdc-tp-dialog { opacity: 1; transform: none; filter: blur(0); }
/* Rotating neon kinetic rim — the header card border, on the popup frame.
   Uses the border-mask trick (works with the scrollable dialog) and an
   animated @property angle so the accent arc sweeps the rounded rectangle. */
@property --gdc-tp-angle { syntax: "<angle>"; inherits: false; initial-value: 0deg; }
.gdc-tp-dialog::before {
    content: "";
    position: absolute;
    inset: 0;
    border-radius: 24px;
    padding: 1.5px;
    background: conic-gradient(
        from var(--gdc-tp-angle, 0deg),
        transparent 0%,
        transparent 35%,
        var(--gph-accent) 50%,
        transparent 65%,
        transparent 100%
    );
    -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
            mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0);
    -webkit-mask-composite: xor;
            mask-composite: exclude;
    animation: gdcTpRimSpin 5s linear infinite;
    pointer-events: none;
    z-index: 1;
}
@keyframes gdcTpRimSpin { to { --gdc-tp-angle: 360deg; } }
/* Top edge scan-line that sweeps on open */
.gdc-tp-scan {
    position: absolute;
    left: 12px; right: 12px; top: 0;
    height: 2px;
    border-radius: 0 0 4px 4px;
    background: linear-gradient(90deg, transparent, var(--gph-accent), transparent);
    opacity: 0;
    transform: scaleX(0.2);
    transform-origin: center;
    animation: gdcTpScan 1.1s ease-out 0.15s forwards;
}
@keyframes gdcTpScan {
    0%   { opacity: 0; transform: scaleX(0.2); }
    35%  { opacity: 1; }
    100% { opacity: 0.55; transform: scaleX(1); }
}
.gdc-tp-close {
    position: absolute;
    top: 12px; right: 14px;
    width: 30px; height: 30px;
    display: flex; align-items: center; justify-content: center;
    border-radius: 50%;
    border: 1px solid rgba(255,255,255,0.12);
    background: rgba(255,255,255,0.05);
    color: #94a3b8;
    font-size: 20px; line-height: 1;
    cursor: pointer;
    transition: background 0.2s, color 0.2s, transform 0.2s;
    z-index: 2;
}
.gdc-tp-close:hover { background: rgba(255,255,255,0.1); color: #fff; transform: rotate(90deg); }

/* Each stacked row reveals in sequence — the dialog "builds itself". */
.gdc-tp-row {
    opacity: 0;
    transform: translateY(14px);
    animation: gdcTpRowIn 0.5s cubic-bezier(0.22,1,0.36,1) forwards;
    animation-delay: calc(0.18s + var(--i, 0) * 0.08s);
}
@keyframes gdcTpRowIn { to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) {
    .gdc-tp-dialog { filter: none !important; transition: opacity 0.2s ease !important; transform: none !important; }
    .gdc-tp-dialog::before { animation: none !important; }
    .gdc-tp-scan, .gdc-tp-row { animation: none !important; opacity: 1 !important; transform: none !important; }
}

/* Head */
.gdc-tp-head {
    display: flex;
    gap: 14px;
    align-items: flex-start;
    padding-right: 30px;
}
.gdc-tp-head h2 { margin: 0; font-size: 1.15rem; font-weight: 900; color: #fff; }
.gdc-tp-tag { margin: 5px 0 0; font-size: 0.78rem; color: #94a3b8; line-height: 1.4; }
.gdc-tp-tag strong { color: var(--gph-accent); }
.gdc-tp-badge {
    flex-shrink: 0;
    width: 46px; height: 46px;
    display: flex; align-items: center; justify-content: center;
    border-radius: 14px;
    border: 1px solid var(--gph-accent);
    background: rgba(255,255,255,0.04);
    color: var(--gph-accent);
    font-size: 22px;
    box-shadow: inset 0 0 16px -6px var(--gph-accent), 0 0 18px -8px var(--gph-accent);
}
.gdc-tp-badge svg { width: 24px; height: 24px; }

/* Current-balance strip */
.gdc-tp-balance {
    margin-top: 16px;
    font-family: monospace;
    font-size: 0.7rem;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    color: #64748b;
}
.gdc-tp-balance strong { color: #e2e8f0; font-size: 0.92rem; }

/* Benefit list (DGEN sales page) */
.gdc-tp-benefits { margin-top: 16px; display: flex; flex-direction: column; gap: 10px; }
.gdc-tp-benefit {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    padding: 11px 13px;
    border-radius: 12px;
    border: 1px solid rgba(255,255,255,0.06);
    background: rgba(255,255,255,0.025);
}
.gdc-tp-benefit svg { width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px; color: var(--gph-accent); }
.gdc-tp-benefit span { display: flex; flex-direction: column; font-size: 0.74rem; color: #94a3b8; line-height: 1.45; }
.gdc-tp-benefit strong { margin-bottom: 2px; color: #fff; font-size: 0.8rem; font-weight: 800; }

/* Amount selector */
.gdc-tp-label {
    margin: 18px 0 10px;
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.8px;
    text-transform: uppercase;
    color: #cbd5e1;
}
.gdc-tp-chips { display: flex; flex-wrap: wrap; gap: 8px; }
.gdc-tp-chip {
    flex: 1 1 auto;
    min-width: 68px;
    padding: 11px 10px;
    border-radius: 12px;
    border: 1px solid rgba(255,255,255,0.1);
    background: rgba(255,255,255,0.03);
    color: #e2e8f0;
    font-size: 0.85rem;
    font-weight: 800;
    cursor: pointer;
    transition: border-color 0.18s, background 0.18s, transform 0.15s, box-shadow 0.2s;
}
.gdc-tp-chip small {
    display: block;
    margin-top: 3px;
    font-size: 0.55rem;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: #64748b;
}
.gdc-tp-chip:hover { border-color: var(--gph-accent); transform: translateY(-1px); }
.gdc-tp-chip.is-active {
    border-color: var(--gph-accent);
    background: rgba(255,255,255,0.06);
    color: #fff;
    box-shadow: inset 0 0 0 1px var(--gph-accent), 0 6px 18px -8px var(--gph-accent);
}
.gdc-tp-chip.is-active small { color: var(--gph-accent); }
.gdc-tp-chips--pkg .gdc-tp-chip { flex: 1 1 140px; text-align: left; padding: 12px 14px; font-size: 1rem; }
.gdc-tp-pkg-name {
    display: block;
    margin-bottom: 4px;
    font-size: 0.62rem;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: #94a3b8;
}
.gdc-tp-chip.is-active .gdc-tp-pkg-name { color: #e2e8f0; }
.gdc-tp-custom {
    margin-top: 10px;
    width: 100%;
    box-sizing: border-box;
    padding: 11px 14px;
    border-radius: 12px;
    border: 1px solid rgba(255,255,255,0.1) !important;
    background: rgba(255,255,255,0.03) !important;
    color: #fff !important;
    font-size: 0.9rem;
    font-weight: 700;
}
.gdc-tp-custom:focus { outline: none; border-color: var(--gph-accent) !important; }

/* Total strip */
.gdc-tp-total {
    margin-top: 16px;
    padding: 13px 16px;
    display: flex;
    align-items: baseline;
    gap: 8px;
    border-radius: 12px;
    border: 1px dashed rgba(255,255,255,0.12);
    background: rgba(255,255,255,0.03);
    font-family: monospace;
    font-size: 0.72rem;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: #64748b;
}
.gdc-tp-total strong { font-family: "Inter", sans-serif; font-size: 1.5rem; letter-spacing: 0; color: #fff; }
.gdc-tp-total small { margin-left: auto; font-size: 0.66rem; text-transform: none; color: #64748b; }

/* Primary CTA — glossy, glowing, unmistakably a button */
.gdc-tp-cta {
    margin-top: 20px;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 17px 22px;
    border: 0;
    border-radius: 14px;
    background:
        linear-gradient(180deg, rgba(255,255,255,0.22), rgba(255,255,255,0) 46%),
        var(--gph-accent, var(--gph-blue));
    color: #06080d;
    font-family: "Inter", sans-serif;
    font-size: 0.86rem;
    font-weight: 900;
    letter-spacing: 1.2px;
    text-transform: uppercase;
    cursor: pointer;
    box-shadow:
        0 14px 34px -10px var(--gph-accent, var(--gph-blue)),
        0 0 0 1px rgba(255,255,255,0.08) inset,
        inset 0 1px 0 rgba(255,255,255,0.4);
    transition: transform 0.18s cubic-bezier(0.22,1,0.36,1), box-shadow 0.25s, filter 0.2s;
}
.gdc-tp-cta svg { width: 19px; height: 19px; transition: transform 0.25s; }
.gdc-tp-cta:hover {
    transform: translateY(-2px);
    filter: brightness(1.07) saturate(1.05);
    box-shadow:
        0 20px 46px -12px var(--gph-accent, var(--gph-blue)),
        inset 0 1px 0 rgba(255,255,255,0.5);
}
.gdc-tp-cta:hover svg { transform: translateX(5px); }
.gdc-tp-cta:active { transform: translateY(0) scale(0.99); }

.gdc-tp-foot {
    margin-top: 14px;
    text-align: center;
    font-size: 0.66rem;
    letter-spacing: 0.3px;
    color: #475569;
}
.gdc-tp-alt {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid rgba(255,255,255,0.07);
    text-align: center;
    font-size: 0.74rem;
    color: #64748b;
}
.gdc-tp-alt a {
    color: var(--gph-accent);
    font-weight: 800;
    text-decoration: none;
    white-space: nowrap;
}
.gdc-tp-alt a:hover { text-decoration: underline; }

/* ── Embedded secure-checkout view (iframe inside the popup) ─────────────── */
.gdc-tp-dialog--checkout {
    width: min(1080px, 100%);
    height: min(90vh, 920px);
    padding: 0;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}
.gdc-tp-cobar {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 15px 20px;
    font-size: 0.7rem;
    font-weight: 900;
    letter-spacing: 1.6px;
    text-transform: uppercase;
    color: #cbd5e1;
    border-bottom: 1px solid rgba(255,255,255,0.07);
    background: rgba(255,255,255,0.02);
}
.gdc-tp-cobar__dot {
    width: 8px; height: 8px;
    border-radius: 50%;
    background: var(--gph-accent);
    box-shadow: 0 0 10px var(--gph-accent);
    animation: gdcNavBeacon 1.6s ease-in-out infinite;
}
.gdc-tp-frame {
    flex: 1 1 auto;
    width: 100%;
    border: 0;
    background: #0a0f1a;
    opacity: 0;
    transition: opacity 0.3s ease;
}
.gdc-tp-frame.is-loaded { opacity: 1; }
.gdc-tp-loading {
    position: absolute;
    inset: 52px 0 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 16px;
    color: #64748b;
    font-size: 0.8rem;
    letter-spacing: 0.5px;
}
.gdc-tp-spinner {
    width: 38px; height: 38px;
    border-radius: 50%;
    border: 3px solid rgba(255,255,255,0.1);
    border-top-color: var(--gph-accent);
    animation: gdcTpSpin 0.8s linear infinite;
}
@keyframes gdcTpSpin { to { transform: rotate(360deg); } }
.gdc-tp-dialog--checkout .gdc-tp-foot {
    flex: 0 0 auto;
    margin: 0;
    padding: 10px 20px 14px;
    border-top: 1px solid rgba(255,255,255,0.06);
}
.gdc-tp-dialog--checkout .gdc-tp-foot a { color: var(--gph-accent); font-weight: 700; text-decoration: none; }
.gdc-tp-dialog--checkout .gdc-tp-foot a:hover { text-decoration: underline; }

/* ── Spend / Shop popup — wide cinematic frame embedding /shop ──────────── */
.gdc-tp-dialog--shop {
    width: min(1180px, 96vw);
    height: min(92vh, 980px);
    padding: 0;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}
.gdc-tp-frame--shop {
    flex: 1 1 auto;
    width: 100%;
    border: 0;
    background: #0a0f1a;
    opacity: 0;
    transition: opacity 0.5s ease;
}
.gdc-tp-frame--shop.is-loaded { opacity: 1; }
.gdc-tp-dialog--shop .gdc-tp-foot {
    flex: 0 0 auto;
    margin: 0;
    padding: 10px 20px 14px;
    border-top: 1px solid rgba(255,255,255,0.06);
}
.gdc-tp-dialog--shop .gdc-tp-foot a { color: var(--gph-accent); font-weight: 700; text-decoration: none; }
.gdc-tp-dialog--shop .gdc-tp-foot a:hover { text-decoration: underline; }
@media (max-width: 480px) {
    .gdc-tp-dialog--shop { padding: 0; height: 94vh; }
}

/* ── Page popups (Earn / Retainers / AI Builder Tokens) — the page content itself
   content mounted in the popup (no iframe). The dialog drops its entrance
   transform/filter once open so fixed-position layers inside the page (its
   checkout modal, member modals) cover the screen, not just the dialog. */
.gdc-tp-dialog.gdc-tp-dialog--page {
    width: min(1180px, 96vw);
    height: min(92vh, 980px);
    padding: 0;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}
.gdc-tp-overlay.is-open .gdc-tp-dialog--page { filter: none; }
.gdc-tp-pagebody {
    position: relative;
    flex: 1 1 auto;
    min-height: 0;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
    background: #05070a;
    opacity: 0;
    transition: opacity 0.4s ease;
}
.gdc-tp-pagebody.is-loaded { opacity: 1; }
.gdc-page-content .gat-wrap,
.gdc-page-content .grt-wrap { width: auto !important; left: auto !important; margin-left: 0 !important; }
.gdc-page-content .gat-hero,
.gdc-page-content .grt-hero { min-height: 0 !important; padding-top: 28px !important; padding-bottom: 28px !important; }
.gdc-page-content .gat-nav,
.gdc-page-content .grt-nav { display: none !important; }
.gdc-page-content .gat-sec,
.gdc-page-content .grt-sec { scroll-margin-top: 12px !important; }
/* Wallet Buy tab (reward-programs): the same page, mounted by window.gdcPagePanel. */
.gw-buy__page { border-radius: 18px; overflow: hidden; background: #05070a; }
.gw-buy__page.is-loading { min-height: 320px; display: flex; align-items: center; justify-content: center; }
.gw-buy__page.is-loading::before { content: ""; width: 38px; height: 38px; border-radius: 50%; border: 3px solid rgba(255,255,255,0.1); border-top-color: #89C2E0; animation: gdcTpSpin 0.8s linear infinite; }
.gw-buy__page-msg { padding: 24px; text-align: center; color: #94a3b8; }
.gdc-tp-pagebody--earn { padding: 18px; background: #0b0e14; color: #e2e8f0; }
.gdc-tp-dialog--page .gdc-tp-foot {
    flex: 0 0 auto;
    margin: 0;
    padding: 10px 20px 14px;
    border-top: 1px solid rgba(255,255,255,0.06);
}
.gdc-tp-dialog--page .gdc-tp-foot a { color: var(--gph-accent); font-weight: 700; text-decoration: none; }
.gdc-tp-dialog--page .gdc-tp-foot a:hover { text-decoration: underline; }
@media (max-width: 480px) {
    .gdc-tp-dialog.gdc-tp-dialog--page { padding: 0; height: 94vh; border-radius: 20px; }
    .gdc-tp-pagebody--earn { padding: 12px; }
}

/* ── Embedded wallet card atop the DGEN popup ──────────────────────────────
   Widen the dialog so the wallet card breathes, neutralise the wallet-plugin
   outer .gend-wallet chrome (we only want the card), and reflow the card to a
   wrap layout so it never overflows the narrower popup width. */
.gdc-tp-dialog--wallet { width: min(720px, 96vw); }
.gdc-tp-walletcard {
    width: 100%;
    margin-bottom: 26px;
    padding-bottom: 26px;
    border-bottom: 1px solid rgba(255,255,255,0.08);
}
.gdc-tp-walletcard .gend-wallet {
    background: none !important;
    border: 0 !important;
    box-shadow: none !important;
    padding: 0 !important;
    margin: 0 !important;
    max-width: none !important;
    width: 100% !important;
}
.gdc-tp-walletcard .gend-wallet__card-inner {
    display: flex !important;
    flex-wrap: wrap;
    align-items: center;
    gap: 14px 20px;
}
.gdc-tp-walletcard .gend-wallet__card-actions {
    flex: 1 1 100%;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    gap: 8px;
}
/* Embed shows ONLY the DGEN card — hide tabs, the overview hero, other panels
   and every non-transact balance card from the relocated full wallet. */
.gdc-tp-walletcard .gend-wallet__tabs,
.gdc-tp-walletcard .gw-hero,
.gdc-tp-walletcard .economy-control-section,
.gdc-tp-walletcard .gend-wallet__panel:not(#gwp-overview),
.gdc-tp-walletcard .gend-wallet__balance-card:not([data-point-type="transact"]) {
    display: none !important;
}
.gdc-tp-walletcard .gend-wallet__panel,
.gdc-tp-walletcard .gend-wallet__balances {
    padding: 0 !important;
    margin: 0 !important;
    background: none !important;
    border: 0 !important;
    display: block !important;
}
/* The wallet action modals append to <body>; lift them above the popup overlay. */
body.gw-modal-open .gw-modal-backdrop,
body.gw-modal-open .gw-modal {
    z-index: 2147483647 !important;
}

@media (max-width: 480px) {
    .gdc-tp-dialog { padding: 26px 20px 20px; border-radius: 20px; }
    .gdc-tp-dialog--checkout { padding: 0; height: 92vh; }
    .gdc-tp-head h2 { font-size: 1.05rem; }
}

/* Honor reduced-motion */
@media (prefers-reduced-motion: reduce) {
    .gdc-topup-btn,
    .gdc-tp-row,
    .gdc-tp-scan,
    .gdc-tp-dialog,
    .gdc-tp-overlay {
        animation: none !important;
        transition: none !important;
        opacity: 1 !important;
        transform: none !important;
    }
}
';
}

// ─── Global Youzify CSS (all pages) ──────────────────────────────────────────

function gend_society_global_youzify_css() {
    return '
/* ════════════════════════════════════════════════════════════════════════
   GDC GLOBAL — dark terminal palette across all BuddyPress / Youzify pages
   Scope: .youzify root (directories, activity, group pages, profile pages)
   ════════════════════════════════════════════════════════════════════════ */

/* ── 0. Leo chat widget hard-exemption ───────────────────────────────────
   backdrop-filter on ancestor elements creates a new containing block for
   position:fixed children, which can trap and clip the chat widget.
   Explicitly protect <aipa-widget> so none of our rules ever touch it.   */
aipa-widget,
aipa-widget * {
    backdrop-filter: none !important;
    -webkit-backdrop-filter: none !important;
}
aipa-widget {
    display: block !important;
    visibility: visible !important;
    position: fixed !important;
    z-index: 2147483645 !important;
    contain: none !important;
}

/* ── 1. Page background ──────────────────────────────────────────────── */
body.buddypress,
body.bp-user,
body.bp-directory,
body.buddypress-page,
#youzify,
#youzify-bp,
.youzify {
    background: #080b11 !important;
}
.youzify .youzify-content,
.youzify .youzify-page-main-content,
.youzify .youzify-main-column,
.youzify .youzify-sidebar-column,
.youzify .youzify-group-content,
.youzify .youzify-inner-content,
.youzify .youzify-column-content {
    background: transparent !important;
}

/* ── 2. CSS custom-property palette (cascades to most child elements) ── */
.youzify {
    --yzfy-body-color:                 #080b11;
    --yzfy-primary-color:              #e2e8f0;
    --yzfy-secondary-color:            #94a3b8;
    --yzfy-text-color:                 #cbd5e1;
    --yzfy-subtext-color:              #64748b;
    --yzfy-heading-color:              #ffffff;
    --yzfy-card-bg-color:              rgba(11,14,20,0.82);
    --yzfy-card-secondary-bg-color:    rgba(255,255,255,0.04);
    --yzfy-primary-border-color:       rgba(255,255,255,0.08);
    --yzfy-icon-color:                 #89C2E0;
    --yzfy-icon-bg-color:              rgba(137,194,224,0.1);
    --yzfy-button-bg-color:            rgba(255,255,255,0.06);
    --yzfy-button-text-color:          #e2e8f0;
    --yzfy-tab-text-color:             #ffffff;
    --yzfy-tab-bg-color:               rgba(255,255,255,0.06);
    --yzfy-shadow-color:               rgba(0,0,0,0.5);
    --yzfy-option-input-bg-color:      #0b0e14;
    --yzfy-option-input-color:         #cbd5e1;
    --yzfy-notice-primary-bg-color:    rgba(255,255,255,0.04);
    --yzfy-notice-primary-text-color:  #cbd5e1;
    --yzfy-menu-link-color:            #94a3b8;
    --yzfy-menu-icons-color:           #89C2E0;
    font-family: "Inter", sans-serif;
    color: #cbd5e1;
}

/* ══ NAVIGATION BARS (directory filter, tab rows) ════════════════════════ */

/* Primary tab bar used by directories + activity + group nav */
/* NOTE: no backdrop-filter here — these sit high in the DOM tree and
   backdrop-filter creates a new containing block that traps position:fixed
   children (e.g. the Leo AI chat widget), clipping them off-screen. */
.youzify .youzify-directory-filter,
.youzify .item-list-tabs:not(.activity-type-tabs-subnav) {
    background: rgba(8,11,17,0.9) !important;
    border-color: rgba(255,255,255,0.08) !important;
}
/* Sub-nav / secondary filter row */
.youzify .item-list-tabs.activity-type-tabs-subnav,
.youzify #subnav {
    background: rgba(11,14,20,0.85) !important;
    border-color: rgba(255,255,255,0.06) !important;
}
/* Tab link text */
.youzify div.item-list-tabs li a,
.youzify div.item-list-tabs li a span {
    color: #64748b !important;
}
.youzify div.item-list-tabs li.selected > a,
.youzify div.item-list-tabs li.current > a {
    color: #b608c9 !important;
    border-bottom-color: #b608c9 !important;
}
.youzify div.item-list-tabs li a:hover {
    color: rgba(255,255,255,0.75) !important;
}
/* Count badge in tabs */
.youzify div.item-list-tabs li a span {
    background: rgba(255,255,255,0.07) !important;
    border: 1px solid rgba(255,255,255,0.1) !important;
    border-radius: 20px;
    padding: 1px 7px;
    font-size: 0.65rem;
}
.youzify div.item-list-tabs li.selected a span,
.youzify div.item-list-tabs li.current a span {
    background: rgba(182,8,201,0.18) !important;
    border-color: rgba(182,8,201,0.4) !important;
    color: #b608c9 !important;
}
/* Search field inside filter bars */
.youzify .dir-search input[type="search"],
.youzify .dir-search input[type="text"],
.youzify .youzify-activity-search input {
    background: rgba(255,255,255,0.04) !important;
    border: 1px solid rgba(255,255,255,0.1) !important;
    color: #e2e8f0 !important;
    border-radius: 8px !important;
}
.youzify .dir-search input::placeholder,
.youzify .youzify-activity-search input::placeholder { color: #64748b !important; }

/* Sort / filter dropdowns */
.youzify .youzify-bar-select,
.youzify div.item-list-tabs .nice-select {
    background: rgba(255,255,255,0.05) !important;
    border-color: rgba(255,255,255,0.1) !important;
    color: #94a3b8 !important;
    border-radius: 8px !important;
}

/* ══ DIRECTORY CARDS — Groups & Members ══════════════════════════════════ */

/* Group & member list items */
.youzify #youzify-groups-list > li,
.youzify #youzify-members-list > li,
.youzify .item-list > li {
    background: rgba(11,14,20,0.78) !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    border-radius: 14px !important;
    box-shadow: 0 4px 24px rgba(0,0,0,0.35) !important;
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    transition: border-color 0.25s, box-shadow 0.25s;
    margin-bottom: 12px;
    color: #cbd5e1;
}
.youzify #youzify-groups-list > li:hover,
.youzify #youzify-members-list > li:hover,
.youzify .item-list > li:hover {
    border-color: rgba(137,194,224,0.3) !important;
    box-shadow: 0 4px 32px rgba(137,194,224,0.08) !important;
}

/* Card inner data wrappers */
.youzify .youzify-group-data,
.youzify .youzify-user-data {
    background: transparent !important;
}

/* Item title links */
.youzify .item-list .item-title a,
.youzify .item-list .item-title {
    color: #ffffff !important;
    font-weight: 700;
}
.youzify .item-list .item-title a:hover {
    color: #89C2E0 !important;
}

/* Item meta / description */
.youzify .item-list .item-meta,
.youzify .item-list .item-desc,
.youzify .item-list .desc,
.youzify .item-list .activity {
    color: #64748b !important;
    font-size: 0.78rem;
}

/* Group status badge */
.youzify .item-list .group-status {
    color: #b608c9 !important;
    font-family: monospace;
    font-size: 0.6rem;
    letter-spacing: 1px;
    text-transform: uppercase;
}

/* Action buttons on cards */
.youzify .item-list .action a,
.youzify .item-list .generic-button a,
.youzify .youzify-user-actions a,
.youzify .youzify-user-actions button {
    background: rgba(255,255,255,0.06) !important;
    border: 1px solid rgba(255,255,255,0.12) !important;
    color: #e2e8f0 !important;
    border-radius: 10px !important;
    font-size: 0.7rem !important;
    font-weight: 700 !important;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    transition: border-color 0.2s, background 0.2s;
}
.youzify .item-list .action a:hover,
.youzify .item-list .generic-button a:hover,
.youzify .youzify-user-actions a:hover {
    background: rgba(137,194,224,0.1) !important;
    border-color: rgba(137,194,224,0.4) !important;
    color: #89C2E0 !important;
}

/* Group cover in card */
.youzify .youzify-group-cover-image,
.youzify .youzify-user-cover {
    border-radius: 10px 10px 0 0;
    overflow: hidden;
}

/* ══ SIDEBAR WIDGETS ═════════════════════════════════════════════════════ */

.youzify .youzify-sidebar .widget,
.youzify .youzify-sidebar .widget-content {
    background: rgba(11,14,20,0.78) !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    border-radius: 14px !important;
    box-shadow: 0 4px 24px rgba(0,0,0,0.35) !important;
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
}
.youzify .youzify-sidebar .widget-content .widget-title {
    color: #ffffff !important;
    font-family: monospace !important;
    font-size: 0.65rem !important;
    letter-spacing: 2px !important;
    text-transform: uppercase !important;
    border-bottom: 1px solid rgba(255,255,255,0.08) !important;
    padding-bottom: 10px !important;
}
.youzify .youzify-sidebar .widget-content .widget-title::before,
.youzify .youzify-sidebar .widget-content .widget-title::after {
    color: #b608c9 !important;
}
.youzify .youzify-sidebar .item-list li {
    border-bottom: 1px solid rgba(255,255,255,0.05) !important;
    color: #94a3b8 !important;
}
.youzify .youzify-sidebar .item-list li a {
    color: #e2e8f0 !important;
}
.youzify .youzify-sidebar .item-list li a:hover {
    color: #89C2E0 !important;
}

/* ══ ACTIVITY FEED PAGE ══════════════════════════════════════════════════ */

/* Activity stream wrapper */
.youzify.youzify-global-wall .activity,
.youzify .activity {
    background: transparent !important;
}

/* Activity post box */
.youzify .activity-update-form,
.youzify #whats-new-form,
.youzify .youzify-new-post-form {
    background: rgba(11,14,20,0.8) !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    border-radius: 14px !important;
    padding: 16px !important;
}
.youzify #whats-new,
.youzify .youzify-post-field {
    background: rgba(255,255,255,0.04) !important;
    border: 1px solid rgba(255,255,255,0.1) !important;
    color: #e2e8f0 !important;
    border-radius: 8px;
}
.youzify #whats-new::placeholder,
.youzify .youzify-post-field::placeholder { color: #64748b !important; }

/* Activity list items */
.youzify #activity-stream .activity-list > li,
.youzify .activity-list > li {
    background: rgba(11,14,20,0.78) !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    border-radius: 14px !important;
    box-shadow: 0 4px 24px rgba(0,0,0,0.3) !important;
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    margin-bottom: 14px;
}
.youzify #activity-stream .activity-list > li:hover,
.youzify .activity-list > li:hover {
    border-color: rgba(137,194,224,0.2) !important;
}
.youzify .activity-content,
.youzify .activity-header {
    background: transparent !important;
}
.youzify .activity-header p,
.youzify .activity-header a {
    color: #94a3b8 !important;
}
.youzify .activity-header a:hover { color: #89C2E0 !important; }
.youzify .activity-content .activity-inner,
.youzify .activity-content .activity-inner p {
    color: #cbd5e1 !important;
}
/* Activity meta (like / comment links) */
.youzify .activity-meta a {
    color: #64748b !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    border-radius: 8px;
    padding: 4px 10px;
    font-size: 0.7rem;
    font-weight: 700;
    transition: color 0.2s, border-color 0.2s;
}
.youzify .activity-meta a:hover,
.youzify .activity-meta a.selected {
    color: #b608c9 !important;
    border-color: rgba(182,8,201,0.4) !important;
}

/* Comment thread inside activity */
.youzify .ac-form,
.youzify .activity-comments {
    background: rgba(255,255,255,0.02) !important;
    border-top: 1px solid rgba(255,255,255,0.06) !important;
}
.youzify .ac-form textarea,
.youzify .ac-form input {
    background: rgba(11,14,20,0.8) !important;
    border: 1px solid rgba(255,255,255,0.1) !important;
    color: #e2e8f0 !important;
    border-radius: 8px;
}
.youzify .activity-comments .acomment-meta { color: #64748b !important; }
.youzify .activity-comments .acomment-content { color: #cbd5e1 !important; }

/* ══ GROUP PAGES ═════════════════════════════════════════════════════════ */

/* Group header banner */
.youzify.youzify-group #youzify-group-header,
.youzify .youzify-group-header {
    background: rgba(8,11,17,0.9) !important;
    border-bottom: 1px solid rgba(255,255,255,0.08) !important;
    /* No backdrop-filter — high in the group page DOM tree */
}

/* Group header text */
.youzify #youzify-group-header .item-title,
.youzify #youzify-group-header .item-title a {
    color: #ffffff !important;
    font-weight: 800;
}
.youzify #youzify-group-header .item-meta { color: #64748b !important; }
.youzify #youzify-group-header .group-status {
    color: #b608c9 !important;
    font-family: monospace;
    font-size: 0.65rem;
    letter-spacing: 1px;
    text-transform: uppercase;
}

/* Group sub-navigation */
.youzify.youzify-group #youzify-profile-navmenu,
.youzify.youzify-group #subnav {
    background: rgba(8,11,17,0.85) !important;
    border-color: rgba(255,255,255,0.08) !important;
}

/* Group content panels */
.youzify.youzify-group .youzify-widget {
    background: rgba(11,14,20,0.78) !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    border-radius: 14px !important;
    box-shadow: 0 4px 24px rgba(0,0,0,0.35) !important;
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    margin-bottom: 16px;
}
.youzify.youzify-group .youzify-widget-head {
    background: rgba(255,255,255,0.03) !important;
    border-bottom: 1px solid rgba(255,255,255,0.07) !important;
    padding: 14px 20px !important;
}
.youzify.youzify-group .youzify-widget-title {
    color: #fff !important;
    font-family: monospace !important;
    font-size: 0.65rem !important;
    font-weight: 700 !important;
    letter-spacing: 2px !important;
    text-transform: uppercase !important;
    margin: 0 !important;
}

/* Group admin settings panels */
.youzify .youzify-group-settings-tab {
    background: rgba(11,14,20,0.78) !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    border-radius: 14px !important;
    padding: 24px !important;
}
.youzify .youzify-group-field-item label {
    color: #64748b !important;
    font-family: monospace;
    font-size: 0.65rem;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}
.youzify .youzify-group-field-item input,
.youzify .youzify-group-field-item textarea,
.youzify .youzify-group-field-item select {
    background: rgba(255,255,255,0.04) !important;
    border: 1px solid rgba(255,255,255,0.1) !important;
    color: #e2e8f0 !important;
    border-radius: 8px;
}
.youzify .youzify-group-submit-form .button,
.youzify .youzify-group-submit-form button {
    background: rgba(182,8,201,0.15) !important;
    border: 1px solid rgba(182,8,201,0.4) !important;
    color: #b608c9 !important;
    border-radius: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
}

/* Group member cards inside group pages */
.youzify.youzify-group .members-list > li {
    background: rgba(255,255,255,0.02) !important;
    border: 1px solid rgba(255,255,255,0.07) !important;
    border-radius: 10px !important;
    margin-bottom: 8px;
    color: #cbd5e1;
}

/* ══ SHARED — PAGINATION, FEEDBACK, FORMS ════════════════════════════════ */

.youzify .pagination-links a,
.youzify .pagination-links span {
    background: rgba(255,255,255,0.04) !important;
    border: 1px solid rgba(255,255,255,0.08) !important;
    color: #94a3b8 !important;
    border-radius: 8px;
}
.youzify .pagination-links .current {
    background: rgba(182,8,201,0.15) !important;
    border-color: rgba(182,8,201,0.35) !important;
    color: #b608c9 !important;
}

.youzify .bp-feedback.info,
.youzify .youzify-no-data,
.youzify #message.info {
    background: rgba(255,255,255,0.02) !important;
    border: 1px dashed rgba(255,255,255,0.1) !important;
    border-radius: 12px;
    color: #64748b !important;
}

/* Generic form elements across all BP pages */
.youzify input[type="text"],
.youzify input[type="email"],
.youzify input[type="password"],
.youzify textarea,
.youzify select {
    background: rgba(255,255,255,0.04) !important;
    border: 1px solid rgba(255,255,255,0.1) !important;
    color: #e2e8f0 !important;
}
.youzify input::placeholder,
.youzify textarea::placeholder { color: #64748b !important; }

/* Mobile nav bar */
.youzify .youzify-mobile-nav {
    background: rgba(8,11,17,0.95) !important;
    border-color: rgba(255,255,255,0.08) !important;
}
.youzify .youzify-mobile-nav-container a {
    color: #94a3b8 !important;
}
';
}
