<?php
/**
 * Plugin Name:       اولترا فکت
 * Plugin URI:        https://weblabs.ir
 * Description:       ماشین‌حساب و فاکتور سفارش طراحی سایت. مشتری قیمت را به تومان می‌بیند. پیش‌فاکتور، زرین‌پال، اسنپ‌پی، دیجی‌پی و قرارداد.
 * Version:           1.2.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            وبلبز
 * Author URI:        https://weblabs.ir
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ultrafact
 * Domain Path:       /languages
 *
 * @package UltraFact
 */

defined( 'ABSPATH' ) || exit;

define( 'ULTRAFACT_VERSION', '1.2.0' );
define( 'ULTRAFACT_FILE', __FILE__ );
define( 'ULTRAFACT_PATH', plugin_dir_path( __FILE__ ) );
define( 'ULTRAFACT_URL', plugin_dir_url( __FILE__ ) );
define( 'ULTRAFACT_BASENAME', plugin_basename( __FILE__ ) );

if ( is_readable( ULTRAFACT_PATH . 'vendor/autoload.php' ) ) {
	require_once ULTRAFACT_PATH . 'vendor/autoload.php';
}

require_once ULTRAFACT_PATH . 'includes/Autoloader.php';

UltraFact\Autoloader::register();

register_activation_hook( __FILE__, array( UltraFact\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( UltraFact\Deactivator::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( UltraFact\Plugin::class, 'boot' ) );
