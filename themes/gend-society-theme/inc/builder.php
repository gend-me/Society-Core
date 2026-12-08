<?php
/**
 * GenD Builder: the page builder that replaces the block editor.
 *
 * Pages, posts, products and proposals are edited on one visual workspace made of
 * Sections › Containers › Widgets. The builder works straight on the post's HTML
 * (one wp:html block per run of HTML), so pages built by the gend.me chat and pages
 * built by hand stay the same thing. Any other block (shortcode, query, template
 * part…) is kept as-is and shown as a live preview.
 *
 * How it plugs in:
 *  - The block editor is turned off for the builder's post types, so post.php is the
 *    classic screen. Its form, meta boxes (WooCommerce Product data, SEO, Affiliate
 *    networks…) and autosave keep working; the builder covers the screen and writes
 *    the HTML into the classic `content` field before every save.
 *  - The canvas is an iframe of the site's own front end (?gsb_canvas=<id>), so the
 *    page looks exactly as visitors see it.
 *  - Escape hatch: add &gsb=0 to the edit URL to open the block editor once.
 *
 * @package gend-society-theme
 */

defined( 'ABSPATH' ) || exit;

define( 'GEND_BUILDER_VERSION', '1.0.0' );

/**
 * Post types the builder edits.
 *
 * @return string[]
 */
function gend_builder_post_types() {
	return (array) apply_filters( 'gend_builder_post_types', array( 'post', 'page', 'product', 'st_proposal' ) );
}

/**
 * Whether the builder replaces the editor for this post type in this request.
 *
 * @param string $post_type Post type.
 * @return bool
 */
function gend_builder_enabled_for( $post_type ) {
	if ( ! in_array( $post_type, gend_builder_post_types(), true ) ) {
		return false;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only switch for this page view.
	if ( isset( $_GET['gsb'] ) && '0' === $_GET['gsb'] ) {
		return false;
	}
	// The block editor opened with ?gsb=0 posts back without the flag: keep it until the next page view.
	// phpcs:ignore WordPress.Security.NonceVerification.Missing
	if ( isset( $_POST['gsb_off'] ) ) {
		return false;
	}
	return (bool) apply_filters( 'gend_builder_enabled', true, $post_type );
}

/**
 * Theme asset URL + version from the file's mtime.
 *
 * @param string $rel Path inside the theme.
 * @return array{0:string,1:string}
 */
function gend_builder_asset( $rel ) {
	$path = get_parent_theme_file_path( $rel );
	return array( get_parent_theme_file_uri( $rel ), file_exists( $path ) ? (string) filemtime( $path ) : GEND_BUILDER_VERSION );
}

/* --------------------------------------------------------------------------------------------
 * Front end: the runtime for builder HTML.
 * ------------------------------------------------------------------------------------------ */

/**
 * Loads the runtime only where builder HTML is rendered (block themes render the
 * template before wp_head, so enqueueing during render still prints in <head>).
 *
 * @param string $html  Block HTML.
 * @param array  $block Block.
 * @return string
 */
function gend_builder_maybe_enqueue_runtime( $html, $block ) {
	static $done = false;
	if ( $done || is_admin() || false === strpos( (string) $html, 'data-gsb' ) ) {
		return $html;
	}
	$done = true;
	list( $css, $cv ) = gend_builder_asset( 'assets/css/gsb-front.css' );
	list( $js, $jv )  = gend_builder_asset( 'assets/js/gsb-front.js' );
	wp_enqueue_style( 'gend-builder-front', $css, array(), $cv );
	if ( false !== strpos( (string) $html, 'data-gsb-in' ) || false !== strpos( (string) $html, 'data-gsb-out' ) || false !== strpos( (string) $html, 'tilt' ) || false !== strpos( (string) $html, 'data-gsb-scroll' ) ) {
		wp_enqueue_script( 'gend-builder-front', $js, array(), $jv, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	} else {
		// Animations can appear in later blocks of the same page.
		add_filter(
			'render_block',
			static function ( $h ) use ( $js, $jv ) {
				if ( false !== strpos( (string) $h, 'data-gsb-in' ) || false !== strpos( (string) $h, 'data-gsb-out' ) || false !== strpos( (string) $h, 'data-gsb-scroll' ) ) {
					wp_enqueue_script( 'gend-builder-front', $js, array(), $jv, array( 'in_footer' => true, 'strategy' => 'defer' ) );
				}
				return $h;
			}
		);
	}
	return $html;
}
add_filter( 'render_block', 'gend_builder_maybe_enqueue_runtime', 10, 2 );

/* --------------------------------------------------------------------------------------------
 * Edit screen takeover.
 * ------------------------------------------------------------------------------------------ */

add_filter(
	'use_block_editor_for_post_type',
	static function ( $use, $post_type ) {
		if ( ! is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $use;
		}
		return gend_builder_enabled_for( $post_type ) ? false : $use;
	},
	1000,
	2
);

/**
 * Whether the current admin screen is a builder edit screen.
 *
 * @return bool
 */
function gend_builder_is_screen() {
	if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
		return false;
	}
	$screen = get_current_screen();
	return $screen && 'post' === $screen->base && gend_builder_enabled_for( $screen->post_type ) && ! $screen->is_block_editor();
}

// The main content field becomes a plain textarea the builder writes into (TinyMCE would rewrite the HTML).
add_filter(
	'wp_editor_settings',
	static function ( $settings, $editor_id ) {
		if ( 'content' === $editor_id && gend_builder_is_screen() ) {
			$settings['tinymce']       = false;
			$settings['quicktags']     = false;
			$settings['media_buttons'] = false;
			$GLOBALS['gend_builder_escape_editor'] = true;
		}
		return $settings;
	},
	20,
	2
);
// Owner 2026-11-27: without TinyMCE, WordPress prints the content into the <textarea> unescaped (format_for_editor only
// runs with TinyMCE), so the browser decoded entities in it: url(&quot;…&quot;) in a style attribute came back as
// url("…") and cut the attribute. Background images vanished in the editor and the next Update saved them broken.
add_filter(
	'the_editor_content',
	static function ( $content ) {
		if ( empty( $GLOBALS['gend_builder_escape_editor'] ) ) {
			return $content;
		}
		$GLOBALS['gend_builder_escape_editor'] = false; // the main content editor only
		return format_for_editor( (string) $content, 'html' );
	},
	99
);

add_filter(
	'admin_body_class',
	static function ( $classes ) {
		return gend_builder_is_screen() ? $classes . ' gsb-screen' : $classes;
	}
);

/**
 * Brand palette for the colour pickers: theme.json presets merged with Global Styles.
 *
 * @return array<int,array{slug:string,name:string,color:string}>
 */
function gend_builder_palette() {
	$out     = array();
	$palette = wp_get_global_settings( array( 'color', 'palette' ) );
	foreach ( array( 'theme', 'custom' ) as $origin ) {
		if ( empty( $palette[ $origin ] ) || ! is_array( $palette[ $origin ] ) ) {
			continue;
		}
		foreach ( $palette[ $origin ] as $c ) {
			if ( empty( $c['slug'] ) || empty( $c['color'] ) ) {
				continue;
			}
			$out[ $c['slug'] ] = array(
				'slug'  => (string) $c['slug'],
				'name'  => isset( $c['name'] ) ? (string) $c['name'] : (string) $c['slug'],
				'color' => (string) $c['color'],
			);
		}
	}
	return array_values( $out );
}

/**
 * Where the back arrow goes: pages and posts return to their Content Campaigns tab (as the block
 * editor's back arrow did, see blog-manager), everything else to its list.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function gend_builder_back_url( $post ) {
	$url = admin_url( 'edit.php' . ( 'post' === $post->post_type ? '' : '?post_type=' . $post->post_type ) );
	if ( in_array( $post->post_type, array( 'page', 'post' ), true ) && ( defined( 'BM_ADMIN_SLUG' ) || class_exists( 'BM_Speed_Cache' ) ) ) {
		$slug = defined( 'BM_ADMIN_SLUG' ) ? BM_ADMIN_SLUG : 'content-campaigns';
		$url  = admin_url( 'admin.php?page=' . $slug . '&tab=' . ( 'page' === $post->post_type ? 'pages' : 'blogging' ) );
	}
	return (string) apply_filters( 'gend_builder_back_url', $url, $post );
}

/**
 * Revisions for the page details panel.
 *
 * @param WP_Post $post Post.
 * @return array{count:int,url:string}
 */
function gend_builder_revisions( $post ) {
	if ( ! wp_revisions_enabled( $post ) ) {
		return array( 'count' => 0, 'url' => '', 'off' => true );
	}
	$ids = wp_get_post_revisions( $post->ID, array( 'fields' => 'ids' ) );
	$url = function_exists( 'wp_get_post_revisions_url' ) ? wp_get_post_revisions_url( $post ) : '';
	if ( ! $url && $ids ) {
		$url = admin_url( 'revision.php?revision=' . (int) reset( $ids ) );
	}
	return array( 'count' => count( $ids ), 'url' => $url ? (string) $url : '' );
}

/**
 * Builder config for the edit screen.
 *
 * @param WP_Post $post Post being edited.
 * @return array
 */
function gend_builder_config( $post ) {
	$type     = get_post_type_object( $post->post_type );
	$fonts    = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
	$families = array();
	foreach ( array( 'theme', 'custom' ) as $origin ) {
		if ( ! empty( $fonts[ $origin ] ) && is_array( $fonts[ $origin ] ) ) {
			foreach ( $fonts[ $origin ] as $f ) {
				if ( ! empty( $f['slug'] ) ) {
					$families[ $f['slug'] ] = array(
						'slug' => (string) $f['slug'],
						'name' => isset( $f['name'] ) ? (string) $f['name'] : (string) $f['slug'],
					);
				}
			}
		}
	}
	$framing = class_exists( 'OS_Product_Image_Framing' ) && in_array( $post->post_type, (array) apply_filters( 'gdc_image_framing_post_types', array( 'product', 'post', 'page' ) ), true );
	$raw     = $framing ? get_post_meta( $post->ID, '_gdc_image_framing', true ) : '';
	$thumb   = get_post_thumbnail_id( $post );

	$config = array(
		'postId'       => (int) $post->ID,
		'postType'     => $post->post_type,
		'typeLabel'    => $type ? $type->labels->singular_name : 'Page',
		'status'       => $post->post_status,
		'modifiedGmt'  => $post->post_modified_gmt,
		'canvasUrl'    => add_query_arg( array( 'gsb_canvas' => $post->ID ), home_url( '/' ) ),
		'canvasNonce'  => wp_create_nonce( 'gsb_canvas_' . $post->ID ),
		'rest'         => esc_url_raw( rest_url( 'gend-builder/v1/' ) ),
		'restNonce'    => wp_create_nonce( 'wp_rest' ),
		'permalink'    => get_permalink( $post ),
		'previewUrl'   => get_preview_post_link( $post ),
		'restBase'     => ( $type && $type->show_in_rest ) ? ( $type->rest_base ? $type->rest_base : $post->post_type ) : '',
		'blockEditor'  => add_query_arg( array( 'gsb' => '0' ) ),
		'listUrl'      => gend_builder_back_url( $post ),
		'viewers'      => function_exists( 'gend_builder_viewers' ) ? gend_builder_viewers() : array(),
		'revisions'    => gend_builder_revisions( $post ),
		'adminUrl'     => admin_url(),
		'palette'      => gend_builder_palette(),
		'fonts'        => array_values( $families ),
		'canUnfiltered' => current_user_can( 'unfiltered_html' ),
		'framing'      => $framing ? array(
			'value'  => is_string( $raw ) ? $raw : '',
			'shapes' => array(
				array( 'key' => 'square', 'label' => 'Square', 'ratio' => 1 ),
				array( 'key' => 'portrait', 'label' => 'Portrait', 'ratio' => 0.75 ),
				array( 'key' => 'landscape', 'label' => 'Landscape', 'ratio' => 4 / 3 ),
				array( 'key' => 'wide', 'label' => 'Wide', 'ratio' => 16 / 9 ),
			),
		) : null,
		'thumb'        => $thumb ? array(
			'id'  => (int) $thumb,
			'url' => (string) wp_get_attachment_image_url( $thumb, 'large' ),
		) : null,
		'apps'         => gend_builder_app_widgets( array( 'postType' => $post->post_type, 'postId' => (int) $post->ID ) ),
		'siteName'     => get_bloginfo( 'name' ),
		'siteIcon'     => get_site_icon_url( 64 ),
		'user'         => wp_get_current_user()->display_name,
	);
	/**
	 * Lets a post type adjust the editor (e.g. embed: true when framed in a popup).
	 *
	 * @param array   $config Builder config.
	 * @param WP_Post $post   Post being edited.
	 */
	return (array) apply_filters( 'gend_builder_config', $config, $post );
}

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) || ! gend_builder_is_screen() ) {
			return;
		}
		$post = get_post();
		if ( ! $post ) {
			return;
		}
		wp_enqueue_media( array( 'post' => $post->ID ) );
		list( $css, $cv ) = gend_builder_asset( 'assets/builder/builder.css' );
		list( $js, $jv )  = gend_builder_asset( 'assets/builder/builder.js' );
		wp_enqueue_style( 'gend-builder', $css, array(), $cv );
		wp_enqueue_script( 'gend-builder', $js, array( 'jquery', 'media-editor' ), $jv, true );
		wp_add_inline_script( 'gend-builder', 'window.GSB_CONFIG = ' . wp_json_encode( gend_builder_config( $post ) ) . ';', 'before' );
	},
	30
);

// Mount point inside form#post, so meta boxes moved into the builder still submit with the form.
add_action(
	'edit_form_after_title',
	static function ( $post ) {
		if ( ! gend_builder_is_screen() ) {
			return;
		}
		wp_nonce_field( 'gsb_save_' . $post->ID, 'gsb_nonce' );
		echo '<input type="hidden" name="gsb_image_framing" id="gsb-image-framing" value="" disabled />';
		echo '<div id="gsb-app" class="gsb-app" aria-busy="true"><div class="gsb-boot"><span class="gsb-boot-mark">d<i>.</i></span></div></div>';
	}
);

