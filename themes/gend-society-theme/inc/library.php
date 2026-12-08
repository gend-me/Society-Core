<?php
/**
 * GenD Builder: the Canvas Block Library (plan 2026-12-07, round 1).
 *
 * Templates are data, not code. On the registry site (gend.me) each variant is a `gsb_template` post:
 * its HTML in post_content, a settings schema, previews, runtime needs and a version in meta, the block
 * family and tags as taxonomies. The builder loads a light manifest and fetches one variant's HTML only
 * when it is hovered or inserted. Member-saved sections are `gsb_saved` posts on their own site.
 *
 * Routes (namespace gend-builder/v1):
 *   GET  library                       manifest (public read, cached, ETag)
 *   GET  library/{family}/{variant}    one variant: html, schema, demo, howto (public read)
 *   POST library/publish               upsert variants (manage_network / manage_options + HMAC when a key is set)
 *   GET|POST library/saved, DELETE library/saved/{id}   this site's saved sections (edit_posts)
 *   POST library/fav, library/recent   the editor's favourites and recently used (edit_posts)
 * Canvas: ?gsb_canvas=lib&gsb_lib={family}/{variant}&dev=d|t|m&_gsbn=…  renders one variant in the site's theme
 * (editors only) for the hover preview.
 *
 * @package gend-society-theme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_BUILDER_LIB_CPT   = 'gsb_template';
const GEND_BUILDER_SAVED_CPT = 'gsb_saved';
const GEND_BUILDER_LIB_TAX   = 'gsb_family';
const GEND_BUILDER_LIB_TAGS  = 'gsb_tag';
const GEND_BUILDER_LIB_NS    = 'gend-builder/v1';

/* --------------------------------------------------------------------------------------------
 * Where the registry is.
 * ------------------------------------------------------------------------------------------ */

/**
 * Whether this site holds the registry (gend.me's main site; a single site can opt in for tests).
 *
 * @return bool
 */
function gend_builder_lib_is_registry() {
	$v = apply_filters( 'gend_builder_library_is_registry', null );
	if ( null !== $v ) {
		return (bool) $v;
	}
	if ( is_multisite() ) {
		return is_main_site();
	}
	return (bool) get_option( 'gend_builder_library_registry', false );
}

/**
 * Blog id to read the registry from in-process, 0 when it has to be fetched from gend.me.
 *
 * @return int
 */
function gend_builder_lib_registry_blog() {
	if ( gend_builder_lib_is_registry() ) {
		return (int) get_current_blog_id();
	}
	if ( is_multisite() ) {
		// The hub network: every sub-site reads gend.me's registry directly.
		return (int) get_main_site_id();
	}
	return 0;
}

/**
 * Base URL of the registry site for remote reads.
 *
 * @return string
 */
function gend_builder_lib_remote_base() {
	$base = (string) get_option( 'gend_society_gend_base_url', '' );
	if ( '' === $base ) {
		$base = 'https://gend.me';
	}
	return (string) apply_filters( 'gend_builder_library_remote_base', untrailingslashit( $base ) );
}

/**
 * Who may publish and manage templates: network admins on the hub, administrators elsewhere.
 *
 * @return bool
 */
function gend_builder_lib_can_manage() {
	return is_multisite() ? current_user_can( 'manage_network' ) : current_user_can( 'manage_options' );
}

/* --------------------------------------------------------------------------------------------
 * Post types and taxonomies.
 * ------------------------------------------------------------------------------------------ */

