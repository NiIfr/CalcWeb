<?php
/**
 * Activation.
 *
 * @package UltraFact
 */

namespace UltraFact;

defined( 'ABSPATH' ) || exit;

/**
 * Creates tables and the starter form.
 */
final class Activator {

	/**
	 * Activation hook.
	 */
	public static function activate(): void {
		Installer::install();
		flush_rewrite_rules();
	}
}
