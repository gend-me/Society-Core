<?php
/**
 * Live fields: every group, app, project-manager and proposal value as its own block with settings
 * (no {{tokens}} in the editor), plus the interactive header pieces as blocks.
 *
 * Each field is a small shortcode registered as a live block (inc/live-blocks.php), so it gets the full
 * live block settings - its own options (tag, size, shape, label, prefix...), colours, visibility, empty
 * state - and a preview. In editors (block editor, GenD Builder canvas, studio previews) a field with no
 * group to show uses an example group of yours, so you see how it really looks.
 *
 * Also the block layouts the GenD Builder inserts for "Make it editable": the group header cards and the
 * built-in profile header rebuilt from these blocks (the cards keep their own CSS classes and look).
 *
 * @package GenD_Society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Fields and parts: tag => [ block slug, label, description ]. */
function gend_society_lf_defs() {
	return array(
		'gend_group_name'        => array( 'group-name', __( 'Group Name', 'gend-society' ), __( 'The group\'s name.', 'gend-society' ) ),
		'gend_group_description' => array( 'group-description', __( 'Group Description', 'gend-society' ), __( 'The group\'s description, whole or as a short excerpt.', 'gend-society' ) ),
		'gend_group_avatar'      => array( 'group-avatar', __( 'Group Photo', 'gend-society' ), __( 'The group\'s photo (its initial when it has none).', 'gend-society' ) ),
		'gend_group_status'      => array( 'group-status', __( 'Group Status', 'gend-society' ), __( 'Public, Private or Hidden, as a coloured badge.', 'gend-society' ) ),
		'gend_group_members'     => array( 'group-members-count', __( 'Group Member Count', 'gend-society' ), __( 'How many members the group has.', 'gend-society' ) ),
		'gend_group_last_active' => array( 'group-last-active', __( 'Group Last Active', 'gend-society' ), __( 'When the group was last active.', 'gend-society' ) ),
		'gend_group_link'        => array( 'group-link', __( 'Group Link', 'gend-society' ), __( 'A button or link to the group, its members or its settings (settings only for its admins).', 'gend-society' ) ),
		'gend_app_name'          => array( 'app-name', __( 'Connected App Name', 'gend-society' ), __( 'The name of the web app connected to the group.', 'gend-society' ) ),
		'gend_app_link'          => array( 'app-link', __( 'Connected App Link', 'gend-society' ), __( 'View Site for a connected app, or Connect your Web App when there is none.', 'gend-society' ) ),
		'gend_pm_avatar'         => array( 'pm-avatar', __( 'Project Manager Photo', 'gend-society' ), __( 'The group\'s project manager\'s photo.', 'gend-society' ) ),
		'gend_pm_name'           => array( 'pm-name', __( 'Project Manager Name', 'gend-society' ), __( 'The group\'s project manager\'s name.', 'gend-society' ) ),
		'gend_proposal_title'    => array( 'proposal-title', __( 'Active Proposal', 'gend-society' ), __( 'The title of the group\'s active proposal, linking to it.', 'gend-society' ) ),
		'gend_group_buttons'     => array( 'group-buttons', __( 'Group Buttons', 'gend-society' ), __( 'Join, Leave, Message and the other group buttons.', 'gend-society' ) ),
		'gend_app_sections'      => array( 'app-sections', __( 'App Sections', 'gend-society' ), __( 'The connected app\'s sections.', 'gend-society' ) ),
		'gend_pm_chat'           => array( 'pm-chat', __( 'Chat with Consultant', 'gend-society' ), __( 'The button that opens a chat with the project manager.', 'gend-society' ) ),
		'gend_invest_button'     => array( 'invest-button', __( 'Invest Button', 'gend-society' ), __( 'The Invest button and its popup, when the group takes investment.', 'gend-society' ) ),
	);
}

/**
 * Values for this render: the current group, member and viewer; in an editor with no group, an example group.
 *
 * @return array
 */
