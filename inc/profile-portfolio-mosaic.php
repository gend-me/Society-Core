<?php
/**
 * Overview › Portfolio (formerly Media): one mosaic of the member's media — Youzify photos / videos / audio / files,
 * blog posts and playlists — with filters (All · Photos · Videos · Audio · Files · Blog Posts · Playlists). The Blog
 * Posts and Playlists filters show the former Posts and Playlists sub-tabs (gend_society_portfolio_render_posts(),
 * blog-manager's bm_render_library_section()).
 *
 * Owners get "Add new" — a popup of type cards, each opening its own dashboard:
 *   Photo / Video / Audio / File → drag-and-drop upload dashboard (gend_society_portfolio_upload): media-library
 *     attachments authored by the member, registered in Youzify's media table (component user)
 *   Blog post → posts dashboard + the WordPress block editor (categories, featured image, gend-society SEO panel)
 *     in the popup. Members without edit rights get a scoped editing session (gend_society_member_post_*): a signed
 *     4-hour cookie that lets them write their OWN drafts — never publish, edit published or others' posts — and
 *     only on the post editor screens, the core editor REST routes and the editor's own AJAX actions
 *   Playlist → the Playlists filter's own New Playlist flow
 *   Link → a small form (web address, title, what you did), kept in user meta gs_portfolio_links; Links filter
 *
 * Assets: assets/profile-portfolio.css + .js.
 *
 * @package gend-society
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Upload rules per media type. */
function gend_society_portfolio_types() {
    return array(
        'image' => array( 'label' => __( 'Photo', 'gend-society' ), 'accept' => 'image/jpeg,image/png,image/gif,image/webp',
            'mimes' => array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp' ), 'max' => 10 ),
        'video' => array( 'label' => __( 'Video', 'gend-society' ), 'accept' => 'video/mp4,video/webm,video/quicktime',
            'mimes' => array( 'mp4|m4v' => 'video/mp4', 'webm' => 'video/webm', 'mov|qt' => 'video/quicktime' ), 'max' => 200 ),
        'audio' => array( 'label' => __( 'Audio', 'gend-society' ), 'accept' => 'audio/mpeg,audio/mp4,audio/wav,audio/ogg',
            'mimes' => array( 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'ogg|oga' => 'audio/ogg' ), 'max' => 50 ),
        'file'  => array( 'label' => __( 'File', 'gend-society' ), 'accept' => '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv',
            'mimes' => array( 'pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'ppt' => 'application/vnd.ms-powerpoint', 'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'txt' => 'text/plain', 'csv' => 'text/csv' ), 'max' => 25 ),
    );
}

/**
 * Youzify media rows the member added to their Portfolio: rows written by the Add new upload dashboard
 * (component 'user', source 'album_<type>'). Only these (owner 2026-11-14): avatar/cover changes, activity
 * posts, group media and other uploads stay out of the Portfolio.
 */
function gend_society_portfolio_media_rows( $user_id, $limit = 120 ) {
    global $wpdb;
    $t = $wpdb->prefix . 'youzify_media';
    // Speed pass 2026-12-17: the table check is cached for a day instead of a SHOW TABLES per profile view.
    $has = wp_cache_get( 'youzify_media_exists:' . $t, 'gend_society' );
    if ( false === $has ) {
        $has = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ? 'y' : 'n';
        wp_cache_set( 'youzify_media_exists:' . $t, $has, 'gend_society', DAY_IN_SECONDS );
    }
    if ( 'y' !== $has ) return array();
    $sql = "SELECT m.id, m.media_id, m.type, m.component, m.time FROM {$t} m
            WHERE m.user_id = %d AND m.component = 'user' AND m.source IN ('album_image', 'album_video', 'album_audio', 'album_file')
              AND m.privacy IN ('public', '')
            ORDER BY m.time DESC LIMIT %d";
    return (array) $wpdb->get_results( $wpdb->prepare( $sql, $user_id, $limit ) );
}

/** Build one mosaic item (array) from a Youzify media row. */
function gend_society_portfolio_media_item( $row, $is_own ) {
    $aid = (int) $row->media_id;
    if ( ! $aid || ! get_post( $aid ) ) return null;
    $type = in_array( $row->type, array( 'image', 'video', 'audio', 'file' ), true ) ? $row->type : 'file';
    $url  = (string) wp_get_attachment_url( $aid );
    if ( $url === '' ) return null;
    return array(
        'kind'   => $type,
        'id'     => (int) $row->id,
        // Upload filenames (e.g. 1785251727-bpfull) aren't titles — show none.
        'title'  => preg_match( '/^\d{6,}|bp(full|thumb)|^(img|dsc|image|screenshot)[-_ ]?\d/i', get_the_title( $aid ) ) ? '' : get_the_title( $aid ),
        'thumb'  => $type === 'image' ? (string) wp_get_attachment_image_url( $aid, 'medium_large' ) : '',
        'full'   => $url,
        'date'   => mysql2date( 'M j, Y', $row->time ),
        'ext'    => strtoupper( (string) pathinfo( wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) ),
        'mine'   => $is_own && (int) get_post_field( 'post_author', $aid ) === get_current_user_id() && $row->component === 'user',
    );
}

/** Links the member added to their portfolio (user meta gs_portfolio_links: id, url, title, desc, ts). */
function gend_society_portfolio_links( $user_id ) {
    $rows = get_user_meta( (int) $user_id, 'gs_portfolio_links', true );
    $out  = array();
    foreach ( is_array( $rows ) ? $rows : array() as $r ) {
        if ( ! is_array( $r ) || empty( $r['id'] ) || empty( $r['url'] ) ) continue;
        $out[] = array( 'id' => (int) $r['id'], 'url' => (string) $r['url'], 'title' => (string) ( $r['title'] ?? '' ), 'desc' => (string) ( $r['desc'] ?? '' ), 'ts' => (int) ( $r['ts'] ?? 0 ) );
    }
    return $out;
}

/*
 * Owner 2026-11-26: on their own profile members see ALL their personal media (Portfolio uploads, activity uploads,
 * chat files, Design Studio saves — attachments tagged _gend_member_media by the gend-member-media mu-plugin), their
 * Design Studio characters and slide decks (their Personal workspace brand), and choose per item whether visitors see it:
 *   attachment post meta _gs_pf_show '1' | '0'  (Portfolio uploads default to shown, everything else to hidden)
 *   deck (st_proposal) post meta _gs_pf_show '1' (default hidden)
 *   user meta gs_pf_shown_chars = [ character ids ] (default hidden)
 */

/** The member's Personal workspace group id (0 when none yet; never created here). */
function gend_society_portfolio_ws( $user_id ) {
    return (int) get_user_meta( (int) $user_id, '_gend_personal_workspace_group', true );
}

function gend_society_portfolio_mime_kind( $mime ) {
    $mime = (string) $mime;
    foreach ( array( 'image', 'video', 'audio' ) as $k ) if ( strpos( $mime, $k . '/' ) === 0 ) return $k;
    return 'file';
}

/** Personal media attachments (not already in the Portfolio as uploads); visitors only get the ones marked shown. */
function gend_society_portfolio_personal_media( $user_id, $is_own, $exclude ) {
    $meta = array( array( 'key' => '_gend_member_media', 'value' => (string) (int) $user_id ) );
    if ( ! $is_own ) $meta[] = array( 'key' => '_gs_pf_show', 'value' => '1' );
    $q = new WP_Query( array(
        'post_type' => 'attachment', 'post_status' => 'inherit', 'author' => (int) $user_id, 'posts_per_page' => 200,
        'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true, 'post__not_in' => array_map( 'intval', (array) $exclude ),
        'meta_query' => $meta,
    ) );
    $out = array();
    foreach ( $q->posts as $p ) {
        $url = (string) wp_get_attachment_url( $p->ID );
        if ( $url === '' ) continue;
        $kind  = gend_society_portfolio_mime_kind( $p->post_mime_type );
        $title = get_the_title( $p );
        $out[] = array(
            'kind' => $kind, 'id' => (int) $p->ID, 'att' => (int) $p->ID,
            'title' => preg_match( '/^\d{6,}|bp(full|thumb)|^(img|dsc|image|screenshot)[-_ ]?\d/i', $title ) ? '' : $title,
            'thumb' => $kind === 'image' ? (string) wp_get_attachment_image_url( $p->ID, 'medium_large' ) : '',
            'full' => $url, 'date' => get_the_date( 'M j, Y', $p ),
            'ext' => strtoupper( (string) pathinfo( wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) ),
            'mine' => false, 'ts' => (int) get_post_time( 'U', true, $p ),
            'vkey' => 'att:' . (int) $p->ID, 'show' => get_post_meta( $p->ID, '_gs_pf_show', true ) === '1',
        );
    }
    return $out;
}

/** Design Studio characters of the member's Personal workspace (portraits are served by the char-image endpoint). */
function gend_society_portfolio_characters( $user_id, $is_own ) {
    $ws = gend_society_portfolio_ws( $user_id );
    if ( ! $ws || ! function_exists( 'groups_get_groupmeta' ) ) return array();
    $list  = groups_get_groupmeta( $ws, '_aipa_studio_characters', true );
    $shown = (array) get_user_meta( (int) $user_id, 'gs_pf_shown_chars', true );
    $out   = array();
    foreach ( is_array( $list ) ? $list : array() as $c ) {
        if ( ! is_array( $c ) || empty( $c['id'] ) ) continue;
        $show = in_array( (string) $c['id'], $shown, true );
        if ( ! $is_own && ! $show ) continue;
        $out[] = array(
            'kind' => 'characters', 'id' => (string) $c['id'], 'title' => (string) ( $c['name'] ?? '' ),
            'thumb' => ! empty( $c['portrait'] ) ? add_query_arg( array( 'action' => 'gend_society_portfolio_char_img', 'u' => (int) $user_id, 'c' => (string) $c['id'], 'v' => (int) ( $c['updated'] ?? 0 ) ), admin_url( 'admin-ajax.php' ) ) : '',
            'full' => '', 'date' => ! empty( $c['updated'] ) ? wp_date( 'M j, Y', (int) $c['updated'] ) : '',
            'excerpt' => wp_trim_words( (string) ( $c['personality'] ?? '' ), 14, '…' ), 'ts' => (int) ( $c['updated'] ?? 0 ), 'mine' => false,
            'vkey' => 'char:' . $c['id'], 'show' => $show, 'studio' => 'characters',
        );
    }
    return $out;
}

/** Slide decks of the member's Personal workspace. */
function gend_society_portfolio_decks( $user_id, $is_own ) {
    $ws = gend_society_portfolio_ws( $user_id );
    if ( ! $ws || ! post_type_exists( 'st_proposal' ) ) return array();
    $meta = array( array( 'key' => '_psoo_bp_chapter_group', 'value' => (string) $ws ) );
    if ( ! $is_own ) $meta[] = array( 'key' => '_gs_pf_show', 'value' => '1' );
    $out = array();
    foreach ( get_posts( array( 'post_type' => 'st_proposal', 'post_status' => $is_own ? array( 'publish', 'draft', 'pending' ) : 'publish', 'posts_per_page' => 40, 'orderby' => 'modified', 'order' => 'DESC', 'meta_query' => $meta ) ) as $p ) {
        $n = 0;
        if ( class_exists( 'ST_Slide_Store' ) ) { $sl = ST_Slide_Store::get_proposal_slides( $p->ID ); $n = is_array( $sl ) ? count( $sl ) : 0; }
        $out[] = array(
            'kind' => 'slides', 'id' => (int) $p->ID, 'title' => $p->post_title ?: sprintf( __( 'Deck #%d', 'gend-society' ), $p->ID ),
            'thumb' => '', 'full' => $p->post_status === 'publish' ? (string) get_permalink( $p ) : '',
            'date' => get_the_modified_date( 'M j, Y', $p ), 'excerpt' => sprintf( _n( '%d slide', '%d slides', $n, 'gend-society' ), $n ),
            'ts' => (int) get_post_modified_time( 'U', true, $p ), 'mine' => false,
            'vkey' => 'deck:' . (int) $p->ID, 'show' => get_post_meta( $p->ID, '_gs_pf_show', true ) === '1', 'studio' => 'slides',
        );
    }
    return $out;
}

/** All mosaic items for a member. */
function gend_society_portfolio_items( $user_id, $is_own ) {
    $items = array();
    $seen  = array();
    foreach ( gend_society_portfolio_media_rows( $user_id ) as $row ) {
        $it = gend_society_portfolio_media_item( $row, $is_own );
        if ( ! $it ) continue;
        $aid  = (int) $row->media_id;
        $show = get_post_meta( $aid, '_gs_pf_show', true ) !== '0';
        if ( ! $is_own && ! $show ) continue;
        $seen[] = $aid;
        $items[] = $it + array( 'ts' => strtotime( $row->time ), 'att' => $aid, 'vkey' => 'att:' . $aid, 'show' => $show );
    }
    foreach ( gend_society_portfolio_personal_media( $user_id, $is_own, $seen ) as $it ) $items[] = $it;
    foreach ( gend_society_portfolio_characters( $user_id, $is_own ) as $it ) $items[] = $it;
    foreach ( gend_society_portfolio_decks( $user_id, $is_own ) as $it ) $items[] = $it;
    $posts = get_posts( array( 'post_type' => 'post', 'author' => $user_id, 'post_status' => $is_own ? array( 'publish', 'pending', 'draft' ) : 'publish', 'posts_per_page' => 40 ) );
    foreach ( $posts as $p ) {
        $items[] = array(
            'kind' => 'post', 'id' => (int) $p->ID, 'title' => get_the_title( $p ), 'thumb' => (string) get_the_post_thumbnail_url( $p, 'medium_large' ),
            'full' => (string) get_permalink( $p ), 'date' => get_the_date( 'M j, Y', $p ), 'excerpt' => wp_trim_words( wp_strip_all_tags( get_the_excerpt( $p ) ), 18, '…' ),
            'status' => $p->post_status, 'ts' => (int) get_post_time( 'U', true, $p ), 'mine' => false,
        );
    }
    foreach ( gend_society_portfolio_links( $user_id ) as $l ) {
        $items[] = array(
            'kind' => 'link', 'id' => (int) $l['id'], 'title' => $l['title'], 'thumb' => '', 'full' => $l['url'], 'date' => wp_date( 'M j, Y', (int) $l['ts'] ),
            'excerpt' => $l['desc'], 'host' => (string) preg_replace( '/^www\./i', '', (string) wp_parse_url( $l['url'], PHP_URL_HOST ) ), 'ts' => (int) $l['ts'], 'mine' => $is_own,
        );
    }
    if ( defined( 'BM_PLAYLIST_CPT' ) ) {
        $viewer = get_current_user_id();
        foreach ( get_posts( array( 'post_type' => BM_PLAYLIST_CPT, 'author' => $user_id, 'post_status' => 'publish', 'posts_per_page' => 40 ) ) as $p ) {
            if ( function_exists( 'bm_playlist_viewer_can_read' ) && ! bm_playlist_viewer_can_read( $p, $viewer ) ) continue;
            $items[] = array(
                'kind' => 'playlist', 'id' => (int) $p->ID, 'title' => get_the_title( $p ), 'thumb' => (string) get_the_post_thumbnail_url( $p, 'medium_large' ),
                'full' => (string) get_permalink( $p ), 'date' => get_the_modified_date( 'M j, Y', $p ), 'ts' => (int) get_post_modified_time( 'U', true, $p ), 'mine' => false,
            );
        }
    }
    usort( $items, function ( $a, $b ) { return $b['ts'] <=> $a['ts']; } );
    return $items;
}

/** One mosaic tile. */
function gend_society_portfolio_tile( $it ) {
    $kind = $it['kind'];
    $badge = array( 'image' => __( 'Photo', 'gend-society' ), 'video' => __( 'Video', 'gend-society' ), 'audio' => __( 'Audio', 'gend-society' ),
        'file' => __( 'File', 'gend-society' ), 'post' => __( 'Blog post', 'gend-society' ), 'playlist' => __( 'Playlist', 'gend-society' ), 'link' => __( 'Link', 'gend-society' ),
        'slides' => __( 'Slides', 'gend-society' ), 'characters' => __( 'Character', 'gend-society' ) )[ $kind ];
    // Design Studio items: the owner opens them in the Studio; visitors see a portrait / a deck card.
    $studio = ! empty( $it['studio'] ) && ! empty( $it['vkey'] ) && isset( $it['show'] ) && ! empty( $GLOBALS['gend_society_portfolio_is_own'] );
    $is_link = in_array( $kind, array( 'post', 'playlist', 'file', 'link' ), true );
    $new_tab = in_array( $kind, array( 'file', 'link' ), true ) ? ' target="_blank" rel="noopener' . ( $kind === 'link' ? ' nofollow ugc' : '' ) . '"' : '';
    ob_start();
    ?>
    <figure class="gs-pf-tile gs-pf-tile--<?php echo esc_attr( $kind ); ?><?php echo ( isset( $it['show'] ) && ! $it['show'] ) ? ' is-hidden' : ''; ?>" data-kind="<?php echo esc_attr( $kind ); ?>" data-id="<?php echo esc_attr( $it['id'] ); ?>">
        <?php if ( $studio ) : ?>
            <button type="button" class="gs-pf-tile__media<?php echo $it['thumb'] ? '' : ' gs-pf-tile__art'; ?>" data-gs-pf-studio="<?php echo esc_attr( $it['studio'] ); ?>" data-gs-pf-project="<?php echo esc_attr( $it['id'] ); ?>" data-gs-pf-project-title="<?php echo esc_attr( $it['title'] ); ?>" title="<?php esc_attr_e( 'Open in the Design Studio', 'gend-society' ); ?>">
                <?php if ( $it['thumb'] ) : ?><img src="<?php echo esc_url( $it['thumb'] ); ?>" alt="<?php echo esc_attr( $it['title'] ); ?>" loading="lazy"><?php else : ?><span class="gs-pf-type__icon gs-pf-type--<?php echo esc_attr( $kind ); ?>"><?php echo gend_society_portfolio_icon( $kind ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><?php endif; ?>
            </button>
        <?php elseif ( $kind === 'characters' ) : ?>
            <?php if ( $it['thumb'] ) : ?><button type="button" class="gs-pf-tile__media" data-gs-pf-zoom="<?php echo esc_url( $it['thumb'] ); ?>"><img src="<?php echo esc_url( $it['thumb'] ); ?>" alt="<?php echo esc_attr( $it['title'] ); ?>" loading="lazy"></button>
            <?php else : ?><div class="gs-pf-tile__media gs-pf-tile__art"><span class="gs-pf-type__icon gs-pf-type--characters"><?php echo gend_society_portfolio_icon( 'characters' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></div><?php endif; ?>
        <?php elseif ( $kind === 'slides' ) : ?>
            <?php if ( $it['full'] ) : ?><a class="gs-pf-tile__media gs-pf-tile__art" href="<?php echo esc_url( $it['full'] ); ?>"><?php else : ?><div class="gs-pf-tile__media gs-pf-tile__art"><?php endif; ?>
                <span class="gs-pf-type__icon gs-pf-type--slides"><?php echo gend_society_portfolio_icon( 'slides' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
            <?php echo $it['full'] ? '</a>' : '</div>'; ?>
        <?php elseif ( $kind === 'link' ) : ?>
            <a class="gs-pf-tile__media gs-pf-tile__art gs-pf-tile__link" href="<?php echo esc_url( $it['full'] ); ?>"<?php echo $new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
                <span class="gs-pf-type__icon gs-pf-type--link"><?php echo gend_society_portfolio_icon( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <span class="gs-pf-tile__host"><?php echo esc_html( $it['host'] ?? '' ); ?></span>
            </a>
        <?php elseif ( $kind === 'image' ) : ?>
            <button type="button" class="gs-pf-tile__media" data-gs-pf-zoom="<?php echo esc_url( $it['full'] ); ?>"><img src="<?php echo esc_url( $it['thumb'] ?: $it['full'] ); ?>" alt="<?php echo esc_attr( $it['title'] ); ?>" loading="lazy"></button>
        <?php elseif ( $kind === 'video' ) : ?>
            <div class="gs-pf-tile__media"><video src="<?php echo esc_url( $it['full'] ); ?>" controls preload="metadata" playsinline></video></div>
        <?php elseif ( $kind === 'audio' ) : ?>
            <div class="gs-pf-tile__media gs-pf-tile__art"><span class="gs-pf-glyph" aria-hidden="true">♪</span><audio src="<?php echo esc_url( $it['full'] ); ?>" controls preload="none"></audio></div>
        <?php elseif ( $it['thumb'] ) : ?>
            <a class="gs-pf-tile__media" href="<?php echo esc_url( $it['full'] ); ?>"<?php echo $kind === 'file' ? ' target="_blank" rel="noopener"' : ''; ?>><img src="<?php echo esc_url( $it['thumb'] ); ?>" alt="" loading="lazy"></a>
        <?php else : ?>
            <a class="gs-pf-tile__media gs-pf-tile__art" href="<?php echo esc_url( $it['full'] ); ?>"<?php echo $kind === 'file' ? ' target="_blank" rel="noopener"' : ''; ?>>
                <span class="gs-pf-glyph" aria-hidden="true"><?php echo $kind === 'file' ? esc_html( $it['ext'] ?: 'FILE' ) : ( $kind === 'playlist' ? '▶' : '✎' ); ?></span>
            </a>
        <?php endif; ?>
        <figcaption>
            <span class="gs-pf-badge"><?php echo esc_html( $badge ); ?></span>
            <?php if ( ( $it['status'] ?? '' ) === 'pending' ) : ?><span class="gs-pf-badge is-review"><?php esc_html_e( 'In review', 'gend-society' ); ?></span><?php endif; ?>
            <?php if ( ( $it['status'] ?? '' ) === 'draft' ) : ?><span class="gs-pf-badge is-review"><?php esc_html_e( 'Draft', 'gend-society' ); ?></span><?php endif; ?>
            <?php if ( $is_link || $kind === 'post' ) : ?>
                <a class="gs-pf-title" href="<?php echo esc_url( $it['full'] ); ?>"<?php echo $new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>><?php echo esc_html( $it['title'] ); ?></a>
            <?php elseif ( $it['title'] !== '' ) : ?>
                <span class="gs-pf-title"><?php echo esc_html( $it['title'] ); ?></span>
            <?php endif; ?>
            <?php if ( ! empty( $it['excerpt'] ) ) : ?><span class="gs-pf-excerpt"><?php echo esc_html( $it['excerpt'] ); ?></span><?php endif; ?>
            <span class="gs-pf-date"><?php echo esc_html( $it['date'] ); ?></span>
        </figcaption>
        <?php if ( ! empty( $GLOBALS['gend_society_portfolio_is_own'] ) && ! empty( $it['vkey'] ) && isset( $it['show'] ) ) : ?>
            <button type="button" class="gs-pf-vis<?php echo $it['show'] ? ' is-on' : ''; ?>" data-gs-pf-vis="<?php echo esc_attr( $it['vkey'] ); ?>" aria-pressed="<?php echo $it['show'] ? 'true' : 'false'; ?>"
                title="<?php echo $it['show'] ? esc_attr__( 'Visitors can see this. Click to hide it from your profile.', 'gend-society' ) : esc_attr__( 'Only you can see this. Click to show it on your profile.', 'gend-society' ); ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path class="gs-pf-vis__eye" d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle class="gs-pf-vis__eye" cx="12" cy="12" r="3"/><path class="gs-pf-vis__off" d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4M6.6 6.6A17 17 0 0 0 2 12s3.6 7 10 7a9.7 9.7 0 0 0 5.4-1.6"/></svg>
                <span data-on="<?php esc_attr_e( 'Visible', 'gend-society' ); ?>" data-off="<?php esc_attr_e( 'Hidden', 'gend-society' ); ?>"><?php echo $it['show'] ? esc_html__( 'Visible', 'gend-society' ) : esc_html__( 'Hidden', 'gend-society' ); ?></span>
            </button>
        <?php endif; ?>
        <?php if ( ! empty( $it['mine'] ) ) : ?><button type="button" class="gs-pf-remove" data-gs-pf-remove="<?php echo esc_attr( $it['id'] ); ?>"<?php echo $kind === 'link' ? ' data-gs-pf-remove-kind="link"' : ''; ?> aria-label="<?php esc_attr_e( 'Remove', 'gend-society' ); ?>">&times;</button><?php endif; ?>
    </figure>
    <?php
    return ob_get_clean();
}

/** The Portfolio panel. */
function gend_society_render_portfolio_panel( $user_id, $is_own ) {
    $user_id = (int) $user_id;
    $GLOBALS['gend_society_portfolio_is_own'] = (bool) $is_own;
    $items = gend_society_portfolio_items( $user_id, $is_own );
    $counts = array( 'image' => 0, 'video' => 0, 'audio' => 0, 'file' => 0, 'link' => 0, 'post' => 0, 'playlist' => 0, 'slides' => 0, 'characters' => 0 );
    foreach ( $items as $it ) $counts[ $it['kind'] ]++;
    $has_playlists = function_exists( 'bm_render_library_section' );

    $css = GEND_SOCIETY_DIR . 'assets/profile-portfolio.css';
    echo '<link rel="stylesheet" id="gend-society-portfolio-css" href="' . esc_url( GEND_SOCIETY_URL . 'assets/profile-portfolio.css?ver=' . GEND_SOCIETY_VERSION . '.' . @filemtime( $css ) ) . '" media="all" />';
    $js = GEND_SOCIETY_DIR . 'assets/profile-portfolio.js';
    wp_enqueue_script( 'gend-society-portfolio', GEND_SOCIETY_URL . 'assets/profile-portfolio.js', array(), GEND_SOCIETY_VERSION . '.' . @filemtime( $js ), true );

    // Owner 2026-11-26: Slides and Characters (Design Studio) join the filters, next to the other Studio kinds.
    $filters = array(
        'all'        => __( 'All', 'gend-society' ),
        'image'      => __( 'Photos', 'gend-society' ),
        'video'      => __( 'Videos', 'gend-society' ),
        'audio'      => __( 'Audio', 'gend-society' ),
        'slides'     => __( 'Slides', 'gend-society' ),
        'characters' => __( 'Characters', 'gend-society' ),
        'file'       => __( 'Files', 'gend-society' ),
        'link'     => __( 'Links', 'gend-society' ),
        'post'     => __( 'Blog Posts', 'gend-society' ),
    );
    if ( $has_playlists ) $filters['playlist'] = __( 'Playlists', 'gend-society' );
    $types = gend_society_portfolio_types();
    $upload_cap = (int) floor( wp_max_upload_size() / MB_IN_BYTES );
    $type_meta = array();
    $plural = array( 'image' => __( 'Photos', 'gend-society' ), 'video' => __( 'Videos', 'gend-society' ), 'audio' => __( 'Audio', 'gend-society' ), 'file' => __( 'Files', 'gend-society' ) );
    $blurb = array(
        'image' => __( 'Show your work in pictures — screenshots, designs, events and products.', 'gend-society' ),
        'video' => __( 'Demos, walkthroughs and highlight reels that play right on your profile.', 'gend-society' ),
        'audio' => __( 'Podcasts, interviews, music and voice notes for your audience.', 'gend-society' ),
        'file'  => __( 'Decks, case studies, one-pagers and documents people can open.', 'gend-society' ),
    );
    foreach ( $types as $k => $t ) {
        $type_meta[ $k ] = array( 'label' => $t['label'], 'plural' => $plural[ $k ], 'accept' => $t['accept'], 'max' => min( $t['max'], $upload_cap ),
            'blurb' => $blurb[ $k ], 'formats' => strtoupper( implode( ', ', array_map( function ( $x ) { return str_replace( '|', ' / ', $x ); }, array_keys( $t['mimes'] ) ) ) ), 'count' => $counts[ $k ] );
    }
    // The owner's Studio projects for the filters' Projects menu: decks + characters from the server (image / video /
    // audio projects live in the browser's IndexedDB and are read by the script).
    $studio_items = array( 'slides' => array(), 'characters' => array() );
    foreach ( $items as $it ) {
        if ( $is_own && in_array( $it['kind'], array( 'slides', 'characters' ), true ) ) $studio_items[ $it['kind'] ][] = array( 'id' => $it['id'], 'title' => $it['title'] );
    }
    $ws = $is_own ? ( function_exists( 'gend_society_personal_workspace_group' ) ? (int) gend_society_personal_workspace_group( $user_id ) : gend_society_portfolio_ws( $user_id ) ) : 0;
    $own_posts = $is_own ? get_posts( array( 'post_type' => 'post', 'author' => $user_id, 'post_status' => array( 'publish', 'pending', 'draft' ), 'posts_per_page' => 40 ) ) : array();
    $post_counts = array( 'publish' => 0, 'pending' => 0, 'draft' => 0 );
    foreach ( $own_posts as $op ) $post_counts[ $op->post_status ]++;
    ?>
    <div class="gs-pf" data-gs-pf data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( $is_own ? wp_create_nonce( 'gs_portfolio' ) : '' ); ?>"<?php if ( $is_own ) : ?> data-types="<?php echo esc_attr( wp_json_encode( $type_meta ) ); ?>" data-ws="<?php echo (int) $ws; ?>" data-studio-items="<?php echo esc_attr( wp_json_encode( $studio_items ) ); ?>"<?php endif; ?>>
        <div class="gs-pf-bar">
            <div class="gs-pf-filters" role="tablist">
                <?php foreach ( $filters as $k => $l ) : $n = $k === 'all' ? count( $items ) : $counts[ $k ]; ?>
                <button type="button" class="gs-pf-filter<?php echo $k === 'all' ? ' is-active' : ''; ?>" data-gs-pf-filter="<?php echo esc_attr( $k ); ?>" role="tab" aria-selected="<?php echo $k === 'all' ? 'true' : 'false'; ?>">
                    <i class="gs-pf-filter__ic gs-pf-type--<?php echo esc_attr( $k ); ?>"><?php echo gend_society_portfolio_icon( $k ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></i><?php echo esc_html( $l ); ?><?php if ( $n ) : ?> <span data-gs-pf-n><?php echo (int) $n; ?></span><?php endif; ?>
                </button>
                <?php endforeach; ?>
            </div>
        </div>
        <p class="gs-pf-status" data-gs-pf-status aria-live="polite"></p>

        <?php // Owner 2026-11-26: the sidebar (Studio CTA + storage) sits beside every filter; Add new tops the list. ?>
        <div class="gs-pf-body<?php echo ( $is_own && has_action( 'gend_society_portfolio_sidebar' ) ) ? ' gs-pf-body--with-side' : ''; ?>">
        <div class="gs-pf-main">
        <?php if ( $is_own ) : ?>
        <div class="gs-pf-addbar gs-pf-type--all" data-gs-pf-addbar>
            <button type="button" class="gs-pf-addnew" data-gs-pf-addnew>
                <span class="gs-pf-addnew__plus" aria-hidden="true">+</span>
                <span class="gs-pf-addnew__txt"><strong data-gs-pf-addnew-title><?php esc_html_e( 'Add new', 'gend-society' ); ?></strong><small data-gs-pf-addnew-text><?php esc_html_e( 'Photos, videos, audio, slides, characters, files, links, blog posts and playlists', 'gend-society' ); ?></small></span>
            </button>
            <label class="gs-pf-proj" data-gs-pf-proj hidden>
                <span class="gs-pf-proj__label"><?php esc_html_e( 'Projects', 'gend-society' ); ?></span>
                <select data-gs-pf-proj-select data-empty="<?php esc_attr_e( 'No saved projects yet', 'gend-society' ); ?>" data-pick="<?php esc_attr_e( 'Open a project…', 'gend-society' ); ?>"></select>
            </label>
        </div>
        <?php endif; ?>
        <div class="gs-pf-pane is-active" data-gs-pf-pane="mosaic">
            <div class="gs-pf-mosaic" data-gs-pf-mosaic>
                <?php foreach ( $items as $it ) echo gend_society_portfolio_tile( $it ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
            <p class="gs-pf-empty" data-gs-pf-empty<?php echo $items ? ' hidden' : ''; ?>><?php echo $is_own ? esc_html__( 'Nothing here yet. Use Add new to share photos, videos, audio, slides, characters, files, links, blog posts and playlists.', 'gend-society' ) : esc_html__( 'This member hasn’t shared anything here yet.', 'gend-society' ); ?></p>
        </div>
        <div class="gs-pf-pane" data-gs-pf-pane="post">
            <?php if ( function_exists( 'gend_society_portfolio_render_posts' ) ) gend_society_portfolio_render_posts(); ?>
        </div>
        <?php if ( $has_playlists ) : ?>
        <div class="gs-pf-pane" data-gs-pf-pane="playlist">
            <?php bm_render_library_section(); ?>
        </div>
        <?php endif; ?>
        </div><!-- /.gs-pf-main -->
        <?php if ( $is_own ) do_action( 'gend_society_portfolio_sidebar', $user_id ); // Owner 11-25 #6: Studio CTA + personal media usage (gend-member-media mu-plugin). ?>
        </div><!-- /.gs-pf-body -->

        <div class="gs-pf-zoom" data-gs-pf-zoom-box hidden><button type="button" aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button><img alt=""></div>

        <?php if ( $is_own ) gend_society_portfolio_owner_popups( $type_meta, $own_posts, $post_counts, $has_playlists, $counts ); ?>
    </div>
    <?php
}

/** Inline SVG icon for a type card. */
function gend_society_portfolio_icon( $k ) {
    $paths = array(
        'image'    => '<rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/>',
        'video'    => '<rect x="2.5" y="5" width="14" height="14" rx="3"/><path d="m16.5 10 5-3v10l-5-3"/>',
        'audio'    => '<path d="M9 18V6l11-2v12"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/>',
        'file'     => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
        'post'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13 7 4 4"/><path d="M14 20h6"/>',
        'playlist' => '<path d="M3 6h12M3 11h12M3 16h7"/><path d="m16 14 5 3-5 3z"/>',
        'link'     => '<path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/>',
        'slides'     => '<rect x="2.5" y="4" width="19" height="13" rx="2.5"/><path d="M12 17v3.5M8 20.5h8"/><path d="m10 8.5 4 2-4 2z"/>',
        'characters' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/><path d="M16.5 3.5l1 1.6 1.8.4-1.3 1.3.3 1.8-1.8-.8"/>',
        'all'      => '<rect x="3" y="3" width="7.5" height="7.5" rx="2"/><rect x="13.5" y="3" width="7.5" height="7.5" rx="2"/><rect x="3" y="13.5" width="7.5" height="7.5" rx="2"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="2"/>',
    );
    if ( ! isset( $paths[ $k ] ) ) return '';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[ $k ] . '</svg>';
}

/** Owner popups: Add new (type cards), media upload dashboard, blog post dashboard + block editor. */
function gend_society_portfolio_owner_popups( $type_meta, $own_posts, $post_counts, $has_playlists, $counts ) {
    $cards = array();
    foreach ( $type_meta as $k => $t ) $cards[ $k ] = array( 'title' => $t['label'], 'text' => $t['blurb'], 'n' => $t['count'], 'open' => 'media:' . $k );
    $cards['link'] = array( 'title' => __( 'Link', 'gend-society' ), 'text' => __( 'Point to live sites, case studies, app stores, articles or anything else you made that lives online.', 'gend-society' ), 'n' => $counts['link'], 'open' => 'link' );
    $cards['post'] = array( 'title' => __( 'Blog post', 'gend-society' ), 'text' => __( 'Write in the full block editor with categories, a featured image and SEO settings.', 'gend-society' ), 'n' => $counts['post'], 'open' => 'post' );
    if ( $has_playlists ) $cards['playlist'] = array( 'title' => __( 'Playlist', 'gend-society' ), 'text' => __( 'Curate videos, tracks and posts into a collection people can follow.', 'gend-society' ), 'n' => $counts['playlist'], 'open' => 'playlist' );
    // Owner 2026-11-26: Slides and Characters are made in the Design Studio (on the member's Personal workspace).
    $studio_cards = array(
        'slides'     => array( 'title' => __( 'Slides', 'gend-society' ), 'text' => __( 'Build a presentation in the Design Studio and show the deck on your profile.', 'gend-society' ), 'n' => $counts['slides'], 'open' => 'studio:slides' ),
        'characters' => array( 'title' => __( 'Character', 'gend-society' ), 'text' => __( 'Design a recurring character with a look, a personality and a voice in the Design Studio.', 'gend-society' ), 'n' => $counts['characters'], 'open' => 'studio:characters' ),
    );
    $ordered = array();
    foreach ( array( 'image', 'video', 'audio', 'slides', 'characters', 'file', 'link', 'post', 'playlist' ) as $k ) {
        if ( isset( $cards[ $k ] ) ) $ordered[ $k ] = $cards[ $k ];
        elseif ( isset( $studio_cards[ $k ] ) ) $ordered[ $k ] = $studio_cards[ $k ];
    }
    $cards = $ordered;
    $can_publish = current_user_can( 'publish_posts' );
    ?>
    <div class="gs-pf-modal" data-gs-pf-modal="addnew" hidden role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Add to your portfolio', 'gend-society' ); ?>">
        <div class="gs-pf-modal__box gs-pf-modal__box--wide">
            <button type="button" class="gs-pf-modal__x" data-gs-pf-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
            <header class="gs-pf-hero">
                <span class="gs-pf-hero__eyebrow"><?php esc_html_e( 'Portfolio studio', 'gend-society' ); ?></span>
                <h3><?php esc_html_e( 'What would you like to add?', 'gend-society' ); ?></h3>
                <p><?php esc_html_e( 'Everything you add shows in your Portfolio mosaic for visitors to explore.', 'gend-society' ); ?></p>
            </header>
            <div class="gs-pf-types">
                <?php foreach ( $cards as $k => $c ) : ?>
                <button type="button" class="gs-pf-type gs-pf-type--<?php echo esc_attr( $k ); ?>" data-gs-pf-open="<?php echo esc_attr( $c['open'] ); ?>">
                    <span class="gs-pf-type__icon"><?php echo gend_society_portfolio_icon( $k ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                    <span class="gs-pf-type__title"><?php echo esc_html( $c['title'] ); ?></span>
                    <span class="gs-pf-type__text"><?php echo esc_html( $c['text'] ); ?></span>
                    <span class="gs-pf-type__foot"><span class="gs-pf-type__n"><?php echo esc_html( sprintf( _n( '%d in portfolio', '%d in portfolio', (int) $c['n'], 'gend-society' ), (int) $c['n'] ) ); ?></span><span class="gs-pf-type__go" aria-hidden="true">→</span></span>
                </button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="gs-pf-modal" data-gs-pf-modal="media" hidden role="dialog" aria-modal="true" aria-labelledby="gs-pf-media-title">
        <div class="gs-pf-modal__box gs-pf-modal__box--wide gs-pf-dash" data-gs-pf-media-dash>
            <button type="button" class="gs-pf-modal__x" data-gs-pf-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
            <button type="button" class="gs-pf-back" data-gs-pf-open="addnew">← <?php esc_html_e( 'All types', 'gend-society' ); ?></button>
            <header class="gs-pf-dash__head">
                <span class="gs-pf-dash__icon" data-gs-pf-media-icon></span>
                <div>
                    <h3 id="gs-pf-media-title" data-gs-pf-media-title></h3>
                    <p data-gs-pf-media-blurb></p>
                </div>
                <div class="gs-pf-dash__stats">
                    <div><strong data-gs-pf-media-count>0</strong><span><?php esc_html_e( 'in portfolio', 'gend-society' ); ?></span></div>
                    <div><strong data-gs-pf-media-session>0</strong><span><?php esc_html_e( 'added now', 'gend-society' ); ?></span></div>
                </div>
            </header>
            <label class="gs-pf-drop" data-gs-pf-drop>
                <input type="file" multiple data-gs-pf-files hidden>
                <span class="gs-pf-drop__icon" data-gs-pf-drop-icon></span>
                <strong><?php esc_html_e( 'Drag & drop files here', 'gend-society' ); ?></strong>
                <span><?php esc_html_e( 'or click to choose from your device', 'gend-society' ); ?></span>
                <small data-gs-pf-media-rules></small>
            </label>
            <ul class="gs-pf-queue" data-gs-pf-queue></ul>
            <section class="gs-pf-recent">
                <h4><?php esc_html_e( 'Recently added', 'gend-society' ); ?></h4>
                <div class="gs-pf-recent__grid" data-gs-pf-recent></div>
            </section>
        </div>
    </div>

    <div class="gs-pf-modal" data-gs-pf-modal="link" hidden role="dialog" aria-modal="true" aria-labelledby="gs-pf-link-title">
        <div class="gs-pf-modal__box gs-pf-modal__box--wide gs-pf-dash gs-pf-dash--link">
            <button type="button" class="gs-pf-modal__x" data-gs-pf-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
            <button type="button" class="gs-pf-back" data-gs-pf-open="addnew">← <?php esc_html_e( 'All types', 'gend-society' ); ?></button>
            <header class="gs-pf-dash__head">
                <span class="gs-pf-dash__icon gs-pf-type--link"><?php echo gend_society_portfolio_icon( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <div>
                    <h3 id="gs-pf-link-title"><?php esc_html_e( 'Add a link', 'gend-society' ); ?></h3>
                    <p><?php esc_html_e( 'A live site you built, a case study, an app listing or an article. Visitors open it in a new tab.', 'gend-society' ); ?></p>
                </div>
                <div class="gs-pf-dash__stats">
                    <div><strong data-gs-pf-link-count><?php echo (int) $counts['link']; ?></strong><span><?php esc_html_e( 'in portfolio', 'gend-society' ); ?></span></div>
                </div>
            </header>
            <form class="gs-pf-linkform" data-gs-pf-linkform>
                <label><?php esc_html_e( 'Web address', 'gend-society' ); ?><input type="url" name="url" required maxlength="500" placeholder="https://" inputmode="url"></label>
                <label><?php esc_html_e( 'Title', 'gend-society' ); ?><input type="text" name="title" maxlength="120" placeholder="<?php esc_attr_e( 'e.g. Online store for Maple & Co.', 'gend-society' ); ?>"></label>
                <label><?php esc_html_e( 'What you did (optional)', 'gend-society' ); ?><textarea name="desc" rows="3" maxlength="300" placeholder="<?php esc_attr_e( 'One or two lines on your part in it.', 'gend-society' ); ?>"></textarea></label>
                <div class="gs-pf-modal__actions"><button type="submit" class="gs-pf-add__btn"><?php esc_html_e( 'Add to portfolio', 'gend-society' ); ?></button></div>
                <p class="gs-pf-modal__note" data-gs-pf-link-msg aria-live="polite"></p>
            </form>
        </div>
    </div>

    <div class="gs-pf-modal" data-gs-pf-modal="post" hidden role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Blog posts', 'gend-society' ); ?>">
        <div class="gs-pf-modal__box gs-pf-modal__box--wide gs-pf-dash" data-gs-pf-post-dash>
            <button type="button" class="gs-pf-modal__x" data-gs-pf-close aria-label="<?php esc_attr_e( 'Close', 'gend-society' ); ?>">&times;</button>
            <button type="button" class="gs-pf-back" data-gs-pf-open="addnew">← <?php esc_html_e( 'All types', 'gend-society' ); ?></button>
            <header class="gs-pf-dash__head">
                <span class="gs-pf-dash__icon gs-pf-type--post"><?php echo gend_society_portfolio_icon( 'post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <div>
                    <h3><?php esc_html_e( 'Blog posts', 'gend-society' ); ?></h3>
                    <p><?php echo $can_publish ? esc_html__( 'Write in the WordPress block editor — set categories, a featured image and SEO, then publish.', 'gend-society' ) : esc_html__( 'Write in the WordPress block editor — set categories, a featured image and SEO, then submit for review. The gend.me team approves posts before they go public.', 'gend-society' ); ?></p>
                </div>
                <div class="gs-pf-dash__stats">
                    <div><strong><?php echo (int) $post_counts['publish']; ?></strong><span><?php esc_html_e( 'published', 'gend-society' ); ?></span></div>
                    <div><strong><?php echo (int) $post_counts['pending']; ?></strong><span><?php esc_html_e( 'in review', 'gend-society' ); ?></span></div>
                    <div><strong><?php echo (int) $post_counts['draft']; ?></strong><span><?php esc_html_e( 'drafts', 'gend-society' ); ?></span></div>
                </div>
            </header>
            <button type="button" class="gs-pf-start" data-gs-pf-editor="0">
                <span class="gs-pf-start__icon"><?php echo gend_society_portfolio_icon( 'post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
                <span><strong><?php esc_html_e( 'Start a new post', 'gend-society' ); ?></strong><small><?php esc_html_e( 'Opens the block editor right here', 'gend-society' ); ?></small></span>
                <span class="gs-pf-type__go" aria-hidden="true">→</span>
            </button>
            <?php if ( $own_posts ) : ?>
            <ul class="gs-pf-postlist">
                <?php foreach ( $own_posts as $op ) :
                    $st = $op->post_status;
                    $label = array( 'publish' => __( 'Published', 'gend-society' ), 'pending' => __( 'In review', 'gend-society' ), 'draft' => __( 'Draft', 'gend-society' ) )[ $st ];
                ?>
                <li>
                    <span class="gs-pf-postlist__thumb"<?php $th = get_the_post_thumbnail_url( $op, 'thumbnail' ); echo $th ? ' style="background-image:url(' . esc_url( $th ) . ')"' : ''; ?>></span>
                    <span class="gs-pf-postlist__meta"><b><?php echo esc_html( get_the_title( $op ) ?: __( '(no title)', 'gend-society' ) ); ?></b><small><?php echo esc_html( get_the_modified_date( 'M j, Y', $op ) ); ?></small></span>
                    <span class="gs-pf-badge<?php echo $st === 'publish' ? '' : ' is-review'; ?>"><?php echo esc_html( $label ); ?></span>
                    <?php if ( $st === 'publish' ) : ?>
                        <a class="gs-pf-mini" href="<?php echo esc_url( get_permalink( $op ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'gend-society' ); ?></a>
                    <?php else : ?>
                        <button type="button" class="gs-pf-mini" data-gs-pf-editor="<?php echo (int) $op->ID; ?>"><?php esc_html_e( 'Continue editing', 'gend-society' ); ?></button>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
        <div class="gs-pf-editor" data-gs-pf-editor-stage hidden>
            <div class="gs-pf-editor__bar">
                <button type="button" class="gs-pf-back" data-gs-pf-editor-close>← <?php esc_html_e( 'Back to my posts', 'gend-society' ); ?></button>
                <span><?php echo $can_publish ? esc_html__( 'Publish from the editor’s top bar when you’re ready.', 'gend-society' ) : esc_html__( 'Use “Submit for Review” in the editor’s top bar when you’re ready.', 'gend-society' ); ?></span>
            </div>
            <iframe class="gs-pf-editor__frame" data-gs-pf-editor-frame title="<?php esc_attr_e( 'Block editor', 'gend-society' ); ?>"></iframe>
        </div>
    </div>
    <?php
}

// ── AJAX (profile owner) ────────────────────────────────────────────────────────────────────────────────────────
function gend_society_portfolio_require_owner() {
    check_ajax_referer( 'gs_portfolio', 'nonce' );
    $uid = get_current_user_id();
    if ( ! $uid ) wp_send_json_error( array( 'message' => __( 'Please log in again.', 'gend-society' ) ), 403 );
    return $uid;
}

/** Store an uploaded $_FILES[$field] as the member's attachment, restricted to $mimes / $max MB. */
function gend_society_portfolio_store_upload( $field, $mimes, $max_mb, $uid, $parent = 0 ) {
    if ( empty( $_FILES[ $field ] ) || ! empty( $_FILES[ $field ]['error'] ) ) return new WP_Error( 'gs_pf', __( 'No file received.', 'gend-society' ) );
    if ( (int) $_FILES[ $field ]['size'] > $max_mb * MB_IN_BYTES ) return new WP_Error( 'gs_pf', sprintf( __( 'That file is larger than %d MB.', 'gend-society' ), $max_mb ) );
    $check = wp_check_filetype_and_ext( $_FILES[ $field ]['tmp_name'], $_FILES[ $field ]['name'], $mimes );
    if ( empty( $check['type'] ) || ! in_array( $check['type'], $mimes, true ) ) return new WP_Error( 'gs_pf', __( 'That file type isn’t allowed here.', 'gend-society' ) );
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    return media_handle_upload( $field, $parent, array( 'post_author' => $uid ), array( 'test_form' => false, 'mimes' => $mimes ) );
}

add_action( 'wp_ajax_gend_society_portfolio_upload', function () {
    global $wpdb;
    $uid = gend_society_portfolio_require_owner();
    $types = gend_society_portfolio_types();
    $type = isset( $_POST['type'] ) ? sanitize_key( $_POST['type'] ) : '';
    if ( ! isset( $types[ $type ] ) ) wp_send_json_error( array( 'message' => __( 'Choose what you’re adding.', 'gend-society' ) ), 400 );
    $max = min( $types[ $type ]['max'], (int) floor( wp_max_upload_size() / MB_IN_BYTES ) );
    $id = gend_society_portfolio_store_upload( 'file', $types[ $type ]['mimes'], $max, $uid );
    if ( is_wp_error( $id ) ) wp_send_json_error( array( 'message' => $id->get_error_message() ), 400 );
    $t = $wpdb->prefix . 'youzify_media';
    $row_id = 0;
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) === $t ) {
        $wpdb->insert( $t, array( 'media_id' => $id, 'user_id' => $uid, 'data' => '0', 'item_id' => 0, 'privacy' => 'public',
            'source' => 'album_' . $type, 'type' => $type, 'component' => 'user', 'time' => current_time( 'mysql' ) ) );
        $row_id = (int) $wpdb->insert_id;
    }
    $row = (object) array( 'id' => $row_id, 'media_id' => $id, 'type' => $type, 'component' => 'user', 'time' => current_time( 'mysql' ) );
    $it = gend_society_portfolio_media_item( $row, true );
    $GLOBALS['gend_society_portfolio_is_own'] = true;
    if ( $it ) $it += array( 'att' => (int) $id, 'vkey' => 'att:' . (int) $id, 'show' => true );
    wp_send_json_success( array( 'html' => $it ? gend_society_portfolio_tile( $it ) : '', 'kind' => $type ) );
} );

add_action( 'wp_ajax_gend_society_portfolio_remove', function () {
    global $wpdb;
    $uid = gend_society_portfolio_require_owner();
    $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
    $t = $wpdb->prefix . 'youzify_media';
    $row = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND user_id = %d AND component = 'user'", $id, $uid ) ) : null;
    if ( ! $row ) wp_send_json_error( array( 'message' => __( 'That item can’t be removed here.', 'gend-society' ) ), 404 );
    $wpdb->delete( $t, array( 'id' => $id ) );
    if ( (int) get_post_field( 'post_author', (int) $row->media_id ) === $uid ) wp_delete_attachment( (int) $row->media_id, true );
    wp_send_json_success();
} );

// Show / hide one item to visitors (owner 2026-11-26). key = att:<attachment id> | deck:<post id> | char:<character id>,
// always the signed-in member's own: their attachment, a deck of their Personal workspace, one of its characters.
add_action( 'wp_ajax_gend_society_portfolio_visibility', function () {
    $uid  = gend_society_portfolio_require_owner();
    $key  = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
    $show = isset( $_POST['show'] ) && '1' === (string) $_POST['show'];
    $type = strtok( $key, ':' );
    $id   = (string) substr( $key, strlen( (string) $type ) + 1 );
    $ws   = gend_society_portfolio_ws( $uid );
    $deny = function () { wp_send_json_error( array( 'message' => __( 'That item can’t be changed here.', 'gend-society' ) ), 403 ); };
    if ( 'att' === $type ) {
        $p = get_post( absint( $id ) );
        if ( ! $p || 'attachment' !== $p->post_type || (int) $p->post_author !== $uid ) $deny();
        update_post_meta( $p->ID, '_gs_pf_show', $show ? '1' : '0' );
    } elseif ( 'deck' === $type ) {
        $p = get_post( absint( $id ) );
        if ( ! $p || 'st_proposal' !== $p->post_type || ! $ws || (int) get_post_meta( $p->ID, '_psoo_bp_chapter_group', true ) !== $ws ) $deny();
        update_post_meta( $p->ID, '_gs_pf_show', $show ? '1' : '0' );
    } elseif ( 'char' === $type ) {
        $list = $ws && function_exists( 'groups_get_groupmeta' ) ? groups_get_groupmeta( $ws, '_aipa_studio_characters', true ) : array();
        $ids  = array();
        foreach ( is_array( $list ) ? $list : array() as $c ) if ( is_array( $c ) && ! empty( $c['id'] ) ) $ids[] = (string) $c['id'];
        if ( ! in_array( $id, $ids, true ) ) $deny();
        $shown = array_values( array_intersect( (array) get_user_meta( $uid, 'gs_pf_shown_chars', true ), $ids ) ); // drop deleted characters
        $shown = $show ? array_values( array_unique( array_merge( $shown, array( $id ) ) ) ) : array_values( array_diff( $shown, array( $id ) ) );
        update_user_meta( $uid, 'gs_pf_shown_chars', $shown );
    } else {
        $deny();
    }
    wp_send_json_success( array( 'show' => $show ) );
} );

// A character's portrait as an image (stored as a data: URL in the brand's characters): the owner, or anyone when the
// member shows that character on their profile.
function gend_society_portfolio_char_img() {
    $uid = isset( $_GET['u'] ) ? absint( $_GET['u'] ) : 0;
    $cid = isset( $_GET['c'] ) ? sanitize_key( wp_unslash( $_GET['c'] ) ) : '';
    $ws  = $uid ? gend_society_portfolio_ws( $uid ) : 0;
    $own = $uid && get_current_user_id() === $uid;
    if ( ! $ws || '' === $cid || ( ! $own && ! in_array( $cid, (array) get_user_meta( $uid, 'gs_pf_shown_chars', true ), true ) ) ) { status_header( 404 ); exit; }
    foreach ( (array) groups_get_groupmeta( $ws, '_aipa_studio_characters', true ) as $c ) {
        if ( ! is_array( $c ) || (string) ( $c['id'] ?? '' ) !== $cid ) continue;
        if ( ! preg_match( '#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=]+)$#', (string) ( $c['portrait'] ?? '' ), $m ) ) break;
        $bin = base64_decode( $m[2], true );
        if ( false === $bin ) break;
        header( 'Content-Type: ' . $m[1] );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Cache-Control: ' . ( $own ? 'private, max-age=86400' : 'public, max-age=3600' ) ); // hiding takes effect within the hour
        echo $bin; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- image bytes
        exit;
    }
    status_header( 404 );
    exit;
}
add_action( 'wp_ajax_gend_society_portfolio_char_img', 'gend_society_portfolio_char_img' );
add_action( 'wp_ajax_nopriv_gend_society_portfolio_char_img', 'gend_society_portfolio_char_img' );

// Links: stored on the signed-in member only (never on another member's profile), http(s) only, at most 60.
add_action( 'wp_ajax_gend_society_portfolio_link_add', function () {
    $uid   = gend_society_portfolio_require_owner();
    $url   = esc_url_raw( trim( (string) wp_unslash( $_POST['url'] ?? '' ) ), array( 'http', 'https' ) );
    $host  = (string) wp_parse_url( $url, PHP_URL_HOST );
    if ( $url === '' || $host === '' || strlen( $url ) > 500 ) wp_send_json_error( array( 'message' => __( 'Enter a full web address that starts with https://', 'gend-society' ) ), 400 );
    $title = mb_substr( sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ), 0, 120 );
    $desc  = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['desc'] ?? '' ) ), 0, 300 );
    $links = get_user_meta( $uid, 'gs_portfolio_links', true );
    $links = is_array( $links ) ? $links : array();
    if ( count( $links ) >= 60 ) wp_send_json_error( array( 'message' => __( 'You have 60 links already. Remove one to add another.', 'gend-society' ) ), 400 );
    $next = 1;
    foreach ( $links as $l ) $next = max( $next, (int) ( $l['id'] ?? 0 ) + 1 );
    $row = array( 'id' => $next, 'url' => $url, 'title' => $title !== '' ? $title : preg_replace( '/^www\./i', '', $host ), 'desc' => $desc, 'ts' => time() );
    $links[] = $row;
    update_user_meta( $uid, 'gs_portfolio_links', $links );
    $item = array( 'kind' => 'link', 'id' => $next, 'title' => $row['title'], 'thumb' => '', 'full' => $url, 'date' => wp_date( 'M j, Y', $row['ts'] ),
        'excerpt' => $desc, 'host' => preg_replace( '/^www\./i', '', $host ), 'mine' => true );
    wp_send_json_success( array( 'html' => gend_society_portfolio_tile( $item ), 'kind' => 'link', 'count' => count( $links ) ) );
} );

add_action( 'wp_ajax_gend_society_portfolio_link_remove', function () {
    $uid   = gend_society_portfolio_require_owner();
    $id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
    $links = get_user_meta( $uid, 'gs_portfolio_links', true );
    $links = is_array( $links ) ? $links : array();
    $keep  = array_values( array_filter( $links, function ( $l ) use ( $id ) { return (int) ( $l['id'] ?? 0 ) !== $id; } ) );
    if ( ! $id || count( $keep ) === count( $links ) ) wp_send_json_error( array( 'message' => __( 'That link can’t be removed here.', 'gend-society' ) ), 404 );
    update_user_meta( $uid, 'gs_portfolio_links', $keep );
    wp_send_json_success();
} );

// (The short composer endpoint was replaced by the block editor — see the member editing session below.)

// ── Member editing session: blog posts in the WordPress block editor ───────────────────────────────────────────
// Members who can't already write posts get, while a signed 4-hour cookie is valid, `edit_posts` / `upload_files` /
// `delete_posts` — enough for their OWN drafts and "Submit for Review" (never publish_posts, edit_published_posts or
// edit_others_posts) — and only on the post editor screens, the core editor REST routes and the editor's AJAX actions.
const GEND_SOCIETY_MEMBER_POST_COOKIE = 'gs_member_post';

function gend_society_member_post_token( $uid, $exp, $blog_id = 0 ) {
    // Security 2026-10-18: the signature covers the blog the session was issued on (the salt is
    // network-wide and the cookie is sent to every sub-site), so it only works on that blog.
    $blog_id = $blog_id ? (int) $blog_id : (int) get_current_blog_id();
    return $uid . '|' . $exp . '|' . hash_hmac( 'sha256', 'gs_member_post|' . $uid . '|' . $exp . '|' . $blog_id, wp_salt( 'auth' ) );
}

function gend_society_member_post_session( $uid ) {
    $raw = isset( $_COOKIE[ GEND_SOCIETY_MEMBER_POST_COOKIE ] ) ? (string) wp_unslash( $_COOKIE[ GEND_SOCIETY_MEMBER_POST_COOKIE ] ) : '';
    $parts = explode( '|', $raw );
    if ( count( $parts ) !== 3 || (int) $parts[0] !== (int) $uid || (int) $parts[1] < time() ) return false;
    return hash_equals( gend_society_member_post_token( (int) $parts[0], (int) $parts[1] ), $raw );
}

/** Is this request one the post editor makes? */
function gend_society_member_post_context() {
    global $pagenow;
    if ( wp_doing_ajax() ) {
        $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
        return in_array( $action, array( 'heartbeat', 'query-attachments', 'upload-attachment', 'save-attachment', 'save-attachment-compat', 'get-attachment',
            'send-attachment-to-editor', 'wp-remove-post-lock', 'sample-permalink', 'image-editor', 'imgedit-preview', 'crop-image', 'get-post-thumbnail-html',
            'set-post-thumbnail', 'meta-box-order', 'closed-postboxes', 'parse-embed', 'oembed-cache', 'wp-link-ajax' ), true );
    }
    if ( is_admin() ) return in_array( $pagenow, array( 'post.php', 'post-new.php', 'async-upload.php', 'media-upload.php' ), true );
    // Security 2026-10-18: only the REST routes the post editor needs: posts + media (read/write) and
    // a few read-only lookups. Previously every /wp/v2/ and /wp-block-editor/v1/ route matched.
    $uri   = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
    $route = '';
    if ( isset( $_GET['rest_route'] ) ) {
        $route = (string) wp_unslash( $_GET['rest_route'] );
    } elseif ( ( $p = strpos( $uri, '/wp-json/' ) ) !== false ) {
        $route = substr( $uri, $p + 8 );
        $q     = strpos( $route, '?' );
        if ( $q !== false ) $route = substr( $route, 0, $q );
        $route = rawurldecode( $route );
    }
    if ( $route === '' ) return false;
    $route  = '/' . ltrim( $route, '/' );
    $method = isset( $_GET['_method'] ) ? (string) $_GET['_method']
        : ( isset( $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ) ? (string) $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] : ( isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET' ) );
    $method = strtoupper( $method );
    $match  = function ( $prefixes ) use ( $route ) {
        foreach ( $prefixes as $pre ) {
            if ( $route === $pre || strpos( $route, $pre . '/' ) === 0 ) return true;
        }
        return false;
    };
    if ( $match( array( '/wp/v2/posts', '/wp/v2/media' ) ) ) return true;
    // The member's own profile page (Cover editor): only that one post's routes.
    $own_profile = (int) get_user_meta( get_current_user_id(), '_gend_society_profile_page_id', true );
    if ( $own_profile && $match( array( '/wp/v2/gdc-profile-page/' . $own_profile ) ) ) return true;
    if ( in_array( $method, array( 'GET', 'HEAD', 'OPTIONS' ), true ) && $match( array(
        '/wp/v2/types', '/wp/v2/taxonomies', '/wp/v2/categories', '/wp/v2/tags', '/wp/v2/users/me', '/wp/v2/statuses',
        '/wp/v2/themes', '/wp/v2/block-types', '/wp/v2/block-patterns', '/wp/v2/global-styles', '/wp/v2/search', '/oembed/1.0',
    ) ) ) return true;
    return false;
}

add_filter( 'user_has_cap', function ( $allcaps, $caps, $args, $user ) {
    if ( empty( $user->ID ) || ! empty( $allcaps['edit_posts'] ) || (int) $user->ID !== get_current_user_id() ) return $allcaps;
    if ( ! array_intersect( (array) $caps, array( 'read', 'edit_posts', 'upload_files', 'delete_posts' ) ) ) return $allcaps;
    if ( ! gend_society_member_post_session( (int) $user->ID ) || ! gend_society_member_post_context() ) return $allcaps;
    foreach ( array( 'read', 'edit_posts', 'upload_files', 'delete_posts' ) as $c ) $allcaps[ $c ] = true;
    return $allcaps;
}, 20, 4 );

// In a session, the media library shows only the member's own uploads.
add_filter( 'ajax_query_attachments_args', function ( $q ) {
    $uid = get_current_user_id();
    if ( $uid && gend_society_member_post_session( $uid ) && ! current_user_can( 'edit_others_posts' ) ) $q['author'] = $uid;
    return $q;
} );

// Owner: open the block editor (new post, or one of their own drafts / posts in review) — starts the session.
add_action( 'wp_ajax_gend_society_portfolio_editor', function () {
    $uid = gend_society_portfolio_require_owner();
    $pid = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
    if ( $pid ) {
        $p = get_post( $pid );
        if ( ! $p || $p->post_type !== 'post' || (int) $p->post_author !== $uid || ! in_array( $p->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'That post can’t be edited here.', 'gend-society' ) ), 403 );
        }
        $url = admin_url( 'post.php?post=' . $pid . '&action=edit&gdc_embed=1' );
    } else {
        $url = admin_url( 'post-new.php?post_type=post&gdc_embed=1' );
    }
    $exp = time() + 4 * HOUR_IN_SECONDS;
    setcookie( GEND_SOCIETY_MEMBER_POST_COOKIE, gend_society_member_post_token( $uid, $exp ), array(
        'expires' => $exp, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => COOKIE_DOMAIN ? COOKIE_DOMAIN : '', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
    ) );
    wp_send_json_success( array( 'url' => $url ) );
} );

// Cover editor: start the same scoped session for the member's own profile page (the iframe loads post.php for it).
add_action( 'wp_ajax_gend_society_profile_editor', function () {
    check_ajax_referer( 'gs_profile_editor', 'nonce' );
    $uid = get_current_user_id();
    $pid = (int) get_user_meta( $uid, '_gend_society_profile_page_id', true );
    $p   = $pid ? get_post( $pid ) : null;
    if ( ! $uid || ! $p || $p->post_type !== 'gdc_profile_page' || (int) $p->post_author !== $uid ) {
        wp_send_json_error( array( 'message' => __( 'Your profile page can’t be edited here.', 'gend-society' ) ), 403 );
    }
    $exp = time() + 4 * HOUR_IN_SECONDS;
    setcookie( GEND_SOCIETY_MEMBER_POST_COOKIE, gend_society_member_post_token( $uid, $exp ), array(
        'expires' => $exp, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'domain' => COOKIE_DOMAIN ? COOKIE_DOMAIN : '', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
    ) );
    wp_send_json_success();
} );

// The editor inside the popup: no wp-admin chrome, full-screen editing surface.
add_action( 'admin_head', function () {
    global $pagenow, $typenow;
    if ( ! in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) || ( $typenow ?: 'post' ) !== 'post' ) return;
    $framed = ! empty( $_GET['gdc_embed'] ) || ( isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'iframe' && gend_society_member_post_session( get_current_user_id() ) );
    if ( ! $framed ) return;
    ?>
    <style id="gs-member-post-embed">
        #wpadminbar, #adminmenumain, #adminmenuback, #adminmenuwrap, #wpfooter, #main-3d-header, .header-anchor-wrap, .gdc-topbar,
        .edit-post-fullscreen-mode-close, .editor-header__back, .edit-post-header__back, #wpbody-content > .notice, #wpbody-content > .error { display: none !important; }
        html.wp-toolbar { padding-top: 0 !important; }
        :root, html, body { --gs-header-h: 0px !important; }
        #wpcontent, #wpbody-content { margin-left: 0 !important; }
        #wpbody { padding-top: 0 !important; }
    </style>
    <script>document.addEventListener('DOMContentLoaded', function () { document.body.classList.add('is-fullscreen-mode'); });</script>
    <?php
} );
