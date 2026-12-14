<?php
/**
 * Live blocks: every live-data feature the Design Studio lists (wallets, points,
 * ranks, projects, jobs, bookings, store account parts, sales portals...) as a
 * block with the same full set of settings, so any part of a page or template
 * can be placed and customised in the visual builder.
 *
 * Every live block has:
 *   Content     an optional heading, and new wording for its headings and buttons;
 *   Layout      the feature's own options (read from its code), alignment, spacing;
 *   Sections    which of its parts show;
 *   Colours     its colour roles (accent, text, cards, borders...);
 *   Style       background, text colour, type size, border, radius and shadow (block supports);
 *   Visibility  everyone, signed-in members only or visitors only, and member roles;
 *   Empty state a message when it has nothing to show;
 *   Advanced    CSS for this block only.
 *
 * The Sales blocks (inc/sales-blocks.php) get the same settings. Colours, sections
 * and wording reuse the shortcode customiser (inc/shortcode-customizer.php):
 * the block's own choices apply on top of the site-wide ones.
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The live blocks: block slug => [ feature tag, category ].
 * Block names are fixed (content stores them); the titles come from the studio.
 *
 * @return array[]
 */
function gend_society_lb_registry() {
	$map = array(
		'gend-account'  => array(
			'purchase-options' => 'store_purchase_options',
			'store-plans'      => 'gend_shop_plans',
			'spend-summary'    => 'gend_shop_spend',
			'variation-cards'  => 'gend_variation_cards',
		),
		'gend-sales'    => array(
			'affiliate-portal'      => 'gend_cc_affiliate_portal',
			'affiliate-portal-full' => 'gend_cc_affiliate_portal_full',
			'smart-contracts'       => 'member_smart_contracts',
			'earnings-calculator'   => 'referral_earnings_calculator',
			'affiliate-register'    => 'gs_affiliate_register',
			'network-offer'         => 'gdc_affnet_offer',
			'network-offers'        => 'gdc_affnet_offers',
			'network-welcome'       => 'gdc_affnet_welcome',
		),
		'gend-projects' => array(
			'vendor-dashboard'      => 'psoo_vendor_dashboard',
			'project-dashboard'     => 'psoo_dashboard',
			'group-projects'        => 'psoo_pm_group_projects',
			'pm-groups'             => 'psoo_project_manager_groups',
			'proposal-showcase'     => 'psoo_proposal_showcase',
			'task-checkout'         => 'psoo_member_task_checkout',
			'project-directory'     => 'psoo_group_directory',
			'task-balance-checkout' => 'task_balance_checkout',
			'consultant-calculator' => 'project_consultant_calculator',
			'job-listings'          => 'em_careers',
			'application-status'    => 'em_application_status',
			'bookings'              => 'gend_bookings',
			'support-tickets'       => 'gend_my_tickets',
			'retainer-workspace'    => 'gend_retainer_page',
			'retainer-plans'        => 'gend_retainer_plans',
			'task-credit-rate'      => 'gend_task_credit_rate',
		),
		'gend-wallet'   => array(
			'wallet'                => 'gend_wallet',
			'points-wallet'         => 'psoo_wallet_dashboard',
			'balance-card'          => 'mycred_my_balance',
			'converted-balance'     => 'mycred_my_balance_converted',
			'total-balance'         => 'mycred_total_balance',
			'points-history'        => 'mycred_history',
			'transfer-points'       => 'mycred_transfer',
			'quick-send'            => 'mycred_send',
			'point-exchange'        => 'point_exchange_list',
			'transferable-points'   => 'transferable_points_list',
			'withdrawable-points'   => 'withdrawable_point_types',
			'reward-trigger'        => 'mycred_give',
			'redeem-coupon'         => 'mycred_load_coupon',
			'leaderboard'           => 'mycred_leaderboard',
			'leaderboard-position'  => 'mycred_leaderboard_position',
			'my-rank'               => 'mycred_my_rank',
			'my-ranks'              => 'mycred_my_ranks',
			'ranks-list'            => 'mycred_list_ranks',
			'rank-progress'         => 'mycred_rank_plus',
			'my-badges'             => 'mycred_my_badges',
			'badges'                => 'mycred_badges',
			'badges-list'           => 'mycred_badges_list',
			'chart-circulation'     => 'mycred_chart_circulation',
			'chart-gain-loss'       => 'mycred_chart_gain_loss',
			'chart-top-balances'    => 'mycred_chart_top_balances',
			'chart-balance-history' => 'mycred_chart_balance_history',
			'referral-stats'        => 'mycred_referral_stats',
			'point-cards'           => 'view_member_point_types',
		),
	);
	$out = array();
	foreach ( $map as $cat => $items ) {
		foreach ( $items as $slug => $tag ) {
			if ( shortcode_exists( $tag ) ) {
				$out[ $slug ] = array(
					'tag'      => $tag,
					'category' => $cat,
				);
			}
		}
	}
	/**
	 * Filters the live blocks (slug => [ tag, category ]).
	 *
	 * @param array[] $out Live blocks.
	 */
	return apply_filters( 'gend_society_live_blocks', $out );
}

