<?php
/**
 * Class loader for the UltraFact namespace.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Maps UltraFact classes onto includes/, admin/, and public/.
 */
final class Autoloader {

	/**
	 * Register the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Load one class.
	 *
	 * UltraFact\Foo            -> includes/Foo.php
	 * UltraFact\Admin\Foo      -> admin/Foo.php
	 * UltraFact\Frontend\Foo   -> public/Foo.php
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
			$base = ULTRAFACT_PATH . 'admin/';
		} elseif ( 'Frontend' === $top ) {
			$base = ULTRAFACT_PATH . 'public/';
		} else {
			$base  = ULTRAFACT_PATH . 'includes/';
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
