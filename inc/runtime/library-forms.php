<?php
/**
 * Form slot for Canvas Library templates (round 6a, 2026-12-07).
 *
 * Templates never carry a <form>: a form or sign-in template holds one live widget,
 *   [gend_form_slot kind="contact|newsletter|booking|chat|signin|signup" form="<id>"]
 * which shows what this site has:
 *   - contact, newsletter, booking: the Talk Flows form chosen in the builder ([basic_form id]);
 *   - chat: a Talk Flows chat form ([chat_form id]);
 *   - signin: WordPress's own sign-in form (posts to wp-login.php, so the site's sign-in rules, lockouts and
 *     two-factor plugins apply), with the site's password reset and registration links, and gend.me sign-in where the
 *     site offers it;
 *   - signup: the site's own registration link (only when the site allows registration).
 * Until a form is chosen, or where the site has no Talk Flows, editors see a short note and visitors see nothing.
 * The builder's Form section lists the site's forms through GET gend-builder/v1/forms (edit_posts).
 * The look lives in assets/runtime/formslot.css (runtime module "formslot", loaded only where a slot appears).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Slot kinds and the Talk Flows shortcode (and post type) each one uses; '' = no Talk Flows form.
 *
 * @return array<string,string>
 */
function gend_society_form_slot_kinds() {
	return array(
		'contact'    => 'basic_form',
		'newsletter' => 'basic_form',
		'booking'    => 'basic_form',
		'chat'       => 'chat_form',
		'signin'     => '',
		'signup'     => '',
	);
}

/**
 * Whether the person looking may see the slot's editor notes (people who can edit the page it sits on).
 *
 * @return bool
 */
function gend_society_form_slot_editor() {
	$id = (int) get_the_ID();
	return $id ? current_user_can( 'edit_post', $id ) : current_user_can( 'edit_posts' );
}

/**
 * The slot's wrapper.
 *
 * @param string $kind  Slot kind.
 * @param string $inner HTML.
 * @param string $state '' or 'empty'.
 * @return string
 */
function gend_society_form_slot_wrap( $kind, $inner, $state = '' ) {
	return '<div class="gsl-fs gsl-fs--' . esc_attr( $kind ) . ( $state ? ' is-' . esc_attr( $state ) : '' ) . '">' . $inner . '</div>';
}

/**
 * An editor-only note inside the slot ('' for visitors).
 *
 * @param string $kind Slot kind.
 * @param string $text Plain text.
 * @param string $link Optional URL.
 * @param string $label Link label.
 * @return string
 */
function gend_society_form_slot_note( $kind, $text, $link = '', $label = '' ) {
	if ( ! gend_society_form_slot_editor() ) {
		return '';
	}
	$a = $link ? ' <a href="' . esc_url( $link ) . '">' . esc_html( $label ) . '</a>' : '';
	return gend_society_form_slot_wrap( $kind, '<p class="gsl-fs-note">' . esc_html( $text ) . $a . '</p>', 'empty' );
}

/**
 * Where a sign-in should return to: the page it sits on.
 *
 * @return string
 */
function gend_society_form_slot_here() {
	$id = (int) get_the_ID();
	$u  = $id ? get_permalink( $id ) : '';
	return $u ? $u : home_url( '/' );
}

/**
 * Renders [gend_form_slot].
 *
 * @param array|string $atts Shortcode attributes.
 * @return string
 */