// Image framing (online-store) only has a block-editor panel; the builder's own panel saves here.
add_action(
	'save_post',
	static function ( $post_id ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified just below.
		if ( ! isset( $_POST['gsb_nonce'], $_POST['gsb_image_framing'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gsb_nonce'] ) ), 'gsb_save_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || ! class_exists( 'OS_Product_Image_Framing' ) ) {
			return;
		}
		$data = json_decode( wp_unslash( $_POST['gsb_image_framing'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and rebuilt below.
		$out  = array();
		if ( is_array( $data ) ) {
			foreach ( array( 'square', 'portrait', 'landscape', 'wide' ) as $shape ) {
				if ( empty( $data[ $shape ] ) || ! is_array( $data[ $shape ] ) ) {
					continue;
				}
				$e = array();
				if ( isset( $data[ $shape ]['x'], $data[ $shape ]['y'] ) ) {
					$e['x'] = round( max( 0, min( 1, (float) $data[ $shape ]['x'] ) ), 4 );
					$e['y'] = round( max( 0, min( 1, (float) $data[ $shape ]['y'] ) ), 4 );
				}
				if ( ! empty( $data[ $shape ]['img'] ) && wp_attachment_is_image( (int) $data[ $shape ]['img'] ) ) {
					$e['img'] = (int) $data[ $shape ]['img'];
				}
				if ( $e ) {
					$out[ $shape ] = $e;
				}
			}
		}
		if ( $out ) {
			update_post_meta( $post_id, '_gdc_image_framing', wp_slash( wp_json_encode( $out ) ) );
		} else {
			delete_post_meta( $post_id, '_gdc_image_framing' );
		}
	},
	20
);

/* --------------------------------------------------------------------------------------------
 * Canvas: the post's content inside the site's own front-end styles.
 * ------------------------------------------------------------------------------------------ */

/**
 * Makes <script> tags in content inert while it is edited (they would change the DOM the builder saves).
 * The builder restores them, byte for byte, when it writes the HTML back.
 *
 * @param string $html HTML.
 * @return string
 */
function gend_builder_inert( $html ) {
	// Whole-document HTML (<html><head><body>): a browser drops these tags inside the canvas, so they
	// travel as comments while editing and the builder writes them back byte for byte.
	$html = (string) preg_replace_callback(
		'#<!DOCTYPE[^>]*>|</?(?:html|head|body)\b[^>]*>#i',
		static function ( $m ) {
			return '<!--gsb-shell:' . base64_encode( $m[0] ) . '-->';
		},
		(string) $html
	);
	return (string) preg_replace_callback(
		'#<script\b([^>]*)>#i',
		static function ( $m ) {
			return '<script type="text/gsb-inert" data-gsb-attrs="' . esc_attr( base64_encode( $m[1] ) ) . '">';
		},
		(string) $html
	);
}

/**
 * wpautop for classic text only: HTML that already has block-level markup is left alone.
 *
 * @param string $html HTML or text.
 * @return string
 */
function gend_builder_autop( $html ) {
	return preg_match( '#<(section|div|header|footer|main|article|aside|nav|figure|table|ul|ol|h[1-6]|p|form|iframe|video)\b#i', $html ) ? $html : wpautop( $html );
}

/* --------------------------------------------------------------------------------------------
 * Converting WordPress blocks to builder HTML.
 *
 * Static blocks become their HTML. Blocks that run code (cart, checkout, menus, feeds, template
 * parts, Post content…) become live widgets: an empty <div data-gs-live-block> that gend-society's
 * live-html renders wherever the HTML is shown, or a shortcode. In the editor a live widget also
 * carries an editor-only preview, removed when the HTML is saved.
 * ------------------------------------------------------------------------------------------ */

/**
 * Renders live markup (live-block placeholders and shortcodes) for a preview.
 *
 * @param string $markup Placeholder div or shortcode text.
 * @return string
 */
function gend_builder_render_live( $markup ) {
	$out = do_shortcode( (string) $markup );
	if ( false === strpos( $out, 'data-gs-live-' ) ) {
		return $out;
	}
	if ( function_exists( 'gend_society_lh_fill' ) && function_exists( 'gend_society_lh_context' ) ) {
		return gend_society_lh_fill( $out, gend_society_lh_context(), true );
	}
	return gend_builder_fill_live_blocks( $out );
}

/**
 * Renders <div data-gs-live-block="name" data-gs-attrs='{…}'></div> placeholders (the theme's own
 * fallback when gend-society's live-html module isn't loaded).
 *
 * @param string $out HTML.
 * @return string
 */
function gend_builder_fill_live_blocks( $out ) {
	// Either attribute order: WordPress 7.2's kses sorts attributes, so a member's save puts data-gs-attrs first.
	return (string) preg_replace_callback(
		'/<div((?:\s+(?:data-gs-live-block="[\w\/-]+"|data-gs-attrs=(?:\'[^\']*\'|"[^"]*")))+)\s*><\/div>/',
		static function ( $m ) {
			$name = '';
			$raw  = '';
			// Left to right, so text inside data-gs-attrs is never taken for an attribute.
			preg_match_all( '/data-gs-live-block="([\w\/-]+)"|data-gs-attrs=(?:\'([^\']*)\'|"([^"]*)")/', $m[1], $all, PREG_SET_ORDER );
			foreach ( $all as $a ) {
				if ( ! empty( $a[1] ) ) {
					$name = '' === $name ? $a[1] : $name;
				} else {
					$raw = isset( $a[3] ) && '' !== $a[3] ? $a[3] : ( isset( $a[2] ) ? $a[2] : '' );
				}
			}
			if ( '' === $name ) {
				return $m[0];
			}
			if ( ! WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
				return '';
			}
			$attrs = json_decode( html_entity_decode( $raw, ENT_QUOTES ), true );
			return render_block( array( 'blockName' => $name, 'attrs' => is_array( $attrs ) ? $attrs : array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
		},
		$out
	);
}

/**
 * Editor preview for a live widget (or a labelled box when it renders nothing here).
 *
 * @param string $markup Live markup.
 * @param string $label  Name.
 * @return string
 */
function gend_builder_live_preview( $markup, $label ) {
	$trim = trim( (string) $markup );
	$wc_nav_css = '<style class="gsb-wc-preview-css">'
		. '.gsb-live-preview .woocommerce{display:block;width:100%;}'
		. '.gsb-live-preview .woocommerce-MyAccount-navigation{width:100%!important;float:none!important;margin:0 0 12px!important;}'
		. '.gsb-live-preview .woocommerce-MyAccount-navigation ul{display:flex!important;flex-wrap:wrap!important;gap:var(--gam-gap,8px)!important;list-style:none!important;margin:0!important;padding:0!important;}'
		. '.gsb-live-preview .gend-account-menu-wrap[data-layout="vertical"] .woocommerce-MyAccount-navigation ul{flex-direction:column!important;}'
		. '.gsb-live-preview .gend-account-menu-wrap[data-layout="vertical"] .woocommerce-MyAccount-navigation li a{width:100%!important;}'
		. '.gsb-live-preview .woocommerce-MyAccount-navigation li{margin:0!important;padding:0!important;list-style:none!important;}'
		. '.gsb-live-preview .woocommerce-MyAccount-navigation li a{display:inline-flex;align-items:center;padding:var(--gam-pad-y,8px) var(--gam-pad-x,16px);border-radius:var(--gam-radius,999px);background:var(--gam-bg,rgba(255,255,255,.06));border:1px solid var(--gam-border,rgba(255,255,255,.12));color:var(--gam-color,#e2e8f0)!important;text-decoration:none!important;font:500 13px/1.2 Inter,system-ui,sans-serif;}'
		. '.gsb-live-preview .woocommerce-MyAccount-navigation li.is-active a{background:var(--gam-active-bg,rgba(182,8,201,.22))!important;border-color:var(--gam-active-border,rgba(225,0,255,.5))!important;color:var(--gam-active-color,#fff)!important;}'
		. '.gsb-live-preview .woocommerce-MyAccount-content{width:100%!important;float:none!important;}'
		. '</style>';
	$make_chip = static function ( $title, $sub ) {
		return '<div class="gsb-block-ph" style="text-align:left;font-size:12px;line-height:1.6;padding:10px 14px;">'
			. '<strong style="display:block;margin-bottom:4px;">&#x26A1; ' . esc_html( $title ) . '</strong>'
			. '<span style="opacity:.7">' . esc_html( $sub ) . '</span>'
			. '</div>';
	};
	if ( preg_match( '/^\[gend_account_menu\b([^\]]*)\]$/i', $trim, $gam_m ) ) {
		$nav_html = '';
		if ( function_exists( 'woocommerce_account_navigation' ) ) {
			ob_start();
			woocommerce_account_navigation();
			$nav_html = (string) ob_get_clean();
		}
		if ( '' === trim( $nav_html ) ) {
			return '<div class="gsb-live-preview" aria-hidden="true">' . $make_chip( 'Account Menu Navigation', 'Renders the My Account menu on the frontend' ) . '</div>';
		}
		$gam_layout = ( isset( $gam_m[1] ) && preg_match( '/layout\s*=\s*["\']?vertical/i', $gam_m[1] ) ) ? 'vertical' : 'horizontal';
		return '<div class="gsb-live-preview" aria-hidden="true">' . gend_builder_inert( $wc_nav_css . '<div class="woocommerce gend-account-menu-wrap" data-layout="' . esc_attr( $gam_layout ) . '">' . $nav_html . '</div>' ) . '</div>';
	}
	if ( preg_match( '/^\[gend_account_content\b([^\]]*)\]$/i', $trim ) ) {
		return '<div class="gsb-live-preview" aria-hidden="true">' . $make_chip( 'Account Active Page Content', 'Renders the active menu endpoint on the frontend' ) . '</div>';
	}
	if ( preg_match( '/^\[gend_(order|download|payment)_cards\b([^\]]*)\]$/i', $trim, $cm ) ) {
		$ctype     = strtolower( $cm[1] );
		$cattrs    = isset( $cm[2] ) ? shortcode_parse_atts( $cm[2] ) : array();
		$clayout   = ( isset( $cattrs['layout'] ) && 'grid' === strtolower( (string) $cattrs['layout'] ) ) ? 'grid' : 'list';
		$raw_f     = isset( $cattrs['fields'] ) ? trim( (string) $cattrs['fields'] ) : '';
		$css       = function_exists( 'gend_society_account_cards_css' ) ? gend_society_account_cards_css() : '';
		$cards_out = '';

		if ( 'order' === $ctype ) {
			$cfields = '' !== $raw_f ? array_filter( array_map( 'trim', explode( ',', $raw_f ) ) ) : array( 'order_products', 'order_number', 'order_date', 'order_status', 'order_total', 'order_actions' );
			$mocks   = array(
				array( 'num' => '158123', 'sub' => 'Funnel Str…', 'date' => 'Nov 25, 2026 · 8 items', 'slug' => 'pending-payment', 'status' => 'Pending payment', 'total' => '$1,130.00', 'colors' => array( '#7c3aed', '#db2777', '#2563eb', '#059669' ), 'extra' => '+4', 'pay' => true ),
				array( 'num' => '157841', 'sub' => 'Brand Kit…', 'date' => 'Nov 24, 2026 · 3 items', 'slug' => 'completed', 'status' => 'Completed', 'total' => '$349.00', 'colors' => array( '#0ea5e9', '#8b5cf6', '#10b981' ), 'extra' => '', 'pay' => false ),
			);
			foreach ( $mocks as $mo ) {
				$cards_out .= '<div class="gend-oc-card">';
				foreach ( $cfields as $f ) {
					if ( 'order_products' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-thumbs">';
						foreach ( $mo['colors'] as $c ) {
							$cards_out .= '<span class="gend-oc-thumb" style="background:' . esc_attr( $c ) . ';"></span>';
						}
						if ( $mo['extra'] ) {
							$cards_out .= '<span class="gend-oc-thumb gend-oc-thumb--more">' . esc_html( $mo['extra'] ) . '</span>';
						}
						$cards_out .= '</div>';
					} elseif ( 'order_number' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-meta"><span class="gend-oc-num">Order #' . esc_html( $mo['num'] ) . '</span><span class="gend-oc-sub">' . esc_html( $mo['sub'] ) . '</span></div>';
					} elseif ( 'order_date' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-date">' . esc_html( $mo['date'] ) . '</div>';
					} elseif ( 'order_status' === $f ) {
						$cards_out .= '<div class="gend-oc-field"><span class="gend-oc-status gend-oc-status--' . esc_attr( $mo['slug'] ) . '">' . esc_html( $mo['status'] ) . '</span></div>';
					} elseif ( 'order_total' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-total">' . esc_html( $mo['total'] ) . '</div>';
					} elseif ( 'order_actions' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-actions">';
						if ( $mo['pay'] ) {
							$cards_out .= '<a href="#pay" class="gend-oc-btn gend-oc-btn--pay">Pay</a>';
						}
						$cards_out .= '<a href="#view" class="gend-oc-btn gend-oc-btn--view">View</a>';
						if ( $mo['pay'] ) {
							$cards_out .= '<a href="#cancel" class="gend-oc-btn gend-oc-btn--cancel">Cancel</a>';
						}
						$cards_out .= '</div>';
					}
				}
				$cards_out .= '</div>';
			}
		} elseif ( 'download' === $ctype ) {
			$cfields = '' !== $raw_f ? array_filter( array_map( 'trim', explode( ',', $raw_f ) ) ) : array( 'dl_image', 'dl_name', 'dl_file', 'dl_remaining', 'dl_expires', 'dl_button' );
			$mocks   = array(
				array( 'color' => '#7c3aed', 'name' => 'Brand Kit Pro', 'file' => 'brand-kit-v2.zip', 'rem' => '5 remaining', 'exp' => 'Dec 31, 2026' ),
				array( 'color' => '#0ea5e9', 'name' => 'UI Component Library', 'file' => 'ui-kit-figma.fig', 'rem' => 'Unlimited', 'exp' => 'Never' ),
			);
			foreach ( $mocks as $mo ) {
				$cards_out .= '<div class="gend-oc-card">';
				foreach ( $cfields as $f ) {
					if ( 'dl_image' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-thumbs"><span class="gend-oc-thumb" style="background:' . esc_attr( $mo['color'] ) . ';">&#x2B07;</span></div>';
					} elseif ( 'dl_name' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-meta"><span class="gend-oc-num">' . esc_html( $mo['name'] ) . '</span></div>';
					} elseif ( 'dl_file' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-sub">' . esc_html( $mo['file'] ) . '</div>';
					} elseif ( 'dl_remaining' === $f ) {
						$cards_out .= '<div class="gend-oc-field"><span class="gend-oc-status">' . esc_html( $mo['rem'] ) . '</span></div>';
					} elseif ( 'dl_expires' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-date">Expires: ' . esc_html( $mo['exp'] ) . '</div>';
					} elseif ( 'dl_button' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-actions"><a href="#dl" class="gend-oc-btn gend-oc-btn--pay">Download</a></div>';
					}
				}
				$cards_out .= '</div>';
			}
		} else {
			$cfields = '' !== $raw_f ? array_filter( array_map( 'trim', explode( ',', $raw_f ) ) ) : array( 'pay_icon', 'pay_name', 'pay_expires', 'pay_default', 'pay_actions' );
			$mocks   = array(
				array( 'brand' => 'VISA', 'label' => 'VISA •••• 4242', 'exp' => '08/28', 'def' => true ),
				array( 'brand' => 'MC', 'label' => 'MASTERCARD •••• 8819', 'exp' => '11/27', 'def' => false ),
			);
			foreach ( $mocks as $mo ) {
				$cards_out .= '<div class="gend-oc-card">';
				foreach ( $cfields as $f ) {
					if ( 'pay_icon' === $f ) {
						$cards_out .= '<div class="gend-oc-field"><span class="gend-oc-card-icon">' . esc_html( $mo['brand'] ) . '</span></div>';
					} elseif ( 'pay_name' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-num">' . esc_html( $mo['label'] ) . '</div>';
					} elseif ( 'pay_expires' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-date">Expires ' . esc_html( $mo['exp'] ) . '</div>';
					} elseif ( 'pay_default' === $f ) {
						$cards_out .= '<div class="gend-oc-field">' . ( $mo['def'] ? '<span class="gend-oc-status gend-oc-status--completed">Default</span>' : '' ) . '</div>';
					} elseif ( 'pay_actions' === $f ) {
						$cards_out .= '<div class="gend-oc-field gend-oc-actions">';
						if ( ! $mo['def'] ) {
							$cards_out .= '<a href="#default" class="gend-oc-btn">Make default</a>';
						}
						$cards_out .= '<a href="#delete" class="gend-oc-btn gend-oc-btn--delete">Delete</a></div>';
					}
				}
				$cards_out .= '</div>';
			}
		}
		return '<div class="gsb-live-preview" aria-hidden="true">' . gend_builder_inert( $css . '<div class="gend-oc-list" data-layout="' . esc_attr( $clayout ) . '">' . $cards_out . '</div>' ) . '</div>';
	}
	if ( preg_match( '/^\[woocommerce_my_account\b([^\]]*)\]$/i', $trim, $m ) ) {
		$attrs_str = isset( $m[1] ) ? $m[1] : '';
		$ep_match  = array();
		if ( preg_match( '/endpoint\s*=\s*["\']?([\w-]+)/i', $attrs_str, $ep_match ) ) {
			$ep_html = gend_builder_render_live( $markup );
			if ( '' !== trim( wp_strip_all_tags( $ep_html, true ) ) && strlen( $ep_html ) <= 350000 ) {
				return '<div class="gsb-live-preview" aria-hidden="true">' . gend_builder_inert( $ep_html ) . '</div>';
			}
			$ep_label = ucwords( str_replace( '-', ' ', $ep_match[1] ) );
			return '<div class="gsb-live-preview" aria-hidden="true">' . $make_chip( 'WooCommerce My Account', $ep_label . ' — renders on the frontend' ) . '</div>';
		}
		// Bare [woocommerce_my_account] (no endpoint=): show the compact Account Menu pills
		// so menu styling is visible/editable, without dumping 230KB of endpoint content.
		$nav_html = '';
		if ( function_exists( 'woocommerce_account_navigation' ) ) {
			ob_start();
			woocommerce_account_navigation();
			$nav_html = (string) ob_get_clean();
		}
		$ph = $make_chip( 'Account Endpoint Content', 'Renders the active menu page on the frontend' );
		$out = $wc_nav_css . '<div class="woocommerce">' . $nav_html . $ph . '</div>';
		return '<div class="gsb-live-preview" aria-hidden="true">' . gend_builder_inert( $out ) . '</div>';
	}
	$html = gend_builder_render_live( $markup );
	// 2026-12-01 (owner: My Account tab pages showed only "Interactive widget" chips): the account menu some content
	// prints is taken out of the preview (the Account layout draws the menu once) and the content itself shows.
	if ( false !== strpos( $html, 'woocommerce-MyAccount-navigation' ) && function_exists( 'gend_society_ldp_find' ) ) {
		$guard = 0;
		while ( $guard++ < 10 && ( $nav = gend_society_ldp_find( $html, '<(?:nav|div)\b[^>]*class="[^"]*\bwoocommerce-MyAccount-navigation\b[^"]*"[^>]*>' ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$html = substr( $html, 0, $nav[0] ) . substr( $html, $nav[1] );
		}
		$html = str_replace( 'woocommerce-MyAccount-navigation', 'gs-acct-nav-hidden', $html );
	}
	// The same stylesheet printed once per card (a member's web apps: 41 copies, 2.7 MB) is kept once (2026-12-01).
	if ( strlen( $html ) > 300000 ) {
		$seen = array();
		$html = preg_replace_callback(
			'#<style\b[^>]*>.*?</style>#is',
			static function ( $m ) use ( &$seen ) {
				$k = md5( $m[0] );
				if ( isset( $seen[ $k ] ) ) {
					return '';
				}
				$seen[ $k ] = true;
				return $m[0];
			},
			$html
		);
	}
	// Very large content (a member's long list of web apps…): its first sections, up to ~900 KB, and a note -
	// instead of a placeholder (2026-12-01).
	if ( strlen( $html ) > 1200000 && function_exists( 'gend_society_dtp_scan' ) ) {
		$html = preg_replace( '#<script\b.*?</script>#is', '', $html );
		$list  = gend_society_dtp_scan( $html, 0, strlen( $html ) );
		$wraps = array();
		for ( $d = 0; $d < 8 && 1 === count( $list ); $d++ ) {
			$one = $list[0];
			$sub = gend_society_dtp_scan( $html, $one[0] + strlen( $one[2] ), $one[1] - strlen( '</' . $one[3] . '>' ) );
			if ( ! $sub ) {
				break;
			}
			$wraps[] = array( $one[2], '</' . $one[3] . '>' );
			$list    = $sub;
		}
		if ( count( $list ) > 1 ) {
			$keep = '';
			$n    = 0;
			foreach ( $list as $it ) {
				$piece = substr( $html, $it[0], $it[1] - $it[0] );
				if ( '' !== $keep && strlen( $keep ) + strlen( $piece ) > 900000 ) {
					break;
				}
				$keep .= $piece;
				++$n;
			}
			preg_match_all( '#<style\b[^>]*>.*?</style>#is', $html, $styles );
			$more = count( $list ) - $n;
			foreach ( array_reverse( $wraps ) as $w ) {
				$keep = $w[0] . $keep . $w[1];
			}
			$html = implode( '', array_unique( $styles[0] ) ) . $keep
				. ( $more > 0 ? '<p class="gs-field-note">' . esc_html( sprintf( /* translators: %d: count */ _n( '+%d more shows on the site.', '+%d more show on the site.', $more, 'gend-society-theme' ), $more ) ) . '</p>' : '' );
		}
	}
	// Only a truly huge app still shows as a chip.
	if ( strlen( $html ) > 1200000 ) {
		$chip_title = $label ? $label : 'Live Widget';
		return '<div class="gsb-live-preview" aria-hidden="true">' . $make_chip( $chip_title, 'Interactive widget — renders on the frontend' ) . '</div>';
	}
	if ( '' === trim( wp_strip_all_tags( $html, true ) ) && ! preg_match( '/<(img|iframe|video|svg|canvas|input|button)\b/i', $html ) ) {
		$html = '<div class="gsb-block-ph">' . esc_html( $label ) . '</div>';
	}
	return '<div class="gsb-live-preview" aria-hidden="true">' . gend_builder_inert( $html ) . '</div>';
}

/**
 * A live block widget: the placeholder gend-society renders, wrapped so the builder can place it.
 *
 * @param string $name    Block name.
 * @param array  $attrs   Block attributes.
 * @param string $label   Name shown in the builder.
 * @param bool   $preview Add the editor preview.
 * @return string
 */
function gend_builder_live_block_html( $name, $attrs, $label, $preview = true ) {
	$json  = wp_json_encode( (object) ( is_array( $attrs ) ? $attrs : array() ) );
	$inner = '<div data-gs-live-block="' . esc_attr( $name ) . '"' . ( '{}' === $json ? '' : " data-gs-attrs='" . str_replace( "'", '&#39;', $json ) . "'" ) . '></div>';
	return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $label ) . '">' . $inner . ( $preview ? gend_builder_live_preview( $inner, $label ) : '' ) . '</div>';
}

/**
 * A live shortcode widget.
 *
 * @param string $code    Shortcode text, e.g. [woocommerce_cart].
 * @param string $label   Name shown in the builder.
 * @param bool   $preview Add the editor preview.
 * @return string
 */
function gend_builder_live_sc_html( $code, $label, $preview = true ) {
	$code = trim( (string) $code );
	return '<div data-gsb="widget" data-gsb-kind="live" class="gsb-live" data-gsb-name="' . esc_attr( $label ) . '"><div class="gsb-live-src">' . str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), $code ) . '</div>' . ( $preview ? gend_builder_live_preview( $code, $label ) : '' ) . '</div>';
}

/**
 * Display name for a shortcode tag.
 *
 * @param string $tag Tag.
 * @return string
 */
function gend_builder_sc_label( $tag ) {
	$names = array(
		'woocommerce_cart' => 'Cart', 'woocommerce_checkout' => 'Checkout', 'woocommerce_my_account' => 'Customer account', 'woocommerce_order_tracking' => 'Order tracking',
		'products' => 'Products grid', 'product_categories' => 'Product categories', 'product_category' => 'Products in a category', 'recent_products' => 'Newest products',
		'featured_products' => 'Featured products', 'sale_products' => 'On sale', 'best_selling_products' => 'Best sellers', 'top_rated_products' => 'Top rated',
		'add_to_cart' => 'Add to cart button', 'product_page' => 'Single product', 'shop_messages' => 'Store notices', 'gend_shop_page' => 'Shop page',
		'affiliate_sales_dashboard' => 'Affiliate dashboard', 'gend_wallet' => 'Wallet', 'psoo_wallet_dashboard' => 'Wallet dashboard', 'basic_form' => 'Form', 'chat_form' => 'Chat form',
		'wu_pricing_table' => 'Pricing table', 'wu_checkout' => 'Membership checkout', 'wu_login_form' => 'Login form', 'psoo_dashboard' => 'Team dashboard',
	);
	return isset( $names[ $tag ] ) ? $names[ $tag ] : ucwords( trim( str_replace( array( '_', '-' ), ' ', preg_replace( '/^(gend|gdc|gs|psoo|wu|mycred|bbp|aas|em)[_-]/', '', $tag ) ) ) );
}

/**
 * One block → builder HTML.
 *
 * @param array $block Parsed block.
 * @param int   $depth Recursion depth.
 * @return string
 */
function gend_builder_convert_block( $block, $depth = 0 ) {
	$name = $block['blockName'];
	if ( $depth > 12 ) {
		return serialize_block( $block );
	}
	if ( null === $name ) {
		return '' === trim( $block['innerHTML'] ) ? '' : gend_builder_autop( $block['innerHTML'] );
	}
	$attrs = is_array( $block['attrs'] ) ? $block['attrs'] : array();
	if ( 'core/html' === $name ) {
		return trim( implode( '', array_filter( $block['innerContent'], 'is_string' ) ) );
	}
	if ( 'core/shortcode' === $name ) {
		$code = trim( $block['innerHTML'] );
		if ( ! preg_match( '/^\[([\w-]+)/', $code, $m ) ) {
			return '';
		}
		return gend_builder_live_sc_html( $code, gend_builder_sc_label( $m[1] ), true );
	}
	if ( 'core/pattern' === $name && ! empty( $attrs['slug'] ) && class_exists( 'WP_Block_Patterns_Registry' ) ) {
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( $attrs['slug'] );
		if ( $pattern && ! empty( $pattern['content'] ) ) {
			return gend_builder_convert_content( $pattern['content'], $depth + 1 );
		}
	}
	if ( 'core/block' === $name && ! empty( $attrs['ref'] ) ) {
		$ref = get_post( (int) $attrs['ref'] );
		if ( $ref && 'wp_block' === $ref->post_type ) {
			return gend_builder_convert_content( $ref->post_content, $depth + 1 );
		}
	}
	$type  = WP_Block_Type_Registry::get_instance()->get_registered( $name );
	$saved = trim( implode( '', array_filter( (array) $block['innerContent'], 'is_string' ) ) );
	// "Live" only when the block has no saved HTML of its own (some static blocks also have a render callback).
	$has_markup = '' !== trim( wp_strip_all_tags( $saved, true ) ) || preg_match( '/<(img|svg|iframe|video|ul|ol|table|figure)\b/i', $saved );
	if ( $type && $type->is_dynamic() && ! $has_markup && ! empty( $type->parent ) && empty( $block['innerBlocks'] ) ) {
		// A child that only lives inside its parent (social icon, menu link): its HTML, in place.
		return render_block( $block );
	}
	if ( $type && $type->is_dynamic() && ! $has_markup ) {
		if ( ! empty( $block['innerBlocks'] ) ) {
			// Runs code over its own inner blocks (query loops…): kept whole as a block widget.
			return gend_builder_block_widget( $block );
		}
		return gend_builder_live_block_html( $name, $attrs, $type->title ? $type->title : $name );
	}
	if ( empty( $block['innerBlocks'] ) ) {
		$html = render_block( $block );
		if ( preg_match( '/^\s*<p\b[^>]*>\s*(\[([\w-]+)[^\]]*\])\s*<\/p>\s*$/i', $html, $m ) && shortcode_exists( $m[2] ) ) {
			return gend_builder_live_sc_html( $m[1], gend_builder_sc_label( $m[2] ) );
		}
		return $html;
	}
	// Render the block itself (it keeps its layout classes) with markers where its inner blocks go.
	$copy    = $block;
	$markers = array();
	$copy['innerBlocks'] = array();
	foreach ( $block['innerBlocks'] as $i => $inner ) {
		$tok                    = '<!--gsb-inner-' . $depth . '-' . $i . '-->';
		$markers[ $tok ]        = gend_builder_convert_block( $inner, $depth + 1 );
		$copy['innerBlocks'][]  = array(
			'blockName'    => 'core/html',
			'attrs'        => array(),
			'innerBlocks'  => array(),
			'innerHTML'    => $tok,
			'innerContent' => array( $tok ),
		);
	}
	return strtr( render_block( $copy ), $markers );
}

/**
 * A whole block kept as one widget (exact markup in data-gsb-raw, rendered preview inside).
 *
 * @param array $block Parsed block.
 * @return string
 */
function gend_builder_block_widget( $block ) {
	$raw     = serialize_block( $block );
	$preview = render_block( $block );
	/**
	 * The canvas preview of a block kept whole (blocks that draw themselves with scripts can preview their server
	 * render here).
	 *
	 * @param string $preview Rendered block.
	 * @param array  $block   Parsed block.
	 */
	$preview = (string) apply_filters( 'gend_builder_block_preview', $preview, $block );
	if ( '' === trim( wp_strip_all_tags( $preview, true ) ) && false === strpos( $preview, '<img' ) ) {
		$preview = '<div class="gsb-block-ph">' . esc_html( ucwords( str_replace( array( 'core/', '-', '/' ), array( '', ' ', ' · ' ), $block['blockName'] ) ) ) . '</div>';
	}
	return '<div data-gsb="block" data-gsb-name="' . esc_attr( $block['blockName'] ) . '" data-gsb-raw="' . esc_attr( base64_encode( $raw ) ) . '">' . gend_builder_inert( $preview ) . '</div>';
}

/**
 * Block content → builder HTML (recursively).
 *
 * @param string $content Content.
 * @param int    $depth   Depth.
 * @return string
 */
function gend_builder_convert_content( $content, $depth = 0 ) {
	if ( ! has_blocks( $content ) ) {
		return gend_builder_autop( $content );
	}
	$out = '';
	foreach ( parse_blocks( $content ) as $b ) {
		$out .= gend_builder_convert_block( $b, $depth ) . "\n";
	}
	return $out;
}

/**
 * Post content → the editable document the canvas shows.
 *
 * Runs of HTML (wp:html blocks, classic content) go in as they are. Every other block
 * is wrapped as one widget: its exact markup is kept in data-gsb-raw and its rendered
 * output is the preview.
 *
 * @param string $content Post content.
 * @return string
 */
function gend_builder_editable( $content ) {
	$content = (string) $content;
	if ( '' === trim( $content ) ) {
		return '';
	}
	if ( ! has_blocks( $content ) ) {
		return gend_builder_inert( gend_builder_autop( $content ) );
	}
	$out = '';
	foreach ( parse_blocks( $content ) as $block ) {
		// Every block becomes builder HTML; blocks that can't (code over their inner blocks) stay whole.
		$html = gend_builder_convert_block( $block );
		if ( '' !== trim( $html ) ) {
			$out .= gend_builder_inert( $html ) . "
";
		}
	}
	return gend_builder_inline_layout( $out );
}

add_action( 'template_redirect', 'gend_builder_canvas', 0 );

/**
 * Prints the canvas document and exits.
 *
 * GET  ?gsb_canvas=<id>&_gsbn=<nonce>                      edit canvas, content from the database
 * POST gsb_content=<html> (+ gsb_mode=front for the preview)  content from the editor, not saved
 */
function gend_builder_canvas() {
	// phpcs:disable WordPress.Security.NonceVerification -- checked right below.
	if ( empty( $_REQUEST['gsb_canvas'] ) ) {
		return;
	}
	$is_tpl  = 'tpl' === $_REQUEST['gsb_canvas'];
	// A category description: term-<id> (see gend_builder_term_page()).
	$is_term = (bool) preg_match( '/^term-(\d+)$/', (string) $_REQUEST['gsb_canvas'], $gsb_tm );
	$term    = $is_term ? gend_builder_editable_term( (int) $gsb_tm[1] ) : null;
	$post_id = ( $is_tpl || $is_term ) ? 0 : absint( $_REQUEST['gsb_canvas'] );
	$nonce   = isset( $_REQUEST['_gsbn'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_gsbn'] ) ) : '';
	$mode    = isset( $_REQUEST['gsb_mode'] ) && in_array( $_REQUEST['gsb_mode'], array( 'front', 'live' ), true ) ? sanitize_key( $_REQUEST['gsb_mode'] ) : 'edit';
	// phpcs:enable
	if ( $is_tpl ) {
		$allowed = is_user_logged_in() && current_user_can( 'edit_theme_options' ) && wp_verify_nonce( $nonce, 'gsb_canvas_tpl' );
	} elseif ( $is_term ) {
		// gend_builder_editable_term() already checked edit_term for this person.
		$allowed = $term && is_user_logged_in() && wp_verify_nonce( $nonce, 'gsb_canvas_term_' . $term->term_id );
	} else {
		$allowed = $post_id && is_user_logged_in() && current_user_can( 'edit_post', $post_id ) && wp_verify_nonce( $nonce, 'gsb_canvas_' . $post_id );
	}
	if ( ! $allowed ) {
		status_header( 403 );
		exit( 'Not allowed.' );
	}
	$post = $is_tpl ? null : get_post( $post_id );
	if ( $is_tpl ) {
		// A page template (page-checkout, page-cart...) or a WooCommerce page wrapper shows its own page in "page content",
		// not the home page (owner 2026-12-01: the checkout template showed the home page).
		// phpcs:disable WordPress.Security.NonceVerification -- checked above.
		$tpl_id  = isset( $_REQUEST['gsb_tpl'] ) ? (string) wp_unslash( $_REQUEST['gsb_tpl'] ) : '';
		$tpl_raw = isset( $_POST['gsb_content'] ) ? (string) wp_unslash( $_POST['gsb_content'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		// phpcs:enable
		$tpl_slug = sanitize_title( false !== strpos( $tpl_id, '//' ) ? substr( $tpl_id, strpos( $tpl_id, '//' ) + 2 ) : $tpl_id );
		$ctx_id   = 0;
		if ( function_exists( 'wc_get_page_id' ) && preg_match( '#wp:woocommerce/page-content-wrapper \{"page":"([a-z-]+)"#', $tpl_raw, $wm ) ) {
			$ctx_id = (int) wc_get_page_id( 'my-account' === $wm[1] ? 'myaccount' : $wm[1] );
		}
		if ( $ctx_id <= 0 && function_exists( 'wc_get_page_id' ) && preg_match( '/^page-(cart|checkout|my-account|shop)$/', $tpl_slug, $wm ) ) {
			$ctx_id = (int) wc_get_page_id( 'my-account' === $wm[1] ? 'myaccount' : $wm[1] );
		}
		if ( $ctx_id <= 0 && 0 === strpos( $tpl_slug, 'page-' ) ) {
			$pg     = get_page_by_path( substr( $tpl_slug, 5 ) );
			$ctx_id = $pg ? (int) $pg->ID : 0;
		}
		/** A template that shows one post (e.g. a proposal page) names the post its canvas shows. */
		$ctx_id = (int) apply_filters( 'gend_builder_template_context_post', $ctx_id > 0 ? $ctx_id : 0, $tpl_slug );
		$ctx_p  = $ctx_id > 0 ? get_post( $ctx_id ) : null;
		if ( $ctx_p ) {
			global $wp_query, $wp_the_query;
			$wp_query     = new WP_Query( 'page' === $ctx_p->post_type ? array( 'page_id' => $ctx_id ) : array( 'p' => $ctx_id, 'post_type' => $ctx_p->post_type ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$wp_the_query = $wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$wp_query->the_post();
		}
	}
	/**
	 * The canvas is about to render (edit, front or one live widget): plugins set up its context here, e.g. the
	 * store views' demo cart or order.
	 *
	 * @param bool   $is_tpl  Template canvas.
	 * @param int    $post_id Post (0 for a template).
	 * @param string $mode    edit|front|live.
	 * @param string $raw     The posted content.
	 * @param WP_Term|null $term Term whose description is edited (term canvas), else null.
	 */
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked above; only matched against.
	do_action( 'gend_builder_canvas_context', $is_tpl, $post_id, $mode, isset( $_POST['gsb_content'] ) ? (string) wp_unslash( $_POST['gsb_content'] ) : '', $term );
	if ( ! $is_tpl && ! $is_term && ! $post ) {
		status_header( 404 );
		exit;
	}
	// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the editor's own unsaved HTML, shown only to this editor.
	$content = isset( $_POST['gsb_content'] ) ? wp_unslash( $_POST['gsb_content'] ) : ( $post ? $post->post_content : ( $term ? $term->description : '' ) );
	if ( ! current_user_can( 'unfiltered_html' ) ) {
		/**
		 * The canvas HTML for editors without unfiltered_html (a post type may keep its own sanitised styling).
		 *
		 * @param string       $content Filtered content.
		 * @param string       $raw     The content before filtering.
		 * @param WP_Post|null $post    Post, null for templates.
		 */
		$content = (string) apply_filters( 'gend_builder_canvas_content', wp_kses_post( $content ), $content, $post );
	}

	if ( $term ) {
		// Make this request look like the category's own archive, so the store frames it and loads the styles it loads there.
		global $wp_query, $wp_the_query;
		$tax_obj      = get_taxonomy( $term->taxonomy );
		$wp_query     = new WP_Query( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			array(
				'post_type'      => $tax_obj ? (array) $tax_obj->object_type : 'any',
				'post_status'    => 'publish',
				'posts_per_page' => 9,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => $term->taxonomy,
						'field'    => 'term_id',
						'terms'    => (int) $term->term_id,
					),
				),
			)
		);
		$wp_the_query = $wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}
	if ( $post ) {
		// Make this request look like the post's own page, so plugins load the same styles they load for visitors.
		global $wp_query, $wp_the_query;
		$wp_query     = new WP_Query( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			array(
				'p'           => $post_id,
				'post_type'   => $post->post_type,
				'post_status' => 'any',
			)
		);
		$wp_the_query = $wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_query->the_post();
	}

	if ( 'live' === $mode ) {
		// Preview of one live widget the builder just added (rendered in a normal front-end request).
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked above.
		$label = isset( $_POST['gsb_label'] ) ? sanitize_text_field( wp_unslash( $_POST['gsb_label'] ) ) : '';
		echo gend_builder_live_preview( $content, $label ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- rendered blocks/shortcodes for this editor.
		exit;
	}
	// View as (front preview only): applied after the content was filtered with the editor's own rights.
	// phpcs:ignore WordPress.Security.NonceVerification -- checked above.
	if ( 'front' === $mode && ! empty( $_REQUEST['gsb_view'] ) && function_exists( 'gend_builder_apply_viewer' ) ) {
		gend_builder_apply_viewer( wp_unslash( $_REQUEST['gsb_view'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised inside.
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex' );
	show_admin_bar( false );
	add_filter( 'show_admin_bar', '__return_false', 99 );

	if ( 'edit' === $mode ) {
		// Suppress WooCommerce My Account template hooks in the edit canvas.
		// WC fires its account hooks (navigation, content) whenever is_account_page() is true,
		// which it is when WP_Query is set to post 36 (the WC My Account page).  Those hooks
		// dump the full WC nav + content below the page blocks, breaking the edit canvas.
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			// Remove every hook that outputs WC account markup.
			remove_all_actions( 'woocommerce_account_navigation' );
			remove_all_actions( 'woocommerce_account_content' );
			remove_all_actions( 'woocommerce_before_account_navigation' );
			remove_all_actions( 'woocommerce_after_account_navigation' );
			remove_all_actions( 'woocommerce_before_main_content' );
			remove_all_actions( 'woocommerce_after_main_content' );
			// Also strip WC body classes so WC doesn't add more account-specific output.
			add_filter(
				'body_class',
				static function ( $classes ) {
					return array_diff( $classes, array( 'woocommerce-account', 'woocommerce-page' ) );
				},
				999
			);
		}
		// Page scripts would change the DOM the builder saves, so the edit canvas runs none, except the few that only draw
		// into parts the builder never saves ([data-gsb-runtime]), e.g. the Canvas Library's charts (2026-12-07).
		$gsb_keep_scripts = static function () {
			global $wp_scripts;
			if ( $wp_scripts instanceof WP_Scripts ) {
				/**
				 * Script handles that may run in the builder's edit canvas.
				 *
				 * @param string[] $handles Handles (none by default).
				 */
				$keep              = array_map( 'strval', (array) apply_filters( 'gend_builder_canvas_scripts', array() ) );
				$wp_scripts->queue = array_values( array_intersect( $wp_scripts->queue, $keep ) );
			}
		};
		add_action( 'wp_print_scripts', $gsb_keep_scripts, PHP_INT_MAX );
		add_action( 'wp_print_footer_scripts', $gsb_keep_scripts, 0 );
		$body = gend_builder_editable( $content );
		// WC endpoint page: build a nav-context strip so the editor mirrors the real My Account page.
		$gsb_ep_nav = '';
		if ( $post && get_post_meta( $post_id, '_gs_wc_endpoint', true ) ) {
			if ( function_exists( 'woocommerce_account_navigation' ) ) {
				ob_start();
				woocommerce_account_navigation();
				$gsb_ep_nav = gend_builder_inert( (string) ob_get_clean() );
			}
		}
	} else {
		// A template already carries its header/footer parts; a post goes through the_content like on the site.
		$body = $is_tpl ? do_shortcode( do_blocks( $content ) ) : ( $term ? gend_builder_render_built( $content ) : apply_filters( 'the_content', $content ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
	}

	list( $css, $cv ) = gend_builder_asset( 'assets/css/gsb-front.css' );
	wp_enqueue_style( 'gend-builder-front', $css, array(), $cv );
	if ( 'front' === $mode ) {
		list( $js, $jv ) = gend_builder_asset( 'assets/js/gsb-front.js' );
		wp_enqueue_script( 'gend-builder-front', $js, array(), $jv, array( 'in_footer' => true ) );
	}

	// Block themes render the template before wp_head; render the header/footer parts first for the same reason.
	$header = '';
	$footer = '';
	if ( 'front' === $mode && ! $is_tpl && function_exists( 'do_blocks' ) ) {
		$header = do_blocks( '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->' );
		$footer = do_blocks( '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->' );
	}

	// The canvas shows the page as visitors see it (some parts, like the site header, hide for signed-in people).
	$gsb_body_extras = array( 'gsb-canvas-body', 'gsb-mode-' . $mode );
	if ( isset( $gsb_ep_nav ) && '' !== $gsb_ep_nav ) {
		$gsb_body_extras[] = 'gsb-wc-ep-canvas';
	}
	$classes = implode( ' ', array_map( 'sanitize_html_class', array_diff( get_body_class( $gsb_body_extras ), array( 'logged-in', 'admin-bar', 'woocommerce-account', 'woocommerce-page' ) ) ) );
	?><!DOCTYPE html>
<html <?php language_attributes(); ?> class="<?php echo 'edit' === $mode ? 'gsb-editing' : 'gsb-front'; ?>">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
	<?php wp_head(); ?>
<style id="gsb-canvas-css">
html { scroll-behavior: auto !important; scrollbar-width: thin; scrollbar-color: #ffffff40 transparent; }
.gsb-editing .gsb-reveal { opacity: 1 !important; visibility: visible !important; }
.gsb-editing .gsb-reveal-tf { transform: none !important; }
.gsb-editing .gsb-reveal-clip { clip-path: none !important; }
.gsb-rest [data-gsb-scroll] { transform: none !important; opacity: 1 !important; filter: none !important; }
.gsb-rest [data-gsb-pin] { height: auto !important; }
.gsb-rest [data-gsb-pin] > .gsb-pin-stage { position: relative !important; height: auto !important; min-height: 100vh; overflow: visible !important; }
.gsb-editing .gsb-unfix { position: relative !important; inset: auto !important; transform: none !important; translate: none !important; animation: none !important; }
body.gsb-canvas-body { margin: 0; }
html.gsb-editing { overflow: hidden !important; }
html.gsb-editing body { overflow: clip !important; }
.gsb-editing [data-gsb-pos="abs"], .gsb-editing [data-gsb-layout="free"] > * { cursor: move; }
body.gsb-canvas-body > :not(.wp-site-blocks):not(script):not(style):not(link) { display: none !important; }
.gsb-canvas-main { margin: 0 !important; padding: 0 !important; }
#gsb-root { min-height: 0; padding-top: 0 !important; padding-bottom: 0 !important; margin-top: 0 !important; }
.gsb-editing #gsb-root { padding-bottom: 40px !important; padding-top: 46px !important; }
.gsb-editing [data-gsb-in]:not(.gsb-play):not([data-gsb-scroll]), .gsb-editing [data-gsb-out]:not(.gsb-play):not([data-gsb-scroll]) { opacity: 1 !important; transform: none !important; filter: none !important; clip-path: none !important; transition: none !important; animation: none !important; }
.gsb-editing a { cursor: default; }
.gsb-editing [contenteditable="true"] { outline: none; cursor: text; caret-color: var(--wp--preset--color--brand-highlight, #e100ff); }
.gsb-editing [data-gsb="block"] { position: relative; }
.gsb-editing [data-gsb="block"] > * { pointer-events: none; }
.gsb-editing [data-gsb="shortcode"] { font-family: var(--gs-font-mono, monospace); font-size: 13px; padding: 14px 16px; border-radius: 12px; border: 1px dashed #ffffff40; opacity: .85; }
.gsb-editing .gsb-c:empty, .gsb-editing .gsb-section:empty { min-height: 120px; outline: 1px dashed #ffffff2e; outline-offset: -6px; border-radius: 8px; }
.gsb-editing .gsb-c:empty::after { content: "Drop widgets here"; display: grid; place-items: center; min-height: 100px; font: 500 13px/1 Inter, system-ui, sans-serif; color: #ffffff59; letter-spacing: .02em; }
.gsb-editing #gsb-root:empty::after { content: "This page is empty. Add a section below."; display: grid; place-items: center; min-height: 90px; font: 500 15px/1 Inter, system-ui, sans-serif; color: #ffffff66; }
.gsb-editing [data-gsb-hide~="d"], .gsb-editing [data-gsb-hide~="t"], .gsb-editing [data-gsb-hide~="m"] { opacity: .28 !important; }
@media (min-width: 1025px) { .gsb-editing [data-gsb-hide~="d"] { display: revert !important; } }
@media (min-width: 768px) and (max-width: 1024px) { .gsb-editing [data-gsb-hide~="t"] { display: revert !important; } }
@media (max-width: 767px) { .gsb-editing [data-gsb-hide~="m"] { display: revert !important; } }
.gsb-editing .gsb-dragging { opacity: .35 !important; }
.gsb-editing .gsb-uploading { animation: gsb-up 1.1s ease-in-out infinite alternate; }
.gsb-editing .gsb-live { position: relative; min-height: 48px; }
.gsb-editing .gsb-live-preview { pointer-events: none; }
.gsb-editing .gsb-live:has(> .gsb-live-preview) > .gsb-live-src { display: none; }
.gsb-editing .gsb-live-src { font-family: var(--gs-font-mono, monospace); font-size: 13px; padding: 14px 16px; border-radius: 12px; border: 1px dashed #ffffff40; }
.gsb-editing .gsb-block-ph { display: grid; place-items: center; min-height: 140px; margin: 12px 0; border: 1.5px dashed #ffffff33; border-radius: 14px; font: 600 14px/1.3 Inter, system-ui, sans-serif; color: #ffffff8c; letter-spacing: .02em; }
.gsb-editing div[data-gsb-kind="image"]:empty, .gsb-editing div[data-gsb-kind="video"]:empty, .gsb-editing div[data-gsb-kind="gallery"]:empty { display: grid; place-items: center; min-height: 120px; cursor: pointer; }
.gsb-editing div[data-gsb-kind="image"]:empty::after, .gsb-editing div[data-gsb-kind="video"]:empty::after, .gsb-editing div[data-gsb-kind="gallery"]:empty::after { content: "Double-click to choose an image"; font: 600 14px/1.3 Inter, system-ui, sans-serif; color: #fff; padding: 8px 14px; border-radius: 999px; background: #00000059; }
.gsb-editing div[data-gsb-kind="video"]:empty::after { content: "Double-click to choose a video"; }
.gsb-editing div[data-gsb-kind="gallery"]:empty::after { content: "Double-click to add images"; }
.gsb-editing .gsb-uploading:empty::after { content: "Uploading…" !important; }
@keyframes gsb-up { to { opacity: .45; } }
.gsb-editing ::selection { background: #e100ff55; }
/* WC endpoint editor: glass-vault context strip */
html.gsb-editing body.gsb-wc-ep-canvas { background: #0d0d0f !important; }
.gsb-live-preview { contain: layout; }
.gsb-live-preview [class*="modal"][style*="display:none"], .gsb-live-preview .gw-modal { display: none !important; }
.gsb-ep-ctx-nav { position: sticky; top: 46px; z-index: 150; padding: 10px 24px; background: rgba(8,8,12,.92); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); border-bottom: 1px solid rgba(255,255,255,.08); pointer-events: none; user-select: none; }
.gsb-ep-ctx-nav .woocommerce-MyAccount-navigation { width: 100%; float: none; }
.gsb-ep-ctx-nav .woocommerce-MyAccount-navigation ul { display:flex!important;flex-wrap:wrap!important;gap:8px!important;list-style:none!important;margin:0!important;padding:0!important; }
.gsb-ep-ctx-nav .woocommerce-MyAccount-navigation li { margin:0!important;padding:0!important; }
.gsb-ep-ctx-nav .woocommerce-MyAccount-navigation li a { display:inline-flex;align-items:center;padding:7px 14px;border-radius:999px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);color:#cbd5e1!important;text-decoration:none!important;font:500 13px/1.2 Inter,system-ui,sans-serif; }
.gsb-ep-ctx-nav .woocommerce-MyAccount-navigation li.is-active a,.gsb-ep-ctx-nav .woocommerce-MyAccount-navigation li a:hover { background:rgba(182,8,201,.22)!important;border-color:rgba(225,0,255,.5)!important;color:#fff!important; }
/* Fixed-position elements (e.g. video backgrounds) are shown in-flow in the edit canvas */
html.gsb-editing video[style*="position"],
html.gsb-editing [style*="position:fixed"],
html.gsb-editing [style*="position: fixed"] { position: relative !important; z-index: auto !important; width: 100% !important; height: auto !important; max-height: 320px; object-fit: cover; }
html.gsb-editing video { max-height: 320px; width: 100%; height: auto; object-fit: cover; }
</style>
</head>
<body class="<?php echo esc_attr( $classes ); ?>">
<div class="wp-site-blocks">
	<?php echo $header; // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- rendered template part. ?>
<main class="wp-block-group gsb-canvas-main">
<?php
/**
 * What surrounds the editable area on the page it belongs to (e.g. a group header's frame: cover, banner, menu),
 * so the canvas looks like the front end. [ before, after ] HTML, empty by default.
 *
 * @param string[]     $frame Before and after.
 * @param WP_Post|null $post  Post, null for templates.
 * @param string       $mode  edit|front.
 * @param WP_Term|null $term  Term whose description is edited (term canvas), else null.
 */
$gsb_frame = array_pad( (array) apply_filters( 'gend_builder_canvas_frame', array( '', '' ), $post, $mode, $term ), 2, '' );
echo $gsb_frame[0]; // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- rendered site markup.
?>
<div id="gsb-root" class="entry-content wp-block-post-content has-global-padding is-layout-constrained wp-block-post-content-is-layout-constrained">
	<?php echo $body; // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- the editor's own content (kses'd above without unfiltered_html). ?>
</div>
<?php echo $gsb_frame[1]; // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- rendered site markup. ?>
</main>
	<?php echo $footer; // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- rendered template part. ?>
</div>
	<?php wp_footer(); ?>
</body>
</html>
	<?php
	exit;
}

/* --------------------------------------------------------------------------------------------
 * REST: change detection (chat edits) and saved sections.
 * ------------------------------------------------------------------------------------------ */

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-builder/v1',
			'/doc/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => static function ( $req ) {
					return current_user_can( 'edit_post', (int) $req['id'] );
				},
				'callback'            => static function ( $req ) {
					$post = get_post( (int) $req['id'] );
					if ( ! $post ) {
						return new WP_Error( 'gsb_missing', 'Not found.', array( 'status' => 404 ) );
					}
					$out = array(
						'modified_gmt' => $post->post_modified_gmt,
						'status'       => $post->post_status,
						'title'        => $post->post_title,
					);
					if ( $req->get_param( 'content' ) ) {
						$out['content'] = $post->post_content;
					}
					return $out;
				},
			)
		);

		$can = static function () {
			return current_user_can( 'edit_posts' );
		};
		register_rest_route(
			'gend-builder/v1',
			'/patterns',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $can,
					'callback'            => static function () {
						$list = get_option( 'gend_builder_patterns', array() );
						return array_values( is_array( $list ) ? $list : array() );
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $can,
					'callback'            => static function ( $req ) {
						$name = sanitize_text_field( (string) $req->get_param( 'name' ) );
						$html = (string) $req->get_param( 'html' );
						if ( '' === $name || '' === trim( $html ) || strlen( $html ) > 400000 ) {
							return new WP_Error( 'gsb_bad', 'A name and the section HTML are needed.', array( 'status' => 400 ) );
						}
						if ( ! current_user_can( 'unfiltered_html' ) ) {
							$html = wp_kses_post( $html );
						}
						$list = get_option( 'gend_builder_patterns', array() );
						$list = is_array( $list ) ? $list : array();
						if ( count( $list ) >= 300 ) {
							return new WP_Error( 'gsb_full', 'The saved sections library is full. Delete some first.', array( 'status' => 400 ) );
						}
						$item = array(
							'id'      => strtolower( wp_generate_password( 10, false ) ),
							'name'    => $name,
							'html'    => $html,
							'author'  => get_current_user_id(),
							'created' => gmdate( 'c' ),
						);
						array_unshift( $list, $item );
						update_option( 'gend_builder_patterns', $list, false );
						return $item;
					},
				),
			)
		);
		register_rest_route(
			'gend-builder/v1',
			'/patterns/(?P<pid>[a-z0-9]+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => $can,
				'callback'            => static function ( $req ) {
					$list = get_option( 'gend_builder_patterns', array() );
					$list = is_array( $list ) ? $list : array();
					$pid  = (string) $req['pid'];
					foreach ( $list as $i => $item ) {
						if ( isset( $item['id'] ) && $item['id'] === $pid ) {
							if ( (int) $item['author'] !== get_current_user_id() && ! current_user_can( 'edit_others_posts' ) ) {
								return new WP_Error( 'gsb_forbidden', 'Only the person who saved it, or an editor, can delete this.', array( 'status' => 403 ) );
							}
							array_splice( $list, $i, 1 );
							update_option( 'gend_builder_patterns', $list, false );
							return array( 'deleted' => true );
						}
					}
					return new WP_Error( 'gsb_missing', 'Not found.', array( 'status' => 404 ) );
				},
			)
		);
	}
);


/* --------------------------------------------------------------------------------------------
 * Templates and template parts (theme editor / Design Studio).
 * ------------------------------------------------------------------------------------------ */

/**
 * Whether the builder edits templates (the Design Studio opens them here instead of the site editor).
 *
 * @return bool
 */
function gend_builder_templates_enabled() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only switch for this page view.
	if ( isset( $_GET['gsb'] ) && '0' === $_GET['gsb'] ) {
		return false;
	}
	return (bool) apply_filters( 'gend_builder_templates', wp_is_block_theme() );
}

add_action(
	'admin_menu',
	static function () {
		add_submenu_page( '', __( 'Edit template', 'gend-society-theme' ), '', 'edit_theme_options', 'gsb-template', 'gend_builder_template_page' );
	}
);

// The studio's embedded site editor for one template: open the builder instead (same frame, same URL flags).
add_action(
	'load-site-editor.php',
	static function () {
		if ( ! gend_builder_templates_enabled() || ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- routing only.
		$route = isset( $_GET['p'] ) ? sanitize_text_field( wp_unslash( $_GET['p'] ) ) : '';
		if ( '' === $route && isset( $_GET['postType'], $_GET['postId'] ) ) {
			$route = '/' . sanitize_key( wp_unslash( $_GET['postType'] ) ) . '/' . sanitize_text_field( wp_unslash( $_GET['postId'] ) );
		}
		$embed = isset( $_GET['gs_studio_embed'] ) && '1' === $_GET['gs_studio_embed'];
		// phpcs:enable
		if ( ! preg_match( '#^/(wp_template|wp_template_part)/(.+)$#', rawurldecode( $route ), $m ) ) {
			return;
		}
		$args = array(
			'page' => 'gsb-template',
			'type' => $m[1],
			'id'   => rawurlencode( $m[2] ),
		);
		if ( $embed ) {
			$args['gs_studio_embed'] = '1';
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	},
	5
);

/**
 * The template being edited on the gsb-template page.
 *
 * @return WP_Block_Template|null
 */
function gend_builder_current_template() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only.
	$type = isset( $_GET['type'] ) && 'wp_template_part' === $_GET['type'] ? 'wp_template_part' : 'wp_template';
	$id   = isset( $_GET['id'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['id'] ) ) ) : '';
	// phpcs:enable
	if ( '' === $id || false === strpos( $id, '//' ) ) {
		return null;
	}
	$tpl = get_block_template( $id, $type );
	return $tpl ? $tpl : null;
}

add_filter(
	'admin_body_class',
	static function ( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return ( $screen && false !== strpos( (string) $screen->id, 'gsb-template' ) ) ? $classes . ' gsb-screen gsb-template-screen' : $classes;
	}
);

add_action(
	'admin_enqueue_scripts',
	static function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'gsb-template' ) ) {
			return;
		}
		$tpl = gend_builder_current_template();
		if ( ! $tpl ) {
			return;
		}
		wp_enqueue_media();
		list( $css, $cv ) = gend_builder_asset( 'assets/builder/builder.css' );
		list( $js, $jv )  = gend_builder_asset( 'assets/builder/builder.js' );
		wp_enqueue_style( 'gend-builder', $css, array(), $cv );
		wp_enqueue_script( 'gend-builder', $js, array( 'jquery', 'media-editor' ), $jv, true );
		$is_part   = 'wp_template_part' === $tpl->type;
		$rest_base = $is_part ? 'template-parts' : 'templates';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
		$embed  = isset( $_GET['gs_studio_embed'] ) && '1' === $_GET['gs_studio_embed'];
		$studio = defined( 'GEND_SOCIETY_STUDIO_PAGE' ) ? admin_url( 'admin.php?page=' . GEND_SOCIETY_STUDIO_PAGE ) : admin_url( 'site-editor.php' );
		$config = array(
			'mode'        => 'template',
			'embed'       => $embed,
			'postId'      => 0,
			'canvasId'    => 'tpl',
			'templateId'  => $tpl->id,
			'templateRest' => esc_url_raw( rest_url( 'wp/v2/' . $rest_base . '/' ) ),
			'templateSource' => $tpl->source,
			'templateArea' => $is_part ? (string) $tpl->area : '',
			'postType'    => $tpl->type,
			'typeLabel'   => $is_part ? __( 'Template part', 'gend-society-theme' ) : __( 'Template', 'gend-society-theme' ),
			'status'      => 'template',
			'modifiedGmt' => $tpl->modified ? get_gmt_from_date( $tpl->modified ) : '',
			'canvasUrl'   => add_query_arg( array( 'gsb_canvas' => 'tpl' ), home_url( '/' ) ),
			'canvasNonce' => wp_create_nonce( 'gsb_canvas_tpl' ),
			'rest'        => esc_url_raw( rest_url( 'gend-builder/v1/' ) ),
			'restNonce'   => wp_create_nonce( 'wp_rest' ),
			'permalink'   => home_url( '/' ),
			'previewUrl'  => home_url( '/' ),
			'blockEditor' => add_query_arg(
				array(
					'p'               => '/' . $tpl->type . '/' . $tpl->id,
					'canvas'          => 'edit',
					'gs_studio_embed' => $embed ? '1' : null,
					'gsb'             => '0',
				),
				admin_url( 'site-editor.php' )
			),
			'listUrl'     => $studio,
			'adminUrl'    => admin_url(),
			'palette'     => gend_builder_palette(),
			'fonts'       => array(),
			'canUnfiltered' => current_user_can( 'unfiltered_html' ),
			'framing'     => null,
			'thumb'       => null,
			'revisions'   => null,
			'apps'        => gend_builder_app_widgets( array( 'postType' => (string) $tpl->type, 'template' => (string) $tpl->slug ) ),
			'siteName'    => get_bloginfo( 'name' ),
			'user'        => wp_get_current_user()->display_name,
		);
		/**
		 * The builder config for a template or template part.
		 *
		 * @param array             $config Config.
		 * @param WP_Block_Template $tpl    Template.
		 */
		$config = (array) apply_filters( 'gend_builder_template_config', $config, $tpl );
		wp_add_inline_script( 'gend-builder', 'window.GSB_CONFIG = ' . wp_json_encode( $config ) . ';', 'before' );
	},
	30
);

/**
 * The template editor page: the same builder, fed from the template's content.
 */
function gend_builder_template_page() {
	$tpl = gend_builder_current_template();
	if ( ! $tpl ) {
		echo '<div class="wrap"><p>' . esc_html__( 'That template could not be found.', 'gend-society-theme' ) . '</p></div>';
		return;
	}
	echo '<form id="post" method="post" action="#" onsubmit="return false">';
	echo '<input type="hidden" id="title" value="' . esc_attr( $tpl->title ? $tpl->title : $tpl->slug ) . '" />';
	echo '<textarea id="content" hidden>' . esc_textarea( $tpl->content ) . '</textarea>';
	echo '<div id="gsb-app" class="gsb-app" aria-busy="true"><div class="gsb-boot"><span class="gsb-boot-mark">d<i>.</i></span></div></div>';
	echo '</form>';
}


/* --------------------------------------------------------------------------------------------
 * Category descriptions: a product category's description designed on the same canvas.
 *
 * The category manager (Store Management › Categories, Projects › Services) opens
 * admin.php?page=gsb-term&term=<id>&return=<admin URL>. The canvas shows the category's own store
 * page around the description, which is saved as builder HTML (wp:html blocks). The store shows a
 * description like that full width between the category header and its products, rendered like
 * post content (blocks, no wpautop), so it looks the way it did on the canvas.
 * ------------------------------------------------------------------------------------------ */

/**
 * Taxonomies whose descriptions open in the builder.
 *
 * @return string[]
 */
function gend_builder_term_taxonomies() {
	return (array) apply_filters( 'gend_builder_term_taxonomies', array( 'product_cat' ) );
}

/**
 * A term the current person may design: its taxonomy opens in the builder and they can edit the term.
 *
 * @param int $term_id Term ID.
 * @return WP_Term|null
 */
function gend_builder_editable_term( $term_id ) {
	$term = $term_id > 0 ? get_term( (int) $term_id ) : null;
	if ( ! $term instanceof WP_Term || ! in_array( $term->taxonomy, gend_builder_term_taxonomies(), true ) || ! current_user_can( 'edit_term', $term->term_id ) ) {
		return null;
	}
	return $term;
}

/**
 * Whether HTML was saved by the builder (it saves every run of HTML as a wp:html block).
 *
 * @param string $html HTML.
 * @return bool
 */
function gend_builder_is_built( $html ) {
	return false !== strpos( (string) $html, '<!-- wp:' );
}

/**
 * Front-end HTML for builder HTML kept outside post content (a category description): blocks
 * rendered like the_content does for builder pages, so no wpautop, plus the builder runtime.
 *
 * @param string $html Saved HTML.
 * @return string
 */
function gend_builder_render_built( $html ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return '';
	}
	$out = has_blocks( $html ) ? do_blocks( $html ) : $html;
	gend_builder_maybe_enqueue_runtime( $out, array() );
	$out = do_shortcode( $out );
	return function_exists( 'wp_filter_content_tags' ) ? wp_filter_content_tags( $out, 'gend_builder_term' ) : $out;
}

/**
 * Builder URL for a term's description.
 *
 * @param int    $term_id Term ID.
 * @param string $return  Admin URL the back arrow returns to.
 * @return string
 */
function gend_builder_term_edit_url( $term_id, $return = '' ) {
	$args = array(
		'page' => 'gsb-term',
		'term' => (int) $term_id,
	);
	if ( '' !== (string) $return ) {
		$args['return'] = rawurlencode( (string) $return );
	}
	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/**
 * Where the back arrow goes: the ?return= URL when it is in this site's wp-admin, else the categories list.
 *
 * @param WP_Term $term Term.
 * @return string
 */
function gend_builder_term_back_url( $term ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a link target, checked below.
	$ret = isset( $_GET['return'] ) ? esc_url_raw( wp_unslash( $_GET['return'] ) ) : '';
	if ( '' !== $ret && 0 === strpos( $ret, admin_url() ) ) {
		return $ret;
	}
	$url = 'product_cat' === $term->taxonomy && function_exists( 'gdc_render_store_categories_manager' )
		? admin_url( 'admin.php?page=gdc-store-settings#products/categories' )
		: admin_url( 'edit-tags.php?taxonomy=' . $term->taxonomy );
	return (string) apply_filters( 'gend_builder_term_back_url', $url, $term );
}

add_action(
	'admin_menu',
	static function () {
		// Opened from the category manager only; the term itself is checked with edit_term.
		add_submenu_page( '', __( 'Design description', 'gend-society-theme' ), '', 'edit_posts', 'gsb-term', 'gend_builder_term_page' );
	}
);

/**
 * The term being designed on the gsb-term page.
 *
 * @return WP_Term|null
 */
function gend_builder_current_term() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only.
	return gend_builder_editable_term( isset( $_GET['term'] ) ? absint( $_GET['term'] ) : 0 );
}

/**
 * Whether the current admin screen is the gsb-term page.
 *
 * @return bool
 */
function gend_builder_is_term_screen() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return $screen && false !== strpos( (string) $screen->id, 'gsb-term' );
}

add_filter(
	'admin_body_class',
	static function ( $classes ) {
		return gend_builder_is_term_screen() ? $classes . ' gsb-screen gsb-term-screen' : $classes;
	}
);

// The page is registered without a menu parent, so WordPress has no title for the browser tab.
add_filter(
	'admin_title',
	static function ( $admin_title ) {
		if ( ! gend_builder_is_term_screen() ) {
			return $admin_title;
		}
		$term = gend_builder_current_term();
		/* translators: 1: category name, 2: site name. */
		return $term ? sprintf( __( 'Design: %1$s ‹ %2$s', 'gend-society' ), $term->name, get_bloginfo( 'name' ) ) : $admin_title;
	}
);

add_action(
	'admin_enqueue_scripts',
	static function () {
		if ( ! gend_builder_is_term_screen() ) {
			return;
		}
		$term = gend_builder_current_term();
		if ( ! $term ) {
			return;
		}
		wp_enqueue_media();
		list( $css, $cv ) = gend_builder_asset( 'assets/builder/builder.css' );
		list( $js, $jv )  = gend_builder_asset( 'assets/builder/builder.js' );
		wp_enqueue_style( 'gend-builder', $css, array(), $cv );
		wp_enqueue_script( 'gend-builder', $js, array( 'jquery', 'media-editor' ), $jv, true );

		$tax      = get_taxonomy( $term->taxonomy );
		$single   = $tax ? $tax->labels->singular_name : __( 'Category', 'gend-society-theme' );
		$link     = get_term_link( $term );
		$link     = is_wp_error( $link ) ? '' : (string) $link;
		$back     = gend_builder_term_back_url( $term );
		$fonts    = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
		$families = array();
		foreach ( array( 'theme', 'custom' ) as $origin ) {
			if ( ! empty( $fonts[ $origin ] ) && is_array( $fonts[ $origin ] ) ) {
				foreach ( $fonts[ $origin ] as $f ) {
					if ( ! empty( $f['slug'] ) ) {
						$families[ $f['slug'] ] = array(
							'slug' => (string) $f['slug'],
							'name' => isset( $f['name'] ) ? (string) $f['name'] : (string) $f['slug'],
						);
					}
				}
			}
		}
		$config = array(
			'mode'          => 'term',
			'embed'         => false,
			'postId'        => 0,
			'canvasId'      => 'term-' . $term->term_id,
			'termId'        => (int) $term->term_id,
			'taxonomy'      => $term->taxonomy,
			'termLabel'     => $single,
			'termCount'     => (int) $term->count,
			'postType'      => $term->taxonomy,
			/* translators: %s: taxonomy name, e.g. Category. */
			'typeLabel'     => sprintf( __( '%s description', 'gend-society-theme' ), $single ),
			'backLabel'     => __( 'Back to the categories', 'gend-society-theme' ),
			'viewLabel'     => sprintf( __( 'View the %s page', 'gend-society-theme' ), strtolower( $single ) ),
			'status'        => 'publish',
			'modifiedGmt'   => '',
			'canvasUrl'     => add_query_arg( array( 'gsb_canvas' => 'term-' . $term->term_id ), home_url( '/' ) ),
			'canvasNonce'   => wp_create_nonce( 'gsb_canvas_term_' . $term->term_id ),
			'rest'          => esc_url_raw( rest_url( 'gend-builder/v1/' ) ),
			'restNonce'     => wp_create_nonce( 'wp_rest' ),
			'permalink'     => $link,
			'previewUrl'    => $link,
			'blockEditor'   => '',
			'listUrl'       => $back,
			'viewers'       => function_exists( 'gend_builder_viewers' ) ? gend_builder_viewers() : array(),
			'adminUrl'      => admin_url(),
			'palette'       => gend_builder_palette(),
			'fonts'         => array_values( $families ),
			'canUnfiltered' => current_user_can( 'unfiltered_html' ),
			'framing'       => null,
			'thumb'         => null,
			'revisions'     => null,
			'apps'          => gend_builder_app_widgets( array( 'postType' => $term->taxonomy, 'termId' => (int) $term->term_id ) ),
			'siteName'      => get_bloginfo( 'name' ),
			'siteIcon'      => get_site_icon_url( 64 ),
			'user'          => wp_get_current_user()->display_name,
		);
		/**
		 * The builder config for a term description.
		 *
		 * @param array   $config Config.
		 * @param WP_Term $term   Term.
		 */
		$config = (array) apply_filters( 'gend_builder_term_config', $config, $term );
		wp_add_inline_script( 'gend-builder', 'window.GSB_CONFIG = ' . wp_json_encode( $config ) . ';', 'before' );
	},
	30
);

/**
 * The description editor page: the same builder, fed from the term's description.
 */
function gend_builder_term_page() {
	$term = gend_builder_current_term();
	if ( ! $term ) {
		echo '<div class="wrap"><p>' . esc_html__( 'That category could not be found, or you can’t edit it.', 'gend-society-theme' ) . '</p></div>';
		return;
	}
	echo '<form id="post" method="post" action="#" onsubmit="return false">';
	echo '<input type="hidden" id="title" value="' . esc_attr( $term->name ) . '" />';
	echo '<textarea id="content" hidden>' . esc_textarea( $term->description ) . '</textarea>';
	echo '<div id="gsb-app" class="gsb-app" aria-busy="true"><div class="gsb-boot"><span class="gsb-boot-mark">d<i>.</i></span></div></div>';
	echo '</form>';
}

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'gend-builder/v1',
			'/term/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function ( $req ) {
					return null !== gend_builder_editable_term( (int) $req['id'] );
				},
				'args'                => array(
					'content' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
				'callback'            => static function ( $req ) {
					$term = gend_builder_editable_term( (int) $req['id'] );
					$html = (string) $req->get_param( 'content' );
					if ( strlen( $html ) > 1500000 ) {
						return new WP_Error( 'gsb_too_big', 'This design is too large to save as a description.', array( 'status' => 400 ) );
					}
					if ( ! current_user_can( 'unfiltered_html' ) ) {
						$html = wp_kses_post( $html );
					}
					// Filtered for this person above; WordPress's own description filter (comment-level kses) would strip the layout.
					$had_kses      = remove_filter( 'pre_term_description', 'wp_filter_kses' );
					$had_post_kses = remove_filter( 'pre_term_description', 'wp_filter_post_kses' );
					try {
						// wp_update_term() unslashes the description.
						$res = wp_update_term( $term->term_id, $term->taxonomy, array( 'description' => wp_slash( $html ) ) );
					} finally {
						if ( $had_kses ) {
							add_filter( 'pre_term_description', 'wp_filter_kses' );
						}
						if ( $had_post_kses ) {
							add_filter( 'pre_term_description', 'wp_filter_post_kses' );
						}
					}
					if ( is_wp_error( $res ) ) {
						return new WP_Error( 'gsb_term_save', $res->get_error_message(), array( 'status' => 400 ) );
					}
					return array(
						'saved' => true,
						'term'  => (int) $term->term_id,
					);
				},
			)
		);
	}
);


/**
 * App widgets for the builder's library: every live block and shortcode the site offers, by area.
 *
 * @return array<int,array{g:string,l:string,h:string}>
 */
function gend_builder_app_widgets( $context = array() ) {
	$out = array();
	$add = static function ( $group, $label, $html ) use ( &$out ) {
		$out[] = array( 'g' => $group, 'l' => $label, 'h' => $html );
	};
	global $shortcode_tags;
	$skip_sc = '/^(wp_caption|caption|gallery|playlist|audio|video|embed|debug_.*|.*_url|aas_ref_url|affiliate_link|mycred_(hide_if|show_if|link|video|hook_table|affiliate_id|affiliate_link)|wu_restricted_content|wu_user_meta|wu_simple_text|gend_launch_popup_assets|youzify_.*|bbp-(single|topic-tags|single-tag|single-view|single-reply|reply-form|lost-pass)|product_brand.*|brand_products)$/';
	$defaults = array(
		'products' => '[products limit="8" columns="4"]', 'product_categories' => '[product_categories columns="4"]',
		'recent_products' => '[recent_products limit="4" columns="4"]', 'featured_products' => '[featured_products limit="4" columns="4"]',
		'sale_products' => '[sale_products limit="4" columns="4"]', 'best_selling_products' => '[best_selling_products limit="4" columns="4"]',
		'top_rated_products' => '[top_rated_products limit="4" columns="4"]', 'add_to_cart' => '[add_to_cart id=""]', 'product_page' => '[product_page id=""]',
		'product' => '[product id=""]', 'product_category' => '[product_category category=""]', 'basic_form' => '[basic_form id=""]', 'chat_form' => '[chat_form id=""]',
	);
	$sc_group = static function ( $t ) {
		if ( preg_match( '/^(woocommerce_|product|products$|add_to_cart|recent_products|related_products|sale_products|best_selling|top_rated|featured_products|shop_messages|gend_shop|gend_price|gend_variation|store_purchase|gdc_wc_checkout|gend_(order|download|payment)_cards|gend_account_(content|menu))/', $t ) ) {
			return 'Store';
		}
		if ( preg_match( '/(affiliate|referral|referred|team_sales|withdraw|commissions|smart_contracts|calculator|gdc_affnet|gs_affiliate)/', $t ) ) {
			return 'Sales & affiliates';
		}
		if ( preg_match( '/^(gend_wallet|psoo_wallet|mycred|view_member_point|transferable_points|point_exchange|withdrawable_point|action_hooks)/', $t ) ) {
			return 'Wallet & rewards';
		}
		if ( preg_match( '/^(bbp-login|bbp-register|bbp-lost-pass)$/', $t ) ) {
			return 'Site';
		}
		if ( preg_match( '/^(bbp-|invite_members|gend_invite|gend_profile|psoo_group|gend_join_network)/', $t ) ) {
			return 'Social & community';
		}
		if ( preg_match( '/^(wu_|gdc_.*plan|gend_plan|gend_retainer|gend_ai_tokens|gdc_membership|gend_task_credit|gdc_upgrade|gdc_container|gdc_self_hosted|gend_server|gdc_gcp)/', $t ) ) {
			return 'Membership & plans';
		}
		if ( preg_match( '/^(psoo_|em_|gend_bookings|gend_my_tickets|task_balance)/', $t ) ) {
			return 'Projects & work';
		}
		if ( preg_match( '/^(gend_trial_code|gend_connect_wordpress)$/', $t ) ) {
			return 'Membership & plans';
		}
		if ( preg_match( '/^gdc_app_group$/', $t ) ) {
			return 'Social & community';
		}
		if ( preg_match( '/^(basic_form|chat_form|aipa_)/', $t ) ) {
			return 'Forms & chat';
		}
		return 'Site';
	};
	// A feature with a GenD live block (gend-society inc/live-blocks.php) is listed once, as that block with its settings.
	$has_block = static function ( $tag ) {
		return function_exists( 'gend_society_lb_block_for_tag' ) && '' !== gend_society_lb_block_for_tag( $tag );
	};
	foreach ( array_keys( (array) $shortcode_tags ) as $tag ) {
		// The points engine's own extras without a GenD block are not offered (its name never shows in the builder).
		// gs_live opens as the Live Data block; gs_dashboard_page is a custom dashboard's own page (not placed by hand).
		if ( preg_match( $skip_sc, $tag ) || $has_block( $tag ) || 0 === strpos( $tag, 'mycred_' ) || in_array( $tag, array( 'gs_live', 'gs_dashboard_page' ), true ) ) {
			continue;
		}
		$code = isset( $defaults[ $tag ] ) ? $defaults[ $tag ] : '[' . $tag . ']';
		$add( $sc_group( $tag ), gend_builder_sc_label( $tag ), gend_builder_live_sc_html( $code, gend_builder_sc_label( $tag ), false ) );
	}
	$core_ok = array( 'core/site-logo', 'core/site-title', 'core/site-tagline', 'core/navigation', 'core/post-content', 'core/post-title', 'core/post-featured-image', 'core/post-excerpt', 'core/post-date', 'core/post-author', 'core/search', 'core/loginout', 'core/template-part', 'core/latest-posts', 'core/archives', 'core/categories', 'core/tag-cloud', 'core/calendar', 'core/rss', 'core/page-list' );
	foreach ( WP_Block_Type_Registry::get_instance()->get_all_registered() as $type ) {
		if ( ! $type->is_dynamic() || ! empty( $type->parent ) || ! empty( $type->ancestor ) ) {
			continue;
		}
		if ( isset( $type->supports['inserter'] ) && false === $type->supports['inserter'] ) {
			continue;
		}
		$name = $type->name;
		$ns   = strstr( $name, '/', true );
		if ( 'core' === $ns && ! in_array( $name, $core_ok, true ) ) {
			continue;
		}
		// Live blocks (gend-society inc/live-blocks.php) sit with their feature's group.
		$live_groups = array(
			'gend-wallet'         => 'Wallet & rewards',
			'gend-projects'       => 'Projects & work',
			'gend-account'        => 'Store',
			'gend-sales'          => 'Sales & affiliates',
			'gend-data-sales'     => 'Sales & affiliates',
			'gend-data-projects'  => 'Projects & work',
			'gend-data-warehouse' => 'Store',
			'gend-data-hr'        => 'Team & HR',
			'gend-dashboards'     => 'Dashboards & data',
			'gend-careers'        => 'Projects & work',
			'gend-fields'         => 'Social & community',
			'gend-site'           => 'Site',
		);
		// Talk Flows forms and chat forms sit with the page content (text, media).
		if ( in_array( $name, array( 'gend-society/live-talk-flows-chat-form', 'gend-society/live-talk-flows-form' ), true ) ) {
			$live_groups[ $type->category ] = 'Content';
		}
		if ( 0 === strpos( $name, 'gend-society/live-' ) && isset( $live_groups[ $type->category ] ) ) {
			$group = $live_groups[ $type->category ];
		} elseif ( 'gend-society/scroll-scene' === $name || 'media' === $type->category ) {
			$group = 'Content';
		} elseif ( 'core' === $ns || 'bp/login-form' === $name ) {
			$group = 'Site';
		} elseif ( 'gend-society' === $ns && 0 === strpos( $name, 'gend-society/sales-' ) ) {
			$group = 'Sales & affiliates';
		} elseif ( in_array( $ns, array( 'woocommerce', 'woocommerce-paypal-payments' ), true ) ) {
			$group = 'Store';
		} elseif ( 'bp' === $ns || ( 'gend-society' === $ns && preg_match( '/(activity|profile|member|group)/', $name ) ) ) {
			$group = 'Social & community';
		} elseif ( 'gend-society' === $ns && false !== strpos( $name, 'sales' ) ) {
			$group = 'Sales & affiliates';
		} elseif ( 0 === strpos( $ns, 'mycred' ) || 'reward-programs' === $ns ) {
			$group = 'Wallet & rewards';
		} elseif ( 'wp-ultimo' === $ns ) {
			$group = 'Membership & plans';
		} elseif ( 'gdc-blocks' === $ns ) {
			$group = 'Projects & work';
		} else {
			$group = 'Site';
		}
		if ( $type->title ) {
			$label = $type->title;
		} else {
			$slug  = false !== strpos( $name, '/' ) ? substr( $name, strpos( $name, '/' ) + 1 ) : $name;
			$slug  = preg_replace( '/^(mycred|mycredit|gend|gdc|gs|psoo|wu|bbp|aas|em)[_-]/i', '', $slug );
			$label = ucwords( trim( str_replace( array( '_', '-' ), ' ', $slug ) ) );
		}
		$label = trim( preg_replace( '/\s+/', ' ', preg_replace( '/\bmycred(?:it)?\b/i', '', $label ) ) );
		if ( '' === $label ) {
			continue;
		}
		$add( $group, $label, gend_builder_live_block_html( $name, array(), $label, false ) );
	}

	// -------------------------------------------------------------------------
	// Curated Dashboard Sections — added after shortcode + block loops so dedup
	// can normalise them against any duplicates from those loops.
	// -------------------------------------------------------------------------

	// Helper: produce a live-shortcode widget with a category label
	$sc = static function ( $group, $label, $code ) use ( $add, $has_block ) {
		if ( preg_match( '/^\[([a-z0-9_]+)\]$/', trim( $code ), $m ) && $has_block( $m[1] ) ) {
			return; // Listed as its live block.
		}
		$add( $group, $label, gend_builder_live_sc_html( $code, $label, false ) );
	};

	/* ===== STORE – MY ACCOUNT ===== */
	$sc( 'Store', 'My Account (Full Dashboard)',   '[woocommerce_my_account]' );
	$sc( 'Store', 'My Account – Menu Navigation',    '[gend_account_menu]' );
	$sc( 'Store', 'My Account – Active Page Content', '[gend_account_content]' );
	$sc( 'Store', 'My Account – Dashboard',         '[woocommerce_my_account endpoint="dashboard"]' );
	$sc( 'Store', 'My Account – Wallet',             '[gend_wallet]' );
	$sc( 'Store', 'My Account – Orders',             '[woocommerce_my_account endpoint="orders"]' );
	$sc( 'Store', 'My Account – Order Cards',        '[gend_order_cards]' );
	$sc( 'Store', 'My Account – Download Cards',     '[gend_download_cards]' );
	$sc( 'Store', 'My Account – Payment Cards',      '[gend_payment_cards]' );
	$sc( 'Store', 'My Account – Memberships',        '[woocommerce_my_account endpoint="memberships"]' );
	$sc( 'Store', 'My Account – Order Detail',     '[woocommerce_my_account endpoint="view-order" order_id=""]' );
	$sc( 'Store', 'My Account – Downloads',        '[woocommerce_my_account endpoint="downloads"]' );
	$sc( 'Store', 'My Account – Addresses',        '[woocommerce_my_account endpoint="edit-address"]' );
	$sc( 'Store', 'My Account – Account Details',  '[woocommerce_my_account endpoint="edit-account"]' );
	$sc( 'Store', 'My Account – Subscriptions',    '[woocommerce_my_account endpoint="subscriptions"]' );
	$sc( 'Store', 'My Account – Payment Methods',  '[woocommerce_my_account endpoint="payment-methods"]' );
	$sc( 'Store', 'My Account – Earnings',          '[woocommerce_my_account endpoint="earnings"]' );
	$sc( 'Store', 'Store Shop Page',               '[gend_shop_page]' );
	$sc( 'Store', 'Store Plans',                   '[gend_shop_plans]' );
	$sc( 'Store', 'Store Spend Summary',           '[gend_shop_spend]' );
	$sc( 'Store', 'Store Variation Cards',         '[gend_variation_cards]' );
	$sc( 'Store', 'Purchase Options',              '[store_purchase_options]' );

	/* ===== SALES & AFFILIATES ===== */
	$sc( 'Sales & affiliates', 'Affiliate Sales Dashboard',         '[affiliate_sales_dashboard]' );
	$sc( 'Sales & affiliates', 'Affiliate Portal',                  '[gend_cc_affiliate_portal]' );
	$sc( 'Sales & affiliates', 'Affiliate Portal (Full)',           '[gend_cc_affiliate_portal_full]' );
	$sc( 'Sales & affiliates', 'Affiliate Earnings',                '[affiliate_earnings]' );
	$sc( 'Sales & affiliates', 'Referral Team',                     '[referral_team]' );
	$sc( 'Sales & affiliates', 'Referral Earnings Calculator',      '[referral_earnings_calculator]' );
	$sc( 'Sales & affiliates', 'Team Sales Commissions',            '[team_sales_commissions]' );
	$sc( 'Sales & affiliates', 'Referred Sales Commissions',        '[referred_sales_commissions]' );
	$sc( 'Sales & affiliates', 'Member Order Commissions',          '[member_order_commissions]' );
	$sc( 'Sales & affiliates', 'Member Product Commissions',        '[member_product_commissions]' );
	$sc( 'Sales & affiliates', 'Member Smart Contracts',            '[member_smart_contracts]' );
	$sc( 'Sales & affiliates', 'Withdrawal Overview',               '[withdraw_overview]' );
	$sc( 'Sales & affiliates', 'Affiliate Network Offer',           '[gdc_affnet_offer]' );
	$sc( 'Sales & affiliates', 'Affiliate Network Offers List',     '[gdc_affnet_offers]' );
	$sc( 'Sales & affiliates', 'Affiliate Network Welcome',         '[gdc_affnet_welcome]' );
	$sc( 'Sales & affiliates', 'Affiliate Register',                '[gs_affiliate_register]' );
	$sc( 'Sales & affiliates', 'Affiliate Link Generator',          '[affiliate_link]' );

	/* ===== PROJECTS & WORK ===== */
	$sc( 'Projects & work', 'Project Dashboard (Vendor)',           '[psoo_vendor_dashboard]' );
	$sc( 'Projects & work', 'Project Dashboard (Full)',             '[psoo_dashboard]' );
	$sc( 'Projects & work', 'Group Projects',                       '[psoo_pm_group_projects]' );
	$sc( 'Projects & work', 'Project Manager Groups',               '[psoo_project_manager_groups]' );
	$sc( 'Projects & work', 'Proposal Showcase',                    '[psoo_proposal_showcase]' );
	$sc( 'Projects & work', 'Member Task Checkout',                 '[psoo_member_task_checkout]' );
	$sc( 'Projects & work', 'Task Balance Checkout',                '[task_balance_checkout]' );
	$sc( 'Projects & work', 'Job Listings',                         '[em_careers]' );
	$sc( 'Projects & work', 'Application Status',                   '[em_application_status]' );
	$sc( 'Projects & work', 'Bookings',                             '[gend_bookings]' );
	$sc( 'Projects & work', 'My Tickets',                           '[gend_my_tickets]' );
	$sc( 'Projects & work', 'Retainer Page',                        '[gend_retainer_page]' );
	$sc( 'Projects & work', 'Retainer Plans',                       '[gend_retainer_plans]' );
	$sc( 'Projects & work', 'Task Credit Rate',                     '[gend_task_credit_rate]' );
	$sc( 'Projects & work', 'Consultant Calculator',                '[project_consultant_calculator]' );
	$sc( 'Projects & work', 'Group Directory',                      '[psoo_group_directory]' );

	/* ===== WALLET & REWARDS ===== */
	$sc( 'Wallet & rewards', 'Wallet Dashboard',                    '[gend_wallet]' );
	$sc( 'Wallet & rewards', 'Points Wallet Dashboard',             '[psoo_wallet_dashboard]' );
	$sc( 'Wallet & rewards', 'My Balance',                          '[mycred_my_balance]' );
	$sc( 'Wallet & rewards', 'My Balance (Converted)',              '[mycred_my_balance_converted]' );
	$sc( 'Wallet & rewards', 'Total Balance',                       '[mycred_total_balance]' );
	$sc( 'Wallet & rewards', 'Points History',                      '[mycred_history]' );
	$sc( 'Wallet & rewards', 'Balance History Chart',               '[mycred_chart_balance_history]' );
	$sc( 'Wallet & rewards', 'Points Transfer',                     '[mycred_transfer]' );
	$sc( 'Wallet & rewards', 'Send Points',                         '[mycred_send]' );
	$sc( 'Wallet & rewards', 'Give Points',                         '[mycred_give]' );
	$sc( 'Wallet & rewards', 'Leaderboard',                         '[mycred_leaderboard]' );
	$sc( 'Wallet & rewards', 'Leaderboard Position',                '[mycred_leaderboard_position]' );
	$sc( 'Wallet & rewards', 'Point Types',                         '[view_member_point_types]' );
	$sc( 'Wallet & rewards', 'Transferable Points',                 '[transferable_points_list]' );
	$sc( 'Wallet & rewards', 'Withdrawable Points',                 '[withdrawable_point_types]' );
	$sc( 'Wallet & rewards', 'Point Exchange List',                 '[point_exchange_list]' );
	$sc( 'Wallet & rewards', 'Load Coupon',                         '[mycred_load_coupon]' );
	$sc( 'Wallet & rewards', 'My Rank',                             '[mycred_my_rank]' );
	$sc( 'Wallet & rewards', 'My Ranks',                            '[mycred_my_ranks]' );
	$sc( 'Wallet & rewards', 'Rank List',                           '[mycred_list_ranks]' );
	$sc( 'Wallet & rewards', 'Rank Plus',                           '[mycred_rank_plus]' );
	$sc( 'Wallet & rewards', 'My Badges',                           '[mycred_my_badges]' );
	$sc( 'Wallet & rewards', 'Badges',                              '[mycred_badges]' );
	$sc( 'Wallet & rewards', 'Badges List',                         '[mycred_badges_list]' );
	$sc( 'Wallet & rewards', 'Action Hooks List',                   '[action_hooks_list]' );
	$sc( 'Wallet & rewards', 'Referral Stats',                      '[mycred_referral_stats]' );
	$sc( 'Wallet & rewards', 'Circulation Chart',                   '[mycred_chart_circulation]' );
	$sc( 'Wallet & rewards', 'Gain/Loss Chart',                     '[mycred_chart_gain_loss]' );
	$sc( 'Wallet & rewards', 'Top Balances Chart',                  '[mycred_chart_top_balances]' );

	$seen_widgets = array();
	$out = array_values( array_filter( $out, static function ( $item ) use ( &$seen_widgets ) {
		$k = strtolower( $item['g'] . '|' . $item['l'] );
		if ( isset( $seen_widgets[ $k ] ) ) {
			return false;
		}
		$seen_widgets[ $k ] = true;
		return true;
	} ) );
	if ( ! ( is_super_admin() && is_main_site() ) ) {
		$out = array_values( array_filter( $out, static function ( $item ) {
			return 'Membership & plans' !== $item['g'];
		} ) );
	}
	$order = array( 'Content', 'Forms & chat', 'Site', 'Dashboards & data', 'Store', 'Sales & affiliates', 'Projects & work', 'Team & HR', 'Social & community', 'Wallet & rewards', 'Membership & plans' );
	usort(
		$out,
		static function ( $a, $b ) use ( $order ) {
			$x = array_search( $a['g'], $order, true ) - array_search( $b['g'], $order, true );
			return $x ? $x : strcasecmp( $a['l'], $b['l'] );
		}
	);
	/**
	 * The library for this editor (2026-12-01: blocks made for one kind of page only show there).
	 *
	 * @param array $out     Widgets { g, l, h }.
	 * @param array $context postType, postId, template (slug, templates only).
	 */
	return array_values( (array) apply_filters( 'gend_builder_app_widgets', $out, (array) $context ) );
}

// Live widgets on the site: gend-society's live-html renders them inside HTML blocks; without it, the theme does.
add_filter(
	'render_block_core/html',
	static function ( $html ) {
		if ( function_exists( 'gend_society_lh_render_html_block' ) || false === strpos( (string) $html, 'data-gs-live-block' ) ) {
			return $html;
		}
		return gend_builder_fill_live_blocks( $html );
	},
	11
);

/**
 * WordPress generates layout CSS (flex direction, justify, wrap, gap) for blocks at render time under a
 * wp-container-* class. Once a block is plain HTML that CSS no longer exists, so its declarations move
 * onto the element as inline styles and the dead class goes.
 *
 * @param string $html Converted HTML.
 * @return string
 */
function gend_builder_inline_layout( $html ) {
	if ( false === strpos( $html, 'wp-container-' ) || ! class_exists( 'WP_Style_Engine' ) ) {
		return $html;
	}
	$css   = array();
	$store = WP_Style_Engine::get_store( 'block-supports' );
	foreach ( $store->get_all_rules() as $rule ) {
		$sel = trim( $rule->get_selector() );
		if ( preg_match( '/^\.(wp-container-[\w-]+)$/', $sel, $m ) ) {
			$css[ $m[1] ] = ( isset( $css[ $m[1] ] ) ? $css[ $m[1] ] : '' ) . $rule->get_declarations()->get_declarations_string();
		}
	}
	return (string) preg_replace_callback(
		'/<([a-z][\w-]*)(\s[^>]*?\bclass="([^"]*\bwp-container-[\w-]+[^"]*)"[^>]*)>/i',
		static function ( $m ) use ( $css ) {
			$tag   = $m[0];
			$decl  = '';
			$class = preg_replace_callback(
				'/\s*\b(wp-container-[\w-]+)\b/',
				static function ( $c ) use ( $css, &$decl ) {
					if ( isset( $css[ $c[1] ] ) ) {
						$decl .= rtrim( $css[ $c[1] ], '; ' ) . '; ';
					}
					return '';
				},
				$m[3]
			);
			$tag = str_replace( 'class="' . $m[3] . '"', 'class="' . trim( $class ) . '"', $tag );
			if ( '' === $decl ) {
				return $tag;
			}
			if ( preg_match( '/\sstyle="([^"]*)"/', $tag, $s ) ) {
				return str_replace( $s[0], ' style="' . esc_attr( trim( $decl ) . ' ' . $s[1] ) . '"', $tag );
			}
			return preg_replace( '/^<([a-z][\w-]*)/i', '<$1 style="' . esc_attr( trim( $decl ) ) . '"', $tag );
		},
		$html
	);
}

/*
 * "View as" (owner 2026-11-30): the Frontend preview can be drawn as another kind of viewer: signed out, a site role
 * or a member type. Applied in memory to that one canvas request (never saved). Only roles whose capabilities the
 * editor already has are offered, so a preview can never grant more than the editor holds; a member type previews
 * with the site's default role.
 */
if ( ! function_exists( 'gend_builder_viewer_caps_ok' ) ) {
	function gend_builder_viewer_caps_ok( $caps ) {
		foreach ( (array) $caps as $cap => $on ) {
			if ( $on && ! current_user_can( $cap ) ) {
				return false;
			}
		}
		return true;
	}
}

if ( ! function_exists( 'gend_builder_viewers' ) ) {
	/** @return array<int,array{key:string,label:string}> */
	function gend_builder_viewers() {
		$out = array(
			array( 'key' => '', 'label' => __( 'Me', 'gend-society' ) ),
			array( 'key' => 'visitor', 'label' => __( 'Visitor (signed out)', 'gend-society' ) ),
		);
		// The roles a visitor-facing page is usually checked as (the hub carries many internal roles); filterable.
		$wanted = (array) apply_filters( 'gend_builder_viewer_roles', array( 'subscriber', 'customer', 'contributor', 'author', 'editor', 'shop_manager' ) );
		$labels = array();
		foreach ( (array) wp_roles()->roles as $slug => $r ) {
			$rl = translate_user_role( (string) ( $r['name'] ?? $slug ) );
			if ( ! in_array( $slug, $wanted, true ) || isset( $labels[ $rl ] ) ) {
				continue;
			}
			$labels[ $rl ] = true;
			if ( ! gend_builder_viewer_caps_ok( (array) ( $r['capabilities'] ?? array() ) ) ) {
				continue;
			}
			/* translators: %s: role name */
			$out[] = array( 'key' => 'role:' . $slug, 'label' => sprintf( __( 'Signed in: %s', 'gend-society' ), translate_user_role( (string) ( $r['name'] ?? $slug ) ) ) );
		}
		if ( function_exists( 'bp_get_member_types' ) ) {
			foreach ( (array) bp_get_member_types( array(), 'objects' ) as $slug => $t ) {
				$name = is_object( $t ) && ! empty( $t->labels['singular_name'] ) ? (string) $t->labels['singular_name'] : (string) $slug;
				/* translators: %s: member type */
				$out[] = array( 'key' => 'type:' . $slug, 'label' => sprintf( __( 'Member type: %s', 'gend-society' ), $name ) );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'gend_builder_apply_viewer' ) ) {
	function gend_builder_apply_viewer( $key ) {
		$key = sanitize_text_field( (string) $key );
		if ( '' === $key ) {
			return;
		}
		if ( 'visitor' === $key ) {
			wp_set_current_user( 0 );
			return;
		}
		$role_slug = '';
		$mtype     = '';
		if ( 0 === strpos( $key, 'role:' ) ) {
			$role_slug = sanitize_key( substr( $key, 5 ) );
		} elseif ( 0 === strpos( $key, 'type:' ) ) {
			$mtype = sanitize_text_field( substr( $key, 5 ) ); // Member type keys can hold spaces ("Account Managers").
			if ( ! function_exists( 'bp_get_member_type_object' ) || ! bp_get_member_type_object( $mtype ) ) {
				return;
			}
			$role_slug = (string) get_option( 'default_role', 'subscriber' );
		} else {
			return;
		}
		$role = get_role( $role_slug );
		if ( ! $role || ! gend_builder_viewer_caps_ok( (array) $role->capabilities ) ) {
			return;
		}
		$user = wp_get_current_user();
		$uid  = (int) $user->ID;
		if ( $uid <= 0 ) {
			return;
		}
		$caps          = array_filter( (array) $role->capabilities ) + array( $role_slug => true );
		$user->roles   = array( $role_slug );
		$user->caps    = array( $role_slug => true );
		$user->allcaps = $caps;
		add_filter(
			'user_has_cap',
			static function ( $allcaps, $req, $args, $u ) use ( $uid, $caps ) {
				return ( $u instanceof WP_User && (int) $u->ID === $uid ) ? $caps : $allcaps;
			},
			PHP_INT_MAX,
			4
		);
		if ( is_multisite() ) {
			// A network super admin passes every check whatever their caps: not inside this preview.
			$login = (string) $user->user_login;
			add_filter(
				'site_option_site_admins',
				static function ( $admins ) use ( $login ) {
					return array_values( array_diff( (array) $admins, array( $login ) ) );
				}
			);
		}
		if ( '' !== $mtype ) {
			add_filter(
				'bp_get_member_type',
				static function ( $types, $user_id, $single ) use ( $uid, $mtype ) {
					return (int) $user_id === $uid ? ( $single ? $mtype : array( $mtype ) ) : $types;
				},
				PHP_INT_MAX,
				3
			);
		}
	}
}

// Canvas Block Library (2026-12-07): registry, manifest, template settings, saved sections.
if ( file_exists( __DIR__ . '/library.php' ) ) {
	require_once __DIR__ . '/library.php';
}