/**
 * The live block name for a feature tag ('' when it has none). Sales blocks included.
 *
 * @param string $tag Feature (shortcode) tag.
 * @return string
 */
function gend_society_lb_block_for_tag( $tag ) {
	foreach ( gend_society_lb_registry() as $slug => $b ) {
		if ( $b['tag'] === $tag ) {
			return 'gend-society/live-' . $slug;
		}
	}
	if ( function_exists( 'gend_society_sb_blocks' ) ) {
		$slug = array_search( $tag, gend_society_sb_blocks(), true );
		if ( false !== $slug ) {
			return 'gend-society/sales-' . $slug;
		}
	}
	return '';
}

/**
 * Live blocks whose feature prints plain, unstyled markup, so the block gives it the GenD look.
 * The designed dashboards (wallet, points wallet, sales, projects) keep their own.
 *
 * @return string[] Block slugs.
 */
function gend_society_lb_plain() {
	return (array) apply_filters(
		'gend_society_live_blocks_plain',
		array( 'balance-card', 'converted-balance', 'total-balance', 'points-history', 'transfer-points', 'quick-send', 'reward-trigger', 'redeem-coupon', 'point-exchange', 'leaderboard', 'leaderboard-position', 'my-rank', 'my-ranks', 'ranks-list', 'rank-progress', 'my-badges', 'badges', 'badges-list', 'chart-circulation', 'chart-gain-loss', 'chart-top-balances', 'chart-balance-history', 'referral-stats', 'task-credit-rate' )
	);
}

/** Category labels for the inserter. */
function gend_society_lb_categories() {
	return array(
		'gend-account'  => __( 'Store Account', 'gend-society' ),
		'gend-projects' => __( 'Projects', 'gend-society' ),
		'gend-wallet'   => __( 'Wallets & Rewards', 'gend-society' ),
	);
}

add_filter(
	'block_categories_all',
	function ( $cats ) {
		$have = wp_list_pluck( $cats, 'slug' );
		$used = array_unique( wp_list_pluck( gend_society_lb_registry(), 'category' ) );
		foreach ( gend_society_lb_categories() as $slug => $title ) {
			if ( in_array( $slug, $used, true ) && ! in_array( $slug, $have, true ) ) {
				$cats[] = array(
					'slug'  => $slug,
					'title' => $title,
					'icon'  => null,
				);
			}
		}
		return $cats;
	}
);

/**
 * The settings every live block has besides the customiser's `custom`.
 *
 * @return array
 */
function gend_society_lb_attributes() {
	return array(
		'custom'       => array(
			'type'    => 'object',
			'default' => array(),
		),
		'atts'         => array(
			'type'    => 'object',
			'default' => array(),
		),
		'visibility'   => array(
			'type'    => 'object',
			'default' => array(),
		),
		'heading'      => array(
			'type'    => 'string',
			'default' => '',
		),
		'headingLevel' => array(
			'type'    => 'number',
			'default' => 2,
		),
		'emptyMessage' => array(
			'type'    => 'string',
			'default' => '',
		),
	);
}

