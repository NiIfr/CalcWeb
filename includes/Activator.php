<?php
/**
 * Activation routines.
 *
 * @package CalcWeb
 */

namespace CalcWeb;

defined( 'ABSPATH' ) || exit;

/**
 * Runs when the plugin is activated.
 */
final class Activator {

	/**
	 * Store the installed version and refresh rewrite rules.
	 */
	public static function activate(): void {
		update_option( 'calcweb_version', CALCWEB_VERSION, false );
		flush_rewrite_rules();
	}
}