add_action(
	'init',
	static function () {
		// Saved sections: every site, no UI of its own (the builder's Layouts › Saved lists them).
		register_post_type(
			GEND_BUILDER_SAVED_CPT,
			array(
				'label'           => 'Saved sections',
				'public'          => false,
				'show_ui'         => false,
				'show_in_rest'    => false,
				'supports'        => array( 'title', 'editor', 'author' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
		if ( ! gend_builder_lib_is_registry() ) {
			return;
		}
		register_taxonomy(
			GEND_BUILDER_LIB_TAX,
			GEND_BUILDER_LIB_CPT,
			array(
				'label'             => 'Block families',
				'labels'            => array( 'singular_name' => 'Block family' ),
				'public'            => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'hierarchical'      => false,
				'rewrite'           => false,
				'show_in_rest'      => false,
			)
		);
		register_taxonomy(
			GEND_BUILDER_LIB_TAGS,
			GEND_BUILDER_LIB_CPT,
			array(
				'label'             => 'Template tags',
				'labels'            => array( 'singular_name' => 'Template tag' ),
				'public'            => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'hierarchical'      => false,
				'rewrite'           => false,
				'show_in_rest'      => false,
			)
		);
		register_post_type(
			GEND_BUILDER_LIB_CPT,
			array(
				'label'           => 'Canvas Library',
				'labels'          => array(
					'singular_name' => 'Template',
					'add_new_item'  => 'Add a template',
					'edit_item'     => 'Edit template',
					'all_items'     => 'All templates',
					'menu_name'     => 'Canvas Library',
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_position'   => 58,
				'menu_icon'       => 'dashicons-layout',
				'show_in_rest'    => false,
				'supports'        => array( 'title', 'editor', 'revisions', 'author', 'thumbnail' ),
				'capability_type' => 'page',
				'map_meta_cap'    => true,
				'taxonomies'      => array( GEND_BUILDER_LIB_TAX, GEND_BUILDER_LIB_TAGS ),
			)
		);
	},
	5
);

// The builder edits templates like any page (registry site only).
add_filter(
	'gend_builder_post_types',
	static function ( $types ) {
		if ( gend_builder_lib_is_registry() && ! in_array( GEND_BUILDER_LIB_CPT, (array) $types, true ) ) {
			$types[] = GEND_BUILDER_LIB_CPT;
		}
		return $types;
	}
);

/* --------------------------------------------------------------------------------------------
 * Variant meta, schema and HTML helpers.
 * ------------------------------------------------------------------------------------------ */

/**
 * Meta keys a variant carries, with their defaults.
 *
 * @return array<string,mixed>
 */
function gend_builder_lib_meta_keys() {
	return array(
		'_gsb_schema'        => '',
		'_gsb_features'      => '',
		'_gsb_demo'          => '',
		'_gsb_prompt'        => '',
		'_gsb_howto'         => '',
		'_gsb_copy'          => '',
		'_gsb_version'       => 1,
		'_gsb_scheme'        => 'auto',
		'_gsb_source'        => 'static',
		'_gsb_thumb'         => '',
		'_gsb_role'          => '',
		'_gsb_post'          => 0,
		'_gsb_downloads'     => 0,
		'_gsb_downloads_30d' => 0,
	);
}

/**
 * Decodes a schema JSON string into the canonical shape {fields:[], slots:[], features:[]}.
 *
 * @param string|array $json Schema JSON or array.
 * @return array
 */
function gend_builder_lib_schema_decode( $json ) {
	$s = is_array( $json ) ? $json : json_decode( (string) $json, true );
	if ( ! is_array( $s ) ) {
		$s = array();
	}
	if ( isset( $s[0] ) ) {
		// A bare field list.
		$s = array( 'fields' => $s );
	}
	$s['fields']   = isset( $s['fields'] ) && is_array( $s['fields'] ) ? array_values( $s['fields'] ) : array();
	$s['slots']    = isset( $s['slots'] ) && is_array( $s['slots'] ) ? array_values( $s['slots'] ) : array();
	$s['features'] = isset( $s['features'] ) && is_array( $s['features'] ) ? array_values( $s['features'] ) : array();
	$s['remove']   = isset( $s['remove'] ) && is_array( $s['remove'] ) ? array_values( $s['remove'] ) : array();
	return $s;
}

/**
 * Family schema + variant schema: the variant overrides fields by id and may remove family fields.
 *
 * @param array $family  Family schema.
 * @param array $variant Variant schema.
 * @return array
 */
function gend_builder_lib_schema_merge( array $family, array $variant ) {
	$fields = array();
	foreach ( $family['fields'] as $f ) {
		if ( isset( $f['id'] ) ) {
			$fields[ $f['id'] ] = $f;
		}
	}
	foreach ( $variant['remove'] as $id ) {
		unset( $fields[ $id ] );
	}
	foreach ( $variant['fields'] as $f ) {
		if ( isset( $f['id'] ) ) {
			$fields[ $f['id'] ] = isset( $fields[ $f['id'] ] ) ? array_merge( $fields[ $f['id'] ], $f ) : $f;
		}
	}
	return array(
		'fields'   => array_values( $fields ),
		'slots'    => array_values( array_unique( array_merge( $family['slots'], $variant['slots'] ) ) ),
		'features' => array_values( array_unique( array_merge( $family['features'], $variant['features'] ) ) ),
	);
}

/**
 * Templates never carry scripts, stylesheets or event handlers: behaviour is shipped runtime code.
 *
 * @param string $html Template HTML.
 * @return string
 */
function gend_builder_lib_clean_html( $html ) {
	$html = (string) $html;
	$html = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', $html );
	$html = preg_replace( '#<style\b[^>]*>.*?</style>#is', '', $html );
	$html = preg_replace( '#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html );
	$html = preg_replace( '#(href|src|action|formaction)\s*=\s*(["\']?)\s*javascript:[^"\'\s>]*#i', '$1=$2#', $html );
	return trim( $html );
}

/**
 * Whether a value is a template id: family/variant.
 *
 * @param mixed $s Value.
 * @return bool
 */
function gend_builder_lib_is_slug( $s ) {
	return is_string( $s ) && (bool) preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $s );
}

/**
 * The builder role of a template's root element. A page template (round 6f) is several sections in a row, each
 * stamped with the section template it came from, so each keeps its own settings and Swap look once on the page.
 *
 * @param string $html Template HTML.
 * @return string page|section|container|widget
 */
function gend_builder_lib_role_of( $html ) {
	if ( preg_match_all( '/<section\b[^>]*\sdata-gsb-tpl="/i', (string) $html ) > 1 ) {
		return 'page';
	}
	if ( preg_match( '/^\s*<section\b/i', $html ) || preg_match( '/^\s*<[a-z]+[^>]*\sdata-gsb="section"/i', $html ) ) {
		return 'section';
	}
	if ( preg_match( '/^\s*<[a-z]+[^>]*\sdata-gsb="container"/i', $html ) ) {
		return 'container';
	}
	return 'widget';
}

/**
 * Marks the root with its identity (family/variant@version) when the HTML does not carry it yet.
 *
 * @param string $html HTML.
 * @param string $id   family/variant@version.
 * @return string
 */
function gend_builder_lib_stamp( $html, $id ) {
	// A page's sections already name their own templates; stamping the first with the page id would hide its settings.
	if ( 'page' === gend_builder_lib_role_of( $html ) ) {
		return (string) $html;
	}
	$html = preg_replace( '/\sdata-gsb-tpl="[^"]*"/', '', (string) $html, 1 );
	return preg_replace( '/^(\s*<[a-z][a-z0-9-]*)/i', '$1 data-gsb-tpl="' . esc_attr( $id ) . '"', $html, 1 );
}

/**
 * Thumbnail descriptor from stored meta: {"svg":…} | {"rects":[[x,y,w,h]…]} | {"url":…} | attachment id.
 *
 * @param mixed $raw Stored value.
 * @return array|null
 */
function gend_builder_lib_thumb( $raw ) {
	if ( is_numeric( $raw ) && (int) $raw > 0 ) {
		$u = wp_get_attachment_image_url( (int) $raw, 'large' );
		return $u ? array( 'url' => $u ) : null;
	}
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return null;
	}
	if ( '<' === $raw[0] ) {
		return array( 'svg' => $raw );
	}
	if ( preg_match( '#^https?://#', $raw ) ) {
		return array( 'url' => $raw );
	}
	$j = json_decode( $raw, true );
	if ( is_array( $j ) ) {
		if ( isset( $j['svg'] ) || isset( $j['url'] ) || isset( $j['rects'] ) ) {
			return $j;
		}
		if ( isset( $j[0] ) ) {
			return array( 'rects' => $j );
		}
	}
	return null;
}

/**
 * Whether this site's palette is light or dark (from its base colour), so the library shows matching thumbnails.
 *
 * @return string light|dark
 */
function gend_builder_lib_site_scheme() {
	$pal = function_exists( 'wp_get_global_settings' ) ? (array) wp_get_global_settings( array( 'color', 'palette' ) ) : array();
	$all = array();
	foreach ( array( 'custom', 'theme', 'default' ) as $k ) {
		if ( ! empty( $pal[ $k ] ) && is_array( $pal[ $k ] ) ) {
			$all = array_merge( $all, $pal[ $k ] );
		}
	}
	foreach ( array( 'base', 'brand-surface' ) as $want ) {
		foreach ( $all as $c ) {
			if ( isset( $c['slug'], $c['color'] ) && $want === $c['slug'] && preg_match( '/^#([0-9a-f]{6})/i', (string) $c['color'], $m ) ) {
				$l = ( 0.2126 * hexdec( substr( $m[1], 0, 2 ) ) + 0.7152 * hexdec( substr( $m[1], 2, 2 ) ) + 0.0722 * hexdec( substr( $m[1], 4, 2 ) ) ) / 255;
				return $l > 0.5 ? 'light' : 'dark';
			}
		}
	}
	return 'dark';
}

/* --------------------------------------------------------------------------------------------
 * Registry reads (run on the registry blog).
 * ------------------------------------------------------------------------------------------ */

/**
 * Family term + its meta as the manifest sees it.
 *
 * @param WP_Term $t Term.
 * @return array
 */
function gend_builder_lib_family_row( WP_Term $t ) {
	return array(
		'slug'    => $t->slug,
		'name'    => $t->name,
		'icon'    => (string) get_term_meta( $t->term_id, '_gsb_icon', true ),
		'blurb'   => (string) ( get_term_meta( $t->term_id, '_gsb_blurb', true ) ?: $t->description ),
		'group'   => (string) get_term_meta( $t->term_id, '_gsb_group', true ),
		'order'   => (int) get_term_meta( $t->term_id, '_gsb_order', true ),
		'count'   => (int) $t->count,
		'gallery' => (string) get_term_meta( $t->term_id, '_gsb_gallery', true ),
	);
}

/**
 * Finds a variant post by "family/variant".
 *
 * @param string $slug family/variant.
 * @return WP_Post|null
 */
function gend_builder_lib_find( $slug ) {
	if ( ! preg_match( '#^([a-z0-9-]+)/([a-z0-9-]+)$#', (string) $slug, $m ) ) {
		return null;
	}
	$q = new WP_Query(
		array(
			'post_type'              => GEND_BUILDER_LIB_CPT,
			'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
			// post_name__in, not name: a "name" query is singular, and WordPress skips the family filter on those.
			'post_name__in'          => array( $m[2] ),
			'posts_per_page'         => 1,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => GEND_BUILDER_LIB_TAX,
					'field'    => 'slug',
					'terms'    => $m[1],
				),
			),
		)
	);
	return $q->posts ? $q->posts[0] : null;
}

/**
 * Full slug of a variant post.
 *
 * @param WP_Post $p Post.
 * @return string
 */
function gend_builder_lib_slug_of( WP_Post $p ) {
	$fam = get_the_terms( $p, GEND_BUILDER_LIB_TAX );
	$fam = $fam && ! is_wp_error( $fam ) ? $fam[0]->slug : 'misc';
	return $fam . '/' . $p->post_name;
}

/**
 * Builds the manifest from the registry (call on the registry blog).
 *
 * @return array
 */
function gend_builder_lib_build_manifest( $drafts = false ) {
	$fams = get_terms(
		array(
			'taxonomy'   => GEND_BUILDER_LIB_TAX,
			'hide_empty' => ! $drafts, // term counts only see published posts.
		)
	);
	$families = array();
	if ( ! is_wp_error( $fams ) ) {
		foreach ( $fams as $t ) {
			$families[] = gend_builder_lib_family_row( $t );
		}
		usort(
			$families,
			static function ( $a, $b ) {
				return ( $a['order'] <=> $b['order'] ) ?: strcasecmp( $a['name'], $b['name'] );
			}
		);
	}
	$posts = get_posts(
		array(
			'post_type'      => GEND_BUILDER_LIB_CPT,
			'post_status'    => $drafts ? array( 'publish', 'draft' ) : 'publish',
			'posts_per_page' => 2000,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	$variants = array();
	foreach ( $posts as $p ) {
		$fam  = get_the_terms( $p, GEND_BUILDER_LIB_TAX );
		$fam  = $fam && ! is_wp_error( $fam ) ? $fam[0]->slug : 'misc';
		$tags = get_the_terms( $p, GEND_BUILDER_LIB_TAGS );
		$tags = $tags && ! is_wp_error( $tags ) ? wp_list_pluck( $tags, 'slug' ) : array();
		$meta = array();
		foreach ( gend_builder_lib_meta_keys() as $k => $def ) {
			$v          = get_post_meta( $p->ID, $k, true );
			$meta[ $k ] = ( '' === $v || null === $v ) ? $def : $v;
		}
		$feat   = array_values( array_filter( array_map( 'trim', explode( ',', (string) $meta['_gsb_features'] ) ) ) );
		$post_u = (int) $meta['_gsb_post'] > 0 ? get_permalink( (int) $meta['_gsb_post'] ) : '';
		$variants[] = array(
			'id'       => (int) $p->ID,
			'slug'     => $fam . '/' . $p->post_name,
			'family'   => $fam,
			'name'     => $p->post_title,
			'tags'     => array_values( $tags ),
			'thumb'    => gend_builder_lib_thumb( $meta['_gsb_thumb'] ),
			'features' => $feat,
			'scheme'   => (string) $meta['_gsb_scheme'],
			'source'   => (string) $meta['_gsb_source'],
			'version'  => (int) $meta['_gsb_version'],
			'size'     => strlen( $p->post_content ),
			'pop'      => (int) $meta['_gsb_downloads_30d'],
			'uses'     => (int) $meta['_gsb_downloads'],
			'post'     => $post_u ? $post_u : '',
			'role'     => $meta['_gsb_role'] ? (string) $meta['_gsb_role'] : gend_builder_lib_role_of( $p->post_content ),
			'date'     => $p->post_date_gmt,
			'modified' => $p->post_modified_gmt,
			'status'   => $p->post_status,
		);
	}
	if ( $drafts ) {
		$used     = array_flip( wp_list_pluck( $variants, 'family' ) );
		$families = array_values(
			array_filter(
				$families,
				static function ( $f ) use ( $used ) {
					return isset( $used[ $f['slug'] ] );
				}
			)
		);
	}
	return array(
		'v'         => 1,
		'generated' => gmdate( 'c' ),
		'families'  => $families,
		'variants'  => $variants,
	);
}

/**
 * One variant's payload (call on the registry blog).
 *
 * @param string $slug family/variant.
 * @return array|WP_Error
 */
function gend_builder_lib_build_variant( $slug ) {
	$p = gend_builder_lib_find( $slug );
	if ( ! $p || 'publish' !== $p->post_status && ! current_user_can( 'edit_post', $p->ID ) ) {
		return new WP_Error( 'gsb_lib_missing', 'No such template.', array( 'status' => 404 ) );
	}
	$fam_t  = get_the_terms( $p, GEND_BUILDER_LIB_TAX );
	$fam_t  = $fam_t && ! is_wp_error( $fam_t ) ? $fam_t[0] : null;
	$fschem = gend_builder_lib_schema_decode( $fam_t ? get_term_meta( $fam_t->term_id, '_gsb_schema', true ) : '' );
	$vschem = gend_builder_lib_schema_decode( get_post_meta( $p->ID, '_gsb_schema', true ) );
	$schema = gend_builder_lib_schema_merge( $fschem, $vschem );
	$ver    = (int) get_post_meta( $p->ID, '_gsb_version', true ) ?: 1;
	$id     = ( $fam_t ? $fam_t->slug : 'misc' ) . '/' . $p->post_name;
	$feat   = array_values( array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $p->ID, '_gsb_features', true ) ) ) ) );
	$role   = (string) get_post_meta( $p->ID, '_gsb_role', true );
	$post_i = (int) get_post_meta( $p->ID, '_gsb_post', true );
	return array(
		'id'       => (int) $p->ID,
		'slug'     => $id,
		'name'     => $p->post_title,
		'family'   => $fam_t ? $fam_t->slug : 'misc',
		'html'     => gend_builder_lib_stamp( $p->post_content, $id . '@' . $ver ),
		'schema'   => $schema,
		'demo'     => (string) get_post_meta( $p->ID, '_gsb_demo', true ),
		'howto'    => (string) get_post_meta( $p->ID, '_gsb_howto', true ),
		'version'  => $ver,
		'features' => array_values( array_unique( array_merge( $feat, $schema['features'] ) ) ),
		'role'     => $role ? $role : gend_builder_lib_role_of( $p->post_content ),
		'thumb'    => gend_builder_lib_thumb( get_post_meta( $p->ID, '_gsb_thumb', true ) ),
		'post'     => $post_i > 0 ? get_permalink( $post_i ) : '',
		'scheme'   => (string) ( get_post_meta( $p->ID, '_gsb_scheme', true ) ?: 'auto' ),
		'source'   => (string) ( get_post_meta( $p->ID, '_gsb_source', true ) ?: 'static' ),
		'status'   => $p->post_status,
	);
}

