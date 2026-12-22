<?php
/**
 * Canvas Block Library, round 3: the public side on gend.me.
 *
 * - Download log (table <base prefix>gsb_download): one row per canvas insert, copy or download. A daily job
 *   refreshes each template's 30-day count (the gallery's Most popular) and deletes rows older than 12 months.
 *   Personal data: it is in the Privacy Policy, the WordPress export and erase tools cover it.
 * - Members-only copy and download: GET gend-builder/v1/library/<family>/<variant>/download?kind=html|prompt|page
 * - Public preview page of a published template: /?gsb_canvas=show&gsb_lib=<family>/<variant>&scheme=dark|light
 * - [gend_template_showcase variant="family/variant"]: live preview with device and light/dark switches, the member
 *   actions (copy HTML, download page, copy prompt, settings preview) and the family's other styles.
 * - [gend_template_gallery family="" sort="popular|new"]: every template that has a published post.
 * - One blog post per template (category Canvas Blocks > <family>), created as a draft and kept in step on each
 *   import while nobody has edited it. Publishing the post also publishes its template (network admins only).
 *
 * Runs on the registry site (gend.me). @package GenD_Society_Theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'GEND_BUILDER_LIB_LOG_DB' ) ) {
	define( 'GEND_BUILDER_LIB_LOG_DB', 1 );
}
if ( ! defined( 'GEND_BUILDER_LIB_POST_GEN' ) ) {
	define( 'GEND_BUILDER_LIB_POST_GEN', 1 );
}

/* --------------------------------------------------------------------------------------------
 * Download log.
 * ------------------------------------------------------------------------------------------ */

/** Log table name (one table for the network; rows say which site the use came from). */
function gend_builder_lib_log_table() {
	global $wpdb;
	return $wpdb->base_prefix . 'gsb_download';
}

/** Creates or upgrades the log table once. */
function gend_builder_lib_log_install() {
	if ( (int) get_site_option( 'gsb_download_db', 0 ) >= GEND_BUILDER_LIB_LOG_DB ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = gend_builder_lib_log_table();
	$c = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$t} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  variant_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(12) NOT NULL DEFAULT '',
  source varchar(12) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  site_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT '1970-01-01 00:00:00',
  PRIMARY KEY  (id),
  KEY variant_time (variant_id,created_at),
  KEY user_id (user_id),
  KEY created_at (created_at)
) {$c};"
	);
	update_site_option( 'gsb_download_db', GEND_BUILDER_LIB_LOG_DB );
}

add_action(
	'gend_builder_library_used',
	static function ( $slug, $source, $variant_id, $kind = 'insert', $site = 0 ) {
		global $wpdb;
		gend_builder_lib_log_install();
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- append-only log.
			gend_builder_lib_log_table(),
			array(
				'variant_id' => (int) $variant_id,
				'kind'       => substr( sanitize_key( $kind ), 0, 12 ),
				'source'     => substr( sanitize_key( $source ), 0, 12 ),
				'user_id'    => (int) get_current_user_id(),
				'site_id'    => (int) $site,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%d', '%d', '%s' )
		);
	},
	10,
	5
);

add_action(
	'init',
	static function () {
		if ( gend_builder_lib_is_registry() && ! wp_next_scheduled( 'gend_builder_lib_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'gend_builder_lib_daily' );
		}
	},
	30
);
add_action( 'gend_builder_lib_daily', 'gend_builder_lib_refresh_popularity' );

/**
 * Refreshes every template's 30-day use count from the log and drops log rows older than 12 months.
 *
 * @return int Templates refreshed.
 */
function gend_builder_lib_refresh_popularity() {
	if ( ! gend_builder_lib_is_registry() ) {
		return 0;
	}
	global $wpdb;
	gend_builder_lib_log_install();
	$t = gend_builder_lib_log_table();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- the log table is ours.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE created_at < %s", gmdate( 'Y-m-d H:i:s', time() - YEAR_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT variant_id, COUNT(*) AS n FROM {$t} WHERE created_at >= %s GROUP BY variant_id", gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ), OBJECT_K ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	// phpcs:enable
	$ids = get_posts(
		array(
			'post_type'      => GEND_BUILDER_LIB_CPT,
			'post_status'    => array( 'publish', 'draft' ),
			'fields'         => 'ids',
			'posts_per_page' => -1,
		)
	);
	foreach ( $ids as $id ) {
		$n = isset( $rows[ $id ] ) ? (int) $rows[ $id ]->n : 0;
		if ( (int) get_post_meta( $id, '_gsb_downloads_30d', true ) !== $n ) {
			update_post_meta( $id, '_gsb_downloads_30d', $n );
		}
	}
	delete_transient( 'gsb_lib_manifest_v1' );
	return count( $ids );
}

// The WordPress personal data export and erase tools cover the log.
add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( $e ) {
		$e['gsb-download'] = array(
			'exporter_friendly_name' => __( 'Canvas Block Library use', 'gend-society' ),
			'callback'               => 'gend_builder_lib_privacy_export',
		);
		return $e;
	}
);
add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $e ) {
		$e['gsb-download'] = array(
			'eraser_friendly_name' => __( 'Canvas Block Library use', 'gend-society' ),
			'callback'             => 'gend_builder_lib_privacy_erase',
		);
		return $e;
	}
);

/**
 * Personal data export: the person's template uses.
 *
 * @param string $email Email.
 * @param int    $page  Page.
 * @return array
 */
function gend_builder_lib_privacy_export( $email, $page = 1 ) {
	$u = get_user_by( 'email', $email );
	if ( ! $u || ! get_site_option( 'gsb_download_db' ) ) {
		return array(
			'data' => array(),
			'done' => true,
		);
	}
	global $wpdb;
	$per  = 200;
	$t    = gend_builder_lib_log_table();
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, variant_id, kind, source, created_at FROM {$t} WHERE user_id = %d ORDER BY id LIMIT %d OFFSET %d", $u->ID, $per, max( 0, ( (int) $page - 1 ) * $per ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$data = array();
	foreach ( $rows as $r ) {
		$slug   = gend_builder_lib_on_registry(
			static function () use ( $r ) {
				$p = get_post( (int) $r->variant_id );
				return $p ? gend_builder_lib_slug_of( $p ) : '#' . (int) $r->variant_id;
			}
		);
		$data[] = array(
			'group_id'    => 'gsb-download',
			'group_label' => __( 'Canvas Block Library use', 'gend-society' ),
			'item_id'     => 'gsb-download-' . (int) $r->id,
			'data'        => array(
				array(
					'name'  => __( 'Template', 'gend-society' ),
					'value' => $slug,
				),
				array(
					'name'  => __( 'Action', 'gend-society' ),
					'value' => $r->kind,
				),
				array(
					'name'  => __( 'Where', 'gend-society' ),
					'value' => $r->source,
				),
				array(
					'name'  => __( 'Time (UTC)', 'gend-society' ),
					'value' => $r->created_at,
				),
			),
		);
	}
	return array(
		'data' => $data,
		'done' => count( $rows ) < $per,
	);
}

/**
 * Personal data erase: the rows stay for the counts, without the person.
 *
 * @param string $email Email.
 * @return array
 */
