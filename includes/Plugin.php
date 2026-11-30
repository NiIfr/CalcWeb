<?php
/**
 * Plugin bootstrap.
 *
 * @package CalcWeb
 */

namespace CalcWeb;

defined( 'ABSPATH' ) || exit;

/**
 * Starts CalcWeb after WordPress has loaded the other plugins.
 */
final class Plugin {

	/**
	 * Boot the plugin once.
	 */
	public static function boot(): void {
		static $booted = false;

		if ( $booted ) {
			return;
		}

		$booted = true;

		add_action( 'init', array( self::class, 'load_textdomain' ) );

		if ( is_admin() ) {
			( new Admin\Menu() )->hooks();
		}

		( new Frontend\Assets() )->hooks();
	}

	/**
	 * Load translations from the languages directory.
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain(
			'calcweb',
			false,
			dirname( CALCWEB_BASENAME ) . '/languages'
		);
	}
}