/**
 * Runs a registry read on the registry blog (switching blogs on the hub network).
 *
 * @param callable $fn Read.
 * @return mixed
 */
function gend_builder_lib_on_registry( callable $fn ) {
	$blog = gend_builder_lib_registry_blog();
	if ( $blog <= 0 ) {
		return new WP_Error( 'gsb_lib_remote', 'The registry is not on this network.' );
	}
	$switched = is_multisite() && (int) get_current_blog_id() !== $blog;
	if ( $switched ) {
		switch_to_blog( $blog );
	}
	try {
		return $fn();
	} finally {
		if ( $switched ) {
			restore_current_blog();
		}
	}
}

/**
 * The manifest, cached 10 minutes on the registry.
 *
 * @return array|WP_Error
 */
function gend_builder_lib_manifest() {
	if ( gend_builder_lib_registry_blog() > 0 ) {
		return gend_builder_lib_on_registry(
			static function () {
				$m = get_transient( 'gsb_lib_manifest_v1' );
				if ( ! is_array( $m ) ) {
					$m = gend_builder_lib_build_manifest();
					set_transient( 'gsb_lib_manifest_v1', $m, 10 * MINUTE_IN_SECONDS );
				}
				return $m;
			}
		);
	}
	return gend_builder_lib_remote( '', HOUR_IN_SECONDS );
}