function gend_builder_lib_privacy_erase( $email ) {
	$u = get_user_by( 'email', $email );
	$n = 0;
	if ( $u && get_site_option( 'gsb_download_db' ) ) {
		global $wpdb;
		$n = (int) $wpdb->update( gend_builder_lib_log_table(), array( 'user_id' => 0 ), array( 'user_id' => $u->ID ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return array(
		'items_removed'  => $n > 0,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}

/* --------------------------------------------------------------------------------------------
 * Words for a template: its post copy, prompt and stand-alone page.
 * ------------------------------------------------------------------------------------------ */

/**
 * Everything the public side needs about one template, read on the registry site.
 *
 * @param string $slug family/variant.
 * @return array|null
 */
function gend_builder_lib_info( $slug ) {
	// Off the registry's network (a standalone web app) there is no template to describe: null, never a WP_Error
	// (its callers read the answer as an array; 2026-12-07 a showcase shortcode on pilot2 fataled on one).
	$info = gend_builder_lib_on_registry(
		static function () use ( $slug ) {
			$p = gend_builder_lib_find( $slug );
			if ( ! $p ) {
				return null;
			}
			$fam  = get_the_terms( $p, GEND_BUILDER_LIB_TAX );
			$fam  = $fam && ! is_wp_error( $fam ) ? $fam[0] : null;
			$copy = json_decode( (string) get_post_meta( $p->ID, '_gsb_copy', true ), true );
			$copy = is_array( $copy ) ? $copy : array();
			$uses = isset( $copy['uses'] ) && is_array( $copy['uses'] ) ? array_values( array_filter( array_map( 'sanitize_text_field', $copy['uses'] ) ) ) : array();
			$post = (int) get_post_meta( $p->ID, '_gsb_post', true );
			return array(
				'id'          => (int) $p->ID,
				'slug'        => $slug,
				'name'        => $p->post_title,
				'status'      => $p->post_status,
				'family'      => $fam ? $fam->slug : 'misc',
				'family_name' => $fam ? $fam->name : 'Templates',
				'blurb'       => $fam ? (string) ( get_term_meta( $fam->term_id, '_gsb_blurb', true ) ?: $fam->description ) : '',
				'about'       => isset( $copy['about'] ) ? sanitize_text_field( $copy['about'] ) : '',
				'uses'        => $uses,
				'seo'         => isset( $copy['seo'] ) ? sanitize_text_field( $copy['seo'] ) : '',
				'share'       => isset( $copy['share'] ) ? esc_url_raw( $copy['share'] ) : '',
				'prompt'      => (string) get_post_meta( $p->ID, '_gsb_prompt', true ),
				'howto'       => (string) get_post_meta( $p->ID, '_gsb_howto', true ),
				'thumb'       => gend_builder_lib_thumb( get_post_meta( $p->ID, '_gsb_thumb', true ) ),
				'post'        => $post,
				'date'        => $p->post_date_gmt,
				'pop'         => (int) get_post_meta( $p->ID, '_gsb_downloads_30d', true ),
				'total'       => (int) get_post_meta( $p->ID, '_gsb_downloads', true ),
			);
		}
	);
	return is_array( $info ) ? $info : null;
}

/**
 * The settings people can change, as [label, choices] rows (text, link and repeating fields are left out).
 *
 * @param array $schema Merged schema.
 * @return array[]
 */
function gend_builder_lib_settings_rows( array $schema ) {
	$rows = array();
	foreach ( isset( $schema['fields'] ) ? (array) $schema['fields'] : array() as $f ) {
		$type = isset( $f['type'] ) ? $f['type'] : '';
		if ( ! isset( $f['label'] ) || in_array( $type, array( 'text', 'textarea', 'link', 'repeater', 'image' ), true ) ) {
			continue;
		}
		$choices = '';
		if ( ! empty( $f['options'] ) ) {
			$labels = array();
			foreach ( (array) $f['options'] as $o ) {
				$labels[] = is_array( $o ) ? (string) ( isset( $o[1] ) ? $o[1] : $o[0] ) : (string) $o;
			}
			$choices = implode( ' · ', $labels );
		} elseif ( 'range' === $type ) {
			$unit    = isset( $f['unit'] ) ? (string) $f['unit'] : '';
			$choices = sprintf( '%s to %s%s', isset( $f['min'] ) ? $f['min'] : 0, isset( $f['max'] ) ? $f['max'] : 100, $unit ? ' ' . $unit : '' );
		} elseif ( 'toggle' === $type ) {
			$choices = __( 'On or off', 'gend-society' );
		}
		$rows[] = array( (string) $f['label'], $choices, isset( $f['group'] ) ? (string) $f['group'] : '' );
	}
	return $rows;
}

/**
 * The parts a template is made of (its text slots and lists), for the prompt.
 *
 * @param array $schema Merged schema.
 * @return string[]
 */
function gend_builder_lib_parts( array $schema ) {
	$out = array();
	foreach ( isset( $schema['fields'] ) ? (array) $schema['fields'] : array() as $f ) {
		$type = isset( $f['type'] ) ? $f['type'] : '';
		if ( ! isset( $f['label'] ) ) {
			continue;
		}
		if ( 'repeater' === $type ) {
			$out[] = sprintf( '%s (%d to %d)', $f['label'], isset( $f['min'] ) ? (int) $f['min'] : 1, isset( $f['max'] ) ? (int) $f['max'] : 12 );
		} elseif ( in_array( $type, array( 'text', 'textarea', 'link', 'image' ), true ) ) {
			$out[] = (string) $f['label'];
		}
	}
	return $out;
}

/**
 * Lower-cases a family name for use mid-sentence, keeping acronyms ("Accordion and FAQ" -> "accordion and FAQ").
 *
 * @param string $s Name.
 * @return string
 */
function gend_builder_lib_lower( $s ) {
	return implode(
		' ',
		array_map(
			static function ( $w ) {
				return preg_match( '/^[A-Z][a-z]/', $w ) ? strtolower( $w ) : $w;
			},
			explode( ' ', (string) $s )
		)
	);
}

/**
 * The prompt members copy: the stored one, or one written from the template's own description and settings.
 *
 * @param array $v    Variant payload.
 * @param array $info gend_builder_lib_info().
 * @return string
 */
function gend_builder_lib_prompt_text( array $v, array $info ) {
	if ( '' !== trim( $info['prompt'] ) ) {
		return trim( $info['prompt'] ) . "\n\n" . $v['html'] . "\n";
	}
	$schema = isset( $v['schema'] ) && is_array( $v['schema'] ) ? $v['schema'] : array();
	$lines  = array();
	$noun    = gend_builder_lib_lower( $info['family_name'] );
	$lines[] = sprintf( 'Build %s %s section for my web app like the "%s" template in the gend.me Canvas Library (%s).', preg_match( '/^[aeiou]/i', $noun ) ? 'an' : 'a', $noun, $info['name'], $info['slug'] );
	$lines[] = '';
	if ( $info['about'] ) {
		$lines[] = 'What it looks like: ' . $info['about'];
	} elseif ( $info['blurb'] ) {
		$lines[] = 'What it is: ' . $info['blurb'];
	}
	if ( $info['uses'] ) {
		$lines[] = 'Good for: ' . implode( '; ', $info['uses'] ) . '.';
	}
	$parts = gend_builder_lib_parts( $schema );
	if ( $parts ) {
		$lines[] = 'Parts: ' . implode( ', ', $parts ) . '.';
	}
	$rows = gend_builder_lib_settings_rows( $schema );
	if ( $rows ) {
		$lines[] = 'Options to offer:';
		foreach ( $rows as $r ) {
			$lines[] = '- ' . $r[0] . ( $r[1] ? ': ' . $r[1] : '' );
		}
	}
	$lines[] = '';
	$lines[] = 'Style rules:';
	$lines[] = '- Take every colour and font from my site\'s theme settings (CSS variables such as --wp--preset--color--base, --wp--preset--color--contrast and --wp--preset--color--brand-primary). No fixed colours.';
	$lines[] = '- Readable on light and dark backgrounds (text contrast at least 4.5:1), a visible keyboard focus, real buttons and links.';
	$lines[] = '- On phones (under 768 px wide) it stacks into one column.';
	$lines[] = '';
	$lines[] = 'Starting HTML (gend.me canvas markup; the gcb- classes come from the Canvas Library styles):';
	$lines[] = $v['html'];
	return implode( "\n", $lines ) . "\n";
}

/**
 * Reads a runtime module's CSS or JS (a URL on this site or a callable) for the stand-alone page.
 *
 * @param mixed $src URL or callable.
 * @return string
 */
function gend_builder_lib_asset_text( $src ) {
	if ( is_callable( $src ) ) {
		return (string) call_user_func( $src );
	}
	$url  = strtok( (string) $src, '?' );
	$base = content_url();
	if ( 0 !== strpos( $url, $base ) ) {
		return '';
	}
	$path = realpath( WP_CONTENT_DIR . substr( $url, strlen( $base ) ) );
	if ( ! $path || 0 !== strpos( $path, realpath( WP_CONTENT_DIR ) ) || ! preg_match( '/\.(css|js)$/', $path ) || ! is_readable( $path ) ) {
		return '';
	}
	return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme or plugin file.
}

/**
 * A stand-alone HTML page with the template, its styles and scripts, in gend.me's colours.
 *
 * @param array $v    Variant payload.
 * @param array $info gend_builder_lib_info().
 * @return string
 */
function gend_builder_lib_page_text( array $v, array $info ) {
	$css = function_exists( 'wp_get_global_stylesheet' ) ? wp_get_global_stylesheet( array( 'variables' ) ) : '';
	$front = get_parent_theme_file_path( 'assets/css/gsb-front.css' );
	$css  .= "\n" . ( is_readable( $front ) ? file_get_contents( $front ) : '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	$js    = '';
	if ( function_exists( 'gend_society_runtime_needed' ) ) {
		$mods = gend_society_runtime_modules();
		foreach ( gend_society_runtime_needed( $v['html'] ) as $id ) {
			if ( ! empty( $mods[ $id ]['css'] ) ) {
				$css .= "\n/* " . $id . " */\n" . gend_builder_lib_asset_text( $mods[ $id ]['css'] );
			}
			if ( ! empty( $mods[ $id ]['js'] ) ) {
				$js .= "\n/* " . $id . " */\n" . gend_builder_lib_asset_text( $mods[ $id ]['js'] );
			}
		}
	}
	$css = str_replace( '</style', '<\/style', $css );
	$js  = str_replace( '</script', '<\/script', $js );
	$title = $info['name'] . ' - ' . $info['family_name'] . ' (gend.me Canvas Library)';
	return '<!DOCTYPE html>' . "\n"
		. '<html lang="en">' . "\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n"
		. '<title>' . esc_html( $title ) . "</title>\n"
		. '<!-- From the gend.me Canvas Library: ' . esc_url( home_url( '/canvas-blocks/' ) ) . ". Colours and fonts come from the CSS variables below: change them to match your site. -->\n"
		. "<style>\n" . $css . "\nbody{margin:0;background:var(--wp--preset--color--base,#0b0e14);color:var(--wp--preset--color--contrast,#fff);font-family:var(--wp--preset--font-family--body,system-ui,sans-serif)}\nmain{max-width:1340px;margin:0 auto;padding:48px 20px}\n</style>\n</head>\n<body>\n<main>\n"
		. $v['html'] . "\n</main>\n"
		. ( $js ? "<script>\n" . $js . "\n</script>\n" : '' )
		. "</body>\n</html>\n";
}

/* --------------------------------------------------------------------------------------------
 * Members-only copy and download.
 * ------------------------------------------------------------------------------------------ */

add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			GEND_BUILDER_LIB_NS,
			'/library/(?P<family>[a-z0-9-]+)/(?P<variant>[a-z0-9-]+)/download',
			array(
				'methods'             => 'GET',
				// gend.me members only: copies and downloads are the reason to join.
				'permission_callback' => static function () {
					return is_user_logged_in() ? true : new WP_Error( 'gsb_lib_members', __( 'Sign in to gend.me to copy templates.', 'gend-society' ), array( 'status' => 401 ) );
				},
				'args'                => array(
					'kind'   => array(
						'type'    => 'string',
						'enum'    => array( 'html', 'prompt', 'page' ),
						'default' => 'html',
					),
					'source' => array(
						'type'    => 'string',
						'enum'    => array( 'post', 'canvas', 'leo' ),
						'default' => 'post',
					),
				),
				'callback'            => 'gend_builder_lib_download_rest',
			)
		);
	}
);

/**
 * GET library/<family>/<variant>/download.
 *
 * @param WP_REST_Request $req Request.
 * @return WP_REST_Response|WP_Error
 */
function gend_builder_lib_download_rest( WP_REST_Request $req ) {
	$uid = get_current_user_id();
	// 60 copies or downloads an hour per member.
	$key = 'gsb_dl_' . $uid;
	$win = get_transient( $key );
	$win = is_array( $win ) && isset( $win['n'], $win['t'] ) ? $win : array(
		'n' => 0,
		't' => time(),
	);
	if ( $win['n'] >= 60 && ! gend_builder_lib_can_manage() ) {
		return new WP_Error( 'gsb_lib_slow', __( 'That is a lot of copies in one hour. Try again a little later.', 'gend-society' ), array( 'status' => 429 ) );
	}
	++$win['n'];
	set_transient( $key, $win, max( 60, HOUR_IN_SECONDS - ( time() - (int) $win['t'] ) ) );

	$slug = $req['family'] . '/' . $req['variant'];
	$v    = gend_builder_lib_variant( $slug );
	if ( is_wp_error( $v ) ) {
		return $v;
	}
	$info = gend_builder_lib_info( $slug );
	if ( ! $info || ( 'publish' !== $info['status'] && ! gend_builder_lib_can_manage() ) ) {
		return new WP_Error( 'gsb_lib_missing', __( 'No such template.', 'gend-society' ), array( 'status' => 404 ) );
	}
	$kind = $req['kind'];
	$base = $info['family'] . '-' . $req['variant'];
	if ( 'prompt' === $kind ) {
		$text = gend_builder_lib_prompt_text( $v, $info );
		$file = $base . '-prompt.txt';
		$mime = 'text/plain';
	} elseif ( 'page' === $kind ) {
		$text = gend_builder_lib_page_text( $v, $info );
		$file = $base . '.html';
		$mime = 'text/html';
	} else {
		$text = $v['html'];
		$file = $base . '-block.html';
		$mime = 'text/html';
	}
	if ( 'publish' === $info['status'] ) {
		gend_builder_lib_bump( $slug, $req['source'], $kind );
	}
	return new WP_REST_Response(
		array(
			'kind'     => $kind,
			'text'     => $text,
			'filename' => $file,
			'mime'     => $mime,
		),
		200,
		array( 'Cache-Control' => 'private, no-store' )
	);
}

/* --------------------------------------------------------------------------------------------
 * Public preview page of a published template.
 * ------------------------------------------------------------------------------------------ */

/** The light web app palette (same as the Canvas Library screenshots). */
function gend_builder_lib_light_css() {
	return '<style id="gsb-lib-light">:root{--wp--preset--color--base:#ffffff;--wp--preset--color--contrast:#0e1116;--wp--preset--color--accent-1:#1d232b;--wp--preset--color--accent-2:#4a5360;--wp--preset--color--accent-4:#5b6470;--wp--preset--color--accent-5:#f3f5f8;--wp--preset--color--accent-6:#e3e7ec;--wp--preset--color--brand-surface:#ffffff;--wp--preset--color--brand-surface-deep:#f3f5f8;--wp--preset--color--brand-on-surface:#0e1116;--wp--preset--color--brand-on-surface-muted:#525b67;--wp--preset--color--brand-primary:#9b07ac;--wp--preset--color--brand-highlight:#b42ad1;--wp--preset--color--brand-secondary:#1f7fa8;--wp--preset--color--accent-3:#b42ad1}body{background:#fff!important;color:#0e1116!important}</style>';
}

add_action(
	'template_redirect',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification -- public, read-only page.
		if ( empty( $_GET['gsb_canvas'] ) || 'show' !== $_GET['gsb_canvas'] ) {
			return;
		}
		$slug   = isset( $_GET['gsb_lib'] ) ? sanitize_text_field( wp_unslash( $_GET['gsb_lib'] ) ) : '';
		$dev    = isset( $_GET['dev'] ) && in_array( $_GET['dev'], array( 'd', 't', 'm' ), true ) ? sanitize_key( $_GET['dev'] ) : 'd';
		$scheme = isset( $_GET['scheme'] ) && 'light' === $_GET['scheme'] ? 'light' : 'dark';
		// phpcs:enable
		$info = gend_builder_lib_info( $slug );
		$ok   = $info && ( 'publish' === $info['status'] || gend_builder_lib_can_manage() );
		$v    = $ok ? gend_builder_lib_variant( $slug ) : null;
		if ( ! $ok || is_wp_error( $v ) ) {
			status_header( 404 );
			nocache_headers();
			exit( 'No such template.' );
		}
		// Tells the showcase how tall the preview is, so the frame fits it.
		// 2026-12-22: inside the frame, vh means the frame's own height, and the frame is sized to the content, so a
		// min-height:100vh hero grew with every report until the 5000px cap (huge empty bands on the full-page
		// galleries). In the frame, vh units are resolved against a fixed 900px design viewport before measuring, and the
		// entrance animations play once on load: they waited for the visitor's scroll and left the lower sections blank.
		$fit = '<script>(function(){if(window.parent===window)return;var V=9,re=/(-?\\d*\\.?\\d+)[sdl]?vh\\b/g;function rp(v){return v.replace(re,function(m,n){return(parseFloat(n)*V)+"px";});}function w(rs){for(var i=0;i<rs.length;i++){var r=rs[i],st=r.style;if(st){for(var j=0;j<st.length;j++){var p=st[j],v=st.getPropertyValue(p);if(v.indexOf("vh")>-1)st.setProperty(p,rp(v),st.getPropertyPriority(p));}}if(r.cssRules)w(r.cssRules);}}function fix(){for(var k=0;k<document.styleSheets.length;k++){try{w(document.styleSheets[k].cssRules);}catch(e){}}var es=document.querySelectorAll("[style*=vh]");for(var m=0;m<es.length;m++)es[m].setAttribute("style",rp(es[m].getAttribute("style")));}addEventListener("DOMContentLoaded",fix);addEventListener("load",function(){fix();var a=document.querySelectorAll("[data-gsb-in]:not(.gsb-is-in)");for(var i=0;i<a.length;i++)a[i].classList.add("gsb-is-in");});})();</script>'
			. '<script>(function(){function s(){var r=document.getElementById("gsb-root");if(!r||!window.parent||window.parent===window)return;window.parent.postMessage({gslShowHeight:Math.ceil(r.getBoundingClientRect().height)},location.origin);}if(window.ResizeObserver){addEventListener("DOMContentLoaded",function(){var r=document.getElementById("gsb-root");if(r)new ResizeObserver(s).observe(r);s();});}addEventListener("load",s);})();</script>';
		$css = '<style id="gsb-show-css">.gsb-lib-stage{min-height:0!important}.gsb-lib-stage>#gsb-root>:only-child:not(section):not(.alignfull){margin:40px auto!important}html,body{min-height:0!important;overflow:hidden}</style>';
		gend_builder_lib_preview_page(
			$v,
			$dev,
			array(
				'head'    => ( 'light' === $scheme ? gend_builder_lib_light_css() : '' ) . $css . $fit,
				'classes' => array( 'gsb-lib-show', 'gsb-scheme-' . $scheme ),
				'cache'   => 'publish' === $info['status'],
			)
		);
		exit;
	},
	-1
);

/** URL of the public preview page. */
function gend_builder_lib_show_url( $slug, $scheme = 'dark' ) {
	return add_query_arg(
		array(
			'gsb_canvas' => 'show',
			'gsb_lib'    => $slug,
			'scheme'     => 'light' === $scheme ? 'light' : 'dark',
		),
		home_url( '/' )
	);
}

/* --------------------------------------------------------------------------------------------
 * Showcase and gallery shortcodes.
 * ------------------------------------------------------------------------------------------ */

/** Loads the showcase and gallery styles and script. */
function gend_builder_lib_show_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	list( $css, $cv ) = gend_builder_asset( 'assets/library/gcb-show.css' );
	list( $js, $jv )  = gend_builder_asset( 'assets/library/gcb-show.js' );
	wp_enqueue_style( 'gcb-show', $css, array(), $cv );
	wp_enqueue_script( 'gcb-show', $js, array(), $jv, array( 'in_footer' => true, 'strategy' => 'defer' ) );
}

