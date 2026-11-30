<?php
/**
 * Dashboard menu.
 *
 * @package CalcWeb
 */

namespace CalcWeb\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the CalcWeb admin screen.
 */
final class Menu {

	public const SLUG = 'calcweb';

	/**
	 * Attach admin hooks.
	 */
	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the top-level CalcWeb menu.
	 */
	public function add_menu(): void {
		add_menu_page(
			__( 'CalcWeb', 'calcweb' ),
			__( 'CalcWeb', 'calcweb' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-calculator',
			58
		);
	}

	/**
	 * Load admin assets only on the CalcWeb screen.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue( string $hook ): void {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'calcweb-admin',
			CALCWEB_URL . 'assets/css/admin.css',
			array(),
			CALCWEB_VERSION
		);

		wp_enqueue_script(
			'calcweb-admin',
			CALCWEB_URL . 'assets/js/admin.js',
			array(),
			CALCWEB_VERSION,
			true
		);
	}

	/**
	 * Render the landing screen.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'اجازهٔ دسترسی به این صفحه را نداری.', 'calcweb' ) );
		}

		require CALCWEB_PATH . 'admin/views/dashboard.php';
	}
}
