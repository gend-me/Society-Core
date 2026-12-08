<?php
/**
 * Design Studio chat tools: the gend.me chat bar can find and change any part
 * of the theme the Design Studio lists, the same way the studio does.
 *
 *   app_studio_map          every studio section and item, what it is and which tool changes it;
 *   app_studio_item_read    one item: a template or part's block markup and the live blocks in it,
 *                           or a live-data feature's settings (colours, sections, options, wording);
 *   app_studio_item_save    replace a template or template part (header, footer, 404, store pages,
 *                           archives, dashboard page layouts...) - previous version kept as a revision;
 *   app_live_block_update   change one block's settings inside a template or part;
 *   app_component_style_save the site-wide look of a live-data feature (all its blocks and pages);
 *   app_palette_save        add, change or remove brand colours;
 *   app_fonts_save          fonts, sizes and weights for headings, body text, links and buttons.
 *
 * The studio sends the item that is open with each chat message (assets/design-studio.js
 * window.gsChatPageContext), so "this" and "here" mean that item.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_SCT_MAX_CONTENT = 30000;

/**
 * How the chat changes each kind of studio item.
 *
 * @param array $it Studio item.
 * @return string
 */
function gend_society_sct_how( array $it ) {
	$panels = array(
		'logo'              => 'app_site_identity_save (site_logo); dark and brand logos are set in the studio',
		'favicon'           => 'app_site_identity_save (site_icon)',
		'site-name'         => 'app_site_identity_save (title, description)',
		'palettes'          => 'app_palette_save',
		'fonts'             => 'app_fonts_save',
		'brand-voice'       => 'app_brand_kit_save part voice',
		'brand-style'       => 'app_brand_kit_save part style',
		'brand-cast'        => 'app_brand_kit_save part cast',
		'sidebars'          => 'app_sidebar_save',
		'social-pages'      => 'app_social_page_action, app_social_header_save, app_social_layout_save, app_social_tab_content_save',
		'dashboard-presets' => 'app_component_style_save for each feature in this section',
		'account-dashboard' => 'app_component_style_save tag woocommerce_my_account; layout with app_studio_item_save slug page-wc-account',
		'shortcode'         => 'place its block in a template (app_studio_item_save / app_live_block_update); site-wide look with app_component_style_save',
	);
	switch ( $it['kind'] ) {
		case 'template':
		case 'part':
			return 'app_studio_item_read then app_studio_item_save (whole layout) or app_live_block_update (one block\'s settings)';
		case 'templates':
			return 'app_studio_item_save with type template and the page template\'s slug';
		case 'taxtemplates':
			return 'app_taxonomy_template_save';
		case 'producttemplates':
			return 'app_product_template_save; design one with app_studio_item_save';
		case 'panel':
			return $panels[ $it['panel'] ?? '' ] ?? 'change it in the Design Studio';
		default:
			return 'a settings screen: change it in the Design Studio';
	}
}

/**
 * The studio's items, flat, with what each one is.
 *
 * @return array[]
 */
function gend_society_sct_items() {
	if ( ! function_exists( 'gend_society_studio_sections' ) ) {
		return array();
	}
	$out = array();
	foreach ( gend_society_studio_sections() as $s ) {
		foreach ( $s['groups'] as $g ) {
			$flat = array();
			foreach ( $g['items'] as $it ) {
				if ( 'group' === $it['kind'] && ! empty( $it['parts'] ) ) {
					foreach ( $it['parts'] as $part ) {
						$part['label'] = $it['label'] . ' › ' . $part['label'];
						$flat[]        = $part;
					}
				} else {
					$flat[] = $it;
				}
			}
			foreach ( $flat as $it ) {
				$row = array(
					'item'    => $s['id'] . '/' . $it['id'],
					'section' => $s['label'],
					'group'   => $g['label'] ?? '',
					'label'   => $it['label'],
					'kind'    => $it['kind'],
				);
				if ( in_array( $it['kind'], array( 'template', 'part' ), true ) ) {
					$row['slug'] = $it['slug'];
				}
				if ( ! empty( $it['tag'] ) ) {
					// Features are named by their GenD block, never by the plugin code behind them.
					$block          = function_exists( 'gend_society_lb_block_for_tag' ) ? gend_society_lb_block_for_tag( $it['tag'] ) : '';
					$row['feature'] = $block ? preg_replace( '#^gend-society/(live-)?#', '', $block ) : $it['tag'];
					if ( $block ) {
						$row['block'] = $block;
					}
				}
				$row['how'] = gend_society_sct_how( $it );
				$out[]      = $row + array( '_raw' => $it );
			}
		}
	}
	return $out;
}