// Styles in the head on pages that use the shortcodes (the shortcode call itself would print them in the footer).
add_action(
	'wp',
	static function () {
		if ( is_category() && in_array( 'category-canvas-blocks', apply_filters( 'category_template_hierarchy', array() ), true ) ) {
			add_action( 'wp_enqueue_scripts', 'gend_builder_lib_show_assets' );
			return;
		}
		if ( is_singular() ) {
			$p = get_queried_object();
			if ( $p instanceof WP_Post && ( has_shortcode( $p->post_content, 'gend_template_showcase' ) || has_shortcode( $p->post_content, 'gend_template_gallery' ) ) ) {
				add_action( 'wp_enqueue_scripts', 'gend_builder_lib_show_assets' );
			}
		}
	}
);

/** A small inline SVG icon. */
function gend_builder_lib_icon( $name ) {
	$paths = array(
		'copy'     => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>',
		'download' => '<path d="M12 4v11"/><path d="m7 10 5 5 5-5"/><path d="M5 20h14"/>',
		'prompt'   => '<path d="M4 5h16v11H8l-4 4z"/><path d="M8 9h8M8 12h5"/>',
		'sliders'  => '<path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/>',
		'lock'     => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
		'desktop'  => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
		'tablet'   => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M11 18h2"/>',
		'phone'    => '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 18h2"/>',
		'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
		'prev'     => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
		'eye'      => '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
		'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
		'close'    => '<path d="M6 6l12 12M18 6 6 18"/>',
		'chat'     => '<path d="M4 5h16v11H9l-5 4z"/><path d="M12 8.2l.9 1.9 1.9.9-1.9.9-.9 1.9-.9-1.9-1.9-.9 1.9-.9z"/>',
	);
	return '<svg class="gcb-i" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( isset( $paths[ $name ] ) ? $paths[ $name ] : '' ) . '</svg>';
}