function gend_society_lf_ctx() {
	static $ctx = null;
	if ( null !== $ctx ) {
		return $ctx;
	}
	$ctx = function_exists( 'gend_society_lh_context' ) ? gend_society_lh_context() : array();
	if ( empty( $ctx['group.id'] ) && function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing() && function_exists( 'gend_society_pv_group_id' ) && function_exists( 'gend_society_lh_group_context' ) ) {
		$gid = (int) gend_society_pv_group_id( 0 );
		if ( $gid ) {
			$ctx = array_merge( $ctx, gend_society_lh_group_context( $gid ) );
		}
	}
	return $ctx;
}

/** One value. In an editor, an empty text value shows a marked example so the block can be designed. */
function gend_society_lf_val( $key ) {
	$ctx = gend_society_lf_ctx();
	$v   = isset( $ctx[ $key ] ) ? trim( (string) $ctx[ $key ] ) : '';
	if ( '' === $v && function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing() ) {
		$examples = array(
			'group.last_active' => __( 'active 2 hours ago', 'gend-society' ),
			'group.excerpt'     => __( 'A short description of the group appears here.', 'gend-society' ),
			'group.description' => __( 'The group description appears here.', 'gend-society' ),
			'app.name'          => __( 'Example Web App', 'gend-society' ),
		);
		if ( isset( $examples[ $key ] ) ) {
			$GLOBALS['gend_society_lf_example'] = true;
			return $examples[ $key ];
		}
	}
	return $v;
}

/** Extra classes from the options (keeps a card's own look). */
function gend_society_lf_class( $base, $extra ) {
	$cls = array( 'gs-field', $base );
	foreach ( preg_split( '/\s+/', (string) $extra ) as $c ) {
		$c = sanitize_html_class( $c );
		if ( '' !== $c ) {
			$cls[] = $c;
		}
	}
	return implode( ' ', $cls );
}

/** A text value in a tag of your choice, with prefix/suffix and an optional link. */
function gend_society_lf_text( $key, $a, $base, $link_key = '' ) {
	$v = gend_society_lf_val( $key );
	if ( '' === $v ) {
		return '';
	}
	$tag   = in_array( $a['tag'], array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'span', 'div', 'strong' ), true ) ? $a['tag'] : 'span';
	$inner = esc_html( $a['prefix'] . $v . $a['suffix'] );
	$url   = $link_key && 'yes' === $a['link'] ? gend_society_lf_val( $link_key ) : '';
	if ( $url ) {
		$inner = '<a href="' . esc_url( $url ) . '">' . $inner . '</a>';
	}
	$example = ! empty( $GLOBALS['gend_society_lf_example'] );
	unset( $GLOBALS['gend_society_lf_example'] );
	return '<' . $tag . ' class="' . esc_attr( gend_society_lf_class( $base . ( $example ? ' gs-field-example' : '' ), $a['class'] ) ) . '"' . ( $example ? ' title="' . esc_attr__( 'Example: this group has no value here yet', 'gend-society' ) . '"' : '' ) . '>' . $inner . '</' . $tag . '>';
}

/** A photo (or the initial when there is none). */
function gend_society_lf_image( $key, $initial_key, $alt_key, $a, $base ) {
	$size   = max( 16, min( 400, (int) $a['size'] ) );
	$radius = 'square' === $a['shape'] ? '0' : ( 'rounded' === $a['shape'] ? '18%' : '50%' );
	$style  = 'width:' . $size . 'px;height:' . $size . 'px;border-radius:' . $radius . ';object-fit:cover;';
	$src    = gend_society_lf_val( $key );
	if ( '' !== $src ) {
		return '<img class="' . esc_attr( gend_society_lf_class( $base, $a['class'] ) ) . '" src="' . esc_url( $src ) . '" alt="' . esc_attr( gend_society_lf_val( $alt_key ) ) . '" style="' . esc_attr( $style ) . '">';
	}
	$initial = gend_society_lf_val( $initial_key );
	if ( '' === $initial ) {
		return '';
	}
	return '<div class="' . esc_attr( gend_society_lf_class( $base . ' avatar-placeholder', $a['class'] ) ) . '" style="' . esc_attr( $style . 'display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:' . round( $size * .4 ) . 'px;background:rgba(255,255,255,.08)' ) . '">' . esc_html( $initial ) . '</div>';
}

