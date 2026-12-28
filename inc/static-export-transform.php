<?php
/**
 * Astro export, pure half: turn guest renders of this site's pages into the files of an Astro project.
 *
 * Every function here takes its input as arguments and touches neither WordPress nor the network, so the tests run
 * them without WordPress (tests/static-export/run.php). The WordPress half (inc/static-export.php) renders the pages,
 * copies the files and zips the result.
 *
 * What one page becomes
 *   src/pages/<route>.astro        the page: imports the layout and two raw HTML files, passes title and description
 *   src/content/<key>/head.html    everything the page had in <head> except what the layout renders itself
 *   src/content/<key>/body.html    the inner HTML of <body>, verbatim (scripts, inline styles, JSON-LD, nonces)
 *   public/_gend/css/<hash>.css    the combined stylesheets (inc/static-transform.php), shared between pages
 *   public/<same-origin path>      images, fonts, scripts and other files the page uses, at their original paths
 *
 * Links: a same-origin link to an exported page or a copied file becomes root-relative, so the Astro site is
 * self-contained; a same-origin link to anything else (cart, checkout, log-in, search, feeds, pages that stay dynamic)
 * is made absolute, so it keeps pointing at the WordPress site. Form actions and <meta content> are never changed.
 *
 * @package gend-society
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const GEND_SOCIETY_STATIC_EXPORT_MAX_FILE  = 25 * 1024 * 1024;  // one copied file
const GEND_SOCIETY_STATIC_EXPORT_MAX_TOTAL = 300 * 1024 * 1024; // the whole export (HTML + CSS + copied files)
const GEND_SOCIETY_STATIC_EXPORT_MAX_PAGES = 2000;
const GEND_SOCIETY_STATIC_EXPORT_ASTRO     = '^7.5.0';

if ( ! function_exists( 'gend_society_static_export_asset_ext' ) ) {
	/**
	 * The file type of a same-origin URL path when it is one we copy, else ''. Never anything a server would run.
	 *
	 * @param string $path URL path (no query).
	 */
	function gend_society_static_export_asset_ext( string $path ): string {
		static $ok = array(
			'css', 'js', 'mjs', 'map', 'json', 'webmanifest', 'xml', 'txt', 'vtt',
			'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp',
			'woff', 'woff2', 'ttf', 'otf', 'eot',
			'mp4', 'webm', 'm4v', 'ogv', 'mov', 'mp3', 'ogg', 'oga', 'wav', 'm4a', 'flac',
			'pdf', 'zip', 'csv', 'ics',
		);
		$path = rawurldecode( $path );
		if ( '' === $path || '/' !== $path[0] || false !== strpos( $path, '..' ) || false !== strpos( $path, "\0" ) || '/' === substr( $path, -1 ) ) {
			return '';
		}
		$ext = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		return in_array( $ext, $ok, true ) ? $ext : '';
	}
}

if ( ! function_exists( 'gend_society_static_export_stored_ext' ) ) {
	/**
	 * Files that are already compressed (stored in the zip without deflating).
	 *
	 * @param string $ext Extension.
	 */
	function gend_society_static_export_stored_ext( string $ext ): bool {
		return in_array( $ext, array( 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'woff', 'woff2', 'mp4', 'webm', 'm4v', 'ogv', 'mov', 'mp3', 'ogg', 'oga', 'm4a', 'flac', 'zip' ), true );
	}
}

if ( ! function_exists( 'gend_society_static_export_segment' ) ) {
	/**
	 * One path segment as a safe file-name segment: kept when it is plain ASCII (letters, digits, . _ -), otherwise
	 * replaced by a short hash of itself so two different segments never collide.
	 *
	 * @param string $seg Raw segment (URL-encoded as WordPress prints it).
	 */
	function gend_society_static_export_segment( string $seg ): string {
		$dec = rawurldecode( $seg );
		if ( preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}$/', $dec ) && false === strpos( $dec, '..' ) ) {
			return $dec;
		}
		return 'u-' . substr( hash( 'sha256', $dec ), 0, 10 );
	}
}