/**
 * Variant ids ("family/variant") whose blog post is published: one query, once per request. Only answerable on the
 * registry blog, where the posts are; elsewhere it returns null and a card is shown when the manifest gives it a post.
 *
 * @return array<string,true>|null
 */
function gend_builder_lib_published_variants() {
	static $set = false;
	if ( false !== $set ) {
		return $set;
	}
	$set = null;
	if ( ! gend_builder_lib_is_registry() ) {
		return $set;
	}
	global $wpdb;
	$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one indexed read, kept for the request.
		"SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		 WHERE pm.meta_key = '_gsb_variant' AND p.post_type = 'post' AND p.post_status = 'publish'"
	);
	$set = array_fill_keys( array_map( 'strval', (array) $rows ), true );
	return $set;
}

/**
 * Templates that have a published post, for the gallery and the "other styles" strip.
 *
 * @param string $family Only this family ('' for all).
 * @return array[] [cards, families by slug].
 */
function gend_builder_lib_public_cards( $family = '' ) {
	$m     = gend_builder_lib_manifest();
	$fams  = array();
	$cards = array();
	if ( is_wp_error( $m ) || ! is_array( $m ) ) {
		return array( array(), array() );
	}
	foreach ( (array) $m['families'] as $f ) {
		$fams[ $f['slug'] ] = $f;
	}
	$live = gend_builder_lib_published_variants();
	foreach ( (array) $m['variants'] as $v ) {
		if ( ( $family && $v['family'] !== $family ) || empty( $v['post'] ) || ( null !== $live && empty( $live[ $v['slug'] ] ) ) ) {
			continue;
		}
		$v['family_name'] = isset( $fams[ $v['family'] ] ) ? $fams[ $v['family'] ]['name'] : $v['family'];
		$cards[]          = $v;
	}
	return array( $cards, $fams );
}

/**
 * The gallery's type tabs, in the order a page is built (whole pages first). Groups not listed follow, by name.
 *
 * @param array $fams  Families by slug.
 * @param array $count Cards per family.
 * @return array[] slug => [name, count, families[]].
 */
function gend_builder_lib_gallery_groups( array $fams, array $count ) {
	$order  = array( 'Pages', 'Page openers', 'Content', 'Proof', 'Conversion', 'Media', 'Data', 'Store', 'Accounts', 'Structure', 'Controls', 'Feedback' );
	$groups = array();
	uasort(
		$fams,
		static function ( $a, $b ) {
			return ( (int) $a['order'] <=> (int) $b['order'] ) ?: strcmp( $a['name'], $b['name'] );
		}
	);
	foreach ( $fams as $slug => $f ) {
		if ( empty( $count[ $slug ] ) ) {
			continue;
		}
		$name = '' !== (string) $f['group'] ? (string) $f['group'] : __( 'More', 'gend-society' );
		$key  = sanitize_title( $name );
		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = array(
				'name'     => $name,
				'count'    => 0,
				'families' => array(),
			);
		}
		$groups[ $key ]['count']     += $count[ $slug ];
		$groups[ $key ]['families'][] = $slug;
	}
	uasort(
		$groups,
		static function ( $a, $b ) use ( $order ) {
			$ia = array_search( $a['name'], $order, true );
			$ib = array_search( $b['name'], $order, true );
			$ia = false === $ia ? 99 : $ia;
			$ib = false === $ib ? 99 : $ib;
			return ( $ia <=> $ib ) ?: strcmp( $a['name'], $b['name'] );
		}
	);
	return $groups;
}

/**
 * Links to each family's archive (/society/category/canvas-blocks/canvas-<family>/), from one term read.
 *
 * @return array<string,string> family slug => URL.
 */
function gend_builder_lib_family_links() {
	static $links = null;
	if ( null !== $links ) {
		return $links;
	}
	$links  = array();
	$parent = get_term_by( 'slug', 'canvas-blocks', 'category' );
	if ( ! $parent ) {
		return $links;
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'category',
			'parent'     => (int) $parent->term_id,
			'hide_empty' => true,
		)
	);
	foreach ( is_wp_error( $terms ) ? array() : $terms as $t ) {
		if ( 0 === strpos( $t->slug, 'canvas-' ) ) {
			$u = get_term_link( $t );
			if ( ! is_wp_error( $u ) ) {
				$links[ substr( $t->slug, 7 ) ] = $u;
			}
		}
	}
	return $links;
}

/**
 * One gallery card. The name is the link to the block's page (it covers the card); Quick look opens the live preview.
 *
 * @param array $v    Card (a manifest variant plus family_name).
 * @param array $opts eager: load the picture at once (the first row); peek: show the Quick look button.
 * @return string
 */
function gend_builder_lib_card_html( array $v, array $opts = array() ) {
	$opts  = wp_parse_args(
		$opts,
		array(
			'eager' => false,
			'peek'  => false,
		)
	);
	$t     = is_array( $v['thumb'] ) ? $v['thumb'] : array();
	$dark  = isset( $t['url'] ) ? $t['url'] : '';
	$light = isset( $t['light'] ) ? $t['light'] : $dark;
	$img   = $dark ? '<img src="' . esc_url( $dark ) . '" data-dark="' . esc_url( $dark ) . '" data-light="' . esc_url( $light ) . '" alt=""' . ( $opts['eager'] ? '' : ' loading="lazy"' ) . ' decoding="async" width="480" height="300">' : '<span class="gcb-card-blank"></span>';
	$badge = 'page' === ( isset( $v['role'] ) ? $v['role'] : '' ) ? '<span class="gcb-card-tag">' . esc_html__( 'Full page', 'gend-society' ) . '</span>' : '';
	$uses  = (int) $v['pop'] > 0 ? '<span class="gcb-card-pop">' . esc_html( sprintf( _n( '%s use this month', '%s uses this month', (int) $v['pop'], 'gend-society' ), number_format_i18n( (int) $v['pop'] ) ) ) . '</span>' : '';
	$peek  = $opts['peek'] ? '<button type="button" class="gcb-card-peek" data-peek="' . esc_attr( $v['slug'] ) . '">' . gend_builder_lib_icon( 'eye' ) . '<span>' . esc_html__( 'Quick look', 'gend-society' ) . '<span class="screen-reader-text">: ' . esc_html( $v['name'] ) . '</span></span></button>' : '';
	return '<article class="gcb-card" data-slug="' . esc_attr( $v['slug'] ) . '">'
		. '<span class="gcb-card-shot">' . $img . $badge . '</span>'
		. '<span class="gcb-card-meta"><a class="gcb-card-name" href="' . esc_url( $v['post'] ) . '">' . esc_html( $v['name'] ) . '</a><span class="gcb-card-fam">' . esc_html( $v['family_name'] ) . '</span>' . $uses . '</span>'
		. $peek . '</article>';
}

add_shortcode( 'gend_template_gallery', 'gend_builder_lib_gallery_shortcode' );