/**
 * One variant (in-process on the hub network, otherwise fetched from gend.me and cached a day).
 *
 * @param string $slug family/variant.
 * @return array|WP_Error
 */
function gend_builder_lib_variant( $slug ) {
	if ( gend_builder_lib_registry_blog() > 0 ) {
		return gend_builder_lib_on_registry(
			static function () use ( $slug ) {
				return gend_builder_lib_build_variant( $slug );
			}
		);
	}
	return gend_builder_lib_remote( '/' . $slug, DAY_IN_SECONDS );
}

/**
 * Remote read of the registry (web apps, round 5). Standalone sites only after consent.
 *
 * @param string $path  '' for the manifest or '/family/variant'.
 * @param int    $ttl   Cache seconds.
 * @return array|WP_Error
 */
function gend_builder_lib_remote( $path, $ttl ) {
	if ( function_exists( 'gend_society_remote_allowed' ) && ! gend_society_remote_allowed( 'library' ) ) {
		return new WP_Error( 'gsb_lib_consent', 'Connect this site to gend.me to use the block library.' );
	}
	$key = 'gsb_lib_r_' . md5( $path );
	$hit = get_transient( $key );
	if ( is_array( $hit ) ) {
		return $hit;
	}
	$res = wp_remote_get(
		gend_builder_lib_remote_base() . '/wp-json/' . GEND_BUILDER_LIB_NS . '/library' . $path,
		array(
			'timeout' => 12,
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 !== $code || ! is_array( $body ) ) {
		return new WP_Error( 'gsb_lib_http', 'The block library could not be reached (' . $code . ').' );
	}
	set_transient( $key, $body, $ttl );
	return $body;
}

// Any change to a template or a family drops the cached manifest.
add_action( 'save_post_' . GEND_BUILDER_LIB_CPT, static function () { delete_transient( 'gsb_lib_manifest_v1' ); } );
add_action( 'deleted_post', static function ( $id ) { if ( GEND_BUILDER_LIB_CPT === get_post_type( $id ) ) { delete_transient( 'gsb_lib_manifest_v1' ); } } );
add_action( 'edited_' . GEND_BUILDER_LIB_TAX, static function () { delete_transient( 'gsb_lib_manifest_v1' ); } );
add_action( 'created_' . GEND_BUILDER_LIB_TAX, static function () { delete_transient( 'gsb_lib_manifest_v1' ); } );

/* --------------------------------------------------------------------------------------------
 * Import / publish.
 * ------------------------------------------------------------------------------------------ */

/**
 * Creates or updates variants (and their families) on this registry.
 *
 * Item: { family: {slug, name, icon, blurb, group, order, schema}, slug, name, tags[], html, schema, demo,
 *         howto, prompt, features[]|csv, scheme, source, version, thumb, role, status, post }
 *
 * @param array  $items  Items.
 * @param string $status Default post status.
 * @return array{ok:array,errors:array}
 */
function gend_builder_lib_import( array $items, $status = 'publish' ) {
	$ok     = array();
	$errors = array();
	foreach ( $items as $i => $it ) {
		$fam = isset( $it['family'] ) ? $it['family'] : array();
		if ( is_string( $fam ) ) {
			$fam = array( 'slug' => $fam );
		}
		$fslug = isset( $fam['slug'] ) ? sanitize_title( $fam['slug'] ) : '';
		$vslug = isset( $it['slug'] ) ? sanitize_title( $it['slug'] ) : '';
		$html  = isset( $it['html'] ) ? gend_builder_lib_clean_html( $it['html'] ) : '';
		if ( '' === $fslug || '' === $vslug || '' === $html ) {
			$errors[] = array( 'index' => $i, 'error' => 'family, slug and html are needed' );
			continue;
		}
		if ( strlen( $html ) > 400000 ) {
			$errors[] = array( 'index' => $i, 'error' => 'html over 400 KB' );
			continue;
		}
		// Family term.
		$term = get_term_by( 'slug', $fslug, GEND_BUILDER_LIB_TAX );
		if ( ! $term ) {
			$ins = wp_insert_term( isset( $fam['name'] ) ? sanitize_text_field( $fam['name'] ) : ucwords( str_replace( '-', ' ', $fslug ) ), GEND_BUILDER_LIB_TAX, array( 'slug' => $fslug ) );
			if ( is_wp_error( $ins ) ) {
				$errors[] = array( 'index' => $i, 'error' => $ins->get_error_message() );
				continue;
			}
			$term = get_term( $ins['term_id'], GEND_BUILDER_LIB_TAX );
		} elseif ( isset( $fam['name'] ) && $fam['name'] && $fam['name'] !== $term->name ) {
			wp_update_term( $term->term_id, GEND_BUILDER_LIB_TAX, array( 'name' => sanitize_text_field( $fam['name'] ) ) );
		}
		foreach ( array( 'icon', 'blurb', 'group', 'order', 'gallery' ) as $k ) {
			if ( isset( $fam[ $k ] ) ) {
				update_term_meta( $term->term_id, '_gsb_' . $k, 'order' === $k ? (int) $fam[ $k ] : wp_slash( sanitize_text_field( $fam[ $k ] ) ) );
			}
		}
		if ( isset( $fam['schema'] ) ) {
			// Meta writes unslash their value: JSON (quoted selectors) must be slashed first.
			update_term_meta( $term->term_id, '_gsb_schema', wp_slash( wp_json_encode( gend_builder_lib_schema_decode( $fam['schema'] ) ) ) );
		}
		// Variant post.
		$existing = gend_builder_lib_find( $fslug . '/' . $vslug );
		$postarr  = array(
			'post_type'    => GEND_BUILDER_LIB_CPT,
			'post_name'    => $vslug,
			'post_title'   => isset( $it['name'] ) ? sanitize_text_field( $it['name'] ) : ucwords( str_replace( '-', ' ', $vslug ) ),
			'post_content' => $html,
			'post_status'  => isset( $it['status'] ) && in_array( $it['status'], array( 'publish', 'draft' ), true ) ? $it['status'] : $status,
		);
		if ( $existing ) {
			$postarr['ID'] = $existing->ID;
			$id            = wp_update_post( wp_slash( $postarr ), true );
		} else {
			$id = wp_insert_post( wp_slash( $postarr ), true );
		}
		if ( is_wp_error( $id ) ) {
			$errors[] = array( 'index' => $i, 'error' => $id->get_error_message() );
			continue;
		}
		wp_set_object_terms( $id, array( (int) $term->term_id ), GEND_BUILDER_LIB_TAX );
		if ( isset( $it['tags'] ) ) {
			wp_set_object_terms( $id, array_map( 'sanitize_title', (array) $it['tags'] ), GEND_BUILDER_LIB_TAGS );
		}
		$meta = array(
			'_gsb_schema'   => isset( $it['schema'] ) ? wp_json_encode( gend_builder_lib_schema_decode( $it['schema'] ) ) : null,
			'_gsb_features' => isset( $it['features'] ) ? implode( ',', array_map( 'sanitize_key', is_array( $it['features'] ) ? $it['features'] : explode( ',', $it['features'] ) ) ) : null,
			'_gsb_demo'     => isset( $it['demo'] ) ? ( is_array( $it['demo'] ) ? wp_json_encode( $it['demo'] ) : (string) $it['demo'] ) : null,
			'_gsb_prompt'   => isset( $it['prompt'] ) ? (string) $it['prompt'] : null,
			'_gsb_howto'    => isset( $it['howto'] ) ? (string) $it['howto'] : null,
			'_gsb_version'  => isset( $it['version'] ) ? max( 1, (int) $it['version'] ) : ( $existing ? null : 1 ),
			'_gsb_scheme'   => isset( $it['scheme'] ) && in_array( $it['scheme'], array( 'auto', 'light', 'dark' ), true ) ? $it['scheme'] : null,
			'_gsb_source'   => isset( $it['source'] ) ? sanitize_text_field( $it['source'] ) : null,
			'_gsb_thumb'    => isset( $it['thumb'] ) ? ( is_array( $it['thumb'] ) ? wp_json_encode( $it['thumb'] ) : (string) $it['thumb'] ) : null,
			'_gsb_role'     => isset( $it['role'] ) && in_array( $it['role'], array( 'page', 'section', 'container', 'widget' ), true ) ? $it['role'] : gend_builder_lib_role_of( $html ),
			'_gsb_post'     => isset( $it['post'] ) ? (int) $it['post'] : null,
			// Round 3: the words for the template's blog post ({about, uses[], seo}).
			'_gsb_copy'     => isset( $it['copy'] ) && is_array( $it['copy'] ) ? wp_json_encode( $it['copy'] ) : null,
		);
		foreach ( $meta as $k => $v ) {
			if ( null !== $v ) {
				update_post_meta( $id, $k, is_string( $v ) ? wp_slash( $v ) : $v );
			}
		}
		$row = array(
			'id'   => (int) $id,
			'slug' => $fslug . '/' . $vslug,
		);
		// Round 3: keep the template's blog post in step (new posts are drafts; edited posts are left alone).
		if ( function_exists( 'gend_builder_lib_sync_post' ) && empty( $it['no_post'] ) ) {
			$row['post'] = gend_builder_lib_sync_post( (int) $id );
		}
		$ok[] = $row;
	}
	delete_transient( 'gsb_lib_manifest_v1' );
	return array(
		'ok'     => $ok,
		'errors' => $errors,
	);
}

/**
 * Checks the publish signature when a publish key is configured (constant or option).
 *
 * @param WP_REST_Request $req Request.
 * @return bool
 */
function gend_builder_lib_signature_ok( WP_REST_Request $req ) {
	$key = defined( 'GSB_LIBRARY_PUBLISH_KEY' ) ? (string) GSB_LIBRARY_PUBLISH_KEY : (string) get_option( 'gend_builder_library_publish_key', '' );
	if ( '' === $key ) {
		return true; // No key set: the capability check alone gates it.
	}
	$sig = (string) $req->get_header( 'x-gsb-signature' );
	$ts  = (int) $req->get_header( 'x-gsb-timestamp' );
	if ( ! $sig || ! $ts || abs( time() - $ts ) > 300 ) {
		return false;
	}
	$want = 'sha256=' . hash_hmac( 'sha256', $ts . '.' . $req->get_body(), $key );
	return hash_equals( $want, $sig );
}

/* --------------------------------------------------------------------------------------------
 * REST.
 * ------------------------------------------------------------------------------------------ */

add_action(
	'rest_api_init',
	static function () {
		$edit = static function () {
			return current_user_can( 'edit_posts' );
		};
		register_rest_route(
			GEND_BUILDER_LIB_NS,
			'/library',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true', // public read: templates are gend.me's own published assets.
				'callback'            => static function ( WP_REST_Request $req ) {
					// Library managers can review drafts in the canvas: built fresh, never cached, no ETag.
					if ( $req->get_param( 'drafts' ) && gend_builder_lib_can_manage() && gend_builder_lib_registry_blog() > 0 ) {
						$m = gend_builder_lib_on_registry(
							static function () {
								return gend_builder_lib_build_manifest( true );
							}
						);
						if ( is_wp_error( $m ) ) {
							return $m;
						}
						$m['drafts'] = true;
						return new WP_REST_Response( $m, 200, array( 'Cache-Control' => 'private, no-store' ) );
					}
					$m = gend_builder_lib_manifest();
					if ( is_wp_error( $m ) ) {
						return $m;
					}
					$since = (string) $req->get_param( 'since' );
					if ( $since ) {
						$t = strtotime( $since );
						if ( $t ) {
							$m['variants'] = array_values(
								array_filter(
									$m['variants'],
									static function ( $v ) use ( $t ) {
										return strtotime( $v['modified'] . ' UTC' ) > $t;
									}
								)
							);
							$m['since']    = gmdate( 'c', $t );
						}
					}
					$tag_src = $m;
					unset( $tag_src['generated'] ); // the same data keeps the same tag when the cache is rebuilt.
					$etag = '"' . md5( wp_json_encode( $tag_src ) ) . '"';
					if ( trim( (string) $req->get_header( 'if-none-match' ) ) === $etag ) {
						return new WP_REST_Response( null, 304, array( 'ETag' => $etag ) );
					}
					return new WP_REST_Response(
						$m,
						200,
						array(
							'ETag'          => $etag,
							'Cache-Control' => 'public, max-age=300',
						)
					);
				},
			)
		);
		register_rest_route(
			GEND_BUILDER_LIB_NS,
			'/library/publish',
			array(
				'methods'             => 'POST',
				'permission_callback' => static function ( WP_REST_Request $req ) {
					return gend_builder_lib_is_registry() && gend_builder_lib_can_manage() && gend_builder_lib_signature_ok( $req );
				},
				'callback'            => static function ( WP_REST_Request $req ) {
					$items = $req->get_param( 'items' );
					if ( ! is_array( $items ) || ! $items ) {
						return new WP_Error( 'gsb_lib_bad', 'items[] is needed.', array( 'status' => 400 ) );
					}
					$status = 'draft' === $req->get_param( 'status' ) ? 'draft' : 'publish';
					return gend_builder_lib_import( $items, $status );
				},
			)
		);
		register_rest_route(
			GEND_BUILDER_LIB_NS,
			'/library/saved',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $edit,
					'callback'            => static function () {
						gend_builder_lib_saved_migrate();
						return gend_builder_lib_saved_list();
					},
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $edit,
					'callback'            => static function ( WP_REST_Request $req ) {
						$name = sanitize_text_field( (string) $req->get_param( 'name' ) );
						$html = (string) $req->get_param( 'html' );
						if ( '' === $name || '' === trim( $html ) || strlen( $html ) > 400000 ) {
							return new WP_Error( 'gsb_bad', 'A name and the section HTML are needed.', array( 'status' => 400 ) );
						}
						if ( ! current_user_can( 'unfiltered_html' ) ) {
							$html = wp_kses_post( $html );
						}
						$count = wp_count_posts( GEND_BUILDER_SAVED_CPT );
						if ( $count && (int) $count->private >= 300 ) {
							return new WP_Error( 'gsb_full', 'The saved sections library is full. Delete some first.', array( 'status' => 400 ) );
						}
						$id = wp_insert_post(
							wp_slash(
								array(
									'post_type'    => GEND_BUILDER_SAVED_CPT,
									'post_status'  => 'private',
									'post_title'   => $name,
									'post_content' => $html,
								)
							),
							true
						);
						if ( is_wp_error( $id ) ) {
							return $id;
						}
						return gend_builder_lib_saved_row( get_post( $id ) );
					},
				),
			)
		);
		register_rest_route(
			GEND_BUILDER_LIB_NS,
			'/library/saved/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'permission_callback' => $edit,
				'callback'            => static function ( WP_REST_Request $req ) {
					$p = get_post( (int) $req['id'] );
					if ( ! $p || GEND_BUILDER_SAVED_CPT !== $p->post_type ) {
						return new WP_Error( 'gsb_missing', 'Not found.', array( 'status' => 404 ) );
					}
					if ( (int) $p->post_author !== get_current_user_id() && ! current_user_can( 'edit_others_posts' ) ) {
						return new WP_Error( 'gsb_forbidden', 'Only the person who saved it, or an editor, can delete this.', array( 'status' => 403 ) );
					}
					wp_delete_post( $p->ID, true );
					return array( 'deleted' => true );
				},
			)
		);
		register_rest_route(
			GEND_BUILDER_LIB_NS,
			'/library/fav',
			array(
				'methods'             => 'POST',
				'permission_callback' => $edit,
				'callback'            => static function ( WP_REST_Request $req ) {
					$slug = (string) $req->get_param( 'slug' );
					if ( ! preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $slug ) ) {
						return new WP_Error( 'gsb_bad', 'Bad slug.', array( 'status' => 400 ) );
					}
					$list = array_values( array_filter( (array) get_user_meta( get_current_user_id(), 'gsb_lib_fav', true ), 'gend_builder_lib_is_slug' ) );
					$list = array_values( array_diff( $list, array( $slug ) ) );
					if ( $req->get_param( 'on' ) ) {
						array_unshift( $list, $slug );
					}
					update_user_meta( get_current_user_id(), 'gsb_lib_fav', array_slice( $list, 0, 200 ) );
					return array( 'favs' => $list );
				},
			)
		);
		register_rest_route(
			GEND_BUILDER_LIB_NS,
			'/library/recent',
			array(
				'methods'             => 'POST',
				'permission_callback' => $edit,
				'callback'            => static function ( WP_REST_Request $req ) {
					$slug = (string) $req->get_param( 'slug' );
					if ( ! preg_match( '#^[a-z0-9-]+/[a-z0-9-]+$#', $slug ) ) {
						return new WP_Error( 'gsb_bad', 'Bad slug.', array( 'status' => 400 ) );
					}
					$list = array_values( array_filter( (array) get_user_meta( get_current_user_id(), 'gsb_lib_recent', true ), 'gend_builder_lib_is_slug' ) );
					$list = array_values( array_diff( $list, array( $slug ) ) );
					array_unshift( $list, $slug );
					update_user_meta( get_current_user_id(), 'gsb_lib_recent', array_slice( $list, 0, 24 ) );
					// One use per person, template and hour: re-adding the same block does not inflate "Most popular".
					$seen = 'gsb_lib_u_' . get_current_user_id() . '_' . md5( $slug );
					if ( ! get_transient( $seen ) ) {
						set_transient( $seen, 1, HOUR_IN_SECONDS );
						gend_builder_lib_bump( $slug, 'canvas' );
					}
					return array( 'recent' => array_slice( $list, 0, 24 ) );
				},
			)
		);
		// Last: the catch-all variant read.
		register_rest_route(
			GEND_BUILDER_LIB_NS,
			'/library/(?P<family>[a-z0-9-]+)/(?P<variant>[a-z0-9-]+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true', // public read.
				'callback'            => static function ( WP_REST_Request $req ) {
					$v = gend_builder_lib_variant( $req['family'] . '/' . $req['variant'] );
					if ( is_wp_error( $v ) ) {
						return $v;
					}
					// Drafts (seen only by the people who manage the library) are never stored by shared caches.
					$public = ! isset( $v['status'] ) || 'publish' === $v['status'];
					return new WP_REST_Response( $v, 200, array( 'Cache-Control' => $public ? 'public, max-age=600' : 'private, no-store' ) );
				},
			)
		);
	}
);

