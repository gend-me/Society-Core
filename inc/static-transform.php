<?php
/**
 * Fast pages, transform half: turn one guest render into the static file, in plain PHP (no Node, no Astro: shared
 * hosting cannot run them).
 *
 *   - Same-origin stylesheets that sit next to each other (only whitespace between them, same media) are read from
 *     disk, their url() references made absolute, minified, and combined into one file named by the hash of its
 *     content (assets/<16 hex>.css), so pages of the same type share one file. A combined file under the inline limit
 *     is put inline instead. Runs never cross an inline <style> or anything else, so the cascade order is unchanged.
 *   - Left alone: cross-origin CSS, CSS with @import, links with media other than all/screen, onload, disabled,
 *     integrity or title, and anything inside comments, <noscript>, <script>, <template>, <style> or <textarea>.
 *   - Scripts (only when the switch is on): an external classic same-origin script gets `defer` only when no inline
 *     executable script comes after it (deferred scripts keep their order and run before DOMContentLoaded, so nothing
 *     that runs later can find them missing). jQuery core never. Inline scripts and JSON are never touched.
 *
 * Pure functions: every input is passed in (tests run them without WordPress).
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'gend_society_static_masked_ranges' ) ) {
	/**
	 * Byte ranges the transform must not look into: comments, script, style, noscript, template, textarea.
	 *
	 * @param string $html Page.
	 * @return array<int, array{0:int,1:int}>
	 */
	function gend_society_static_masked_ranges( string $html ): array {
		$out = array();
		if ( preg_match_all( '#<!--.*?-->|<(script|style|noscript|template|textarea)\b[^>]*>.*?</\1\s*>#is', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[0] as $hit ) {
				$out[] = array( (int) $hit[1], (int) $hit[1] + strlen( (string) $hit[0] ) );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'gend_society_static_in_ranges' ) ) {
	/**
	 * Is an offset inside one of the ranges?
	 *
	 * @param int   $pos    Offset.
	 * @param array $ranges Ranges.
	 */
	function gend_society_static_in_ranges( int $pos, array $ranges ): bool {
		foreach ( $ranges as $r ) {
			if ( $pos >= $r[0] && $pos < $r[1] ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'gend_society_static_attrs' ) ) {
	/**
	 * Attributes of one tag, lower-case names, decoded values.
	 *
	 * @param string $tag The tag.
	 * @return array<string,string>
	 */
	function gend_society_static_attrs( string $tag ): array {
		$out = array();
		$tag = preg_replace( '#^<[a-z0-9]+|/?>$#i', '', $tag );
		if ( preg_match_all( '#([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?#', (string) $tag, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $a ) {
				$v = isset( $a[2] ) ? $a[2] : '';
				if ( '' !== $v && ( '"' === $v[0] || "'" === $v[0] ) ) {
					$v = substr( $v, 1, -1 );
				}
				$out[ strtolower( $a[1] ) ] = html_entity_decode( $v, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'gend_society_static_same_origin_path' ) ) {
	/**
	 * The URL path of a same-origin URL ('' when cross-origin or not http(s)).
	 *
	 * @param string $url  URL from the page (absolute, protocol-relative or root-relative).
	 * @param string $host The site's host.
	 */
	function gend_society_static_same_origin_path( string $url, string $host ): string {
		$url = trim( $url );
		if ( '' === $url || preg_match( '#^(data|javascript|blob):#i', $url ) ) {
			return '';
		}
		if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
			return (string) parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper.
		}
		$p = parse_url( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper.
		if ( ! is_array( $p ) || empty( $p['host'] ) || strtolower( (string) $p['host'] ) !== strtolower( $host ) || ( isset( $p['scheme'] ) && ! in_array( strtolower( $p['scheme'] ), array( 'http', 'https' ), true ) ) ) {
			return '';
		}
		return isset( $p['path'] ) ? (string) $p['path'] : '/';
	}
}

if ( ! function_exists( 'gend_society_static_local_css_file' ) ) {
	/**
	 * The file on disk behind a same-origin stylesheet URL path, or '' (must be a real .css file inside one of the
	 * roots, symlinks resolved; at most 1 MB).
	 *
	 * @param string $path  URL path ("/wp-content/themes/x/style.css").
	 * @param array  $roots URL path prefix => directory (most specific first), e.g. "/wp-content/" => WP_CONTENT_DIR.
	 */
	function gend_society_static_local_css_file( string $path, array $roots ): string {
		$path = rawurldecode( $path );
		if ( ! preg_match( '#\.css$#i', $path ) || false !== strpos( $path, '..' ) || false !== strpos( $path, "\0" ) ) {
			return '';
		}
		foreach ( $roots as $prefix => $dir ) {
			$prefix = (string) $prefix;
			if ( '' === $prefix || 0 !== strpos( $path, $prefix ) ) {
				continue;
			}
			$real_root = realpath( (string) $dir );
			$real      = realpath( rtrim( (string) $dir, '/\\' ) . '/' . substr( $path, strlen( $prefix ) ) );
			if ( false === $real || false === $real_root || ! is_file( $real ) || filesize( $real ) > 1048576 ) {
				return '';
			}
			$nr = str_replace( '\\', '/', $real );
			$nb = rtrim( str_replace( '\\', '/', $real_root ), '/' ) . '/';
			return 0 === strpos( $nr, $nb ) && preg_match( '#\.css$#i', $nr ) ? $real : '';
		}
		return '';
	}
}

if ( ! function_exists( 'gend_society_static_resolve_path' ) ) {
	/**
	 * Resolve a relative reference against a base directory path ("/wp-content/themes/x/css/" + "../img/a.png").
	 *
	 * @param string $base_dir Directory URL path ending in "/".
	 * @param string $rel      Relative reference (may carry ?query or #hash).
	 */
	function gend_society_static_resolve_path( string $base_dir, string $rel ): string {
		$suffix = '';
		if ( preg_match( '/^([^?#]*)([?#].*)$/s', $rel, $m ) ) {
			$rel    = $m[1];
			$suffix = $m[2];
		}
		$parts = array();
		foreach ( explode( '/', $base_dir . $rel ) as $seg ) {
			if ( '..' === $seg ) {
				array_pop( $parts );
			} elseif ( '.' !== $seg && '' !== $seg ) {
				$parts[] = $seg;
			}
		}
		$trail = ( '' === $rel || '/' === substr( $rel, -1 ) ) ? '/' : '';
		return '/' . implode( '/', $parts ) . ( $parts ? $trail : '' ) . $suffix;
	}
}

if ( ! function_exists( 'gend_society_static_css_urls' ) ) {
	/**
	 * Make every relative url() in a stylesheet root-relative, so the CSS still works from uploads/gend-static/.
	 *
	 * @param string $css      Stylesheet.
	 * @param string $css_path URL path of the stylesheet.
	 */
	function gend_society_static_css_urls( string $css, string $css_path ): string {
		$dir = substr( $css_path, 0, (int) strrpos( $css_path, '/' ) + 1 );
		return (string) preg_replace_callback(
			'#url\(\s*(["\']?)([^"\')]*)\1\s*\)#i',
			static function ( $m ) use ( $dir ) {
				$u = trim( $m[2] );
				if ( '' === $u || preg_match( '#^([a-z][a-z0-9+.-]*:|/|\#)#i', $u ) ) {
					return $m[0];
				}
				return 'url(' . $m[1] . gend_society_static_resolve_path( $dir, $u ) . $m[1] . ')';
			},
			$css
		);
	}
}

if ( ! function_exists( 'gend_society_static_minify_css' ) ) {
	/**
	 * Conservative CSS minifier: drops comments and needless whitespace, never touches strings, never removes a space
	 * before ':' (that would change "a :hover") or around + - * / (calc()).
	 *
	 * @param string $css Stylesheet.
	 */
	function gend_society_static_minify_css( string $css ): string {
		$out = '';
		$len = strlen( $css );
		$buf = '';
		$flush = static function ( string $chunk ): string {
			$chunk = (string) preg_replace( '/\s+/', ' ', $chunk );
			$chunk = (string) preg_replace( '/\s*([{};,>])\s*/', '$1', $chunk );
			$chunk = (string) preg_replace( '/:\s+/', ':', $chunk );
			return (string) preg_replace( '/;}/', '}', $chunk );
		};
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $css[ $i ];
			if ( '/' === $c && $i + 1 < $len && '*' === $css[ $i + 1 ] ) {
				$end  = strpos( $css, '*/', $i + 2 );
				$i    = false === $end ? $len : $end + 1;
				$buf .= ' ';
				continue;
			}
			if ( '"' === $c || "'" === $c ) {
				$j = $i + 1;
				while ( $j < $len && $css[ $j ] !== $c ) {
					$j += ( '\\' === $css[ $j ] ) ? 2 : 1;
				}
				$out .= $flush( $buf ) . substr( $css, $i, $j - $i + 1 );
				$buf  = '';
				$i    = $j;
				continue;
			}
			$buf .= $c;
		}
		$out .= $flush( $buf );
		// Joining across a string boundary can leave ";}" too.
		return trim( (string) preg_replace( '/;}/', '}', $out ) );
	}
}

if ( ! function_exists( 'gend_society_static_has_nonce' ) ) {
	/**
	 * Does a page carry a WordPress nonce (then it may only be served while the nonce is still good)?
	 *
	 * @param string $html Page.
	 */
	function gend_society_static_has_nonce( string $html ): bool {
		return (bool) preg_match( '/nonce.{0,48}?[\'"=]\s*[\'"]?[0-9a-f]{10}[\'"&\s>]/is', $html );
	}
}

if ( ! function_exists( 'gend_society_static_is_noindex' ) ) {
	/**
	 * Does the rendered page ask search engines not to index it (robots meta or the site-wide "discourage" setting)?
	 *
	 * @param string $html Page.
	 */
	function gend_society_static_is_noindex( string $html ): bool {
		if ( ! preg_match_all( '#<meta\b[^>]*>#i', $html, $m ) ) {
			return false;
		}
		foreach ( $m[0] as $tag ) {
			$a = gend_society_static_attrs( $tag );
			if ( isset( $a['name'] ) && 'robots' === strtolower( $a['name'] ) && false !== stripos( (string) ( $a['content'] ?? '' ), 'noindex' ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'gend_society_static_normalize_for_compare' ) ) {
	/**
	 * A page with what may differ between two renders of the same view removed (comments, whitespace, nonces), so a
	 * desktop and a mobile render can be compared.
	 *
	 * @param string $html Page.
	 */
	function gend_society_static_normalize_for_compare( string $html ): string {
		$html = (string) preg_replace( '#<!--.*?-->#s', '', $html );
		$html = (string) preg_replace( '/\b[0-9a-f]{10}\b/', 'N', $html );
		return (string) preg_replace( '/\s+/', ' ', $html );
	}
}

if ( ! function_exists( 'gend_society_static_transform' ) ) {
	/**
	 * Transform one guest render.
	 *
	 * @param string $html Page.
	 * @param array  $ctx  host, roots (URL prefix => dir), assets_url (no trailing slash), inline_max (bytes),
	 *                     defer_js (bool), defer_skip (string[] of src fragments never deferred).
	 * @return array{html:string,assets:array<string,string>,stats:array}
	 */
	function gend_society_static_transform( string $html, array $ctx ): array {
		$host       = (string) ( $ctx['host'] ?? '' );
		$roots      = (array) ( $ctx['roots'] ?? array() );
		$assets_url = rtrim( (string) ( $ctx['assets_url'] ?? '' ), '/' );
		$inline_max = (int) ( $ctx['inline_max'] ?? 0 );
		$assets     = array();
		$stats      = array(
			'css_combined' => 0,
			'css_inlined'  => 0,
			'deferred'     => 0,
		);

		// ---- CSS: find combinable <link> tags, group adjacent ones.
		$masked = gend_society_static_masked_ranges( $html );
		$links  = array();
		if ( preg_match_all( '#<link\b[^>]*>#i', $html, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[0] as $hit ) {
				$pos = (int) $hit[1];
				$tag = (string) $hit[0];
				if ( gend_society_static_in_ranges( $pos, $masked ) ) {
					continue;
				}
				$a = gend_society_static_attrs( $tag );
				if ( 'stylesheet' !== strtolower( trim( (string) ( $a['rel'] ?? '' ) ) ) ) {
					continue;
				}
				$media = strtolower( trim( (string) ( $a['media'] ?? 'all' ) ) );
				$media = '' === $media ? 'all' : $media;
				$ok    = in_array( $media, array( 'all', 'screen' ), true ) && ! isset( $a['onload'] ) && ! isset( $a['disabled'] ) && ! isset( $a['integrity'] ) && ! isset( $a['title'] );
				$path  = $ok ? gend_society_static_same_origin_path( (string) ( $a['href'] ?? '' ), $host ) : '';
				$file  = '' !== $path ? gend_society_static_local_css_file( $path, $roots ) : '';
				$css   = '' !== $file ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local stylesheet.
				if ( '' === $file || preg_match( '/@import\b/i', $css ) ) {
					continue;
				}
				$css     = (string) preg_replace( '/@charset\s+["\'][^"\']*["\']\s*;/i', '', $css );
				$links[] = array(
					'pos'   => $pos,
					'end'   => $pos + strlen( $tag ),
					'media' => $media,
					'css'   => gend_society_static_css_urls( $css, $path ),
				);
			}
		}
		$runs = array();
		foreach ( $links as $l ) {
			$last = count( $runs ) - 1;
			if ( $last >= 0 && $runs[ $last ]['media'] === $l['media'] && '' === trim( substr( $html, $runs[ $last ]['end'], $l['pos'] - $runs[ $last ]['end'] ) ) ) {
				$runs[ $last ]['end']   = $l['end'];
				$runs[ $last ]['css'][] = $l['css'];
				continue;
			}
			$runs[] = array(
				'pos'   => $l['pos'],
				'end'   => $l['end'],
				'media' => $l['media'],
				'css'   => array( $l['css'] ),
			);
		}
		// Replace from the end so earlier offsets stay valid.
		for ( $i = count( $runs ) - 1; $i >= 0; $i-- ) {
			$r    = $runs[ $i ];
			$css  = gend_society_static_minify_css( implode( "\n", $r['css'] ) );
			$hash = substr( hash( 'sha256', $css ), 0, 16 );
			if ( strlen( $css ) <= $inline_max && false === stripos( $css, '</style' ) ) {
				$rep = '<style id="gs-static-' . substr( $hash, 0, 8 ) . '"' . ( 'all' === $r['media'] ? '' : ' media="' . $r['media'] . '"' ) . '>' . $css . '</style>';
				++$stats['css_inlined'];
			} else {
				$assets[ $hash . '.css' ] = $css;
				// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- rewrites the saved HTML of an exported static page; nothing is printed in a WordPress request.
				$rep                      = '<link rel="stylesheet" id="gs-static-' . substr( $hash, 0, 8 ) . '" href="' . htmlspecialchars( $assets_url . '/' . $hash . '.css', ENT_QUOTES ) . '" media="' . $r['media'] . '">';
				++$stats['css_combined'];
			}
			$html = substr( $html, 0, $r['pos'] ) . $rep . substr( $html, $r['end'] );
		}

		// ---- Scripts: defer only where nothing inline can run after them.
		if ( ! empty( $ctx['defer_js'] ) ) {
			$html = gend_society_static_defer_scripts( $html, $host, (array) ( $ctx['defer_skip'] ?? array() ), $stats );
		}
		return array(
			'html'   => $html,
			'assets' => $assets,
			'stats'  => $stats,
		);
	}
}

if ( ! function_exists( 'gend_society_static_defer_scripts' ) ) {
	/**
	 * Add defer to external classic same-origin scripts that no inline executable script follows.
	 *
	 * @param string $html  Page.
	 * @param string $host  Site host.
	 * @param array  $skip  Src fragments never deferred.
	 * @param array  $stats Counters (deferred).
	 */
	function gend_society_static_defer_scripts( string $html, string $host, array $skip, array &$stats ): string {
		$comments = array();
		if ( preg_match_all( '#<!--.*?-->|<(noscript|template|textarea)\b[^>]*>.*?</\1\s*>#is', $html, $cm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $cm[0] as $hit ) {
				$comments[] = array( (int) $hit[1], (int) $hit[1] + strlen( (string) $hit[0] ) );
			}
		}
		if ( ! preg_match_all( '#<script\b([^>]*)>(.*?)</script\s*>#is', $html, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			return $html;
		}
		$tags        = array();
		$last_inline = -1;
		foreach ( $m as $i => $s ) {
			$pos = (int) $s[0][1];
			if ( gend_society_static_in_ranges( $pos, $comments ) ) {
				continue;
			}
			$open = '<script' . $s[1][0] . '>';
			$a    = gend_society_static_attrs( $open );
			$type = strtolower( trim( (string) ( $a['type'] ?? '' ) ) );
			$exec = in_array( $type, array( '', 'text/javascript', 'application/javascript', 'module' ), true );
			if ( ! $exec ) {
				continue; // JSON, templates: data, never touched, never a dependency problem.
			}
			if ( ! isset( $a['src'] ) ) {
				if ( '' !== trim( (string) $s[2][0] ) ) {
					$last_inline = $pos;
				}
				continue;
			}
			$tags[] = array(
				'pos'  => $pos,
				'open' => $open,
				'a'    => $a,
				'type' => $type,
			);
		}
		$skip = array_merge( array( '/jquery.js', '/jquery.min.js', '/jquery-migrate' ), $skip );
		for ( $i = count( $tags ) - 1; $i >= 0; $i-- ) {
			$t = $tags[ $i ];
			$a = $t['a'];
			if ( $t['pos'] < $last_inline || 'module' === $t['type'] || isset( $a['defer'] ) || isset( $a['async'] ) || isset( $a['nomodule'] )
				|| isset( $a['data-no-defer'] ) || 'false' === strtolower( (string) ( $a['data-cfasync'] ?? '' ) ) || 'jquery-core-js' === ( $a['id'] ?? '' ) ) {
				continue;
			}
			$src = (string) $a['src'];
			if ( '' === gend_society_static_same_origin_path( $src, $host ) ) {
				continue;
			}
			foreach ( $skip as $frag ) {
				if ( '' !== (string) $frag && false !== stripos( $src, (string) $frag ) ) {
					continue 2;
				}
			}
			$new  = substr( $t['open'], 0, -1 ) . ' defer>';
			$html = substr( $html, 0, $t['pos'] ) . $new . substr( $html, $t['pos'] + strlen( $t['open'] ) );
			++$stats['deferred'];
		}
		return $html;
	}
}