/**
 * [gend_template_gallery family="" sort="popular|new|name"]: every published block, filtered by type tabs, family
 * chips and search, with a Quick look preview. The first cards are in the page; the rest come from the JSON beside them.
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_builder_lib_gallery_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'family' => '',
			'sort'   => 'popular',
		),
		$atts,
		'gend_template_gallery'
	);
	gend_builder_lib_show_assets();
	list( $cards, $fams ) = gend_builder_lib_public_cards();
	if ( ! $cards ) {
		return '';
	}
	$sort = in_array( $atts['sort'], array( 'new', 'name' ), true ) ? $atts['sort'] : 'popular';
	usort(
		$cards,
		static function ( $a, $b ) use ( $sort ) {
			if ( 'name' === $sort ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
			return 'new' === $sort ? strcmp( $b['date'], $a['date'] ) : ( ( $b['pop'] <=> $a['pop'] ) ?: strcmp( $b['date'], $a['date'] ) );
		}
	);
	$count = array();
	foreach ( $cards as $c ) {
		$count[ $c['family'] ] = isset( $count[ $c['family'] ] ) ? $count[ $c['family'] ] + 1 : 1;
	}
	$groups  = gend_builder_lib_gallery_groups( $fams, $count );
	$links   = gend_builder_lib_family_links();
	$gallery = get_page_by_path( 'canvas-blocks' );
	$gal_url = $gallery && 'publish' === $gallery->post_status ? get_permalink( $gallery ) : home_url( '/canvas-blocks/' );
	$family  = sanitize_title( $atts['family'] );
	$family  = isset( $count[ $family ] ) ? $family : '';
	$group   = '';
	foreach ( $groups as $gk => $g ) {
		if ( $family && in_array( $family, $g['families'], true ) ) {
			$group = $gk;
		}
	}
	$shown = array_values(
		array_filter(
			$cards,
			static function ( $c ) use ( $family ) {
				return ! $family || $c['family'] === $family;
			}
		)
	);
	$batch = 36;

	// Compact data for the script: paths relative to the uploads folder and the site, so 360 cards stay small.
	$up    = wp_get_upload_dir();
	$tbase = trailingslashit( set_url_scheme( $up['baseurl'] ) ) . 'gsb-library/';
	$home  = untrailingslashit( home_url() );
	$short = static function ( $u, $base ) {
		$u = (string) $u;
		return 0 === strpos( $u, $base ) ? substr( $u, strlen( $base ) ) : $u;
	};
	$rows  = array();
	foreach ( $cards as $c ) {
		$t      = is_array( $c['thumb'] ) ? $c['thumb'] : array();
		$rows[] = array(
			's' => $c['slug'],
			'n' => $c['name'],
			'f' => $c['family'],
			'k' => implode( ' ', array_map( 'strval', (array) $c['tags'] ) ),
			'p' => $short( $c['post'], $home ),
			'd' => isset( $t['url'] ) ? $short( $t['url'], $tbase ) : '',
			'l' => isset( $t['light'] ) ? $short( $t['light'], $tbase ) : '',
			'u' => (int) $c['pop'],
			't' => (string) $c['date'],
			'r' => 'page' === $c['role'] ? 1 : 0,
		);
	}
	$fam_rows = array();
	foreach ( $groups as $gk => $g ) {
		foreach ( $g['families'] as $fs ) {
			$fam_rows[ $fs ] = array(
				'n' => $fams[ $fs ]['name'],
				'g' => $gk,
			);
		}
	}
	$data = array(
		'thumbs'  => $tbase,
		'show'    => home_url( '/' ),
		'batch'   => $batch,
		'groups'  => array_map(
			static function ( $g ) {
				return $g['name'];
			},
			$groups
		),
		'fams'    => $fam_rows,
		'cards'   => $rows,
		'gallery' => $gal_url,
	);
	$chip = static function ( $slug, $label, $n, $href, $on, $hide ) {
		return '<a class="gcb-chip" href="' . esc_url( $href ) . '" data-fam="' . esc_attr( $slug ) . '"' . ( $on ? ' aria-current="true"' : '' ) . ( $hide ? ' hidden' : '' ) . '>' . esc_html( $label ) . ' <span>' . (int) $n . '</span></a>';
	};
	ob_start();
	?>
<div class="gcb-gal" data-family="<?php echo esc_attr( $family ); ?>" data-sort="<?php echo esc_attr( $sort ); ?>">
	<div class="gcb-types" role="group" aria-label="<?php esc_attr_e( 'Block types', 'gend-society' ); ?>">
		<button type="button" class="gcb-type" data-group="" aria-pressed="<?php echo $group ? 'false' : 'true'; ?>"><?php esc_html_e( 'All blocks', 'gend-society' ); ?> <span><?php echo (int) count( $cards ); ?></span></button>
		<?php foreach ( $groups as $gk => $g ) : ?>
		<button type="button" class="gcb-type" data-group="<?php echo esc_attr( $gk ); ?>" aria-pressed="<?php echo $gk === $group ? 'true' : 'false'; ?>"><?php echo esc_html( $g['name'] ); ?> <span><?php echo (int) $g['count']; ?></span></button>
		<?php endforeach; ?>
	</div>
	<div class="gcb-chips" role="group" aria-label="<?php esc_attr_e( 'Block families', 'gend-society' ); ?>"<?php echo $group ? '' : ' hidden'; ?>>
		<?php
		foreach ( $groups as $gk => $g ) {
			echo $chip( '', __( 'All', 'gend-society' ), $g['count'], $gal_url, $gk === $group && ! $family, $gk !== $group ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- escaped in $chip.
			foreach ( $g['families'] as $fs ) {
				$href = isset( $links[ $fs ] ) ? $links[ $fs ] : add_query_arg( 'family', $fs, $gal_url );
				echo $chip( $fs, $fams[ $fs ]['name'], $count[ $fs ], $href, $fs === $family, $gk !== $group ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- escaped in $chip.
			}
		}
		?>
	</div>
	<div class="gcb-gal-bar">
		<label class="gcb-search"><span class="screen-reader-text"><?php esc_html_e( 'Search blocks', 'gend-society' ); ?></span><?php echo gend_builder_lib_icon( 'search' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><input type="search" placeholder="<?php esc_attr_e( 'Search blocks, like pricing or dark hero', 'gend-society' ); ?>" autocomplete="off" enterkeyhint="search"></label>
		<p class="gcb-gal-count" role="status" aria-live="polite"><?php echo esc_html( sprintf( _n( '%s block', '%s blocks', count( $shown ), 'gend-society' ), number_format_i18n( count( $shown ) ) ) ); ?></p>
		<div class="gcb-seg" role="group" aria-label="<?php esc_attr_e( 'Sort', 'gend-society' ); ?>">
			<button type="button" data-sort="popular" aria-pressed="<?php echo 'popular' === $sort ? 'true' : 'false'; ?>"><?php esc_html_e( 'Popular', 'gend-society' ); ?></button>
			<button type="button" data-sort="new" aria-pressed="<?php echo 'new' === $sort ? 'true' : 'false'; ?>"><?php esc_html_e( 'Newest', 'gend-society' ); ?></button>
			<button type="button" data-sort="name" aria-pressed="<?php echo 'name' === $sort ? 'true' : 'false'; ?>"><?php esc_html_e( 'A to Z', 'gend-society' ); ?></button>
		</div>
		<div class="gcb-seg" role="group" aria-label="<?php esc_attr_e( 'Preview colours', 'gend-society' ); ?>">
			<button type="button" data-scheme="dark" aria-pressed="true"><?php esc_html_e( 'Dark', 'gend-society' ); ?></button>
			<button type="button" data-scheme="light" aria-pressed="false"><?php esc_html_e( 'Light', 'gend-society' ); ?></button>
		</div>
	</div>
	<div class="gcb-grid">
		<?php
		foreach ( array_slice( $shown, 0, $batch ) as $i => $c ) {
			echo gend_builder_lib_card_html( $c, array( 'eager' => $i < 4, 'peek' => true ) ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- escaped in gend_builder_lib_card_html().
		}
		?>
	</div>
	<p class="gcb-gal-empty" hidden><?php esc_html_e( 'No blocks match. Try another word, or pick All blocks.', 'gend-society' ); ?></p>
	<div class="gcb-gal-more"<?php echo count( $shown ) > $batch ? '' : ' hidden'; ?>><button type="button" class="gcb-act"><?php esc_html_e( 'Show more blocks', 'gend-society' ); ?></button></div>
	<script type="application/json" class="gcb-gal-data"><?php echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
	<dialog class="gcb-peek" closedby="any" aria-labelledby="gcb-peek-title">
		<div class="gcb-peek-head">
			<div class="gcb-peek-name">
				<p class="gcb-peek-fam"></p>
				<h2 id="gcb-peek-title"></h2>
			</div>
			<div class="gcb-peek-tools">
				<div class="gcb-seg" role="group" aria-label="<?php esc_attr_e( 'Screen size', 'gend-society' ); ?>">
					<button type="button" data-dev="d" aria-pressed="true" title="<?php esc_attr_e( 'Desktop', 'gend-society' ); ?>"><?php echo gend_builder_lib_icon( 'desktop' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><span class="screen-reader-text"><?php esc_html_e( 'Desktop', 'gend-society' ); ?></span></button>
					<button type="button" data-dev="t" aria-pressed="false" title="<?php esc_attr_e( 'Tablet', 'gend-society' ); ?>"><?php echo gend_builder_lib_icon( 'tablet' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><span class="screen-reader-text"><?php esc_html_e( 'Tablet', 'gend-society' ); ?></span></button>
					<button type="button" data-dev="m" aria-pressed="false" title="<?php esc_attr_e( 'Phone', 'gend-society' ); ?>"><?php echo gend_builder_lib_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><span class="screen-reader-text"><?php esc_html_e( 'Phone', 'gend-society' ); ?></span></button>
				</div>
				<div class="gcb-seg" role="group" aria-label="<?php esc_attr_e( 'Preview colours', 'gend-society' ); ?>">
					<button type="button" data-pscheme="dark" aria-pressed="true"><?php esc_html_e( 'Dark', 'gend-society' ); ?></button>
					<button type="button" data-pscheme="light" aria-pressed="false"><?php esc_html_e( 'Light', 'gend-society' ); ?></button>
				</div>
				<div class="gcb-peek-step">
					<button type="button" class="gcb-icon-btn" data-step="-1" title="<?php esc_attr_e( 'Previous block', 'gend-society' ); ?>"><?php echo gend_builder_lib_icon( 'prev' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><span class="screen-reader-text"><?php esc_html_e( 'Previous block', 'gend-society' ); ?></span></button>
					<span class="gcb-peek-pos" aria-live="polite"></span>
					<button type="button" class="gcb-icon-btn" data-step="1" title="<?php esc_attr_e( 'Next block', 'gend-society' ); ?>"><?php echo gend_builder_lib_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><span class="screen-reader-text"><?php esc_html_e( 'Next block', 'gend-society' ); ?></span></button>
				</div>
				<a class="gcb-act gcb-peek-open" href="#"><?php esc_html_e( 'Open block page', 'gend-society' ); ?></a>
				<button type="button" class="gcb-icon-btn gcb-peek-x" autofocus title="<?php esc_attr_e( 'Close', 'gend-society' ); ?>"><?php echo gend_builder_lib_icon( 'close' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><span class="screen-reader-text"><?php esc_html_e( 'Close preview', 'gend-society' ); ?></span></button>
			</div>
		</div>
		<div class="gcb-peek-stage"><div class="gcb-show-frame" data-dev="d"><iframe title=""></iframe></div></div>
	</dialog>
</div>
	<?php
	return (string) ob_get_clean();
}

add_shortcode( 'gend_template_archive', 'gend_builder_lib_archive_shortcode' );

/**
 * [gend_template_archive]: the Canvas Blocks category archives (templates/category-canvas-blocks.html). A family's
 * archive opens the gallery on that family; the parent category opens it on everything.
 *
 * @return string
 */
