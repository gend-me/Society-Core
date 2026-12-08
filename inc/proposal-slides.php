<?php
/**
 * Slide decks for Sales Team proposal templates (2026-11-15).
 *
 * The hub's setup chat sends a short deck with sales_proposal_template_save (args.slides: [{name, html, css, js}]).
 * The slides get the same cleaning a member's business plan slides get on the hub (psoo_slide_clean_record when
 * the projects plugin is here, otherwise the equivalent below): HTML without active content, CSS without "<",
 * @import or script URLs, and no JS at all. Money amounts are written in this site's own currency here.
 * A template whose slides were made or edited by hand keeps them: only slides this file wrote are replaced.
 *
 * @package gend-society
 */

defined( 'ABSPATH' ) || exit;

/** Tags a slide may hold: post HTML plus the inline SVG the deck icons use. */
function gend_society_proposal_slides_allowed_html() {
	$allowed = wp_kses_allowed_html( 'post' );
	$common  = array(
		'class'                => true,
		'role'                 => true,
		'aria-hidden'          => true,
		'aria-label'           => true,
		'aria-roledescription' => true,
		'data-label'           => true,
		'data-amount'          => true,
	);
	foreach ( array( 'div', 'span', 'p', 'h1', 'h2', 'h3', 'ol', 'ul', 'li', 'figure', 'figcaption', 'blockquote', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'b', 'em', 'strong' ) as $tag ) {
		$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? (array) $allowed[ $tag ] : array(), $common, array( 'scope' => true ) );
	}
	$allowed['img'] = array_merge( isset( $allowed['img'] ) ? (array) $allowed['img'] : array(), $common, array( 'src' => true, 'alt' => true, 'loading' => true, 'decoding' => true, 'width' => true, 'height' => true ) );
	$svg            = array_merge( $common, array( 'viewbox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true, 'd' => true, 'xmlns' => true, 'width' => true, 'height' => true ) );
	$allowed['svg']  = $svg;
	$allowed['path'] = $svg;
	return $allowed;
}

/** One slide, cleaned the way a member's slides are. */
function gend_society_proposal_slides_clean( array $s ) {
	$s = array(
		'name' => sanitize_text_field( (string) ( $s['name'] ?? '' ) ),
		'html' => (string) ( $s['html'] ?? '' ),
		'css'  => (string) ( $s['css'] ?? '' ),
		'js'   => '',
	);
	if ( function_exists( 'psoo_slide_clean_record' ) ) {
		$s = psoo_slide_clean_record( $s );
	} else {
		$s['html'] = wp_kses( $s['html'], gend_society_proposal_slides_allowed_html() );
		$css       = str_replace( '<', '', $s['css'] );
		$css       = preg_replace( '/@import\b[^;]*;?/i', '', $css );
		$s['css']  = trim( (string) preg_replace( '/expression\s*\(|(?:java|vb)script\s*:|behavior\s*:|-moz-binding/i', '', (string) $css ) );
	}
	$s['js'] = '';
	// Amounts in this site's currency, formatted here (the hub sends plain numbers).
	$s['html'] = (string) preg_replace_callback(
		'#<span class="k-money" data-amount="([0-9]+(?:\.[0-9]{1,2})?)">[^<]*</span>#',
		static function ( $m ) {
			$amount = (float) $m[1];
			$text   = function_exists( 'wc_price' ) ? html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) : number_format_i18n( $amount, 2 );
			return '<span class="k-money" data-amount="' . esc_attr( $m[1] ) . '">' . esc_html( $text ) . '</span>';
		},
		$s['html']
	);
	return $s;
}

/** A deck's slides as stored, so a deck someone edited is never replaced. */
function gend_society_proposal_slides_fingerprint( array $rows ) {
	$parts = array();
	foreach ( $rows as $r ) {
		$parts[] = (int) $r->slide_id . ':' . md5( (string) $r->name . '|' . (string) $r->html . '|' . (string) $r->css . '|' . (string) $r->js );
	}
	return md5( implode( ',', $parts ) );
}

/**
 * Replaces a proposal template's slides with $slides (at most 40), unless its current slides were made or edited by
 * hand. @return array{saved?: int, kept?: bool, error?: string}
 */
function gend_society_proposal_slides_save( $proposal_id, array $slides ) {
	if ( ! class_exists( 'ST_Slide_Store' ) ) {
		return array( 'error' => 'slides_unavailable' );
	}
	$proposal_id = (int) $proposal_id;
	if ( 'st_proposal' !== get_post_type( $proposal_id ) || ! current_user_can( 'edit_post', $proposal_id ) ) {
		return array( 'error' => 'forbidden' );
	}
	if ( 'templates' !== get_post_meta( $proposal_id, '_stp_subtab', true ) ) {
		return array( 'error' => 'not_a_template' );
	}
	$slides = array_slice( array_values( array_filter( $slides, 'is_array' ) ), 0, 40 );
	if ( ! $slides ) {
		return array( 'saved' => 0 );
	}
	$existing = (array) ST_Slide_Store::get_proposal_slides( $proposal_id );
	$mark     = (string) get_post_meta( $proposal_id, '_gs_generated_slides', true );
	if ( $existing && ( '' === $mark || ! hash_equals( $mark, gend_society_proposal_slides_fingerprint( $existing ) ) ) ) {
		return array( 'kept' => true );
	}
	foreach ( $existing as $row ) {
		ST_Slide_Store::delete_slide( (int) $row->slide_id );
	}
	$saved = 0;
	foreach ( $slides as $i => $s ) {
		$s = gend_society_proposal_slides_clean( $s );
		if ( '' === trim( $s['html'] ) ) {
			continue;
		}
		$id = ST_Slide_Store::insert_slide(
			array(
				'proposal_id' => $proposal_id,
				'name'        => '' !== $s['name'] ? $s['name'] : 'Slide ' . ( $i + 1 ),
				'html'        => $s['html'],
				'css'         => $s['css'],
				'js'          => '',
			)
		);
		if ( $id ) {
			++$saved;
		}
	}
	update_post_meta( $proposal_id, '_gs_generated_slides', gend_society_proposal_slides_fingerprint( (array) ST_Slide_Store::get_proposal_slides( $proposal_id ) ) );
	return array( 'saved' => $saved );
}
