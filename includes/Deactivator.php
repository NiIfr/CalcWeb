<?php
/**
 * Deactivation routines.
 *
 * @package CalcWeb
 */

namespace CalcWeb;

defined( 'ABSPATH' ) || exit;

/**
 * Runs when the plugin is deactivated.
 *
 * Stored options stay in place. They are removed only from uninstall.php.
 */
final class Deactivator {

	/**
	 * Refresh rewrite rules left behind by the plugin.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