function gend_builder_lib_archive_shortcode() {
	$term = get_queried_object();
	if ( ! ( $term instanceof WP_Term ) || 'category' !== $term->taxonomy ) {
		return '';
	}
	$family  = 0 === strpos( $term->slug, 'canvas-' ) && 'canvas-blocks' !== $term->slug ? substr( $term->slug, 7 ) : '';
	$gallery = get_page_by_path( 'canvas-blocks' );
	$gal_url = $gallery && 'publish' === $gallery->post_status ? get_permalink( $gallery ) : '';
	$title   = $family ? sprintf( /* translators: %s: family name */ __( '%s blocks', 'gend-society' ), $term->name ) : __( 'Canvas Blocks', 'gend-society' );
	$lede    = '' !== trim( $term->description ) ? $term->description : __( 'Ready-made blocks for your web app. Each one follows your site\'s colours and fonts and works on phones.', 'gend-society' );
	$out     = '<div class="wp-block-group gcb-post gcb-archive">';
	if ( $family ) {
		$out .= '<p class="gcb-post-crumb">' . ( $gal_url ? '<a href="' . esc_url( $gal_url ) . '">' . esc_html__( 'Canvas Blocks', 'gend-society' ) . '</a>' : esc_html__( 'Canvas Blocks', 'gend-society' ) ) . ' / ' . esc_html( $term->name ) . '</p>';
	}
	$out .= '<h1 class="wp-block-heading">' . esc_html( $title ) . '</h1>';
	$out .= '<p class="gcb-post-lede">' . esc_html( wp_strip_all_tags( $lede ) ) . ' ' . esc_html__( 'Use Quick look to see any block live, in light and dark, on desktop and phone.', 'gend-society' ) . '</p>';
	$out .= gend_builder_lib_gallery_shortcode( array( 'family' => $family ) );
	// An introduction below the gallery (term meta gcb_family_intro, HTML paragraphs): what the family is for and
	// how to choose between its blocks, so each archive is a real landing page for searches like "pricing table templates".
	$intro = (string) get_term_meta( $term->term_id, 'gcb_family_intro', true );
	if ( '' !== trim( $intro ) ) {
		$tb    = get_page_by_path( 'theme-builder' );
		$tb    = $tb && 'publish' === $tb->post_status ? get_permalink( $tb ) : '';
		$out  .= '<section class="gcb-post-body gcb-archive-about">';
		$out  .= '<h2>' . esc_html( $family ? sprintf( /* translators: %s: family name */ __( 'About %s blocks', 'gend-society' ), $term->name ) : __( 'About the Canvas Block Library', 'gend-society' ) ) . '</h2>';
		$out  .= wp_kses_post( $intro );
		if ( $tb ) {
			$out .= '<p>' . sprintf(
				/* translators: %s: Theme Builder link */
				esc_html__( 'Build pages with these blocks in the %s: set your colours, fonts and logo once and every block wears your brand. Start with a 7-day free trial, no card required.', 'gend-society' ),
				'<a href="' . esc_url( $tb ) . '">' . esc_html__( 'Theme Builder', 'gend-society' ) . '</a>'
			) . '</p>';
		}
		$out .= '</section>';
	}
	return $out . '</div>';
}

// The Canvas Blocks category and its family categories use the gallery template, ahead of the site's category template.
add_filter(
	'category_template_hierarchy',
	static function ( $templates ) {
		$term = get_queried_object();
		if ( ! ( $term instanceof WP_Term ) || ! gend_builder_lib_is_registry() ) {
			return $templates;
		}
		$parent = get_term_by( 'slug', 'canvas-blocks', 'category' );
		if ( $parent && ( (int) $term->term_id === (int) $parent->term_id || (int) $term->parent === (int) $parent->term_id ) ) {
			array_unshift( $templates, 'category-canvas-blocks' );
		}
		return $templates;
	}
);

add_shortcode( 'gend_template_showcase', 'gend_builder_lib_showcase_shortcode' );

/**
 * [gend_template_showcase variant="family/variant"].
 *
 * @param array $atts Attributes.
 * @return string
 */
function gend_builder_lib_showcase_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'variant' => '' ), $atts, 'gend_template_showcase' );
	$slug = sanitize_text_field( $atts['variant'] );
	$info = gend_builder_lib_info( $slug );
	if ( ! $info || ( 'publish' !== $info['status'] && ! gend_builder_lib_can_manage() ) ) {
		return '';
	}
	gend_builder_lib_show_assets();
	$member = is_user_logged_in();
	list( $others ) = gend_builder_lib_public_cards( $info['family'] );
	$others         = array_values(
		array_filter(
			$others,
			static function ( $c ) use ( $slug ) {
				return $c['slug'] !== $slug;
			}
		)
	);
	$gallery = get_page_by_path( 'canvas-blocks' );
	$gal_url = $gallery && 'publish' === $gallery->post_status ? get_permalink( $gallery ) : '';
	$cfg     = array(
		'slug'     => $slug,
		'name'     => $info['name'],
		'preview'  => gend_builder_lib_show_url( $slug ),
		'variant'  => rest_url( GEND_BUILDER_LIB_NS . '/library/' . $slug ),
		'download' => rest_url( GEND_BUILDER_LIB_NS . '/library/' . $slug . '/download' ),
		'member'   => $member,
		'register' => home_url( '/register/' ),
	);
	$actions = array(
		array( 'html', 'copy', __( 'Copy HTML', 'gend-society' ) ),
		array( 'page', 'download', __( 'Download page', 'gend-society' ) ),
		array( 'prompt', 'prompt', __( 'Copy prompt', 'gend-society' ) ),
		array( 'settings', 'sliders', __( 'Settings preview', 'gend-society' ) ),
	);
	// Round 7: members can ask Leo about the block. The button shows once the chat is on the page (gcb-show.js).
	if ( $member ) {
		$actions[] = array( 'leo', 'chat', __( 'Ask Leo', 'gend-society' ) );
	}
	ob_start();
	?>