function gend_society_form_slot( $atts ) {
	$a     = shortcode_atts(
		array(
			'kind'   => 'contact',
			'form'   => 0,
			'button' => '',
		),
		$atts,
		'gend_form_slot'
	);
	$kinds = gend_society_form_slot_kinds();
	$kind  = isset( $kinds[ $a['kind'] ] ) ? (string) $a['kind'] : 'contact';
	$here  = gend_society_form_slot_here();

	if ( 'signin' === $kind ) {
		if ( is_user_logged_in() ) {
			$u = wp_get_current_user();
			return gend_society_form_slot_wrap(
				$kind,
				'<p class="gsl-fs-done">' . esc_html( sprintf( /* translators: %s: name */ __( 'You are signed in as %s.', 'gend-society' ), $u->display_name ) )
				. ' <a href="' . esc_url( wp_logout_url( $here ) ) . '">' . esc_html__( 'Sign out', 'gend-society' ) . '</a></p>'
			);
		}
		$methods = function_exists( 'gend_society_login_methods' ) && function_exists( 'gend_society_oauth_should_intercept' ) && gend_society_oauth_should_intercept()
			? gend_society_login_methods() : 'site';
		$n       = wp_unique_id( 'gsl-fs-' );
		$html    = '';
		if ( 'gendme' !== $methods ) {
			$html .= wp_login_form(
				array(
					'echo'           => false,
					'redirect'       => $here,
					'form_id'        => $n,
					'id_username'    => $n . '-user',
					'id_password'    => $n . '-pass',
					'id_remember'    => $n . '-remember',
					'id_submit'      => $n . '-submit',
					'label_username' => __( 'Email or username', 'gend-society' ),
					'label_log_in'   => '' !== $a['button'] ? sanitize_text_field( $a['button'] ) : __( 'Sign in', 'gend-society' ),
					'remember'       => true,
				)
			);
		}
		$links = array();
		if ( 'gendme' !== $methods ) {
			$links[] = '<a href="' . esc_url( wp_lostpassword_url( $here ) ) . '">' . esc_html__( 'Forgot your password?', 'gend-society' ) . '</a>';
		}
		if ( 'site' !== $methods ) {
			$links[] = '<a class="gsl-fs-alt" href="' . esc_url( wp_login_url( $here ) ) . '">' . esc_html__( 'Continue with gend.me', 'gend-society' ) . '</a>';
		}
		if ( get_option( 'users_can_register' ) ) {
			$links[] = '<a href="' . esc_url( wp_registration_url() ) . '">' . esc_html__( 'Create an account', 'gend-society' ) . '</a>';
		}
		return gend_society_form_slot_wrap( $kind, $html . ( $links ? '<p class="gsl-fs-links">' . implode( '<span aria-hidden="true"> · </span>', $links ) . '</p>' : '' ) );
	}

	if ( 'signup' === $kind ) {
		if ( is_user_logged_in() ) {
			return gend_society_form_slot_note( $kind, __( 'Visitors see the sign-up button here (you are signed in).', 'gend-society' ) );
		}
		if ( ! get_option( 'users_can_register' ) ) {
			return gend_society_form_slot_note( $kind, __( 'This site does not take sign-ups yet, so visitors see nothing here. Turn on "Anyone can register" in Settings, General.', 'gend-society' ), admin_url( 'options-general.php' ), __( 'Open Settings', 'gend-society' ) );
		}
		$label = '' !== $a['button'] ? sanitize_text_field( $a['button'] ) : __( 'Create your account', 'gend-society' );
		return gend_society_form_slot_wrap(
			$kind,
			'<p class="gsl-fs-actions"><a class="gsb-btn gsb-btn--primary gsl-btn-lg" href="' . esc_url( wp_registration_url() ) . '">' . esc_html( $label ) . '</a></p>'
			. '<p class="gsl-fs-links">' . esc_html__( 'Already have an account?', 'gend-society' ) . ' <a href="' . esc_url( wp_login_url( $here ) ) . '">' . esc_html__( 'Sign in', 'gend-society' ) . '</a></p>'
		);
	}

	$tag = $kinds[ $kind ];
	if ( ! shortcode_exists( $tag ) || ! post_type_exists( $tag ) ) {
		return gend_society_form_slot_note( $kind, __( 'Forms come from Talk Flows, which this site does not have, so visitors see nothing here.', 'gend-society' ) );
	}
	$id = absint( $a['form'] );
	if ( ! $id || get_post_type( $id ) !== $tag || 'publish' !== get_post_status( $id ) ) {
		return gend_society_form_slot_note( $kind, __( 'Choose a form: select this block and pick one under Form. Visitors see nothing here until then.', 'gend-society' ) );
	}
	return gend_society_form_slot_wrap( $kind, do_shortcode( '[' . $tag . ' id="' . $id . '"]' ) );
}
add_shortcode( 'gend_form_slot', 'gend_society_form_slot' );

/**
 * The site's Talk Flows forms for the builder's Form section.
 *
 * @return array{talk_flows:bool,forms:array,new:array}
 */
function gend_society_form_slot_forms() {
	$out = array(
		'talk_flows' => false,
		'forms'      => array(),
		'new'        => array(),
	);
	foreach ( array( 'basic_form' => 'form', 'chat_form' => 'chat' ) as $type => $kind ) {
		if ( ! post_type_exists( $type ) || ! shortcode_exists( $type ) ) {
			continue;
		}
		$out['talk_flows'] = true;
		$ids               = get_posts(
			array(
				'post_type'        => $type,
				'post_status'      => 'publish',
				'numberposts'      => 200,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'fields'           => 'ids',
				'suppress_filters' => false,
			)
		);
		foreach ( $ids as $id ) {
			$out['forms'][] = array(
				'id'    => (int) $id,
				'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ),
				'type'  => $kind,
			);
		}
		$pto = get_post_type_object( $type );
		if ( $pto && current_user_can( $pto->cap->create_posts ) ) {
			$out['new'][ $kind ] = admin_url( 'post-new.php?post_type=' . $type );
		}
	}
	return $out;
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-builder/v1',
			'/forms',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
				'callback'            => static function () {
					return rest_ensure_response( gend_society_form_slot_forms() );
				},
			)
		);
	}
);

// Runtime module: the slot's look, wherever a slot is on the page (the raw shortcode before it runs, or its output).
add_filter(
	'gend_society_runtime_modules',
	static function ( $mods ) {
		$root = dirname( __DIR__, 2 );
		$file = $root . '/assets/runtime/formslot.css';
		if ( is_file( $file ) ) {
			$mods['formslot'] = array(
				'label' => 'Form slot',
				'sniff' => array( 'gend_form_slot', 'gsl-fs' ),
				'css'   => add_query_arg( 'v', (string) filemtime( $file ), plugins_url( 'assets/runtime/formslot.css', $root . '/gend-society.php' ) ),
				'js'    => null,
			);
		}
		return $mods;
	}
);