/**
 * The internal tag of a feature named by app_studio_map (its block slug, e.g. leaderboard or sales-affiliate-link).
 *
 * @param string $feature Feature.
 * @return string '' when unknown.
 */
function gend_society_sct_feature_tag( $feature ) {
	$feature = sanitize_key( (string) $feature );
	foreach ( gend_society_sct_items() as $row ) {
		if ( isset( $row['feature'] ) && $row['feature'] === $feature ) {
			return (string) $row['_raw']['tag'];
		}
	}
	if ( function_exists( 'gend_society_lb_registry' ) ) {
		$reg = gend_society_lb_registry();
		if ( isset( $reg[ $feature ] ) ) {
			return $reg[ $feature ]['tag'];
		}
	}
	if ( function_exists( 'gend_society_sb_blocks' ) && 0 === strpos( $feature, 'sales-' ) ) {
		$sb = gend_society_sb_blocks();
		$k  = substr( $feature, 6 );
		if ( isset( $sb[ $k ] ) ) {
			return $sb[ $k ];
		}
	}
	return '';
}

/**
 * Finds a studio item by "section/item", item id or label.
 *
 * @param string $key Item.
 * @return array|null
 */
function gend_society_sct_find( $key ) {
	$key = strtolower( trim( (string) $key ) );
	foreach ( gend_society_sct_items() as $row ) {
		if ( strtolower( $row['item'] ) === $key || strtolower( $row['_raw']['id'] ) === $key || strtolower( $row['label'] ) === $key ) {
			return $row;
		}
	}
	return null;
}

/**
 * The template or part an argument set names: item, or type + slug.
 *
 * @param array $a item | type (template|part) + slug.
 * @return array|WP_Error [ type wp_template|wp_template_part, slug, label ].
 */
function gend_society_sct_target( array $a ) {
	if ( ! empty( $a['item'] ) ) {
		$row = gend_society_sct_find( $a['item'] );
		if ( ! $row ) {
			return new WP_Error( 'gs_sct', 'There is no such Design Studio item. Call app_studio_map for the list.' );
		}
		if ( ! in_array( $row['kind'], array( 'template', 'part' ), true ) ) {
			return new WP_Error( 'gs_sct', '"' . $row['label'] . '" is not a layout. Change it with: ' . $row['how'] . '.' );
		}
		return array(
			'type'  => 'part' === $row['kind'] ? 'wp_template_part' : 'wp_template',
			'slug'  => $row['slug'],
			'label' => $row['label'],
		);
	}
	$slug = sanitize_title( (string) ( $a['slug'] ?? '' ) );
	if ( '' === $slug ) {
		return new WP_Error( 'gs_sct', 'Name the item, or the type and slug.' );
	}
	return array(
		'type'  => 'part' === ( $a['type'] ?? '' ) ? 'wp_template_part' : 'wp_template',
		'slug'  => $slug,
		'label' => $slug,
	);
}

/**
 * The template's current block template (saved copy, else the theme's or plugin's).
 *
 * @param array $t Target.
 * @return WP_Block_Template|null
 */
function gend_society_sct_template( array $t ) {
	$tpl = get_block_template( get_stylesheet() . '//' . $t['slug'], $t['type'] );
	if ( ! $tpl ) {
		// Plugin templates (gend-society//page-wallet...) until the site has its own copy.
		foreach ( get_block_templates( array( 'slug__in' => array( $t['slug'] ) ), $t['type'] ) as $x ) {
			$tpl = $x;
			break;
		}
	}
	return $tpl ? $tpl : null;
}

/** The site's own saved copy (post), if any. */
function gend_society_sct_post( array $t ) {
	$posts = get_posts(
		array(
			'post_type'      => $t['type'],
			'post_status'    => array( 'publish', 'draft' ),
			'name'           => $t['slug'],
			'posts_per_page' => 1,
			'no_found_rows'  => true,
			'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'taxonomy' => 'wp_theme',
					'field'    => 'name',
					'terms'    => get_stylesheet(),
				),
			),
		)
	);
	return $posts ? $posts[0] : null;
}