/**
 * Counts a use of a variant (canvas insert, copy, download). Each use is also written to the download log
 * (inc/library-showcase.php), which the daily popularity refresh reads.
 *
 * @param string $slug   family/variant.
 * @param string $source canvas|post|leo.
 * @param string $kind   insert|html|prompt|page.
 */
function gend_builder_lib_bump( $slug, $source, $kind = 'insert' ) {
	if ( gend_builder_lib_registry_blog() <= 0 ) {
		// Round 8: a web app keeps an anonymous daily tally and reports it to gend.me once a day (library-usage.php).
		if ( function_exists( 'gend_builder_lib_usage_tally' ) ) {
			gend_builder_lib_usage_tally( $slug, $kind );
		}
		return;
	}
	$site = get_current_blog_id();
	gend_builder_lib_on_registry(
		static function () use ( $slug, $source, $kind, $site ) {
			$p = gend_builder_lib_find( $slug );
			if ( $p && 'publish' === $p->post_status ) {
				update_post_meta( $p->ID, '_gsb_downloads', (int) get_post_meta( $p->ID, '_gsb_downloads', true ) + 1 );
				update_post_meta( $p->ID, '_gsb_downloads_30d', (int) get_post_meta( $p->ID, '_gsb_downloads_30d', true ) + 1 );
				do_action( 'gend_builder_library_used', $slug, $source, $p->ID, $kind, $site );
			}
		}
	);
}

