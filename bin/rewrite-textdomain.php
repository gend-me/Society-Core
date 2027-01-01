<?php
/**
 * Build helper: give a staged build one text domain.
 *
 *   php bin/rewrite-textdomain.php <staged dir> <new domain> <old domain>[,<old domain>...]
 *
 * wordpress.org requires a plugin's text domain to equal its folder name. The free plugin ships as gend-app/,
 * built from code that says 'gend-society' (and a bundle that says 'blog-manager' / 'gend-media-optimizer'),
 * so the build rewrites the domain argument of translation calls in the STAGED copy. The source tree is never
 * touched. PHP files are read with the tokenizer: only a string literal that is a whole argument of a
 * translation function is changed (never the text argument itself, never slugs, paths or option names).
 * JavaScript: the domain argument of wp.i18n calls ( __ / _x / _n / _nx / sprintf-free forms ).
 *
 * Prints one JSON line: {"files":N,"php":N,"js":N,"left":[{"file":..,"line":..,"domain":..},...]}
 * "left" lists translation calls that still name another literal domain (reported, not changed).
 */
if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
if ( $argc < 4 ) {
	fwrite( STDERR, "usage: php bin/rewrite-textdomain.php <dir> <new> <old>[,<old>...]\n" );
	exit( 2 );
}
$dir = rtrim( str_replace( '\\', '/', $argv[1] ), '/' );
$new = $argv[2];
$old = array_filter( array_map( 'trim', explode( ',', $argv[3] ) ) );
if ( ! is_dir( $dir ) || ! preg_match( '/^[a-z0-9-]+$/', $new ) || ! $old ) {
	fwrite( STDERR, "bad arguments\n" );
	exit( 2 );
}

// Translation functions: the text is argument 0, so only later arguments can be the domain.
$i18n = array_flip( array( '__', '_e', '_x', '_ex', '_n', '_nx', '_n_noop', '_nx_noop', 'esc_html__', 'esc_html_e', 'esc_html_x', 'esc_attr__', 'esc_attr_e', 'esc_attr_x', 'translate', 'translate_with_gettext_context' ) );
// Loader functions: the domain can be any argument.
$loaders = array_flip( array( 'load_plugin_textdomain', 'load_textdomain', 'unload_textdomain', 'is_textdomain_loaded', 'wp_set_script_translations', 'load_script_textdomain' ) );

$report = array( 'files' => 0, 'php' => 0, 'js' => 0, 'left' => array() );

$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	if ( ! $f->isFile() ) {
		continue;
	}
	$path = str_replace( '\\', '/', $f->getPathname() );
	$rel  = substr( $path, strlen( $dir ) + 1 );
	$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
	if ( 'php' === $ext ) {
		$src = file_get_contents( $path );
		$out = gs_rewrite_php( $src, $new, $old, $i18n, $loaders, $rel, $report );
		if ( $out !== $src ) {
			file_put_contents( $path, $out );
			++$report['files'];
		}
	} elseif ( 'js' === $ext && ! preg_match( '#(^|/)vendor/|\.min\.js$#', $rel ) ) {
		$src = file_get_contents( $path );
		$n   = 0;
		// ( 'text', 'old' )  and  ( 'text', 'context', 'old' ) etc: the last argument of __ / _x / _n / _nx.
		$re  = '/(\b(?:__|_x|_n|_nx)\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*?,\s*)([\'"])(' . implode( '|', array_map( 'preg_quote', $old ) ) . ')\2(\s*\))/';
		$out = preg_replace_callback(
			$re,
			static function ( $m ) use ( $new, &$n ) {
				++$n;
				return $m[1] . $m[2] . $new . $m[2] . $m[4];
			},
			$src
		);
		if ( null !== $out && $n ) {
			file_put_contents( $path, $out );
			++$report['files'];
			$report['js'] += $n;
		}
	}
}
echo json_encode( $report ), "\n";

function gs_rewrite_php( $src, $new, $old, $i18n, $loaders, $rel, &$report ) {
	$tokens = @token_get_all( $src );
	$n      = count( $tokens );
	$skip   = array( T_WHITESPACE => 1, T_COMMENT => 1, T_DOC_COMMENT => 1 );
	$stack  = array(); // one frame per open "(": [ kind, argIndex, argTokens(count of significant tokens in this arg), lastStringIdx ]
	$prev   = null;    // previous significant token
	$prev2  = null;
	for ( $i = 0; $i < $n; $i++ ) {
		$t  = $tokens[ $i ];
		$id = is_array( $t ) ? $t[0] : $t;
		if ( is_array( $t ) && isset( $skip[ $id ] ) ) {
			continue;
		}
		if ( '(' === $t ) {
			$kind = '';
			if ( is_array( $prev ) && in_array( $prev[0], array( T_STRING, T_NAME_FULLY_QUALIFIED ), true ) ) {
				$name   = ltrim( $prev[1], '\\' );
				$before = is_array( $prev2 ) ? $prev2[0] : $prev2;
				$method = in_array( $before, array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ), true );
				if ( ! $method ) {
					if ( isset( $i18n[ $name ] ) ) {
						$kind = 'i18n';
					} elseif ( isset( $loaders[ $name ] ) ) {
						$kind = 'loader';
					}
				}
			}
			$stack[] = array( $kind, 0, 0, -1 );
		} elseif ( ')' === $t || ( ',' === $t && $stack ) ) {
			if ( $stack ) {
				$top = count( $stack ) - 1;
				list( $kind, $arg, $argTokens, $strIdx ) = $stack[ $top ];
				// An argument that is exactly one string literal.
				if ( $kind && 1 === $argTokens && $strIdx >= 0 && ( 'loader' === $kind || $arg >= 1 ) ) {
					$lit = $tokens[ $strIdx ][1];
					$val = substr( $lit, 1, -1 );
					if ( in_array( $val, $old, true ) ) {
						$tokens[ $strIdx ][1] = $lit[0] . $new . $lit[0];
						++$report['php'];
					} elseif ( 'i18n' === $kind && ')' === $t && $val !== $new && preg_match( '/^[a-z0-9_-]+$/', $val ) && $arg >= 1 ) {
						$report['left'][] = array( 'file' => $rel, 'line' => $tokens[ $strIdx ][2], 'domain' => $val );
					}
				}
				if ( ')' === $t ) {
					array_pop( $stack );
					// The closed call is one significant token of the enclosing argument.
					if ( $stack ) {
						$up = count( $stack ) - 1;
						++$stack[ $up ][2];
						$stack[ $up ][3] = -1;
					}
				} else {
					$stack[ $top ] = array( $kind, $arg + 1, 0, -1 );
				}
			}
		} elseif ( $stack ) {
			$top = count( $stack ) - 1;
			++$stack[ $top ][2];
			$stack[ $top ][3] = ( is_array( $t ) && T_CONSTANT_ENCAPSED_STRING === $id ) ? $i : -1;
		}
		$prev2 = $prev;
		$prev  = $t;
	}
	$out = '';
	foreach ( $tokens as $t ) {
		$out .= is_array( $t ) ? $t[1] : $t;
	}
	return $out;
}
