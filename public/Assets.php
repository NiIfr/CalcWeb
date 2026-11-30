<?php
/**
 * Front-end asset registration.
 *
 * @package CalcWeb
 */

namespace CalcWeb\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Registers front-end handles without printing them on every page.
 *
 * A feature that needs them calls wp_enqueue_style( 'calcweb' )
 * and wp_enqueue_script( 'calcweb' ).
 */
final class Assets {

	public const STYLE_HANDLE  = 'calcweb';
	public const SCRIPT_HANDLE = 'calcweb';

	/**
	 * Attach front-end hooks.
	 */
	public function hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Register the shared front-end style and script.
	 */
	public function register_assets(): void {
		wp_register_style(
			self::STYLE_HANDLE,
			CALCWEB_URL . 'assets/css/frontend.css',
			array(),
			CALCWEB_VERSION
		);

		wp_register_script(
			self::SCRIPT_HANDLE,
			CALCWEB_URL . 'assets/js/frontend.js',
			array(),
			CALCWEB_VERSION,
			true
		);
	}
}