/* --------------------------------------------------------------------------------------------
 * Saved sections (per site).
 * ------------------------------------------------------------------------------------------ */

/**
 * One saved section as the builder lists it.
 *
 * @param WP_Post $p Post.
 * @return array
 */
function gend_builder_lib_saved_row( WP_Post $p ) {
	return array(
		'id'      => (string) $p->ID,
		'name'    => $p->post_title,
		'html'    => $p->post_content,
		'author'  => (int) $p->post_author,
		'created' => mysql2date( 'c', $p->post_date_gmt, false ),
	);
}

/**
 * This site's saved sections, newest first.
 *
 * @return array
 */
function gend_builder_lib_saved_list() {
	$posts = get_posts(
		array(
			'post_type'      => GEND_BUILDER_SAVED_CPT,
			'post_status'    => 'private',
			'posts_per_page' => 300,
			'orderby'        => 'date',
			'order'          => 'DESC',
		)
	);
	return array_map( 'gend_builder_lib_saved_row', $posts );
}

/**
 * One-time move of the old option list (gend_builder_patterns) into gsb_saved posts.
 */
function gend_builder_lib_saved_migrate() {
	$list = get_option( 'gend_builder_patterns', array() );
	if ( ! is_array( $list ) || ! $list ) {
		return;
	}
	// add_option fails when the flag exists: the copy runs once per site, even with two requests at the same time.
	if ( ! add_option( 'gend_builder_patterns_migrated', gmdate( 'c' ), '', false ) ) {
		return;
	}
	// The sections were filtered when they were first saved; copy them byte for byte.
	$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	if ( $kses ) {
		kses_remove_filters();
	}
	foreach ( array_reverse( $list ) as $item ) {
		if ( empty( $item['html'] ) ) {
			continue;
		}
		wp_insert_post(
			wp_slash(
				array(
					'post_type'    => GEND_BUILDER_SAVED_CPT,
					'post_status'  => 'private',
					'post_title'   => isset( $item['name'] ) ? sanitize_text_field( $item['name'] ) : 'Saved section',
					'post_content' => (string) $item['html'],
					'post_author'  => isset( $item['author'] ) ? (int) $item['author'] : get_current_user_id(),
					'post_date'    => isset( $item['created'] ) ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', strtotime( $item['created'] ) ) ) : current_time( 'mysql' ),
				)
			)
		);
	}
	if ( $kses ) {
		kses_init_filters();
	}
	// The old option stays as it was, so a rollback of the builder still lists these sections.
}

