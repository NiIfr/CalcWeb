<?php
/**
 * Deactivation.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Deactivation keeps data. Uninstall removes it.
 */
final class Deactivator {

	/**
	 * Refresh rewrite rules left by the plugin.
	 */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