<div class="gcb-show" data-gcb-show="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>"<?php echo $member ? ' data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '"' : ''; ?>>
	<div class="gcb-show-bar">
		<div class="gcb-seg" role="group" aria-label="<?php esc_attr_e( 'Screen size', 'gend-society' ); ?>">
			<button type="button" data-dev="d" aria-pressed="true" title="<?php esc_attr_e( 'Desktop', 'gend-society' ); ?>"><?php echo gend_builder_lib_icon( 'desktop' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><span><?php esc_html_e( 'Desktop', 'gend-society' ); ?></span></button>
			<button type="button" data-dev="t" aria-pressed="false" title="<?php esc_attr_e( 'Tablet', 'gend-society' ); ?>"><?php echo gend_builder_lib_icon( 'tablet' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><span><?php esc_html_e( 'Tablet', 'gend-society' ); ?></span></button>
			<button type="button" data-dev="m" aria-pressed="false" title="<?php esc_attr_e( 'Phone', 'gend-society' ); ?>"><?php echo gend_builder_lib_icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><span><?php esc_html_e( 'Phone', 'gend-society' ); ?></span></button>
		</div>
		<div class="gcb-seg" role="group" aria-label="<?php esc_attr_e( 'Preview colours', 'gend-society' ); ?>">
			<button type="button" data-scheme="dark" aria-pressed="true"><?php esc_html_e( 'Dark', 'gend-society' ); ?></button>
			<button type="button" data-scheme="light" aria-pressed="false"><?php esc_html_e( 'Light', 'gend-society' ); ?></button>
		</div>
	</div>
	<div class="gcb-show-stage"><div class="gcb-show-frame" data-dev="d"><iframe src="<?php echo esc_url( gend_builder_lib_show_url( $slug ) ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %s: template name */ __( 'Live preview: %s', 'gend-society' ), $info['name'] ) ); ?>" loading="lazy"></iframe></div></div>
	<div class="gcb-show-actions<?php echo $member ? '' : ' is-locked'; ?>">
		<?php foreach ( $actions as $a ) : ?>
		<button type="button" class="gcb-act" data-act="<?php echo esc_attr( $a[0] ); ?>"<?php echo 'settings' === $a[0] ? ' aria-expanded="false"' : ''; ?><?php echo 'leo' === $a[0] ? ' hidden' : ''; ?>><?php echo gend_builder_lib_icon( $member ? $a[1] : 'lock' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?><span><?php echo esc_html( $a[2] ); ?></span></button>
		<?php endforeach; ?>
		<span class="gcb-show-status" role="status" aria-live="polite"></span>
	</div>
	<?php if ( ! $member ) : ?>
	<p class="gcb-show-gate"><?php esc_html_e( 'Free gend.me members get the HTML, the prompt and the live settings for every block.', 'gend-society' ); ?> <button type="button" class="gcb-link" data-auth="register"><?php esc_html_e( 'Join free', 'gend-society' ); ?></button> <span aria-hidden="true">&middot;</span> <button type="button" class="gcb-link" data-auth="login"><?php esc_html_e( 'Sign in', 'gend-society' ); ?></button></p>
	<?php endif; ?>
	<div class="gcb-show-settings" hidden></div>
	<?php if ( $others ) : ?>
	<div class="gcb-show-more">
		<h3><?php echo esc_html( sprintf( /* translators: %s: family name */ __( 'Other %s styles', 'gend-society' ), gend_builder_lib_lower( $info['family_name'] ) ) ); ?></h3>
		<div class="gcb-grid gcb-grid-sm"><?php foreach ( array_slice( $others, 0, 8 ) as $c ) { echo gend_builder_lib_card_html( $c ); } // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?></div>
		<?php if ( $gal_url ) : ?>
		<a class="gcb-more-link" href="<?php echo esc_url( add_query_arg( 'family', $info['family'], $gal_url ) ); ?>"><?php esc_html_e( 'See every block in the gallery', 'gend-society' ); ?> <?php echo gend_builder_lib_icon( 'arrow' ); // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped ?></a>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</div>
	<?php
	return (string) ob_get_clean();
}

/* --------------------------------------------------------------------------------------------
 * One blog post per template.
 * ------------------------------------------------------------------------------------------ */

/**
 * The Canvas Blocks category and the family's child category (created when missing).
 *
 * @param array $info gend_builder_lib_info().
 * @return int[]
 */
function gend_builder_lib_post_cats( array $info ) {
	$parent = get_term_by( 'slug', 'canvas-blocks', 'category' );
	if ( ! $parent ) {
		$r      = wp_insert_term( 'Canvas Blocks', 'category', array( 'slug' => 'canvas-blocks', 'description' => 'Templates for the gend.me canvas editor, one post per block.' ) );
		$parent = is_wp_error( $r ) ? null : get_term( $r['term_id'], 'category' );
	}
	if ( ! $parent ) {
		return array();
	}
	$cslug = 'canvas-' . $info['family'];
	$child = get_term_by( 'slug', $cslug, 'category' );
	if ( ! $child ) {
		$r     = wp_insert_term( $info['family_name'], 'category', array( 'slug' => $cslug, 'parent' => (int) $parent->term_id, 'description' => $info['blurb'] ) );
		$child = is_wp_error( $r ) ? null : get_term( $r['term_id'], 'category' );
	}
	return array_values( array_filter( array( (int) $parent->term_id, $child ? (int) $child->term_id : 0 ) ) );
}

/**
 * The FAQ on every template post.
 *
 * @param array $info gend_builder_lib_info().
 * @return array[] [question, answer].
 */
function gend_builder_lib_post_faq( array $info ) {
	return array(
		array( __( 'Is it free?', 'gend-society' ), __( 'Yes. Every gend.me member can copy the HTML and the prompt, and everyone who builds a web app on gend.me gets the whole Canvas Library in the canvas editor.', 'gend-society' ) ),
		array( __( 'Will it match my brand?', 'gend-society' ), __( 'Yes. It takes its colours and fonts from your web app\'s style settings, so it fits light and dark sites without edits. Try the Light and Dark switch above.', 'gend-society' ) ),
		array( __( 'Does it work on phones?', 'gend-society' ), __( 'Yes. Every template is checked at desktop, tablet and phone widths. Use the screen size switch above to see each one.', 'gend-society' ) ),
		array( __( 'Can I use it outside gend.me?', 'gend-society' ), __( 'Members can download it as a stand-alone HTML page with its styles, or copy a prompt that describes it for another AI builder.', 'gend-society' ) ),
	);
}

/**
 * The post title for a template.
 *
 * @param array $info gend_builder_lib_info().
 * @return string
 */
function gend_builder_lib_post_title( array $info ) {
	/* translators: 1: template name, 2: family name */
	return sprintf( __( '%1$s: %2$s block for your web app', 'gend-society' ), $info['name'], $info['family_name'] );
}

/**
 * The post slug: name + family + "block", without saying the family twice ("accordion-beside-a-picture-block").
 *
 * @param array $info gend_builder_lib_info().
 * @return string
 */
function gend_builder_lib_post_slug( array $info ) {
	$name = sanitize_title( $info['name'] );
	return false !== strpos( '-' . $name . '-', '-' . $info['family'] . '-' ) ? $name . '-block' : $name . '-' . $info['family'] . '-block';
}

/**
 * The generated post body (blocks).
 *
 * @param array $info gend_builder_lib_info().
 * @param array $v    Variant payload.
 * @return string
 */
function gend_builder_lib_post_content( array $info, array $v ) {
	$p  = static function ( $html ) {
		return "<!-- wp:paragraph -->\n<p>" . $html . "</p>\n<!-- /wp:paragraph -->\n\n";
	};
	$h2 = static function ( $text ) {
		return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html( $text ) . "</h2>\n<!-- /wp:heading -->\n\n";
	};
	// The site's post template prints no title and no padding (builder pages bring their own), so the post carries both.
	$gal  = home_url( '/canvas-blocks/' );
	$out  = gend_builder_lib_post_open();
	$out .= "<!-- wp:paragraph {\"className\":\"gcb-post-crumb\"} -->\n<p class=\"gcb-post-crumb\"><a href=\"" . esc_url( $gal ) . '">' . esc_html__( 'Canvas Blocks', 'gend-society' ) . '</a> / <a href="' . esc_url( add_query_arg( 'family', $info['family'], $gal ) ) . '">' . esc_html( $info['family_name'] ) . "</a></p>\n<!-- /wp:paragraph -->\n\n";
	$out .= "<!-- wp:heading {\"level\":1} -->\n<h1 class=\"wp-block-heading\">" . esc_html( gend_builder_lib_post_title( $info ) ) . "</h1>\n<!-- /wp:heading -->\n\n";
	$out .= "<!-- wp:paragraph {\"className\":\"gcb-post-lede\"} -->\n<p class=\"gcb-post-lede\">" . esc_html( $info['about'] ? $info['about'] : $info['blurb'] ) . "</p>\n<!-- /wp:paragraph -->\n\n";
	$out .= "<!-- wp:shortcode -->\n[gend_template_showcase variant=\"" . esc_attr( $info['slug'] ) . "\"]\n<!-- /wp:shortcode -->\n\n";
	$out .= "<!-- wp:group {\"className\":\"gcb-post-body\"} -->\n<div class=\"wp-block-group gcb-post-body\">";
	if ( $info['uses'] ) {
		$out .= $h2( __( 'Where it fits', 'gend-society' ) );
		$out .= "<!-- wp:list -->\n<ul class=\"wp-block-list\">";
		foreach ( $info['uses'] as $u ) {
			$out .= "<!-- wp:list-item -->\n<li>" . esc_html( $u ) . "</li>\n<!-- /wp:list-item -->";
		}
		$out .= "</ul>\n<!-- /wp:list -->\n\n";
	}
	$out  .= $h2( __( 'Add it to your web app', 'gend-society' ) );
	$steps = array(
		__( 'Open a page of your web app in the gend.me canvas editor.', 'gend-society' ),
		/* translators: 1: family name, 2: template name */
		sprintf( __( 'Open Library, choose %1$s and pick %2$s. Hover over it first to see it on your page.', 'gend-society' ), $info['family_name'], $info['name'] ),
		__( 'Click any text to change it. Open the Template settings (the sliders icon) to change its look.', 'gend-society' ),
		__( 'It follows your web app\'s colours and fonts, and stacks into one column on phones.', 'gend-society' ),
	);
	$out .= "<!-- wp:list {\"ordered\":true} -->\n<ol class=\"wp-block-list\">";
	foreach ( $steps as $s ) {
		$out .= "<!-- wp:list-item -->\n<li>" . esc_html( $s ) . "</li>\n<!-- /wp:list-item -->";
	}
	$out .= "</ol>\n<!-- /wp:list -->\n\n";
	$rows = gend_builder_lib_settings_rows( isset( $v['schema'] ) && is_array( $v['schema'] ) ? $v['schema'] : array() );
	if ( $rows ) {
		$out  .= $h2( __( 'Settings', 'gend-society' ) );
		$table = '<figure class="wp-block-table"><table><thead><tr><th>' . esc_html__( 'Setting', 'gend-society' ) . '</th><th>' . esc_html__( 'Choices', 'gend-society' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$table .= '<tr><td>' . esc_html( $r[0] ) . '</td><td>' . esc_html( $r[1] ) . '</td></tr>';
		}
		$table .= '</tbody></table></figure>';
		$out   .= "<!-- wp:table -->\n" . $table . "\n<!-- /wp:table -->\n\n";
	}
	$out .= $h2( __( 'Questions', 'gend-society' ) );
	foreach ( gend_builder_lib_post_faq( $info ) as $qa ) {
		$out .= "<!-- wp:details -->\n<details class=\"wp-block-details\"><summary>" . esc_html( $qa[0] ) . "</summary><!-- wp:paragraph -->\n<p>" . esc_html( $qa[1] ) . "</p>\n<!-- /wp:paragraph --></details>\n<!-- /wp:details -->\n\n";
	}
	$out .= $p( esc_html__( 'Browse every template in the', 'gend-society' ) . ' <a href="' . esc_url( $gal ) . '">' . esc_html__( 'Canvas Blocks gallery', 'gend-society' ) . '</a>.' );
	$out .= "</div>\n<!-- /wp:group -->\n\n";
	return $out . gend_builder_lib_post_close();
}

/** Opening of the padded wrapper around generated Canvas Blocks posts and the gallery page. */
function gend_builder_lib_post_open() {
	return "<!-- wp:group {\"className\":\"gcb-post\"} -->\n<div class=\"wp-block-group gcb-post\">";
}

/** Closing of the wrapper. */
function gend_builder_lib_post_close() {
	return "</div>\n<!-- /wp:group -->\n";
}

/** The gallery page body. */
function gend_builder_lib_gallery_content() {
	return gend_builder_lib_post_open()
		. "<!-- wp:heading {\"level\":1} -->\n<h1 class=\"wp-block-heading\">" . esc_html__( 'Canvas Blocks', 'gend-society' ) . "</h1>\n<!-- /wp:heading -->\n\n"
		. "<!-- wp:paragraph {\"className\":\"gcb-post-lede\"} -->\n<p class=\"gcb-post-lede\">" . esc_html__( 'Ready-made blocks for your web app: heroes, cards, pricing, questions, tabs, galleries and more. Each one follows your site\'s colours and fonts and works on phones. Open any block to see it live, switch between light and dark, and, as a member, copy its HTML or prompt.', 'gend-society' ) . "</p>\n<!-- /wp:paragraph -->\n\n"
		. "<!-- wp:shortcode -->\n[gend_template_gallery]\n<!-- /wp:shortcode -->\n"
		. gend_builder_lib_post_close();
}

/**
 * The template's share image as a media library item (made once from the 1200 x 630 picture the import copied).
 *
 * @param array $info gend_builder_lib_info().
 * @return int Attachment id or 0.
 */
function gend_builder_lib_share_attachment( array $info ) {
	$have = (int) get_post_meta( $info['id'], '_gsb_share_att', true );
	if ( $have && get_post( $have ) ) {
		return $have;
	}
	$up   = wp_get_upload_dir();
	$file = trailingslashit( $up['basedir'] ) . 'gsb-library/' . $info['family'] . '/' . sanitize_file_name( substr( $info['slug'], strlen( $info['family'] ) + 1 ) ) . '-share.jpg';
	if ( ! is_readable( $file ) ) {
		return 0;
	}
	$att = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => sprintf( '%s (%s)', $info['name'], $info['family_name'] ),
			'post_status'    => 'inherit',
		),
		$file
	);
	if ( is_wp_error( $att ) || ! $att ) {
		return 0;
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $att, wp_generate_attachment_metadata( $att, $file ) );
	/* translators: 1: template name, 2: family name */
	update_post_meta( $att, '_wp_attachment_image_alt', sprintf( __( '%1$s %2$s template in the gend.me canvas', 'gend-society' ), $info['name'], gend_builder_lib_lower( $info['family_name'] ) ) );
	update_post_meta( $info['id'], '_gsb_share_att', (int) $att );
	return (int) $att;
}