/* --------------------------------------------------------------------------------------------
 * Canvas preview of one variant (hover preview in the library panel).
 * ------------------------------------------------------------------------------------------ */

add_action(
	'template_redirect',
	static function () {
		// phpcs:disable WordPress.Security.NonceVerification -- checked right below.
		if ( empty( $_REQUEST['gsb_canvas'] ) || 'lib' !== $_REQUEST['gsb_canvas'] ) {
			return;
		}
		$nonce = isset( $_REQUEST['_gsbn'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_gsbn'] ) ) : '';
		$slug  = isset( $_REQUEST['gsb_lib'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['gsb_lib'] ) ) : '';
		$dev   = isset( $_REQUEST['dev'] ) && in_array( $_REQUEST['dev'], array( 'd', 't', 'm' ), true ) ? $_REQUEST['dev'] : 'd';
		// phpcs:enable
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) || ! wp_verify_nonce( $nonce, 'gsb_canvas_lib' ) ) {
			status_header( 403 );
			exit( 'Not allowed.' );
		}
		$v = gend_builder_lib_variant( $slug );
		if ( is_wp_error( $v ) ) {
			status_header( 404 );
			exit( esc_html( $v->get_error_message() ) );
		}
		gend_builder_lib_preview_page( $v, $dev );
		exit;
	},
	-1
);

/**
 * Prints the stand-alone preview page of one variant (the editor's hover preview and the public showcase).
 *
 * @param array  $v      Variant payload (gend_builder_lib_variant()).
 * @param string $dev    d|t|m.
 * @param array  $opts   head (extra CSS/markup for the head), classes (extra body classes), cache (public cache headers).
 */
function gend_builder_lib_preview_page( array $v, $dev, array $opts = array() ) {
	$head_extra    = isset( $opts['head'] ) ? (string) $opts['head'] : '';
	$extra_classes = isset( $opts['classes'] ) ? (array) $opts['classes'] : array();
	$cache         = ! empty( $opts['cache'] );
	// Runtimes decide from these that the preview is a front canvas (scripts on).
	$_REQUEST['gsb_mode'] = 'front';
	$_GET['gsb_mode']     = 'front';
	if ( $cache ) {
		header( 'Cache-Control: public, max-age=600' );
	} else {
		nocache_headers();
	}
	header( 'X-Robots-Tag: noindex' );
	show_admin_bar( false );
	add_filter( 'show_admin_bar', '__return_false', 99 );
	list( $css, $cv ) = gend_builder_asset( 'assets/css/gsb-front.css' );
	list( $js, $jv )  = gend_builder_asset( 'assets/js/gsb-front.js' );
	wp_enqueue_style( 'gend-builder-front', $css, array(), $cv );
	wp_enqueue_script( 'gend-builder-front', $js, array(), $jv, array( 'in_footer' => true ) );
	$html = '<!-- wp:html -->' . $v['html'] . '<!-- /wp:html -->';
	$body = function_exists( 'gend_builder_render_built' ) ? gend_builder_render_built( $html ) : do_shortcode( do_blocks( $html ) );
	$classes = implode( ' ', array_map( 'sanitize_html_class', array_diff( get_body_class( array_merge( array( 'gsb-canvas-body', 'gsb-mode-front', 'gsb-lib-preview', 'gsb-dev-' . $dev ), $extra_classes ) ), array( 'logged-in', 'admin-bar' ) ) ) );
	?><!DOCTYPE html>
<html <?php language_attributes(); ?> class="gsb-front gsb-lib">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<?php wp_head(); ?>
<?php echo $head_extra; // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- fixed CSS from this file. ?>
<style id="gsb-lib-css">
html { scroll-behavior: auto !important; scrollbar-width: none; }
html::-webkit-scrollbar { display: none; }
body.gsb-canvas-body { margin: 0; min-height: 100vh; }
body.gsb-canvas-body > :not(.wp-site-blocks):not(script):not(style):not(link) { display: none !important; }
.gsb-canvas-main { margin: 0 !important; padding: 0 !important; }
#gsb-root { min-height: 0; padding-top: 0 !important; padding-bottom: 0 !important; margin-top: 0 !important; }
.gsb-lib-stage { display: flex; flex-direction: column; justify-content: center; min-height: 100vh; }
.gsb-lib-stage > #gsb-root > :only-child:not(section):not(.alignfull) { margin: 48px auto; max-width: min(1100px, 92vw); }
</style>
</head>
<body class="<?php echo esc_attr( $classes ); ?>">
<div class="wp-site-blocks">
<main class="wp-block-group gsb-canvas-main gsb-lib-stage">
<div id="gsb-root" class="entry-content wp-block-post-content has-global-padding is-layout-constrained wp-block-post-content-is-layout-constrained">
<?php echo $body; // phpcs:ignore WordPress.Security.EscapingOutput.OutputNotEscaped -- rendered template (stored HTML is cleaned on save). ?>
</div>
</main>
</div>
<?php wp_footer(); ?>
</body>
</html>
	<?php
}

/* --------------------------------------------------------------------------------------------
 * Builder: config + panel script.
 * ------------------------------------------------------------------------------------------ */

/**
 * Config the library panel reads (window.GSB_LIBRARY).
 *
 * @return array
 */
function gend_builder_lib_config() {
	$uid = get_current_user_id();
	return (array) apply_filters(
		'gend_builder_library_config',
		array(
			'rest'        => esc_url_raw( rest_url( GEND_BUILDER_LIB_NS . '/library' ) ),
			'previewUrl'  => add_query_arg(
				array(
					'gsb_canvas' => 'lib',
					'_gsbn'      => wp_create_nonce( 'gsb_canvas_lib' ),
				),
				home_url( '/' )
			),
			'registry'    => gend_builder_lib_is_registry(),
			'inProcess'   => gend_builder_lib_registry_blog() > 0,
			'remote'      => gend_builder_lib_remote_base(),
			'canManage'   => gend_builder_lib_can_manage(),
			'siteScheme'  => gend_builder_lib_site_scheme(),
			'favs'        => array_values( array_filter( (array) get_user_meta( $uid, 'gsb_lib_fav', true ), 'gend_builder_lib_is_slug' ) ),
			'recent'      => array_values( array_filter( (array) get_user_meta( $uid, 'gsb_lib_recent', true ), 'gend_builder_lib_is_slug' ) ),
			'gallery'     => gend_builder_lib_remote_base() . '/canvas-blocks/',
			'editUrl'     => gend_builder_lib_is_registry() ? admin_url( 'post.php?action=edit&post=' ) : '',
			'devWidths'   => array( 'd' => 1280, 't' => 834, 'm' => 390 ),
		)
	);
}

