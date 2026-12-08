<?php
/**
 * The "Profile not found" page, built in the GenD Builder (owner 2026-12-01: "on the profile page should be able to
 * build the profile page that is shown when a profile can't be found").
 *
 * A gs_dash_page (meta _gs_profile_404) designed like any page. While it is published it is shown, between the site
 * header and footer, wherever the social network would show its not-found profile; until then the plugin's own page
 * (message, button, photo, cover from Profile Pages) shows as before.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The page. */
function gend_society_p404_page( $any = false ) {
	$ids = get_posts(
		array(
			'post_type'      => 'gs_dash_page',
			'post_status'    => $any ? array( 'publish', 'draft' ) : 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_gs_profile_404', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one post.
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	return $ids ? get_post( (int) $ids[0] ) : null;
}

/** Its starting design: today's wording, photo and cover. */
function gend_society_p404_default() {
	$o      = function_exists( 'gend_society_sp_not_found' ) ? (array) gend_society_sp_not_found() : array();
	$desc   = trim( (string) ( $o['desc'] ?? '' ) ) ?: __( 'We’re sorry, the profile you’re looking for cannot be found.', 'gend-society' );
	$button = trim( (string) ( $o['button'] ?? '' ) ) ?: __( 'Go back home', 'gend-society' );
	$photo  = (string) ( $o['photo'] ?? '' );
	$cover  = (string) ( $o['cover'] ?? '' );
	$bg     = $cover ? 'background:linear-gradient(180deg,rgba(0,0,0,.35),rgba(0,0,0,.75)),url(' . esc_url( $cover ) . ') center/cover no-repeat;' : '';
	$img    = $photo ? '<img data-gsb="widget" src="' . esc_url( $photo ) . '" alt="" style="width:120px;height:120px;border-radius:50%;object-fit:cover;margin:0 auto;">' : '';
	return "<!-- wp:html -->\n" . '<section data-gsb="section" class="gsb-section alignfull gs-p404" style="min-height:70vh;display:flex;align-items:center;justify-content:center;padding:96px 24px;' . $bg . '">'
		. '<div data-gsb="container" class="gsb-c" style="max-width:640px;margin:0 auto;text-align:center;gap:18px;align-items:center;">'
		. $img
		. '<p data-gsb="widget" style="margin:0;font-size:13px;letter-spacing:.24em;text-transform:uppercase;opacity:.7;">' . esc_html__( 'Profile not found', 'gend-society' ) . '</p>'
		. '<h1 data-gsb="widget" style="margin:0;font-size:96px;line-height:1;">404</h1>'
		. '<p data-gsb="widget" style="margin:0;font-size:18px;opacity:.85;">' . esc_html( $desc ) . '</p>'
		. '<div data-gsb="container" class="gsb-c" style="flex-direction:row;flex-wrap:wrap;gap:12px;justify-content:center;">'
		. '<a data-gsb="widget" data-gsb-kind="button" class="gsb-btn gsb-btn--primary" href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( $button ) . '</a>'
		. ( function_exists( 'bp_get_members_directory_permalink' ) ? '<a data-gsb="widget" data-gsb-kind="button" class="gsb-btn" href="' . esc_url( bp_get_members_directory_permalink() ) . '">' . esc_html__( 'Browse members', 'gend-society' ) . '</a>' : '' )
		. '</div></div></section>' . "\n<!-- /wp:html -->";
}

// On the site: before the social network draws its own not-found profile.
add_filter(
	'youzify_template',
	static function ( $template ) {
		if ( ! function_exists( 'youzify_is_404_profile' ) || ! youzify_is_404_profile() ) {
			return $template;
		}
		$p = gend_society_p404_page();
		if ( ! $p ) {
			return $template;
		}
		global $wp_query;
		status_header( 404 );
		$wp_query->is_404 = true;
		nocache_headers();
		$html = do_shortcode( do_blocks( $p->post_content ) );
		if ( function_exists( 'gend_builder_maybe_enqueue_runtime' ) ) {
			gend_builder_maybe_enqueue_runtime( $p->post_content, array() );
		}
		get_header();
		echo '<main class="gs-p404-page">' . $html . '</main>'; // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- the page's own builder content.
		get_footer();
		exit;
	},
	9
);

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-society/v1',
			'/profile-404-page',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'edit_theme_options' );
				},
				'callback'            => static function ( WP_REST_Request $r ) {
					$p = gend_society_p404_page( true );
					if ( $p && $r->get_param( 'remove' ) ) {
						wp_trash_post( $p->ID );
						return rest_ensure_response( array( 'removed' => true ) );
					}
					if ( ! $p ) {
						$id = wp_insert_post( wp_slash( array( 'post_type' => 'gs_dash_page', 'post_status' => 'publish', 'post_title' => __( 'Profile not found', 'gend-society' ), 'post_content' => gend_society_p404_default() ) ), true );
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						update_post_meta( $id, '_gs_profile_404', '1' );
						$p = get_post( $id );
					}
					return rest_ensure_response(
						array(
							'pageId'  => (int) $p->ID,
							'editUrl' => admin_url( 'post.php?post=' . (int) $p->ID . '&action=edit&gs_studio_embed=1' ),
							'viewUrl' => function_exists( 'bp_get_members_directory_permalink' ) ? trailingslashit( bp_get_members_directory_permalink() ) . 'no-such-member-404/' : '',
						)
					);
				},
			)
		);
	}
);