/** Block supports: the Style tab (colours, type, border, radius, shadow, spacing). */
function gend_society_lb_supports() {
	return array(
		'align'                => array( 'wide', 'full' ),
		'anchor'               => true,
		'className'            => true,
		'spacing'              => array(
			'margin'  => true,
			'padding' => true,
		),
		'color'                => array(
			'background' => true,
			'text'       => true,
			'gradients'  => true,
			'link'       => true,
		),
		'typography'           => array(
			'fontSize'   => true,
			'lineHeight' => true,
		),
		'__experimentalBorder' => array(
			'color'  => true,
			'radius' => true,
			'style'  => true,
			'width'  => true,
		),
		'shadow'               => true,
	);
}

/**
 * A feature's own options (shortcode attributes), read from its code once per request.
 *
 * @param string $tag Feature tag.
 * @return array[] [ name, default ].
 */
function gend_society_lb_feature_atts( $tag ) {
	static $cache = array();
	if ( ! isset( $cache[ $tag ] ) ) {
		$info          = function_exists( 'gend_society_studio_shortcode_code_info' ) ? gend_society_studio_shortcode_code_info( $tag ) : array();
		$cache[ $tag ] = isset( $info['attributes'] ) ? (array) $info['attributes'] : array();
		/**
		 * A feature's options when its code does not list them in a plain shortcode_atts( array( ... ) ).
		 *
		 * @param array[] $atts [ name, default ].
		 * @param string  $tag  Feature tag.
		 */
		$cache[ $tag ] = (array) apply_filters( 'gend_society_lb_feature_atts', $cache[ $tag ], $tag );
	}
	return $cache[ $tag ];
}

/**
 * Whether this request is an editor drawing a preview (block editor REST, the GenD Builder canvas, studio
 * previews): blocks show whatever their Visibility, so they can be designed.
 *
 * @return bool
 */