/**
 * The dynamic and live blocks in some markup, in order (for app_live_block_update).
 *
 * @param array $blocks Parsed blocks.
 * @param array $out    Collected.
 * @return array
 */
function gend_society_sct_outline( array $blocks, array &$out = array() ) {
	foreach ( $blocks as $b ) {
		if ( empty( $b['blockName'] ) ) {
			continue;
		}
		$name = $b['blockName'];
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( 0 === strpos( $name, 'gend-society/' ) || 0 === strpos( $name, 'gdc-blocks/' ) || 0 === strpos( $name, 'woocommerce/' ) || ( $type && $type->is_dynamic() && 0 !== strpos( $name, 'core/' ) ) ) {
			$n = 0;
			foreach ( $out as $o ) {
				$n += $o['block'] === $name ? 1 : 0;
			}
			$out[] = array(
				'block' => $name,
				'index' => $n,
				'title' => $type && $type->title ? $type->title : $name,
				'attrs' => $b['attrs'],
			);
		}
		if ( ! empty( $b['innerBlocks'] ) ) {
			gend_society_sct_outline( $b['innerBlocks'], $out );
		}
	}
	return $out;
}

/**
 * Saves a template or part as the site's own copy (a revision keeps the previous one).
 *
 * @param array  $t       Target.
 * @param string $content Block markup.
 * @return array
 */
function gend_society_sct_write( array $t, $content ) {
	$content = (string) $content;
	if ( '' === trim( $content ) || false === strpos( $content, '<!-- wp:' ) ) {
		return array( 'error' => 'Send block markup (<!-- wp:... --> comments), as app_studio_item_read returns it.' );
	}
	$post = gend_society_sct_post( $t );
	if ( $post ) {
		$id = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $content,
				)
			),
			true
		);
	} else {
		$tpl  = gend_society_sct_template( $t );
		$data = array(
			'post_type'    => $t['type'],
			'post_status'  => 'publish',
			'post_name'    => $t['slug'],
			'post_title'   => $tpl && $tpl->title ? $tpl->title : $t['label'],
			'post_excerpt' => $tpl && $tpl->description ? $tpl->description : '',
			'post_content' => $content,
			'tax_input'    => array( 'wp_theme' => array( get_stylesheet() ) ),
		);
		$id   = wp_insert_post( wp_slash( $data ), true );
		if ( ! is_wp_error( $id ) ) {
			wp_set_object_terms( $id, get_stylesheet(), 'wp_theme' );
			if ( 'wp_template_part' === $t['type'] ) {
				wp_set_object_terms( $id, $tpl && $tpl->area ? $tpl->area : 'uncategorized', 'wp_template_part_area' );
			}
		}
	}
	if ( is_wp_error( $id ) ) {
		return array( 'error' => $id->get_error_message() );
	}
	$saved = get_post( $id );
	update_post_meta( $id, '_gs_chat_hash', md5( (string) $saved->post_content ) );
	return array(
		'saved'    => true,
		'id'       => get_stylesheet() . '//' . $t['slug'],
		'type'     => $t['type'],
		'modified' => $saved->post_modified_gmt,
		'note'     => 'The previous version is kept as a revision.',
	);
}

/**
 * Confirm before replacing a layout someone designed (changed since the chat last saved it).
 *
 * @param array $a Arguments.
 * @return string write|confirm
 */
function gend_society_sct_save_risk( array $a ) {
	$t = gend_society_sct_target( $a );
	if ( is_wp_error( $t ) ) {
		return 'write';
	}
	$post = gend_society_sct_post( $t );
	if ( ! $post ) {
		return 'write';
	}
	return md5( (string) $post->post_content ) === (string) get_post_meta( $post->ID, '_gs_chat_hash', true ) ? 'write' : 'confirm';
}

/**
 * Merges new settings into a block's attributes (objects one level deep).
 *
 * @param array $old Attributes.
 * @param array $new Changes; null removes a setting.
 * @return array
 */