/**
 * Creates or refreshes the blog post of one template.
 * New posts are drafts. A post someone has edited by hand is left alone (its words are theirs now).
 *
 * @param int  $template_id gsb_template post id.
 * @param bool $force       Overwrite a hand-edited post.
 * @return string created|updated|unchanged|kept|skipped
 */
function gend_builder_lib_sync_post( $template_id, $force = false ) {
	if ( ! gend_builder_lib_is_registry() ) {
		return 'skipped';
	}
	$tpl = get_post( (int) $template_id );
	if ( ! $tpl || GEND_BUILDER_LIB_CPT !== $tpl->post_type || ! in_array( $tpl->post_status, array( 'publish', 'draft' ), true ) ) {
		return 'skipped';
	}
	$slug = gend_builder_lib_slug_of( $tpl );
	$info = gend_builder_lib_info( $slug );
	$v    = gend_builder_lib_build_variant( $slug );
	if ( ! $info || is_wp_error( $v ) ) {
		return 'skipped';
	}
	$title   = gend_builder_lib_post_title( $info );
	$content = gend_builder_lib_post_content( $info, $v );
	$hash    = md5( GEND_BUILDER_LIB_POST_GEN . '|' . $title . '|' . $content );
	$post    = $info['post'] ? get_post( $info['post'] ) : null;
	if ( $post && ( 'post' !== $post->post_type || 'trash' === $post->post_status ) ) {
		$post = null;
	}
	$state = 'unchanged';
	if ( ! $post ) {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'     => 'post',
					'post_status'   => 'draft',
					'post_title'    => $title,
					'post_name'     => gend_builder_lib_post_slug( $info ),
					'post_content'  => $content,
					'post_excerpt'  => $info['seo'] ? $info['seo'] : $info['blurb'],
					'post_author'   => get_current_user_id() ? get_current_user_id() : 1,
					'post_category' => gend_builder_lib_post_cats( $info ),
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return 'skipped';
		}
		update_post_meta( $tpl->ID, '_gsb_post', (int) $id );
		$state = 'created';
	} else {
		$id     = $post->ID;
		$stored = (string) get_post_meta( $id, '_gsb_gen_hash', true );
		$now    = md5( GEND_BUILDER_LIB_POST_GEN . '|' . $post->post_title . '|' . $post->post_content );
		$edited = $stored && ! hash_equals( $stored, $now );
		if ( $edited && ! $force ) {
			return 'kept';
		}
		if ( $hash !== $stored || $force ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_title'   => $title,
						'post_content' => $content,
					)
				)
			);
			$state = 'updated';
		}
	}
	update_post_meta( $id, '_gsb_variant', $slug );
	update_post_meta( $id, '_gsb_gen_hash', $hash );
	if ( $info['seo'] && defined( 'GEND_SOCIETY_SEO_DESC_KEY' ) && '' === (string) get_post_meta( $id, GEND_SOCIETY_SEO_DESC_KEY, true ) ) {
		update_post_meta( $id, GEND_SOCIETY_SEO_DESC_KEY, $info['seo'] );
	}
	if ( ! has_post_thumbnail( $id ) ) {
		$att = gend_builder_lib_share_attachment( $info );
		if ( $att ) {
			set_post_thumbnail( $id, $att );
		}
	}
	return $state;
}

/**
 * The gallery page /canvas-blocks/ (a draft when it is first made).
 *
 * @return int Page id.
 */
function gend_builder_lib_gallery_page() {
	$p = get_page_by_path( 'canvas-blocks', OBJECT, 'page' );
	if ( $p ) {
		return (int) $p->ID;
	}
	$content = gend_builder_lib_gallery_content();
	$id      = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => __( 'Canvas Blocks', 'gend-society' ),
				'post_name'    => 'canvas-blocks',
				'post_content' => $content,
				'post_excerpt' => __( 'Ready-made blocks for gend.me web apps: see each one live in light and dark, on desktop and phone, and copy its HTML as a member.', 'gend-society' ),
				'post_author'  => get_current_user_id() ? get_current_user_id() : 1,
			)
		),
		true
	);
	return is_wp_error( $id ) ? 0 : (int) $id;
}

// Publishing a template's post publishes the template (the review covers both). Network admins only.
add_action(
	'transition_post_status',
	static function ( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || ! $post || 'post' !== $post->post_type || ! gend_builder_lib_is_registry() ) {
			return;
		}
		$slug = (string) get_post_meta( $post->ID, '_gsb_variant', true );
		if ( '' === $slug || ! gend_builder_lib_can_manage() ) {
			return;
		}
		$tpl = gend_builder_lib_find( $slug );
		if ( $tpl && 'draft' === $tpl->post_status ) {
			wp_update_post(
				array(
					'ID'          => $tpl->ID,
					'post_status' => 'publish',
				)
			);
			delete_transient( 'gsb_lib_manifest_v1' );
		}
	},
	10,
	3
);

// Template posts live in their gallery, not in the blog's date list (they would bury the articles).
add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! ( $q->is_home() || $q->is_feed() ) || ! gend_builder_lib_is_registry() ) {
			return;
		}
		$cat = get_term_by( 'slug', 'canvas-blocks', 'category' );
		if ( $cat ) {
			$not   = (array) $q->get( 'category__not_in' );
			$not[] = (int) $cat->term_id;
			$q->set( 'category__not_in', array_values( array_unique( array_map( 'intval', $not ) ) ) );
		}
	}
);

// Questions as FAQ structured data on template posts.
add_action(
	'wp_head',
	static function () {
		if ( ! is_singular( 'post' ) ) {
			return;
		}
		$slug = (string) get_post_meta( get_queried_object_id(), '_gsb_variant', true );
		$info = '' !== $slug ? gend_builder_lib_info( $slug ) : null;
		if ( ! $info ) {
			return;
		}
		$items = array();
		foreach ( gend_builder_lib_post_faq( $info ) as $qa ) {
			$items[] = array(
				'@type'          => 'Question',
				'name'           => $qa[0],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $qa[1],
				),
			);
		}
		echo '<script type="application/ld+json">' . wp_json_encode(
			array(
				'@context'   => 'https://schema.org',
				'@type'      => 'FAQPage',
				'mainEntity' => $items,
			),
			JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
		) . "</script>\n";
	},
	30
);