function gend_society_lb_is_editing() {
	// phpcs:ignore WordPress.Security.NonceVerification -- only decides whether to show a preview to an editor.
	$flag = isset( $_REQUEST['gsb_canvas'] ) || isset( $_GET['gs_studio_shortcode'] ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	return $flag && current_user_can( 'edit_posts' );
}

/**
 * Whether the viewer may see a block with these visibility settings.
 *
 * @param array $v visibility: who (all|in|out), roles (string[]).
 * @return bool
 */
function gend_society_lb_visible( $v ) {
	$who = isset( $v['who'] ) ? (string) $v['who'] : 'all';
	$in  = is_user_logged_in();
	if ( ( 'in' === $who && ! $in ) || ( 'out' === $who && $in ) ) {
		return false;
	}
	$roles = isset( $v['roles'] ) ? array_filter( array_map( 'sanitize_key', (array) $v['roles'] ) ) : array();
	if ( $roles && 'out' !== $who ) {
		$user = wp_get_current_user();
		if ( ! $in || ! array_intersect( $roles, (array) $user->roles ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The feature's shortcode with the block's options (only the ones its code reads).
 *
 * @param string $tag  Feature tag.
 * @param array  $atts Option values.
 * @return string
 */
function gend_society_lb_shortcode( $tag, $atts ) {
	$known = wp_list_pluck( gend_society_lb_feature_atts( $tag ), 'name' );
	$out   = '[' . $tag;
	foreach ( (array) $atts as $k => $v ) {
		$k = sanitize_key( (string) $k );
		if ( '' === $k || ! in_array( $k, $known, true ) || is_array( $v ) || is_object( $v ) ) {
			continue;
		}
		$v = trim( str_replace( array( '[', ']', '"', "\n", "\r" ), '', wp_strip_all_tags( (string) $v ) ) );
		if ( '' !== $v ) {
			$out .= ' ' . $k . '="' . esc_attr( mb_substr( $v, 0, 200 ) ) . '"';
		}
	}
	return $out . ']';
}

/**
 * Renders a live block.
 *
 * @param string $tag     Feature tag.
 * @param array  $attrs   Block attributes.
 * @param array  $opts    wrap (add the block wrapper), preview (editor: ignore visibility),
 *                        class (wrapper class), slug.
 * @return string
 */
function gend_society_lb_render( $tag, $attrs, $opts = array() ) {
	static $n = 0;
	$opts = wp_parse_args(
		$opts,
		array(
			'wrap'    => true,
			'preview' => false,
			'class'   => 'gs-live-block',
		)
	);
	$vis  = isset( $attrs['visibility'] ) ? (array) $attrs['visibility'] : array();
	if ( ! $opts['preview'] && ! gend_society_lb_visible( $vis ) ) {
		if ( ! gend_society_lb_is_editing() ) {
			return '';
		}
		$opts['preview'] = true; // An editor's canvas: show it, with the note.
	}
	++$n;
	$GLOBALS['gend_society_scx_off'] = true;
	// The block's own options over the site-wide defaults (Design Studio panels, gend_society_lb_defaults).
	$own                             = isset( $attrs['atts'] ) ? (array) $attrs['atts'] : array();
	$html                            = (string) do_shortcode( gend_society_lb_shortcode( $tag, array_merge( gend_society_lb_defaults( $tag ), array_filter( $own, static function ( $v ) {
		return '' !== $v && null !== $v;
	} ) ) ) );
	$GLOBALS['gend_society_scx_off'] = false;

	$empty = isset( $attrs['emptyMessage'] ) ? trim( (string) $attrs['emptyMessage'] ) : '';
	if ( '' !== $empty && '' === trim( wp_strip_all_tags( preg_replace( '#<(script|style)\b.*?</\1>#is', '', $html ) ) ) && false === stripos( $html, '<img' ) && false === stripos( $html, '<canvas' ) && false === stripos( $html, '<svg' ) ) {
		$html = '<p class="gs-live-empty">' . esc_html( $empty ) . '</p>';
	}

	if ( function_exists( 'gend_society_scx_merge' ) ) {
		$custom   = isset( $attrs['custom'] ) ? (array) $attrs['custom'] : array();
		$settings = gend_society_scx_merge( $tag, gend_society_scx_sanitize( $tag, $custom ) );
		$scope    = 'gs-scx-l' . $n;
		$html     = gend_society_scx_render( $html, $tag, $settings, $scope );
		if ( false === strpos( $html, $scope ) ) {
			$html = '<div class="gs-scx gs-scx-' . esc_attr( sanitize_html_class( $tag ) ) . '" style="display:contents">' . $html . '</div>';
		}
	}

	$heading = isset( $attrs['heading'] ) ? trim( (string) $attrs['heading'] ) : '';
	if ( '' !== $heading ) {
		$level = isset( $attrs['headingLevel'] ) ? max( 1, min( 6, (int) $attrs['headingLevel'] ) ) : 2;
		$html  = '<h' . $level . ' class="gs-live-heading">' . esc_html( $heading ) . '</h' . $level . '>' . $html;
	}
	if ( $opts['preview'] && ! gend_society_lb_visible( $vis ) ) {
		$html = '<p class="gs-live-note">' . esc_html__( 'Hidden from you by this block’s Visibility settings; shown here so you can design it.', 'gend-society' ) . '</p>' . $html;
	}
	if ( ! $opts['wrap'] ) {
		return $html;
	}
	$class = $opts['class'] . ( ! empty( $opts['slug'] ) ? ' gs-live-' . sanitize_html_class( $opts['slug'] ) : '' );
	if ( ! empty( $opts['slug'] ) && in_array( $opts['slug'], gend_society_lb_plain(), true ) ) {
		$class .= ' gs-live-plain'; // Unstyled plugin markup: GenD cards, tables and forms (assets/live-blocks.css).
	}
	return '<div ' . get_block_wrapper_attributes( array( 'class' => $class ) ) . '>' . $html . '</div>';
}

/**
 * Site-wide default options of a feature's blocks (set in the Design Studio panels).
 *
 * @param string $tag Feature tag.
 * @return array
 */
function gend_society_lb_defaults( $tag ) {
	$all = get_option( 'gend_society_lb_defaults', array() );
	return is_array( $all ) && isset( $all[ $tag ] ) && is_array( $all[ $tag ] ) ? $all[ $tag ] : array();
}

add_action( 'rest_api_init', 'gend_society_lb_defaults_rest' );
/** REST: a block's options (with choices) and site-wide values; saving them. */
function gend_society_lb_defaults_rest() {
	register_rest_route(
		'gend-society/v1',
		'/live-blocks/defaults',
		array(
			array(
				'methods'             => 'GET',
				'permission_callback' => static function () {
					return current_user_can( 'edit_theme_options' );
				},
				'callback'            => static function ( WP_REST_Request $r ) {
					$tag  = sanitize_key( (string) $r->get_param( 'tag' ) );
					$opts = (array) apply_filters( 'gend_society_lb_att_options', array() );
					$atts = array();
					foreach ( gend_society_lb_feature_atts( $tag ) as $at ) {
						if ( isset( $opts[ $tag ][ $at['name'] ] ) ) {
							$at['options'] = $opts[ $tag ][ $at['name'] ];
						}
						$atts[] = $at;
					}
					return rest_ensure_response(
						array(
							'tag'    => $tag,
							'atts'   => $atts,
							'values' => (object) gend_society_lb_defaults( $tag ),
						)
					);
				},
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => static function () {
					return current_user_can( 'edit_theme_options' );
				},
				'callback'            => static function ( WP_REST_Request $r ) {
					$tag   = sanitize_key( (string) $r->get_param( 'tag' ) );
					$known = wp_list_pluck( gend_society_lb_feature_atts( $tag ), 'name' );
					if ( ! $known ) {
						return new WP_Error( 'gs_lb_tag', __( 'This block has no options.', 'gend-society' ), array( 'status' => 400 ) );
					}
					$vals = array();
					foreach ( (array) $r->get_param( 'values' ) as $k => $v ) {
						$k = sanitize_key( (string) $k );
						if ( in_array( $k, $known, true ) && is_scalar( $v ) && '' !== trim( (string) $v ) ) {
							$vals[ $k ] = mb_substr( sanitize_text_field( (string) $v ), 0, 300 );
						}
					}
					$all = get_option( 'gend_society_lb_defaults', array() );
					$all = is_array( $all ) ? $all : array();
					if ( $vals ) {
						$all[ $tag ] = $vals;
					} else {
						unset( $all[ $tag ] );
					}
					update_option( 'gend_society_lb_defaults', $all, true );
					return rest_ensure_response( array( 'values' => (object) $vals ) );
				},
			),
		)
	);
}

add_action( 'init', 'gend_society_lb_register', 29 );
/**
 * Registers the editor script and a block per live feature.
 */
function gend_society_lb_register() {
	$js = 'assets/live-blocks.js';
	wp_register_script( 'gend-society-live-blocks', GEND_SOCIETY_URL . $js, array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-api-fetch', 'wp-compose', 'wp-hooks', 'wp-dom-ready' ), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $js ), true );
	wp_set_script_translations( 'gend-society-live-blocks', 'gend-society' );
	if ( ! function_exists( 'gend_society_scx_schema' ) ) {
		return;
	}
	foreach ( gend_society_lb_registry() as $slug => $b ) {
		$tag = $b['tag'];
		register_block_type(
			'gend-society/live-' . $slug,
			array(
				'api_version'     => 3,
				'title'           => gend_society_lb_title( $tag ),
				'description'     => gend_society_lb_description( $tag ),
				'category'        => $b['category'],
				'editor_script'   => 'gend-society-live-blocks',
				'attributes'      => gend_society_lb_attributes(),
				'supports'        => gend_society_lb_supports(),
				'render_callback' => function ( $attrs ) use ( $tag, $slug ) {
					return gend_society_lb_render( $tag, (array) $attrs, array( 'slug' => $slug ) );
				},
			)
		);
	}
}

/**
 * A feature's GenD title (never its plugin's own name).
 *
 * @param string $tag Feature tag.
 * @return string
 */
function gend_society_lb_title( $tag ) {
	$info = gend_society_lb_info();
	return isset( $info[ $tag ]['label'] ) ? $info[ $tag ]['label'] : ucwords( str_replace( array( '_', 'mycred' ), array( ' ', '' ), $tag ) );
}

/**
 * 2026-12-11: the Studio feature catalogue, built once per request for the live blocks' titles and descriptions.
 * gend_society_lb_register() (init, every request incl. AJAX) asked for it twice per block, and each call rebuilt
 * the whole translated catalogue through its filters: ~1.5 s of CPU per request on the hub.
 *
 * @return array
 */
function gend_society_lb_info() {
	static $info = null;
	if ( null === $info ) {
		$info = function_exists( 'gend_society_studio_shortcodes' ) ? (array) gend_society_studio_shortcodes() : array();
	}
	return $info;
}

/**
 * A feature's description.
 *
 * @param string $tag Feature tag.
 * @return string
 */
function gend_society_lb_description( $tag ) {
	$info = gend_society_lb_info();
	return isset( $info[ $tag ]['description'] ) ? (string) $info[ $tag ]['description'] : '';
}

// The points plugin's own blocks are replaced by the live blocks: kept registered (old content still renders)
// but never offered in the inserter or the GenD Builder.
add_filter(
	'register_block_type_args',
	function ( $args, $name ) {
		if ( 0 === strpos( $name, 'mycred-' ) ) {
			$args['supports']             = isset( $args['supports'] ) ? (array) $args['supports'] : array();
			$args['supports']['inserter'] = false;
		}
		return $args;
	},
	10,
	2
);

// The Sales blocks get the same settings: extra attributes, the Style supports and the shared renderer.
add_filter(
	'register_block_type_args',
	function ( $args, $name ) {
		if ( 0 !== strpos( $name, 'gend-society/sales-' ) || 'gend-society/sales-dashboard-section' === $name || ! function_exists( 'gend_society_sb_blocks' ) ) {
			return $args;
		}
		$slug = substr( $name, strlen( 'gend-society/sales-' ) );
		$tags = gend_society_sb_blocks();
		if ( ! isset( $tags[ $slug ] ) ) {
			return $args;
		}
		$tag                     = $tags[ $slug ];
		$args['attributes']      = array_merge( gend_society_lb_attributes(), isset( $args['attributes'] ) ? (array) $args['attributes'] : array() );
		$args['supports']        = gend_society_lb_supports();
		$args['render_callback'] = function ( $attrs ) use ( $tag, $slug ) {
			return gend_society_lb_render(
				$tag,
				(array) $attrs,
				array(
					'class' => 'gs-sales-block gs-live-block',
					'slug'  => $slug,
				)
			);
		};
		return $args;
	},
	10,
	2
);

/**
 * Every live block (and the Sales blocks) for the editors: colour roles, sections, the feature's
 * options, member roles for Visibility, and tag => block for upgrading a plain shortcode.
 *
 * @return array|null
 */
function gend_society_lb_config() {
	if ( ! function_exists( 'gend_society_scx_schema' ) ) {
		return null;
	}
	$schema = gend_society_scx_schema();
	$blocks = array();
	$tags   = array();
	// Choices for options that are a pick from a list (dashboard, endpoint, card style...): tag => att => [[value, label]].
	$choices = (array) apply_filters( 'gend_society_lb_att_options', array() );
	$add     = function ( $name, $tag, $category, $icon ) use ( $schema, &$blocks, &$tags, $choices ) {
		$colors = array();
		foreach ( isset( $schema[ $tag ]['colors'] ) ? $schema[ $tag ]['colors'] : array() as $k => $c ) {
			$colors[] = array(
				'key'   => $k,
				'label' => $c[0],
			);
		}
		$sections = array();
		foreach ( isset( $schema[ $tag ]['sections'] ) ? $schema[ $tag ]['sections'] : array() as $sec ) {
			$sections[] = array(
				'key'   => $sec['key'],
				'label' => $sec['label'],
			);
		}
		$blocks[ $name ] = array(
			'title'    => gend_society_lb_title( $tag ),
			'tag'      => $tag,
			'category' => $category,
			'icon'     => $icon,
			'colors'   => $colors,
			'sections' => $sections,
			'atts'     => array_map(
				static function ( $at ) use ( $choices, $tag ) {
					if ( isset( $choices[ $tag ][ $at['name'] ] ) ) {
						$at['options'] = $choices[ $tag ][ $at['name'] ];
					}
					return $at;
				},
				gend_society_lb_feature_atts( $tag )
			),
		);
		$tags[ $tag ]    = $name;
	};
	$icons = array(
		'gend-account'  => 'admin-users',
		'gend-sales'    => 'chart-line',
		'gend-projects' => 'portfolio',
		'gend-wallet'   => 'money-alt',
	);
	foreach ( gend_society_lb_registry() as $slug => $b ) {
		$add( 'gend-society/live-' . $slug, $b['tag'], $b['category'], $icons[ $b['category'] ] ?? 'database' );
	}
	if ( function_exists( 'gend_society_sb_blocks' ) ) {
		foreach ( gend_society_sb_blocks() as $slug => $tag ) {
			$add( 'gend-society/sales-' . $slug, $tag, 'gend-sales', 'chart-line' );
		}
	}
	// Existing social and group blocks with the live settings (inc/live-blocks-site.php): no options or wording of their own.
	$extend = function_exists( 'gend_society_lbsite_extend' ) ? gend_society_lbsite_extend() : array();
	foreach ( $extend as $name ) {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( ! $type ) {
			continue;
		}
		$colors = array();
		foreach ( isset( $schema[ 'block:' . $name ]['colors'] ) ? $schema[ 'block:' . $name ]['colors'] : array() as $k => $c ) {
			$colors[] = array(
				'key'   => $k,
				'label' => $c[0],
			);
		}
		$secs = array();
		foreach ( isset( $schema[ 'block:' . $name ]['sections'] ) ? $schema[ 'block:' . $name ]['sections'] : array() as $sec ) {
			$secs[] = array(
				'key'   => $sec['key'],
				'label' => $sec['label'],
			);
		}
		$blocks[ $name ] = array(
			'title'    => $type->title ? $type->title : $name,
			'tag'      => 'block:' . $name,
			'category' => $type->category,
			'icon'     => 'admin-generic',
			'colors'   => $colors,
			'sections' => $secs,
			'atts'     => array(),
			// Wording can be renamed when the schema says so (activity blocks, 2026-12-01).
			'noTexts'  => empty( $schema[ 'block:' . $name ]['textNodes'] ),
			'extend'   => true,
		);
	}
	$roles = array();
	foreach ( wp_roles()->get_names() as $key => $label ) {
		$roles[] = array(
			'value' => $key,
			'label' => translate_user_role( $label ),
		);
	}
	return array(
		'blocks'     => $blocks,
		// [gs_live] widgets (custom dashboards, chat-built pages) open as the Live Data block with their settings.
		'tags'       => $tags + ( isset( $tags['gend_live_data'] ) ? array( 'gs_live' => $tags['gend_live_data'] ) : array() ),
		'roles'      => $roles,
		'previewUrl' => home_url( '/' ),
		'studioUrl'  => admin_url( 'admin.php?page=gs-design-studio' ),
		'textsUrl'   => rest_url( 'gend-society/v1/studio/shortcode-custom' ),
		// Block layouts for "Make it editable" (inc/live-fields.php): each value its own block with settings.
		'layouts'    => function_exists( 'gend_society_lf_layouts' ) ? gend_society_lf_layouts() : array(),
		// One-piece dashboards split into their blocks as soon as the builder opens (inc/live-dashboard-parts.php).
		'autoSplit'  => array_values( (array) apply_filters( 'gend_society_lb_auto_split', array() ) ),
		// Blocks a kind of page always has (added when the builder opens one without it): post type => block names.
		'ensure'     => (object) apply_filters( 'gend_society_lb_ensure', array() ),
		// Popups a button can open (inc/popups.php): [ { href, title } ].
		'popups'     => array_values( (array) apply_filters( 'gend_society_lb_popups', array() ) ),
		// Accordion / Tabs / Carousel / Animated text runtime (inc/builder-interactive.php), for the builder's previews.
		'ixRuntime'  => (string) apply_filters( 'gend_society_lb_ix_runtime', '' ),
		// Any code-drawn widget turned into editable HTML (inc/make-editable.php).
		'editableUrl' => (string) apply_filters( 'gend_society_lb_editable_url', '' ),
		// Blocks converted to editable content when the builder opens a page with them (inc/make-editable.php).
		'autoEditable' => array_values( (array) apply_filters( 'gend_society_lb_auto_editable', array() ) ),
		// Blocks whose chosen item opens in a popup editor: name => { att, url (with __ID__), newUrl, noun }.
		'editors'    => (object) apply_filters( 'gend_society_lb_editors', array() ),
	);
}

add_action( 'enqueue_block_editor_assets', 'gend_society_lb_editor_config' );
/**
 * The block editor's config (window.gsLiveBlocks).
 */
function gend_society_lb_editor_config() {
	$cfg = wp_script_is( 'gend-society-live-blocks', 'registered' ) ? gend_society_lb_config() : null;
	if ( ! $cfg ) {
		return;
	}
	wp_add_inline_script( 'gend-society-live-blocks', 'window.gsLiveBlocks=' . wp_json_encode( $cfg ) . ';', 'before' );
	wp_enqueue_script( 'gend-society-live-blocks' );
	// The extended blocks' new attributes, added as each registers (right after wp-blocks, before any block script).
	$names = array_keys( array_filter( $cfg['blocks'], static function ( $b ) { return ! empty( $b['extend'] ); } ) );
	if ( $names ) {
		wp_add_inline_script(
			'wp-blocks',
			'wp.hooks.addFilter("blocks.registerBlockType","gend-society/live-extend-attrs",function(s,n){if(' . wp_json_encode( $names ) . '.indexOf(n)===-1){return s;}s.attributes=Object.assign({heading:{type:"string",default:""},headingLevel:{type:"number",default:2},emptyMessage:{type:"string",default:""},visibility:{type:"object",default:{}},custom:{type:"object",default:{}}},s.attributes||{});return s;});',
			'after'
		);
	}
}

add_action( 'admin_enqueue_scripts', 'gend_society_lb_builder_config', 999 );
/**
 * The GenD Builder's config (window.GSB_LIVE): its live widgets get the same settings (theme assets/builder/builder.js).
 */
function gend_society_lb_builder_config() {
	if ( ! wp_script_is( 'gend-builder', 'enqueued' ) ) {
		return;
	}
	$cfg = gend_society_lb_config();
	if ( $cfg ) {
		wp_add_inline_script( 'gend-builder', 'window.GSB_LIVE=' . wp_json_encode( $cfg ) . ';', 'before' );
	}
}

/**
 * Editor preview of a live block with all its settings (?gs_studio_shortcode=tag&gs_live_block=JSON).
 * Called from the studio's preview page (inc/design-studio.php).
 *
 * @param string $tag   Feature tag.
 * @param string $json  Block attributes as JSON.
 * @return string
 */
function gend_society_lb_preview( $tag, $json ) {
	$attrs = json_decode( (string) $json, true );
	$attrs = is_array( $attrs ) ? $attrs : array();
	$html  = gend_society_lb_render(
		$tag,
		$attrs,
		array(
			'wrap'    => false,
			'preview' => true,
		)
	);
	// The block's own classes, so the preview has its look (no block is being rendered here for the wrapper attributes).
	$slug = '';
	foreach ( gend_society_lb_registry() as $s => $b ) {
		if ( $b['tag'] === $tag ) {
			$slug = $s;
		}
	}
	$class = 'gs-live-block' . ( $slug ? ' gs-live-' . $slug : '' ) . ( $slug && in_array( $slug, gend_society_lb_plain(), true ) ? ' gs-live-plain' : '' );
	return '<div class="' . esc_attr( $class ) . '">' . $html . '</div>';
}

// The heading, empty message and preview note follow the site's look.
add_action(
	'wp_enqueue_scripts',
	function () {
		// The GenD look for live blocks (headings, empty states, and the plain points features as cards, tables and forms).
		$css = 'assets/live-blocks.css';
		wp_enqueue_style( 'gend-society-live-blocks', GEND_SOCIETY_URL . $css, array(), GEND_SOCIETY_VERSION . '.' . filemtime( GEND_SOCIETY_DIR . $css ) );
	}
);