add_action(
	'admin_enqueue_scripts',
	static function () {
		if ( ! wp_script_is( 'gend-builder', 'enqueued' ) ) {
			return;
		}
		list( $css, $cv ) = gend_builder_asset( 'assets/builder/builder-library.css' );
		list( $js, $jv )  = gend_builder_asset( 'assets/builder/builder-library.js' );
		wp_enqueue_style( 'gend-builder-library', $css, array( 'gend-builder' ), $cv );
		wp_enqueue_script( 'gend-builder-library', $js, array( 'gend-builder' ), $jv, true );
		wp_add_inline_script( 'gend-builder-library', 'window.GSB_LIBRARY = ' . wp_json_encode( gend_builder_lib_config() ) . ';', 'before' );
	},
	999
);

/* --------------------------------------------------------------------------------------------
 * Registry admin: template details meta box (registry site only).
 * ------------------------------------------------------------------------------------------ */

add_action(
	'add_meta_boxes_' . GEND_BUILDER_LIB_CPT,
	static function () {
		add_meta_box(
			'gsb-template-details',
			'Template details',
			static function ( $post ) {
				$get = static function ( $k, $def = '' ) use ( $post ) {
					$v = get_post_meta( $post->ID, $k, true );
					return '' === $v || null === $v ? $def : $v;
				};
				wp_nonce_field( 'gsb_tpl_meta_' . $post->ID, 'gsb_tpl_meta_nonce' );
				$fam = get_the_terms( $post, GEND_BUILDER_LIB_TAX );
				$fam = $fam && ! is_wp_error( $fam ) ? $fam[0] : null;
				echo '<p><b>Slug:</b> <code>' . esc_html( ( $fam ? $fam->slug : '?' ) . '/' . $post->post_name ) . '</code> &nbsp; <b>Role:</b> ' . esc_html( $get( '_gsb_role', gend_builder_lib_role_of( $post->post_content ) ) ) . ' &nbsp; <b>Uses:</b> ' . (int) $get( '_gsb_downloads', 0 ) . '</p>';
				$f = static function ( $k, $label, $type = 'text', $rows = 3, $opts = array() ) use ( $get ) {
					echo '<p><label style="display:block;font-weight:600;margin:8px 0 4px">' . esc_html( $label ) . '</label>';
					$v = $get( $k );
					if ( 'textarea' === $type ) {
						echo '<textarea name="' . esc_attr( $k ) . '" rows="' . (int) $rows . '" style="width:100%;font-family:monospace">' . esc_textarea( (string) $v ) . '</textarea>';
					} elseif ( 'select' === $type ) {
						echo '<select name="' . esc_attr( $k ) . '">';
						foreach ( $opts as $ov => $ol ) {
							echo '<option value="' . esc_attr( $ov ) . '"' . selected( (string) $v, (string) $ov, false ) . '>' . esc_html( $ol ) . '</option>';
						}
						echo '</select>';
					} else {
						echo '<input type="' . esc_attr( $type ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '" style="width:100%">';
					}
					echo '</p>';
				};
				$f( '_gsb_schema', 'Settings schema (JSON: {"fields":[…],"slots":[…],"features":[…]}; merged over the family schema)', 'textarea', 10 );
				$f( '_gsb_features', 'Runtime modules (comma separated, e.g. acc,count)' );
				$f( '_gsb_version', 'Version', 'number' );
				$f( '_gsb_scheme', 'Scheme', 'select', 0, array( 'auto' => 'Auto', 'light' => 'Light', 'dark' => 'Dark' ) );
				$f( '_gsb_source', 'Source (static or live:<block>)' );
				$f( '_gsb_role', 'Role', 'select', 0, array( '' => 'From the HTML', 'page' => 'Page', 'section' => 'Section', 'container' => 'Container', 'widget' => 'Widget' ) );
				$f( '_gsb_thumb', 'Thumbnail (attachment id, image URL, inline <svg> or [[x,y,w,h],…] rects)', 'textarea', 2 );
				$f( '_gsb_howto', 'How to use it on the canvas', 'textarea', 5 );
				$f( '_gsb_prompt', 'Authoring prompt (members copy this)', 'textarea', 6 );
				$f( '_gsb_demo', 'Demo content (JSON)', 'textarea', 3 );
				$f( '_gsb_post', 'Blog post id (the variant\'s showcase post)', 'number' );
			},
			GEND_BUILDER_LIB_CPT,
			'normal',
			'high'
		);
	}
);

add_action(
	'save_post_' . GEND_BUILDER_LIB_CPT,
	static function ( $post_id ) {
		if ( ! isset( $_POST['gsb_tpl_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['gsb_tpl_meta_nonce'] ) ), 'gsb_tpl_meta_' . $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! gend_builder_lib_can_manage() ) {
			return;
		}
		foreach ( array_keys( gend_builder_lib_meta_keys() ) as $k ) {
			if ( ! isset( $_POST[ $k ] ) || in_array( $k, array( '_gsb_downloads', '_gsb_downloads_30d' ), true ) ) {
				continue;
			}
			$v = wp_unslash( $_POST[ $k ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per key below.
			switch ( $k ) {
				case '_gsb_schema':
					$v = '' === trim( (string) $v ) ? '' : wp_json_encode( gend_builder_lib_schema_decode( $v ) );
					break;
				case '_gsb_version':
				case '_gsb_post':
					$v = (int) $v;
					break;
				case '_gsb_scheme':
					$v = in_array( $v, array( 'auto', 'light', 'dark' ), true ) ? $v : 'auto';
					break;
				case '_gsb_role':
					$v = in_array( $v, array( '', 'page', 'section', 'container', 'widget' ), true ) ? $v : '';
					break;
				case '_gsb_features':
				case '_gsb_source':
					$v = sanitize_text_field( (string) $v );
					break;
				default:
					$v = (string) $v;
			}
			update_post_meta( $post_id, $k, is_string( $v ) ? wp_slash( $v ) : $v );
		}
		// The stored HTML never carries scripts (the owner's own edits included).
		static $cleaning = false;
		$p = get_post( $post_id );
		if ( ! $cleaning && $p && gend_builder_lib_clean_html( $p->post_content ) !== trim( $p->post_content ) ) {
			$cleaning = true;
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wp_slash( gend_builder_lib_clean_html( $p->post_content ) ),
				)
			);
			$cleaning = false;
		}
	},
	20
);

if ( file_exists( __DIR__ . '/library-showcase.php' ) ) {
	require_once __DIR__ . '/library-showcase.php';
}
// Round 4: template settings and content on the server (Leo's library tools).
if ( file_exists( __DIR__ . '/library-apply.php' ) ) {
	require_once __DIR__ . '/library-apply.php';
}
// Round 8: template use on web apps, reported to gend.me (signed).
if ( file_exists( __DIR__ . '/library-usage.php' ) ) {
	require_once __DIR__ . '/library-usage.php';
}
// Round 8b: checks for blocks Leo designs from a template ("make me a variant").
if ( file_exists( __DIR__ . '/library-make.php' ) ) {
	require_once __DIR__ . '/library-make.php';
}