/** A link styled as a button or a plain link. */
function gend_society_lf_link( $url, $label, $a, $base ) {
	if ( '' === $url || '' === trim( $label ) ) {
		return '';
	}
	$cls = gend_society_lf_class( $base . ( 'link' === $a['style'] ? ' is-link' : ' is-button' ), $a['class'] );
	$new = 'yes' === $a['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '';
	return '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '"' . $new . '>' . esc_html( $label ) . '</a>';
}

/** In an editor, say where an empty interactive part shows (on the site it renders nothing). */
function gend_society_lf_note( $html, $text ) {
	if ( '' === trim( $html ) && function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing() ) {
		return '<div class="gs-field-note">' . esc_html( $text ) . '</div>';
	}
	return $html;
}

add_action(
	'init',
	static function () {
		add_shortcode( 'gend_group_name', 'gend_society_lf_group_name' );
		add_shortcode( 'gend_group_description', 'gend_society_lf_group_description' );
		add_shortcode( 'gend_group_avatar', 'gend_society_lf_group_avatar' );
		add_shortcode( 'gend_group_status', 'gend_society_lf_group_status' );
		add_shortcode( 'gend_group_members', 'gend_society_lf_group_members' );
		add_shortcode( 'gend_group_last_active', 'gend_society_lf_group_last_active' );
		add_shortcode( 'gend_group_link', 'gend_society_lf_group_link' );
		add_shortcode( 'gend_app_name', 'gend_society_lf_app_name' );
		add_shortcode( 'gend_app_link', 'gend_society_lf_app_link' );
		add_shortcode( 'gend_pm_avatar', 'gend_society_lf_pm_avatar' );
		add_shortcode( 'gend_pm_name', 'gend_society_lf_pm_name' );
		add_shortcode( 'gend_proposal_title', 'gend_society_lf_proposal_title' );
		add_shortcode( 'gend_group_buttons', 'gend_society_lf_group_buttons' );
		add_shortcode( 'gend_app_sections', 'gend_society_lf_app_sections' );
		add_shortcode( 'gend_pm_chat', 'gend_society_lf_pm_chat' );
		add_shortcode( 'gend_invest_button', 'gend_society_lf_invest_button' );
	},
	5
);

/** [gend_group_name] */
function gend_society_lf_group_name( $atts ) {
	$a = shortcode_atts(
		array(
			'tag'    => 'h2',
			'prefix' => '',
			'suffix' => '',
			'link'   => 'no',
			'class'  => '',
		),
		$atts,
		'gend_group_name'
	);
	return gend_society_lf_text( 'group.name', $a, 'gs-field-group-name', 'group.url' );
}

/** [gend_group_description] */
function gend_society_lf_group_description( $atts ) {
	$a = shortcode_atts(
		array(
			'length' => 'excerpt',
			'tag'    => 'p',
			'prefix' => '',
			'suffix' => '',
			'link'   => 'no',
			'class'  => '',
		),
		$atts,
		'gend_group_description'
	);
	return gend_society_lf_text( 'full' === $a['length'] ? 'group.description' : 'group.excerpt', $a, 'gs-field-group-description' );
}

/** [gend_group_avatar] */
function gend_society_lf_group_avatar( $atts ) {
	$a = shortcode_atts(
		array(
			'size'  => '96',
			'shape' => 'circle',
			'class' => '',
		),
		$atts,
		'gend_group_avatar'
	);
	return gend_society_lf_image( 'group.avatar', 'group.initial', 'group.name', $a, 'gs-field-group-avatar' );
}

/** [gend_group_status] */
function gend_society_lf_group_status( $atts ) {
	$a = shortcode_atts(
		array(
			'suffix'   => ' Group',
			'show_dot' => 'yes',
			'color'    => '',
			'class'    => 'identity-status-badge',
		),
		$atts,
		'gend_group_status'
	);
	$label = gend_society_lf_val( 'group.status_label' );
	if ( '' === $label ) {
		return '';
	}
	$c   = sanitize_hex_color( $a['color'] );
	$c   = $c ? $c : ( sanitize_hex_color( gend_society_lf_val( 'group.status_color' ) ) ? gend_society_lf_val( 'group.status_color' ) : '#22d3ee' );
	$dot = 'no' !== $a['show_dot'] ? '<span class="identity-status-dot" style="background:' . esc_attr( $c ) . ';box-shadow:0 0 6px ' . esc_attr( $c ) . ';"></span>' : '';
	return '<span class="' . esc_attr( gend_society_lf_class( 'gs-field-group-status', $a['class'] ) ) . '" style="color:' . esc_attr( $c ) . ';border-color:' . esc_attr( $c ) . '20;background:' . esc_attr( $c ) . '14;">' . $dot . esc_html( $label . $a['suffix'] ) . '</span>';
}

/** [gend_group_members] */
function gend_society_lf_group_members( $atts ) {
	$a = shortcode_atts(
		array(
			'label'     => '',
			'show_icon' => 'yes',
			'class'     => 'identity-members-badge',
		),
		$atts,
		'gend_group_members'
	);
	$n = gend_society_lf_val( 'group.members' );
	if ( '' === $n ) {
		return '';
	}
	$icon = 'no' !== $a['show_icon'] && function_exists( 'gend_society_lh_icon' ) ? gend_society_lh_icon( 'members' ) . ' ' : '';
	return '<span class="' . esc_attr( gend_society_lf_class( 'gs-field-group-members', $a['class'] ) ) . '">' . $icon . esc_html( trim( $n . ' ' . $a['label'] ) ) . '</span>';
}

/** [gend_group_last_active] */
function gend_society_lf_group_last_active( $atts ) {
	$a = shortcode_atts(
		array(
			'prefix'    => '',
			'show_icon' => 'yes',
			'tag'       => 'p',
			'class'     => 'identity-active',
		),
		$atts,
		'gend_group_last_active'
	);
	$v = gend_society_lf_val( 'group.last_active' );
	if ( '' === $v ) {
		return '';
	}
	$tag     = in_array( $a['tag'], array( 'p', 'span', 'div' ), true ) ? $a['tag'] : 'p';
	$icon    = 'no' !== $a['show_icon'] && function_exists( 'gend_society_lh_icon' ) ? gend_society_lh_icon( 'clock' ) . ' ' : '';
	$example = ! empty( $GLOBALS['gend_society_lf_example'] );
	unset( $GLOBALS['gend_society_lf_example'] );
	return '<' . $tag . ' class="' . esc_attr( gend_society_lf_class( 'gs-field-group-last-active' . ( $example ? ' gs-field-example' : '' ), $a['class'] ) ) . '">' . $icon . esc_html( $a['prefix'] . $v ) . '</' . $tag . '>';
}

/** [gend_group_link] - to the group, its members or (for its admins) its settings. */
function gend_society_lf_group_link( $atts ) {
	$a = shortcode_atts(
		array(
			'to'      => 'group',
			'label'   => '',
			'style'   => 'button',
			'new_tab' => 'no',
			'class'   => '',
		),
		$atts,
		'gend_group_link'
	);
	$base = gend_society_lf_val( 'group.url' );
	if ( 'manage' === $a['to'] ) {
		if ( '' === gend_society_lf_val( 'can.manage' ) && ! ( function_exists( 'gend_society_lb_is_editing' ) && gend_society_lb_is_editing() ) ) {
			return '';
		}
		$url   = gend_society_lf_val( 'group.admin_url' );
		$label = '' !== $a['label'] ? $a['label'] : __( 'Manage group', 'gend-society' );
	} elseif ( 'members' === $a['to'] ) {
		$url   = $base ? trailingslashit( $base ) . 'members/' : '';
		$label = '' !== $a['label'] ? $a['label'] : __( 'Members', 'gend-society' );
	} else {
		$url   = $base;
		$label = '' !== $a['label'] ? $a['label'] : __( 'Visit group', 'gend-society' );
	}
	return gend_society_lf_link( $url, $label, $a, 'gs-field-group-link' );
}

/** [gend_app_name] */
function gend_society_lf_app_name( $atts ) {
	$a = shortcode_atts(
		array(
			'tag'    => 'strong',
			'prefix' => '',
			'suffix' => '',
			'link'   => 'no',
			'class'  => 'app-name',
		),
		$atts,
		'gend_app_name'
	);
	return gend_society_lf_text( 'app.name', $a, 'gs-field-app-name', 'app.url' );
}

/** [gend_app_link] - View Site, or Connect your Web App when there is none. */
function gend_society_lf_app_link( $atts ) {
	$a = shortcode_atts(
		array(
			'label'         => '',
			'connect_label' => '',
			'show_connect'  => 'yes',
			'style'         => 'button',
			'new_tab'       => 'yes',
			'class'         => 'app-view-site-btn',
		),
		$atts,
		'gend_app_link'
	);
	if ( '' !== gend_society_lf_val( 'app.connected' ) ) {
		return gend_society_lf_link( gend_society_lf_val( 'app.url' ), '' !== $a['label'] ? $a['label'] : __( 'View Site', 'gend-society' ), $a, 'gs-field-app-link' );
	}
	if ( 'no' === $a['show_connect'] ) {
		return '';
	}
	$a['new_tab'] = 'no';
	$a['class']   = 'app-connect-btn gdc-header-connect-webapp';
	return gend_society_lf_link( gend_society_lf_val( 'app.connect_url' ), '' !== $a['connect_label'] ? $a['connect_label'] : __( 'Connect your Web App', 'gend-society' ), $a, 'gs-field-app-link' );
}

/** [gend_pm_avatar] */
function gend_society_lf_pm_avatar( $atts ) {
	$a = shortcode_atts(
		array(
			'size'  => '56',
			'shape' => 'circle',
			'class' => 'consultant-avatar',
		),
		$atts,
		'gend_pm_avatar'
	);
	return gend_society_lf_image( 'pm.avatar', 'pm.initial', 'pm.name', $a, 'gs-field-pm-avatar' );
}

/** [gend_pm_name] */
function gend_society_lf_pm_name( $atts ) {
	$a = shortcode_atts(
		array(
			'tag'    => 'strong',
			'prefix' => '',
			'suffix' => '',
			'link'   => 'yes',
			'class'  => 'terminal-pm-name',
		),
		$atts,
		'gend_pm_name'
	);
	return gend_society_lf_text( 'pm.name', $a, 'gs-field-pm-name', 'pm.url' );
}

/** [gend_proposal_title] */
function gend_society_lf_proposal_title( $atts ) {
	$a = shortcode_atts(
		array(
			'tag'    => 'span',
			'prefix' => '',
			'suffix' => '',
			'link'   => 'yes',
			'class'  => 'terminal-proposal-title',
		),
		$atts,
		'gend_proposal_title'
	);
	return gend_society_lf_text( 'proposal.title', $a, 'gs-field-proposal-title', 'proposal.url' );
}

/** Interactive parts: what the group page shows, from the same code as the header cards. */
function gend_society_lf_part( $name, $note ) {
	$html = function_exists( 'gend_society_lh_part' ) ? (string) gend_society_lh_part( $name, gend_society_lf_ctx() ) : '';
	return gend_society_lf_note( $html, $note );
}
function gend_society_lf_group_buttons() {
	return gend_society_lf_part( 'group-buttons', __( 'Group buttons (Join, Leave, Message...) show here on the group page.', 'gend-society' ) );
}
function gend_society_lf_app_sections() {
	return gend_society_lf_part( 'app-sections', __( 'The connected app\'s sections show here when the group has an app.', 'gend-society' ) );
}
function gend_society_lf_pm_chat() {
	return gend_society_lf_part( 'pm-chat', __( 'Chat with your consultant shows here for members who can chat with the project manager.', 'gend-society' ) );
}
function gend_society_lf_invest_button() {
	return gend_society_lf_part( 'invest', __( 'The Invest button shows here when the group takes investment.', 'gend-society' ) );
}

// They are live blocks (category Group & app details), with studio labels and colour roles.
add_filter(
	'gend_society_live_blocks',
	static function ( $blocks ) {
		foreach ( gend_society_lf_defs() as $tag => $d ) {
			if ( shortcode_exists( $tag ) ) {
				$blocks[ $d[0] ] = array(
					'tag'      => $tag,
					'category' => 'gend-fields',
				);
			}
		}
		return $blocks;
	}
);
add_filter(
	'block_categories_all',
	static function ( $cats ) {
		if ( ! in_array( 'gend-fields', wp_list_pluck( $cats, 'slug' ), true ) ) {
			$cats[] = array(
				'slug'  => 'gend-fields',
				'title' => __( 'Group & app details', 'gend-society' ),
				'icon'  => null,
			);
		}
		return $cats;
	}
);
add_filter(
	'gend_society_studio_shortcodes',
	static function ( $info ) {
		foreach ( gend_society_lf_defs() as $tag => $d ) {
			$info[ $tag ] = array(
				'label'       => $d[1],
				'description' => $d[2],
				'shows'       => array(),
				'audience'    => '',
			);
		}
		return $info;
	}
);
add_filter(
	'gend_society_shortcode_customizer',
	static function ( $schema ) {
		$roles = array(
			'text'    => array( __( 'Text', 'gend-society' ), array(), array( '&{color:%c}', '& :is(h1,h2,h3,h4,h5,h6,p,span,strong,a:not(.is-button)){color:%c!important}' ) ),
			'accent'  => array( __( 'Button', 'gend-society' ), array(), array( '& :is(a.is-button,.app-view-site-btn,.app-connect-btn,button){background:%c!important;border-color:%c!important}' ) ),
			'border'  => array( __( 'Photo border', 'gend-society' ), array(), array( '& :is(img,.avatar-placeholder){border:3px solid %c!important}' ) ),
		);
		foreach ( array_keys( gend_society_lf_defs() ) as $tag ) {
			$schema[ $tag ] = array( 'colors' => $roles );
		}
		return $schema;
	},
	20
);

/**
 * Block layouts for "Make it editable" in the GenD Builder: block => HTML of live-block placeholders.
 * The cards keep their own classes (styled by the Projects header CSS); each value is its own block.
 *
 * @return string[]
 */
function gend_society_lf_layouts() {
	return (array) apply_filters( 'gend_society_lf_layouts_extra', gend_society_lf_layouts_base() );
}

/** The header card / profile header layouts. */
function gend_society_lf_layouts_base() {
	$b = static function ( $slug, $atts = array(), $extra = array() ) {
		$attrs = $extra;
		if ( $atts ) {
			$attrs['atts'] = $atts;
		}
		$json = $attrs ? " data-gs-attrs='" . str_replace( "'", '&#39;', wp_json_encode( $attrs ) ) . "'" : '';
		return '<div data-gs-live-block="gend-society/' . $slug . '"' . $json . '></div>';
	};
	return array(
		'gdc-blocks/group-identity-card'      => '<div class="identity-shield bridge-panel">'
			. '<div class="profile-wrap">' . $b( 'live-group-avatar', array( 'size' => '96', 'class' => '' ) ) . '</div>'
			. '<div class="identity-text">'
			. '<div class="identity-badges">' . $b( 'live-group-status' ) . $b( 'live-group-members-count' ) . '</div>'
			. $b( 'live-group-name', array( 'tag' => 'h2', 'class' => 'identity-name' ) )
			. $b( 'live-group-description', array( 'class' => 'identity-desc' ) )
			. $b( 'live-group-last-active' )
			. '</div>'
			. '<div class="identity-actions">' . $b( 'live-group-buttons' ) . $b( 'live-group-link', array( 'to' => 'manage', 'style' => 'link' ) ) . '</div>'
			. '</div>',
		'gdc-blocks/group-connected-app-card' => '<div class="assigned-app-module bridge-panel is-connected">'
			. '<div class="app-text">'
			. '<span class="app-label">' . esc_html__( 'Connected Web App', 'gend-society' ) . '</span>'
			. $b( 'live-app-name' )
			. $b( 'live-app-link' )
			. $b( 'live-app-sections' )
			. '</div></div>',
		'gdc-blocks/group-pm-console-card'    => '<div class="consultant-terminal bridge-panel">'
			. '<div class="terminal-proposal"><div><span class="terminal-label">' . esc_html__( 'Active Proposal', 'gend-society' ) . '</span>' . $b( 'live-proposal-title' ) . '</div></div>'
			. '<div class="consultant-top">' . $b( 'live-pm-avatar' )
			. '<div><span class="terminal-label">' . esc_html__( 'Lead Architect', 'gend-society' ) . '</span>' . $b( 'live-pm-name' ) . '</div>'
			. $b( 'live-pm-chat' ) . '</div>'
			. $b( 'live-invest-button' )
			. '</div>',
		'gend-society/profile-header-classic' => '<section class="gs-ph" style="position:relative;overflow:hidden;border-radius:24px;background:#0b0e14;color:#f8fafc">'
			. '<div data-gs-live-block="gend-society/profile-cover" data-gs-attrs=\'{"minHeight":260,"overlay":20}\'></div>'
			. '<div class="gs-ph__card" style="position:relative;margin:-120px 32px 0;padding:32px 24px;border-radius:24px;background:#0e111a;text-align:center;display:flex;flex-direction:column;align-items:center;gap:8px">'
			. '<div data-gs-live-block="gend-society/profile-avatar" data-gs-attrs=\'{"size":176,"round":true}\'></div>'
			. '<div data-gs-live-block="gend-society/profile-name" data-gs-attrs=\'{"level":1}\'></div>'
			. '<div data-gs-live-block="gend-society/profile-member-type"></div>'
			. '<div data-gs-live-block="gend-society/profile-handle"></div>'
			. '<div data-gs-live-block="gend-society/profile-bio"></div>'
			. '<div data-gs-live-block="gend-society/profile-actions"></div>'
			. '</div>'
			. '<div data-gs-live-block="gend-society/profile-nav"></div>'
			. '</section>',
	);
}

// Field look: links styled as buttons, and the editor notes for empty interactive parts.
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_register_style( 'gend-society-live-fields', false, array(), GEND_SOCIETY_VERSION );
		wp_add_inline_style( 'gend-society-live-fields', '.gs-field.is-button{display:inline-flex;align-items:center;justify-content:center;padding:10px 18px;border-radius:999px;background:var(--wp--preset--color--brand-primary,#b608c9);color:#fff;font-weight:600;text-decoration:none}.gs-field-example{font-style:italic;opacity:.6}.gs-field-note{padding:10px 14px;border:1px dashed rgba(255,255,255,.25);border-radius:10px;font-size:13px;opacity:.75}' );
		wp_enqueue_style( 'gend-society-live-fields' );
	}
);
