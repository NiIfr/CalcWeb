<?php
/**
 * The active theme's font, for the PDF when the file can be embedded.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Front pages inherit the theme font in the browser. PDF needs a local TTF or OTF.
 */
final class ThemeFont {

	/**
	 * mPDF family name. Vazirmatn remains when the theme font cannot be embedded.
	 */
	public static function cssName(): string {
		return null === self::installed() ? 'vazirmatn' : 'theme';
	}

	/**
	 * @return array{dirs:array<int,string>,data:array<string,mixed>}|null
	 */
	public static function installed(): ?array {
		$picked = self::pick( self::faces() );
		if ( ! $picked ) {
			return null;
		}

		return array(
			'dirs' => array_values( array_unique( array( dirname( $picked['regular'] ), dirname( $picked['bold'] ) ) ) ),
			'data' => array(
				'R'          => basename( $picked['regular'] ),
				'B'          => basename( $picked['bold'] ),
				'useOTL'     => 0xFF,
				'useKashida' => 75,
			),
		);
	}

	/**
	 * Choose one regular file and one bold file. Other weights are ignored.
	 *
	 * @param array<int,array{weight:string,file:string}> $faces Font files.
	 * @return array{regular:string,bold:string}
	 */
	public static function pick( array $faces ): array {
		$regular = '';
		$bold    = '';
		foreach ( $faces as $face ) {
			$file = (string) ( $face['file'] ?? '' );
			$ext  = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'ttf', 'otf' ), true ) || ! is_readable( $file ) ) {
				continue;
			}
			$weight = strtolower( trim( (string) ( $face['weight'] ?? '' ) ) );
			if ( in_array( $weight, array( '700', 'bold', '800', '900' ), true ) ) {
				if ( '' === $bold ) {
					$bold = $file;
				}
			} elseif ( in_array( $weight, array( '', '400', 'normal', 'regular', '500' ), true ) && '' === $regular ) {
				$regular = $file;
			}
		}
		if ( '' === $regular ) {
			$regular = $bold;
		}
		if ( '' === $bold ) {
			$bold = $regular;
		}
		if ( '' === $regular ) {
			return array();
		}

		return array(
			'regular' => $regular,
			'bold'    => $bold,
		);
	}

	/**
	 * @return array<int,array{weight:string,file:string}>
	 */
	private static function faces(): array {
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$from_theme = self::fromGlobal();
			if ( $from_theme ) {
				return $from_theme;
			}
		}

		return self::fromStylesheet();
	}

	/**
	 * @return array<int,array{weight:string,file:string}>
	 */
	private static function fromGlobal(): array {
		$families = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
		if ( ! is_array( $families ) ) {
			return array();
		}
		$flat = array();
		if ( isset( $families[0] ) && is_array( $families[0] ) && ( isset( $families[0]['fontFamily'] ) || isset( $families[0]['fontFace'] ) || isset( $families[0]['slug'] ) ) ) {
			$flat = $families;
		} else {
			foreach ( $families as $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				foreach ( $group as $family ) {
					if ( is_array( $family ) ) {
						$flat[] = $family;
					}
				}
			}
		}

		$wanted = self::wantedSlug();
		$chosen = array();
		foreach ( $flat as $family ) {
			if ( '' !== $wanted && $wanted === strtolower( (string) ( $family['slug'] ?? '' ) ) ) {
				$chosen = $family;
				break;
			}
		}
		if ( ! $chosen ) {
			foreach ( $flat as $family ) {
				if ( ! empty( $family['fontFace'] ) && is_array( $family['fontFace'] ) ) {
					$chosen = $family;
					break;
				}
			}
		}

		$faces = array();
		foreach ( (array) ( $chosen['fontFace'] ?? array() ) as $face ) {
			if ( ! is_array( $face ) ) {
				continue;
			}
			$sources = $face['src'] ?? array();
			if ( is_string( $sources ) ) {
				$sources = array( $sources );
			}
			foreach ( (array) $sources as $src ) {
				$path = self::local( (string) $src );
				if ( '' !== $path ) {
					$faces[] = array(
						'weight' => (string) ( $face['fontWeight'] ?? '400' ),
						'file'   => $path,
					);
				}
			}
		}

		return $faces;
	}

	private static function wantedSlug(): string {
		if ( ! function_exists( 'wp_get_global_styles' ) ) {
			return '';
		}
		$styles = wp_get_global_styles( array( 'typography' ) );
		$value  = is_array( $styles ) ? (string) ( $styles['fontFamily'] ?? '' ) : '';
		if ( preg_match( '/font-family--([a-z0-9_-]+)/i', $value, $match ) ) {
			return strtolower( $match[1] );
		}

		return '';
	}

	/**
	 * @return array<int,array{weight:string,file:string}>
	 */
	private static function fromStylesheet(): array {
		if ( ! function_exists( 'get_stylesheet_directory' ) ) {
			return array();
		}
		$file = get_stylesheet_directory() . '/style.css';
		if ( ! is_readable( $file ) ) {
			return array();
		}
		$css = file_get_contents( $file, false, null, 0, 200000 );
		if ( ! is_string( $css ) || ! preg_match_all( '/@font-face\s*\{([^}]+)\}/i', $css, $blocks ) ) {
			return array();
		}
		$faces = array();
		foreach ( $blocks[1] as $block ) {
			if ( ! preg_match( '/url\(\s*[\'"]?([^\'")]+)/i', (string) $block, $url ) ) {
				continue;
			}
			$weight = '400';
			if ( preg_match( '/font-weight\s*:\s*([^;]+)/i', (string) $block, $found ) ) {
				$weight = trim( $found[1] );
			}
			$path = self::local( trim( $url[1] ) );
			if ( '' !== $path ) {
				$faces[] = array(
					'weight' => $weight,
					'file'   => $path,
				);
			}
		}

		return $faces;
	}

	private static function local( string $src ): string {
		$src = trim( $src, " \t\"'" );
		if ( str_starts_with( $src, 'file:' ) ) {
			$relative = ltrim( substr( $src, 5 ), '/' );
			foreach ( array( 'get_stylesheet_directory', 'get_template_directory' ) as $dir ) {
				if ( ! function_exists( $dir ) ) {
					continue;
				}
				$path = rtrim( (string) $dir(), '/' ) . '/' . $relative;
				if ( is_readable( $path ) ) {
					return $path;
				}
			}
			return '';
		}

		$bases = array();
		if ( function_exists( 'get_stylesheet_directory_uri' ) && function_exists( 'get_stylesheet_directory' ) ) {
			$bases[ get_stylesheet_directory_uri() ] = get_stylesheet_directory();
		}
		if ( function_exists( 'get_template_directory_uri' ) && function_exists( 'get_template_directory' ) ) {
			$bases[ get_template_directory_uri() ] = get_template_directory();
		}
		if ( function_exists( 'wp_upload_dir' ) ) {
			$uploads = wp_upload_dir();
			if ( empty( $uploads['error'] ) ) {
				$bases[ (string) $uploads['baseurl'] ] = (string) $uploads['basedir'];
			}
		}
		foreach ( $bases as $url => $dir ) {
			if ( '' !== $url && str_starts_with( $src, $url ) ) {
				$path = rtrim( $dir, '/' ) . substr( $src, strlen( $url ) );
				return is_readable( $path ) ? $path : '';
			}
		}
		if ( str_starts_with( $src, '/' ) && is_readable( $src ) ) {
			return $src;
		}

		return '';
	}
}