if ( ! function_exists( 'gend_society_static_export_route' ) ) {
	/**
	 * The Astro page file of a WordPress path. "/" -> src/pages/index.astro, "/about/" -> src/pages/about.astro,
	 * "/blog/a-post/" -> src/pages/blog/a-post.astro. A last segment named "index" would answer the parent route
	 * in Astro, so it becomes "index-page". Pure and deterministic.
	 *
	 * @param string $path WordPress path.
	 */
	function gend_society_static_export_route( string $path ): string {
		$p    = (string) parse_url( $path, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper.
		$segs = array_values( array_filter( explode( '/', $p ), 'strlen' ) );
		if ( ! $segs ) {
			return 'src/pages/index.astro';
		}
		$out = array();
		foreach ( $segs as $i => $s ) {
			$s = gend_society_static_export_segment( $s );
			if ( count( $segs ) - 1 === $i && 'index' === strtolower( $s ) ) {
				$s = 'index-page';
			}
			$out[] = $s;
		}
		return 'src/pages/' . implode( '/', $out ) . '.astro';
	}
}

if ( ! function_exists( 'gend_society_static_export_routes' ) ) {
	/**
	 * Route files for a list of paths; a collision (two paths that map to the same file) gets a deterministic suffix.
	 *
	 * @param string[] $paths Paths.
	 * @return array<string,string> path => file
	 */
	function gend_society_static_export_routes( array $paths ): array {
		$out  = array();
		$used = array();
		foreach ( $paths as $p ) {
			$p = (string) $p;
			$f = gend_society_static_export_route( $p );
			if ( isset( $used[ $f ] ) ) {
				$f = preg_replace( '/\.astro$/', '-' . substr( hash( 'sha256', $p ), 0, 6 ) . '.astro', $f );
			}
			$used[ $f ] = 1;
			$out[ $p ]  = $f;
		}
		return $out;
	}
}

if ( ! function_exists( 'gend_society_static_export_file_ok' ) ) {
	/**
	 * May this relative file be written into the project folder? Only the project's own shape: the layout, pages,
	 * content files, combined CSS, copied files under public/ (allowed types only), and the fixed root files. No dot
	 * files but .gitignore, no "..", nothing a server would run.
	 *
	 * @param string $rel Relative path with forward slashes.
	 */
	function gend_society_static_export_file_ok( string $rel ): bool {
		if ( '' === $rel || strlen( $rel ) > 1024 || false !== strpos( $rel, '..' ) || false !== strpos( $rel, "\0" ) || false !== strpos( $rel, '\\' ) || '/' === $rel[0] || '/' === substr( $rel, -1 ) ) {
			return false;
		}
		if ( in_array( $rel, array( 'astro.config.mjs', 'package.json', 'tsconfig.json', '.gitignore', 'README.md', 'src/layouts/Base.astro', 'export.json' ), true ) ) {
			return true;
		}
		foreach ( explode( '/', $rel ) as $seg ) {
			if ( '' === $seg || '.' === $seg[0] ) {
				return false;
			}
		}
		if ( preg_match( '#^src/pages/([A-Za-z0-9][A-Za-z0-9._-]*/)*[A-Za-z0-9][A-Za-z0-9._-]*\.astro$#', $rel ) ) {
			return true;
		}
		if ( preg_match( '#^src/content/[0-9a-f]{32}/(raw|head|body)\.html$#', $rel ) ) {
			return true;
		}
		if ( preg_match( '#^public/_gend/css/[0-9a-f]{16}\.css$#', $rel ) ) {
			return true;
		}
		if ( preg_match( '#^public(/[^/]+)+$#', $rel ) && 0 !== strpos( $rel, 'public/_gend/' ) ) {
			return '' !== gend_society_static_export_asset_ext( substr( $rel, 6 ) ) && (bool) preg_match( '#^public(/[A-Za-z0-9._@%+~ -]+)+$#', $rel );
		}
		return false;
	}
}

if ( ! function_exists( 'gend_society_static_export_split' ) ) {
	/**
	 * Split a rendered page into what the layout renders and what passes through verbatim.
	 *
	 * @param string $html Rendered page.
	 * @return array{lang:string,dir:string,html_class:string,body_class:string,title:string,description:string,canonical:string,viewport:string,head:string,body:string}|null null when the page has no head or body.
	 */
	function gend_society_static_export_split( string $html ): ?array {
		if ( ! preg_match( '#<head\b[^>]*>(.*?)</head\s*>#is', $html, $hm, PREG_OFFSET_CAPTURE ) || ! preg_match( '#<body\b([^>]*)>(.*)</body\s*>#is', $html, $bm ) ) {
			return null;
		}
		$out = array(
			'lang'        => '',
			'dir'         => '',
			'html_class'  => '',
			'body_class'  => '',
			'title'       => '',
			'description' => '',
			'canonical'   => '',
			'viewport'    => '',
			'head'        => '',
			'body'        => $bm[2],
		);
		if ( preg_match( '#<html\b([^>]*)>#i', substr( $html, 0, (int) $hm[0][1] ), $xm ) ) {
			$a                 = gend_society_static_attrs( '<html' . $xm[1] . '>' );
			$out['lang']       = trim( (string) ( $a['lang'] ?? '' ) );
			$out['dir']        = trim( (string) ( $a['dir'] ?? '' ) );
			$out['html_class'] = trim( (string) ( $a['class'] ?? '' ) );
		}
		$ba                = gend_society_static_attrs( '<body' . $bm[1] . '>' );
		$out['body_class'] = trim( (string) ( $ba['class'] ?? '' ) );
		$head              = (string) $hm[1][0];
		if ( preg_match( '#<title\b[^>]*>(.*?)</title\s*>#is', $head, $tm ) ) {
			$out['title'] = trim( html_entity_decode( (string) preg_replace( '/\s+/', ' ', $tm[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
			$head         = str_replace( $tm[0], '', $head );
		}
		// Comments stay in place; only the tags the layout renders itself are taken out.
		$masked = array();
		if ( preg_match_all( '#<!--.*?-->|<(script|style|noscript|template)\b[^>]*>.*?</\1\s*>#is', $head, $cm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $cm[0] as $hit ) {
				$masked[] = array( (int) $hit[1], (int) $hit[1] + strlen( (string) $hit[0] ) );
			}
		}
		$drop = array();
		if ( preg_match_all( '#<(meta|link)\b[^>]*>#i', $head, $mm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $mm[0] as $i => $hit ) {
				$pos = (int) $hit[1];
				if ( gend_society_static_in_ranges( $pos, $masked ) ) {
					continue;
				}
				$tag  = (string) $hit[0];
				$a    = gend_society_static_attrs( $tag );
				$kind = strtolower( (string) $mm[1][ $i ][0] );
				$name = strtolower( trim( (string) ( $a['name'] ?? '' ) ) );
				$rel  = strtolower( trim( (string) ( $a['rel'] ?? '' ) ) );
				$take = false;
				if ( 'meta' === $kind ) {
					if ( isset( $a['charset'] ) || 'content-type' === strtolower( trim( (string) ( $a['http-equiv'] ?? '' ) ) ) ) {
						$take = true;
					} elseif ( 'viewport' === $name ) {
						$take            = true;
						$out['viewport'] = trim( (string) ( $a['content'] ?? '' ) );
					} elseif ( 'description' === $name ) {
						$take               = true;
						$out['description'] = trim( (string) ( $a['content'] ?? '' ) );
					} elseif ( 'generator' === $name && false !== stripos( (string) ( $a['content'] ?? '' ), 'wordpress' ) ) {
						$take = true;
					}
				} elseif ( 'canonical' === $rel ) {
					$take             = true;
					$out['canonical'] = trim( (string) ( $a['href'] ?? '' ) );
				}
				if ( $take ) {
					$drop[] = array( $pos, $pos + strlen( $tag ) );
				}
			}
		}
		for ( $i = count( $drop ) - 1; $i >= 0; $i-- ) {
			$head = substr( $head, 0, $drop[ $i ][0] ) . substr( $head, $drop[ $i ][1] );
		}
		$out['head'] = trim( (string) preg_replace( "/\n[ \t]*\n(?:[ \t]*\n)+/", "\n", $head ) );
		return $out;
	}
}

if ( ! function_exists( 'gend_society_static_export_url_parts' ) ) {
	/**
	 * A same-origin URL split into path, query (with "?") and fragment (with "#"); null when cross-origin, relative
	 * without a leading slash, or not http(s).
	 *
	 * @param string $url  URL as written in the page (decoded).
	 * @param string $host The site's host.
	 * @return array{path:string,query:string,fragment:string}|null
	 */
	function gend_society_static_export_url_parts( string $url, string $host ): ?array {
		$url  = trim( $url );
		$path = gend_society_static_same_origin_path( $url, $host );
		if ( '' === $path || '/' !== $path[0] ) {
			return null;
		}
		$p = parse_url( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper.
		return array(
			'path'     => $path,
			'query'    => isset( $p['query'] ) && '' !== $p['query'] ? '?' . $p['query'] : '',
			'fragment' => isset( $p['fragment'] ) ? '#' . $p['fragment'] : '',
		);
	}
}

if ( ! function_exists( 'gend_society_static_export_map_url' ) ) {
	/**
	 * Where one same-origin URL points in the export: root-relative when it is an exported page (clean link) or a
	 * copied file, absolute (back to WordPress) for everything else on the site, unchanged when not on the site.
	 *
	 * @param string $url    URL (decoded).
	 * @param string $host   Site host.
	 * @param string $origin Site origin, "https://example.com".
	 * @param array  $pages  Exported paths => 1.
	 * @param array  $assets Copied file paths => 1.
	 */
	function gend_society_static_export_map_url( string $url, string $host, string $origin, array $pages, array $assets ): string {
		$u = gend_society_static_export_url_parts( $url, $host );
		if ( null === $u ) {
			return $url;
		}
		$path = $u['path'];
		if ( '' !== gend_society_static_export_asset_ext( $path ) ) {
			return isset( $assets[ $path ] ) || isset( $assets[ rawurldecode( $path ) ] ) ? $path . $u['query'] . $u['fragment'] : rtrim( $origin, '/' ) . $path . $u['query'] . $u['fragment'];
		}
		$page = isset( $pages[ $path ] ) ? $path : ( isset( $pages[ rtrim( $path, '/' ) . '/' ] ) ? rtrim( $path, '/' ) . '/' : '' );
		if ( '' !== $page && ( '' === $u['query'] || preg_match( '/^\?(utm_[a-z]+=[^&]*&?|(fbclid|gclid|msclkid)=[^&]*&?)+$/i', $u['query'] ) ) ) {
			return $page . $u['query'] . $u['fragment'];
		}
		return rtrim( $origin, '/' ) . $path . $u['query'] . $u['fragment'];
	}
}

if ( ! function_exists( 'gend_society_static_export_css_paths' ) ) {
	/**
	 * Same-origin file paths a stylesheet refers to with url().
	 *
	 * @param string $css  Stylesheet.
	 * @param string $host Site host.
	 * @return string[]
	 */
	function gend_society_static_export_css_paths( string $css, string $host ): array {
		$out = array();
		if ( preg_match_all( '#url\(\s*(["\']?)([^"\')]*)\1\s*\)#i', $css, $m ) ) {
			foreach ( $m[2] as $raw ) {
				$u = gend_society_static_export_url_parts( html_entity_decode( trim( $raw ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $host );
				if ( $u && '' !== gend_society_static_export_asset_ext( $u['path'] ) ) {
					$out[ $u['path'] ] = 1;
				}
			}
		}
		return array_keys( $out );
	}
}

if ( ! function_exists( 'gend_society_static_export_rewrite_css' ) ) {
	/**
	 * Point every same-origin url() in a stylesheet at the copied file (root-relative) or back at WordPress.
	 *
	 * @param string $css    Stylesheet.
	 * @param string $host   Site host.
	 * @param string $origin Site origin.
	 * @param array  $assets Copied paths => 1.
	 */
	function gend_society_static_export_rewrite_css( string $css, string $host, string $origin, array $assets ): string {
		return (string) preg_replace_callback(
			'#url\(\s*(["\']?)([^"\')]*)\1\s*\)#i',
			static function ( $m ) use ( $host, $origin, $assets ) {
				$raw = trim( $m[2] );
				$new = gend_society_static_export_map_url( $raw, $host, $origin, array(), $assets );
				return $new === $raw ? $m[0] : 'url(' . $m[1] . $new . $m[1] . ')';
			},
			$css
		);
	}
}

if ( ! function_exists( 'gend_society_static_export_srcset' ) ) {
	/**
	 * Apply a URL mapper to every candidate of a srcset. A srcset with a data: URL is left alone.
	 *
	 * @param string   $srcset Value.
	 * @param callable $map    string => string.
	 */
	function gend_society_static_export_srcset( string $srcset, callable $map ): string {
		if ( false !== stripos( $srcset, 'data:' ) ) {
			return $srcset;
		}
		$parts = array();
		foreach ( explode( ',', $srcset ) as $c ) {
			$c = trim( $c );
			if ( '' === $c ) {
				continue;
			}
			$bits    = preg_split( '/\s+/', $c, 2 );
			$parts[] = $map( (string) $bits[0] ) . ( isset( $bits[1] ) ? ' ' . $bits[1] : '' );
		}
		return implode( ', ', $parts );
	}
}

if ( ! function_exists( 'gend_society_static_export_walk_attrs' ) ) {
	/**
	 * Visit the URL-bearing attributes of every tag outside comments, scripts, templates and textareas, and the CSS of
	 * every <style> block and style attribute. The visitor returns the new value or null to keep the old one.
	 *
	 * @param string   $html  Page or fragment.
	 * @param callable $attr  (tag, attribute, decoded value) => string|null.
	 * @param callable $css   (css text) => string|null.
	 */
	function gend_society_static_export_walk_attrs( string $html, callable $attr, callable $css ): string {
		$masked = array();
		if ( preg_match_all( '#<!--.*?-->|<(template|textarea)\b[^>]*>.*?</\1\s*>#is', $html, $cm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $cm[0] as $hit ) {
				$masked[] = array( (int) $hit[1], (int) $hit[1] + strlen( (string) $hit[0] ) );
			}
		}
		// A script's text is masked; its opening tag is not, so <script src> is visited like any other URL.
		if ( preg_match_all( '#<script\b[^>]*>(.*?</script\s*>)#is', $html, $cm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $cm[1] as $hit ) {
				$masked[] = array( (int) $hit[1], (int) $hit[1] + strlen( (string) $hit[0] ) );
			}
		}
		// <style> blocks first (their offsets are independent of tag edits when applied from the end); their text is
		// then masked for the tag pass, so nothing inside a stylesheet is read as a tag.
		$edits       = array();
		$masked_tags = $masked;
		if ( preg_match_all( '#(<style\b[^>]*>)(.*?)(</style\s*>)#is', $html, $sm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			foreach ( $sm as $s ) {
				$pos = (int) $s[0][1];
				if ( gend_society_static_in_ranges( $pos, $masked ) ) {
					continue;
				}
				$masked_tags[] = array( (int) $s[2][1], (int) $s[2][1] + strlen( (string) $s[2][0] ) );
				$new           = $css( (string) $s[2][0] );
				if ( is_string( $new ) && $new !== $s[2][0] ) {
					$edits[] = array( (int) $s[2][1], (int) $s[2][1] + strlen( (string) $s[2][0] ), $new );
				}
			}
		}
		if ( preg_match_all( '#<([a-zA-Z][a-zA-Z0-9-]*)\b([^>]*)>#', $html, $tm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
			$want = array( 'href' => 1, 'src' => 1, 'srcset' => 1, 'data-src' => 1, 'data-srcset' => 1, 'poster' => 1, 'style' => 1, 'data-bg' => 1, 'data-background' => 1, 'action' => 1 );
			foreach ( $tm as $t ) {
				$pos  = (int) $t[0][1];
				$name = strtolower( (string) $t[1][0] );
				if ( gend_society_static_in_ranges( $pos, $masked_tags ) || in_array( $name, array( 'style', 'template', 'textarea' ), true ) ) {
					continue;
				}
				$attrs_txt = (string) $t[2][0];
				$attrs_pos = (int) $t[2][1];
				if ( ! preg_match_all( '#([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))#', $attrs_txt, $am, PREG_OFFSET_CAPTURE | PREG_SET_ORDER ) ) {
					continue;
				}
				foreach ( $am as $a ) {
					$an = strtolower( (string) $a[1][0] );
					if ( ! isset( $want[ $an ] ) ) {
						continue;
					}
					$quote = (string) $a[2][0][0];
					$quote = ( '"' === $quote || "'" === $quote ) ? $quote : '';
					$raw   = '' !== $quote ? substr( (string) $a[2][0], 1, -1 ) : (string) $a[2][0];
					$dec   = html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					$new   = 'style' === $an ? $css( $dec ) : $attr( $name, $an, $dec );
					if ( ! is_string( $new ) || $new === $dec ) {
						continue;
					}
					$enc     = htmlspecialchars( $new, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					$q       = '' !== $quote ? $quote : '"';
					$vpos    = $attrs_pos + (int) $a[2][1];
					$edits[] = array( $vpos, $vpos + strlen( (string) $a[2][0] ), $q . $enc . $q );
				}
			}
		}
		usort(
			$edits,
			static function ( $x, $y ) {
				return $y[0] <=> $x[0];
			}
		);
		$last = PHP_INT_MAX;
		foreach ( $edits as $e ) {
			if ( $e[1] > $last ) {
				continue; // overlaps an edit already applied (cannot happen for distinct attributes; belt and braces).
			}
			$html = substr( $html, 0, $e[0] ) . $e[2] . substr( $html, $e[1] );
			$last = $e[0];
		}
		return $html;
	}
}

if ( ! function_exists( 'gend_society_static_export_collect' ) ) {
	/**
	 * Same-origin files a page uses: images (src, srcset, lazy data- variants, poster), stylesheets, scripts, icons,
	 * preloads, manifests, media, and url() in style blocks and attributes.
	 *
	 * @param string $html Page or fragment.
	 * @param string $host Site host.
	 * @return string[] URL paths.
	 */
	function gend_society_static_export_collect( string $html, string $host ): array {
		$found = array();
		$add   = static function ( string $url ) use ( &$found, $host ): void {
			$u = gend_society_static_export_url_parts( $url, $host );
			if ( $u && '' !== gend_society_static_export_asset_ext( $u['path'] ) ) {
				$found[ $u['path'] ] = 1;
			}
		};
		gend_society_static_export_walk_attrs(
			$html,
			static function ( string $tag, string $attr, string $value ) use ( $add ): ?string {
				if ( 'action' === $attr ) {
					return null; // a form posts to WordPress; it is not a file.
				}
				if ( 'srcset' === $attr || 'data-srcset' === $attr ) {
					gend_society_static_export_srcset(
						$value,
						static function ( string $u ) use ( $add ): string {
							$add( $u );
							return $u;
						}
					);
				} else {
					$add( $value );
				}
				return null;
			},
			static function ( string $css ) use ( &$found, $host ): ?string {
				foreach ( gend_society_static_export_css_paths( $css, $host ) as $p ) {
					$found[ $p ] = 1;
				}
				return null;
			}
		);
		return array_keys( $found );
	}
}

if ( ! function_exists( 'gend_society_static_export_rewrite_html' ) ) {
	/**
	 * Rewrite the links of a page or fragment for the export (see the file header). A same-origin form action is made
	 * absolute (the form keeps posting to WordPress); meta content is never touched, nor is anything inside scripts,
	 * comments, templates or textareas.
	 *
	 * @param string $html   Page or fragment.
	 * @param string $host   Site host.
	 * @param string $origin Site origin.
	 * @param array  $pages  Exported paths => 1.
	 * @param array  $assets Copied paths => 1.
	 */
	function gend_society_static_export_rewrite_html( string $html, string $host, string $origin, array $pages, array $assets ): string {
		$map = static function ( string $u ) use ( $host, $origin, $pages, $assets ): string {
			return gend_society_static_export_map_url( $u, $host, $origin, $pages, $assets );
		};
		return gend_society_static_export_walk_attrs(
			$html,
			static function ( string $tag, string $attr, string $value ) use ( $map, $host, $origin ): ?string {
				if ( 'action' === $attr ) {
					$u = gend_society_static_export_url_parts( $value, $host );
					return $u ? rtrim( $origin, '/' ) . $u['path'] . $u['query'] . $u['fragment'] : null;
				}
				if ( 'srcset' === $attr || 'data-srcset' === $attr ) {
					return gend_society_static_export_srcset( $value, $map );
				}
				return $map( $value );
			},
			static function ( string $css ) use ( $host, $origin, $assets ): ?string {
				return gend_society_static_export_rewrite_css( $css, $host, $origin, $assets );
			}
		);
	}
}

if ( ! function_exists( 'gend_society_static_export_page_astro' ) ) {
	/**
	 * The .astro page file: imports the layout and the two raw HTML files with paths relative to its own depth.
	 *
	 * @param string $file Route file (src/pages/.../x.astro).
	 * @param string $key  Content key (32 hex).
	 * @param array  $meta title, description, path, lang, dir, html_class, body_class, viewport.
	 */
	function gend_society_static_export_page_astro( string $file, string $key, array $meta ): string {
		$depth = substr_count( substr( $file, strlen( 'src/pages/' ) ), '/' ) + 1;
		$up    = str_repeat( '../', $depth );
		$props = array(
			'title'       => (string) ( $meta['title'] ?? '' ),
			'description' => (string) ( $meta['description'] ?? '' ),
			'path'        => (string) ( $meta['path'] ?? '/' ),
			'lang'        => (string) ( $meta['lang'] ?? '' ),
			'dir'         => (string) ( $meta['dir'] ?? '' ),
			'htmlClass'   => (string) ( $meta['html_class'] ?? '' ),
			'bodyClass'   => (string) ( $meta['body_class'] ?? '' ),
			'viewport'    => (string) ( $meta['viewport'] ?? '' ),
		);
		// ASCII-only JSON is valid JavaScript on one line, so no title can break the frontmatter fence.
		$json = (string) json_encode( $props, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
		return "---\n"
			. "// Exported from WordPress by the gend.me plugin. Edit the page in WordPress and export again, or edit\n"
			. "// src/content/{$key}/body.html directly.\n"
			. "import Base from '{$up}layouts/Base.astro';\n"
			. "import head from '{$up}content/{$key}/head.html?raw';\n"
			. "import body from '{$up}content/{$key}/body.html?raw';\n"
			. "const meta = {$json};\n"
			. "---\n"
			. "<Base {...meta}>\n"
			. "  <Fragment slot=\"head\" set:html={head} />\n"
			. "  <Fragment set:html={body} />\n"
			. "</Base>\n";
	}
}

if ( ! function_exists( 'gend_society_static_export_layout' ) ) {
	/** src/layouts/Base.astro: the document shell; everything else passes through the two slots untouched. */
	function gend_society_static_export_layout(): string {
		return <<<'ASTRO'
---
// The document shell every exported page uses. The page's own <head> tags (styles, scripts, Open Graph, JSON-LD)
// arrive through the "head" slot and its body through the default slot, exactly as WordPress rendered them.
interface Props {
  title: string;
  description?: string;
  path: string;
  lang?: string;
  dir?: string;
  htmlClass?: string;
  bodyClass?: string;
  viewport?: string;
}
const { title, description = '', path, lang = '', dir = '', htmlClass = '', bodyClass = '', viewport = '' } = Astro.props;
const canonical = Astro.site ? new URL(path, Astro.site).href : path;
---
<!doctype html>
<html lang={lang || undefined} dir={dir || undefined} class={htmlClass || undefined}>
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content={viewport || 'width=device-width, initial-scale=1'} />
    <title>{title}</title>
    {description && <meta name="description" content={description} />}
    <link rel="canonical" href={canonical} />
    <slot name="head" />
  </head>
  <body class={bodyClass || undefined}>
    <slot />
  </body>
</html>
ASTRO;
	}
}

if ( ! function_exists( 'gend_society_static_export_config' ) ) {
	/**
	 * astro.config.mjs.
	 *
	 * @param string $site The site's origin, e.g. https://example.com (used for canonical links and sitemaps).
	 */
	function gend_society_static_export_config( string $site ): string {
		$site = (string) json_encode( rtrim( $site, '/' ) . '/', JSON_UNESCAPED_SLASHES );
		return "// @ts-check\n"
			. "import { defineConfig } from 'astro/config';\n\n"
			. "// Change `site` when the Astro site goes live on another address: canonical links follow it.\n"
			. "export default defineConfig({\n"
			. "  site: {$site},\n"
			. "  trailingSlash: 'always',\n"
			. "  build: { format: 'directory' },\n"
			. "});\n";
	}
}

if ( ! function_exists( 'gend_society_static_export_package' ) ) {
	/**
	 * package.json.
	 *
	 * @param string $name Project name (a-z, 0-9, dashes).
	 */
	function gend_society_static_export_package( string $name ): string {
		$name = (string) preg_replace( '/[^a-z0-9-]+/', '-', strtolower( $name ) );
		$name = trim( $name, '-' );
		$name = '' === $name ? 'wordpress-astro-export' : $name;
		return (string) json_encode(
			array(
				'name'            => $name,
				'type'            => 'module',
				'version'         => '0.0.1',
				'private'         => true,
				'scripts'         => array(
					'dev'     => 'astro dev',
					'build'   => 'astro build',
					'preview' => 'astro preview',
					'astro'   => 'astro',
				),
				'dependencies'    => array(
					'astro' => GEND_SOCIETY_STATIC_EXPORT_ASTRO,
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		) . "\n";
	}
}

if ( ! function_exists( 'gend_society_static_export_tsconfig' ) ) {
	/** tsconfig.json (Astro's base settings). */
	function gend_society_static_export_tsconfig(): string {
		return "{\n  \"extends\": \"astro/tsconfigs/base\",\n  \"include\": [\".astro/types.d.ts\", \"**/*\"],\n  \"exclude\": [\"dist\"]\n}\n";
	}
}

if ( ! function_exists( 'gend_society_static_export_gitignore' ) ) {
	/** .gitignore */
	function gend_society_static_export_gitignore(): string {
		return "# build output\ndist/\n# generated types\n.astro/\n# dependencies\nnode_modules/\n# logs\nnpm-debug.log*\n# environment\n.env\n.env.production\n# macOS\n.DS_Store\n";
	}
}

if ( ! function_exists( 'gend_society_static_export_readme' ) ) {
	/**
	 * README.md: what this is, how to run it, what was exported, what stayed dynamic and why, and what to do next.
	 *
	 * @param array $info site_name, home, date, plugin_version, pages (path => file), dynamic ([ {path, reason} ]),
	 *                    failed ([ {path, reason} ]), assets (count), bytes (int), capped (bool), skipped (int),
	 *                    media (bool), pages_capped (int).
	 */
	function gend_society_static_export_readme( array $info ): string {
		$site    = (string) ( $info['site_name'] ?? '' );
		$home    = (string) ( $info['home'] ?? '' );
		$pages   = (array) ( $info['pages'] ?? array() );
		$dynamic = (array) ( $info['dynamic'] ?? array() );
		$failed  = (array) ( $info['failed'] ?? array() );
		$mb      = static function ( $b ): string {
			return number_format( (float) $b / 1048576, 1 ) . ' MB';
		};
		$o  = '# ' . ( '' !== $site ? $site : 'WordPress site' ) . ": Astro export\n\n";
		$o .= 'Exported on ' . (string) ( $info['date'] ?? '' ) . ' from ' . $home . ' by the gend.me plugin (GenD Society ' . (string) ( $info['plugin_version'] ?? '' ) . "). Exported by the gend.me plugin: https://gend.me/\n\n";
		$o .= "This folder is an [Astro](https://astro.build) project. Each exported WordPress page is an Astro page that renders the exact HTML WordPress produced for a logged-out visitor, with the stylesheets combined and the images and files the pages use copied in. Nothing from WordPress runs here: it is plain files you can build and host anywhere.\n\n";
		$o .= "## Run it\n\n";
		$o .= "You need Node.js 22 or newer.\n\n";
		$o .= "```sh\nnpm install\nnpm run dev       # http://localhost:4321/\nnpm run build     # writes the finished site to dist/\nnpm run preview   # serves dist/ locally\n```\n\n";
		$o .= "## What is where\n\n";
		$o .= "| Folder | What it holds |\n|---|---|\n";
		$o .= "| `src/pages/` | one `.astro` file per exported page; the file path is the page's address |\n";
		$o .= "| `src/content/<key>/body.html` | the page's `<body>` as WordPress rendered it (scripts, inline styles and structured data included) |\n";
		$o .= "| `src/content/<key>/head.html` | the page's extra `<head>` tags (Open Graph, feeds, icons, scripts) |\n";
		$o .= "| `src/layouts/Base.astro` | the document shell: charset, viewport, title, description, canonical link |\n";
		$o .= "| `public/_gend/css/` | the combined stylesheets, shared between pages |\n";
		$o .= "| `public/wp-content/`, `public/wp-includes/` | images, fonts, scripts and other files the pages use, at their original addresses |\n\n";
		$o .= "Desktop renders only: the pages were rendered once, as a desktop browser would see them, and their CSS handles phones as it did on WordPress.\n\n";
		$o .= '## Exported pages (' . count( $pages ) . ")\n\n";
		$o .= "| Address | File |\n|---|---|\n";
		foreach ( $pages as $p => $f ) {
			$o .= '| `' . str_replace( '|', '\\|', (string) $p ) . '` | `' . (string) $f . "` |\n";
		}
		$o .= "\n";
		if ( ! empty( $info['pages_capped'] ) ) {
			$o .= '**Note:** the export stops at ' . (int) GEND_SOCIETY_STATIC_EXPORT_MAX_PAGES . ' pages; ' . (int) $info['pages_capped'] . " selected pages were left out. Select fewer pages and export again for the rest.\n\n";
		}
		$o .= '## Pages that stay on WordPress (' . ( count( $dynamic ) + count( $failed ) ) . ")\n\n";
		if ( $dynamic || $failed ) {
			$o .= "These were not exported. Links to them point at your WordPress site, so they keep working while WordPress is up.\n\n| Address | Why |\n|---|---|\n";
			foreach ( array_merge( $dynamic, $failed ) as $r ) {
				$o .= '| `' . str_replace( '|', '\\|', (string) ( $r['path'] ?? '' ) ) . '` | ' . str_replace( '|', '\\|', (string) ( $r['reason'] ?? '' ) ) . " |\n";
			}
			$o .= "\n";
		} else {
			$o .= "None: every selected page was exported.\n\n";
		}
		$o .= "## Files\n\n";
		if ( ! empty( $info['media'] ) ) {
			$o .= (int) ( $info['assets'] ?? 0 ) . ' files were copied into `public/` (' . $mb( $info['bytes'] ?? 0 ) . " in all, pages included).";
			if ( ! empty( $info['capped'] ) ) {
				$o .= ' The export reached its ' . $mb( GEND_SOCIETY_STATIC_EXPORT_MAX_TOTAL ) . ' limit, so ' . (int) ( $info['skipped'] ?? 0 ) . ' files were not copied; links to them point at your WordPress site.';
			}
			$o .= ' Files over ' . $mb( GEND_SOCIETY_STATIC_EXPORT_MAX_FILE ) . " are never copied and keep their WordPress address.\n\n";
		} else {
			$o .= "Files were not copied (the option was off): images, fonts and scripts load from your WordPress site. Switch the option on and export again to make the project self-contained.\n\n";
		}
		$o .= "## What still needs WordPress, and what to do about it\n\n";
		$o .= "A static site has no server behind it, so anything that posted to WordPress or read from it live now needs a choice:\n\n";
		$o .= "- **Forms** (contact, newsletter, comments): form actions were left pointing at your WordPress site, so they keep working while it is up. To cut the cord, swap each form for a form service or a serverless function.\n";
		$o .= "- **Search** (`?s=`): still goes to WordPress. Replace it with a client-side index (for example Pagefind) once the site is static.\n";
		$o .= "- **Comments**: shown as they were at export time; new comments need WordPress or a comment service.\n";
		$o .= "- **Cart, checkout, account pages** (WooCommerce and others): never exported. Keep WordPress for the shop and link to it, or move the shop to a hosted checkout.\n";
		$o .= "- **Scripts that call `admin-ajax.php` or `/wp-json/`**: they still call your WordPress site. They work while it answers and allows the request from the new address (CORS).\n";
		$o .= "- **Content edits**: edit in WordPress and export again (the files are regenerated), or edit the HTML under `src/content/` directly and leave WordPress behind.\n\n";
		$o .= "## Deploy\n\n";
		$o .= "`npm run build` writes a finished static site to `dist/`. Upload that folder to any static host (Netlify, Vercel, Cloudflare Pages, GitHub Pages, an S3 bucket, or your own web server). Before you point your domain at it, set `site` in `astro.config.mjs` to the final address: the canonical links follow it. Keep the same page addresses and your search rankings carry over; add redirects for any address you drop.\n\n";
		$o .= "## Keep editing in WordPress\n\n";
		$o .= "The gend.me plugin can also serve these same static copies from your WordPress server (Fast pages), so your visitors get the speed while you keep editing in WordPress. See https://gend.me/\n";
		return $o;
	}
}
