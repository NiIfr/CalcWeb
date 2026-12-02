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
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( 'ultrafact_daily', array( Notifier::class, 'remind' ) );
		add_action( 'ultrafact_daily', array( Outbox::class, 'catchUp' ) );
		add_action( 'ultrafact_daily', array( Outbox::class, 'push' ) );
	}

	/**
	 * Daily balance reminders. Payment recording does not wait for this.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( 'ultrafact_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ultrafact_daily' );
		}
	}

	/**
	 * Load translations.
	 */
	public static function loadTextdomain(): void {
		load_plugin_textdomain( 'ultrafact', false, dirname( ULTRAFACT_BASENAME ) . '/languages' );
	}
}
