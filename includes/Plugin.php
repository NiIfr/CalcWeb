<?php
/**
 * Plugin bootstrap.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Starts Ultra Fact after the other plugins have loaded.
 */
final class Plugin {

	/**
	 * Boot once.
	 */
	public static function boot(): void {
		static $booted = false;

		if ( $booted ) {
			return;
		}

		$booted = true;

		add_action( 'init', array( self::class, 'loadTextdomain' ) );
		Installer::maybe();

		if ( is_admin() ) {
			( new Admin\Menu() )->hooks();
		}

		( new Frontend\Shortcode() )->hooks();
		( new Frontend\Callbacks() )->hooks();
		( new Rest\Api() )->hooks();
	}

	/**
	 * Load translations.
	 */
	public static function loadTextdomain(): void {
		load_plugin_textdomain( 'ultrafact', false, dirname( ULTRAFACT_BASENAME ) . '/languages' );
	}
}