function gend_society_sct_merge_attrs( array $old, array $new ) {
	foreach ( $new as $k => $v ) {
		if ( null === $v ) {
			unset( $old[ $k ] );
		} elseif ( is_array( $v ) && isset( $old[ $k ] ) && is_array( $old[ $k ] ) && array_keys( $v ) !== range( 0, count( $v ) - 1 ) ) {
			$old[ $k ] = array_merge( $old[ $k ], $v );
		} else {
			$old[ $k ] = $v;
		}
	}
	return $old;
}

/**
 * Changes the attributes of the index-th block named $name (depth-first).
 *
 * @param array  $blocks Parsed blocks (by reference).
 * @param string $name   Block name.
 * @param int    $index  Which one (0 = first).
 * @param array  $attrs  Changes.
 * @param int    $seen   Counter.
 * @return bool
 */
function gend_society_sct_set_attrs( array &$blocks, $name, $index, array $attrs, &$seen = 0 ) {
	foreach ( $blocks as &$b ) {
		if ( ( $b['blockName'] ?? '' ) === $name ) {
			if ( $seen === $index ) {
				$b['attrs'] = gend_society_sct_merge_attrs( (array) $b['attrs'], $attrs );
				return true;
			}
			++$seen;
		}
		if ( ! empty( $b['innerBlocks'] ) && gend_society_sct_set_attrs( $b['innerBlocks'], $name, $index, $attrs, $seen ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The user's global styles as [ id, settings, styles ].
 *
 * @return array|WP_Error
 */
function gend_society_sct_gs() {
	$id = class_exists( 'WP_Theme_JSON_Resolver' ) ? (int) WP_Theme_JSON_Resolver::get_user_global_styles_post_id() : 0;
	if ( ! $id ) {
		return new WP_Error( 'gs_sct', 'This theme has no global styles.' );
	}
	$data = json_decode( (string) get_post_field( 'post_content', $id ), true );
	$data = is_array( $data ) ? $data : array();
	return array( $id, isset( $data['settings'] ) ? (array) $data['settings'] : array(), isset( $data['styles'] ) ? (array) $data['styles'] : array() );
}

/** Saves global styles through REST (caches cleared as the editor does). */
function gend_society_sct_gs_save( $id, array $settings, array $styles ) {
	$r = gend_society_chat_tools_rest_json(
		'POST',
		'/wp/v2/global-styles/' . (int) $id,
		array(
			'settings' => (object) $settings,
			'styles'   => (object) $styles,
		)
	);
	return isset( $r['error'] ) ? $r : array( 'saved' => true );
}

add_filter(
	'gend_society_chat_tools',
	static function ( array $tools ) {
		$str   = array( 'type' => 'string' );
		$num   = array( 'type' => 'number' );
		$obj   = array( 'type' => 'object' );
		$theme = array( 'site-editor.php', 'gs-design-studio' );
		$item  = array(
			'type'        => 'string',
			'description' => 'A Design Studio item from app_studio_map, such as "store/page-checkout" or "app/header".',
		);
		$ttype = array(
			'type' => 'string',
			'enum' => array( 'template', 'part' ),
		);
		$add   = static function ( $name, $description, $parameters, $risk, $cap, $run, $risk_for = null ) use ( &$tools, $theme ) {
			$area           = 'app.theme_builder';
			$pages          = $theme;
			$tools[ $name ] = compact( 'name', 'description', 'parameters', 'area', 'pages', 'risk', 'cap', 'run', 'risk_for' );
		};

		$add(
			'app_studio_map',
			'The Design Studio (theme builder): every part of the site\'s design - branding, header, footer, page and store templates, account, sales, project, wallet and social pages - with what each item is, its live block and which tool changes it. Start here for any request to change how part of the site looks or what it shows.',
			array(),
			'read',
			'edit_theme_options',
			static function () {
				// Every live-data block, also those not listed as a studio item (store plans, spend summary...).
				$blocks = array();
				if ( function_exists( 'gend_society_lb_registry' ) ) {
					foreach ( gend_society_lb_registry() as $slug => $b ) {
						$blocks[] = array(
							'block'   => 'gend-society/live-' . $slug,
							'feature' => $slug,
							'title'   => function_exists( 'gend_society_lb_title' ) ? gend_society_lb_title( $b['tag'] ) : $slug,
						);
					}
				}
				return array(
					'blocks' => $blocks,
					'items'  => array_map(
						static function ( $r ) {
							unset( $r['_raw'] );
							return $r;
						},
						gend_society_sct_items()
					),
					'note'  => 'Live-data features are gend-society/live-* (and sales-*) blocks. Each has these settings: heading, headingLevel, emptyMessage, atts (the feature\'s own options), visibility {who: all|in|out, roles[]}, custom {colors{role:#hex}, hide[section keys], ownHide, texts{shown text: new text}, css}, plus style/backgroundColor/textColor/fontSize like any block.',
				);
			}
		);

		$add(
			'app_studio_item_read',
			'Read one Design Studio item. A layout (template or part) returns its block markup, the live blocks in it with their settings, and when it was last changed. A live-data feature returns its block, its colour roles, sections, options and wording, and the site-wide look it has now.',
			array(
				'item' => $item,
				'type' => $ttype,
				'slug' => $str,
			),
			'read',
			'edit_theme_options',
			static function ( $a ) {
				$row = ! empty( $a['item'] ) ? gend_society_sct_find( $a['item'] ) : null;
				if ( $row && ! empty( $row['feature'] ) && ! in_array( $row['kind'], array( 'template', 'part' ), true ) ) {
					$tag  = (string) $row['_raw']['tag'];
					$info = function_exists( 'gend_society_scx_rest_get' ) ? gend_society_chat_tools_rest( 'GET', '/gend-society/v1/studio/shortcode-custom', array( 'tag' => $tag ) ) : array();
					return array(
						'item'      => $row['item'],
						'label'     => $row['label'],
						'block'     => $row['block'] ?? '',
						'options'   => function_exists( 'gend_society_lb_feature_atts' ) ? gend_society_lb_feature_atts( $tag ) : array(),
						'colors'    => $info['colors'] ?? array(),
						'sections'  => isset( $info['sections'] ) ? array_map(
							static function ( $s ) {
								return array_intersect_key( (array) $s, array_flip( array( 'key', 'label' ) ) );
							},
							(array) $info['sections']
						) : array(),
						'wording'   => $info['texts'] ?? array(),
						'site_look' => $info['settings'] ?? array(),
						'how'       => $row['how'],
					);
				}
				$t = gend_society_sct_target( $a );
				if ( is_wp_error( $t ) ) {
					return array( 'error' => $t->get_error_message() );
				}
				$tpl = gend_society_sct_template( $t );
				if ( ! $tpl ) {
					return array( 'error' => 'That layout does not exist yet. Save it with app_studio_item_save to create it.' );
				}
				$post    = gend_society_sct_post( $t );
				$content = (string) $tpl->content;
				$out     = array(
					'id'          => $tpl->id,
					'type'        => $t['type'],
					'slug'        => $t['slug'],
					'title'       => $tpl->title,
					'customised'  => 'custom' === $tpl->source,
					'modified'    => $post ? $post->post_modified_gmt : '',
					'live_blocks' => gend_society_sct_outline( parse_blocks( $content ) ),
				);
				if ( strlen( $content ) > GEND_SOCIETY_SCT_MAX_CONTENT ) {
					$out['content_truncated'] = true;
					$out['note']              = 'Too long to read whole: change blocks with app_live_block_update.';
				} else {
					$out['content'] = $content;
				}
				return $out;
			}
		);

		$add(
			'app_studio_item_save',
			'Replace a Design Studio layout (template or template part: header, footer, 404, store pages, blog and archive templates, dashboard page layouts...) with new block markup. Read it first and send the whole layout; pass modified from the read so a change made since is not lost. Live data goes in as gend-society/live-* blocks. Replacing a layout someone designed needs their confirmation; the previous version is kept as a revision.',
			array(
				'item'     => $item,
				'type'     => $ttype,
				'slug'     => $str,
				'content'  => $str,
				'modified' => array(
					'type'        => 'string',
					'description' => 'The modified value app_studio_item_read returned.',
				),
			),
			'write',
			'edit_theme_options',
			static function ( $a ) {
				$t = gend_society_sct_target( $a );
				if ( is_wp_error( $t ) ) {
					return array( 'error' => $t->get_error_message() );
				}
				$post = gend_society_sct_post( $t );
				if ( $post && ! empty( $a['modified'] ) && (string) $a['modified'] !== $post->post_modified_gmt ) {
					return array( 'error' => 'It was changed since you read it. Read it again and apply your change to the new version.' );
				}
				return gend_society_sct_write( $t, (string) ( $a['content'] ?? '' ) );
			},
			'gend_society_sct_save_risk'
		);

		$add(
			'app_live_block_update',
			'Change one block\'s settings inside a Design Studio layout without rewriting it: block is its name (from app_studio_item_read live_blocks), index which one of that name (0 = first), attrs the settings to change (objects such as custom, atts and visibility are merged; null removes a setting).',
			array(
				'item'  => $item,
				'type'  => $ttype,
				'slug'  => $str,
				'block' => $str,
				'index' => $num,
				'attrs' => $obj,
			),
			'write',
			'edit_theme_options',
			static function ( $a ) {
				$t = gend_society_sct_target( $a );
				if ( is_wp_error( $t ) ) {
					return array( 'error' => $t->get_error_message() );
				}
				$tpl = gend_society_sct_template( $t );
				if ( ! $tpl ) {
					return array( 'error' => 'That layout does not exist yet.' );
				}
				$name  = (string) ( $a['block'] ?? '' );
				$attrs = isset( $a['attrs'] ) && is_array( $a['attrs'] ) ? $a['attrs'] : array();
				if ( '' === $name || ! $attrs ) {
					return array( 'error' => 'Name the block and the settings to change.' );
				}
				$blocks = parse_blocks( (string) $tpl->content );
				if ( ! gend_society_sct_set_attrs( $blocks, $name, max( 0, (int) ( $a['index'] ?? 0 ) ), $attrs ) ) {
					return array( 'error' => 'That block is not in this layout. Read it with app_studio_item_read.' );
				}
				$r = gend_society_sct_write( $t, serialize_blocks( $blocks ) );
				if ( empty( $r['error'] ) ) {
					$r['block'] = $name;
				}
				return $r;
			}
		);

		$add(
			'app_component_style_save',
			'Save the site-wide look of a live-data feature (every block and page that shows it); feature is its name from app_studio_map, such as leaderboard or sales-affiliate-link. settings: colors {role: #hex}, hide [section keys], texts {shown text: new text}, css. It replaces that feature\'s whole look, so read it with app_studio_item_read first and keep the rest. {} resets it.',
			array(
				'feature'  => $str,
				'settings' => $obj,
			),
			'write',
			'edit_theme_options',
			static function ( $a ) {
				$tag = gend_society_sct_feature_tag( (string) ( $a['feature'] ?? '' ) );
				if ( '' === $tag ) {
					return array( 'error' => 'There is no such feature. app_studio_map lists them.' );
				}
				return gend_society_chat_tools_rest_json(
					'POST',
					'/gend-society/v1/studio/shortcode-custom',
					array(
						'tag'      => $tag,
						'settings' => isset( $a['settings'] ) && is_array( $a['settings'] ) ? $a['settings'] : array(),
					)
				);
			}
		);

		$add(
			'app_palette_save',
			'Add or change brand colours (colors: [{slug, name, color #hex}]; the main ones are base, contrast, brand-primary and brand-secondary) or remove added ones (remove: [slug]). Other colours are kept.',
			array(
				'colors' => array(
					'type'  => 'array',
					'items' => $obj,
				),
				'remove' => array(
					'type'  => 'array',
					'items' => $str,
				),
			),
			'write',
			'edit_theme_options',
			static function ( $a ) {
				$gs = gend_society_sct_gs();
				if ( is_wp_error( $gs ) ) {
					return array( 'error' => $gs->get_error_message() );
				}
				list( $id, $settings, $styles ) = $gs;
				$pal = $settings['color']['palette']['theme'] ?? null;
				if ( ! is_array( $pal ) ) {
					$theme = WP_Theme_JSON_Resolver::get_theme_data()->get_settings();
					$pal   = isset( $theme['color']['palette']['theme'] ) ? (array) $theme['color']['palette']['theme'] : array();
				}
				$by = array();
				foreach ( $pal as $c ) {
					$by[ $c['slug'] ] = $c;
				}
				foreach ( (array) ( $a['colors'] ?? array() ) as $c ) {
					$slug  = sanitize_title( (string) ( $c['slug'] ?? '' ) );
					$color = sanitize_hex_color( (string) ( $c['color'] ?? '' ) );
					if ( '' === $slug || ! $color ) {
						return array( 'error' => 'Each colour needs a slug and a #hex colour.' );
					}
					$by[ $slug ] = array(
						'slug'  => $slug,
						'name'  => sanitize_text_field( (string) ( $c['name'] ?? ( $by[ $slug ]['name'] ?? $slug ) ) ),
						'color' => $color,
					);
				}
				foreach ( (array) ( $a['remove'] ?? array() ) as $slug ) {
					if ( in_array( $slug, array( 'base', 'contrast', 'brand-primary', 'brand-secondary' ), true ) ) {
						return array( 'error' => 'The four main colours can be changed but not removed.' );
					}
					unset( $by[ sanitize_title( (string) $slug ) ] );
				}
				$settings['color']['palette']['theme'] = array_values( $by );
				$r                                     = gend_society_sct_gs_save( $id, $settings, $styles );
				return isset( $r['error'] ) ? $r : array(
					'saved'   => true,
					'palette' => array_values( $by ),
				);
			}
		);

		$add(
			'app_fonts_save',
			'Set the font, size, weight, line height or letter spacing of an element: element is body, heading, h1-h6, link, button or caption; fontFamily is a font slug the site has (app_global_styles lists them; a new Google font is added in Design Studio › Branding › Font Types); fontSize like 18px or 1.25rem. Omitted settings stay as they are; an empty value resets one.',
			array(
				'element'       => array(
					'type' => 'string',
					'enum' => array( 'body', 'heading', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'link', 'button', 'caption' ),
				),
				'fontFamily'    => $str,
				'fontSize'      => $str,
				'fontWeight'    => $str,
				'lineHeight'    => $str,
				'letterSpacing' => $str,
				'fontStyle'     => $str,
				'textTransform' => $str,
			),
			'write',
			'edit_theme_options',
			static function ( $a ) {
				$gs = gend_society_sct_gs();
				if ( is_wp_error( $gs ) ) {
					return array( 'error' => $gs->get_error_message() );
				}
				list( $id, $settings, $styles ) = $gs;
				$el = (string) ( $a['element'] ?? '' );
				if ( 'body' === $el ) {
					$typo = &$styles['typography'];
				} elseif ( in_array( $el, array( 'heading', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'link', 'button', 'caption' ), true ) ) {
					$typo = &$styles['elements'][ $el ]['typography'];
				} else {
					return array( 'error' => 'Name the element.' );
				}
				$typo = is_array( $typo ) ? $typo : array();
				if ( array_key_exists( 'fontFamily', $a ) ) {
					$slug = sanitize_title( (string) $a['fontFamily'] );
					if ( '' === $slug ) {
						unset( $typo['fontFamily'] );
					} else {
						$merged = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
						$found  = false;
						foreach ( (array) $merged as $origin ) {
							foreach ( (array) $origin as $f ) {
								if ( ( $f['slug'] ?? '' ) === $slug || sanitize_title( (string) ( $f['name'] ?? '' ) ) === $slug ) {
									$slug  = $f['slug'];
									$found = true;
								}
							}
						}
						if ( ! $found ) {
							return array( 'error' => 'This site does not have that font yet. Add it in Design Studio › Branding › Font Types, or pick one it has.' );
						}
						$typo['fontFamily'] = 'var:preset|font-family|' . $slug;
					}
				}
				foreach ( array( 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'fontStyle', 'textTransform' ) as $k ) {
					if ( ! array_key_exists( $k, $a ) ) {
						continue;
					}
					$v = trim( preg_replace( '/[^a-zA-Z0-9.%\-\s(),]/', '', (string) $a[ $k ] ) );
					if ( '' === $v ) {
						unset( $typo[ $k ] );
					} else {
						$typo[ $k ] = $v;
					}
				}
				unset( $typo );
				$r = gend_society_sct_gs_save( $id, $settings, $styles );
				return isset( $r['error'] ) ? $r : array(
					'saved'   => true,
					'element' => $el,
				);
			}
		);

		return $tools;
	},
	20
);
