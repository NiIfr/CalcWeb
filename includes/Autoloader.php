<?php
/**
 * Class loader for the CalcWeb namespace.
 *
 * @package CalcWeb
 */

namespace CalcWeb;

defined( 'ABSPATH' ) || exit;

/**
 * Maps CalcWeb classes to files under includes/, admin/, and public/.
 */
final class Autoloader {

	/**
	 * Register the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Load a CalcWeb class.
	 *
	 * CalcWeb\Foo           -> includes/Foo.php
	 * CalcWeb\Admin\Foo     -> admin/Foo.php
	 * CalcWeb\Frontend\Foo  -> public/Foo.php
	 *
	 * @param string $class Fully qualified class name.
	 */
	public static function load( string $class ): void {
		$prefix = __NAMESPACE__ . '\\';

		if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );

		if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9_\\\\]*$/', $relative ) ) {
			return;
		}

		$parts = explode( '\\', $relative );
		$top   = array_shift( $parts );

		if ( 'Admin' === $top ) {
			$base = CALCWEB_PATH . 'admin/';
		} elseif ( 'Frontend' === $top ) {
			$base = CALCWEB_PATH . 'public/';
		} else {
			$base  = CALCWEB_PATH . 'includes/';
			$parts = array_merge( array( $top ), $parts );
		}

		if ( array() === $parts ) {
			return;
		}

		$file = $base . implode( '/', $parts ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
