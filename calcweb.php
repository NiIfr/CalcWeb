<?php
/**
 * Plugin Name:       CalcWeb
 * Plugin URI:        https://github.com/NiIfr/CalcWeb
 * Description:       اسکلت پلاگین CalcWeb. قابلیت‌ها به‌صورت افزایشی به همین ساختار اضافه می‌شوند.
 * Version:           0.1.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Niloofar
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       calcweb
 * Domain Path:       /languages
 *
 * @package CalcWeb
 */

defined( 'ABSPATH' ) || exit;

define( 'CALCWEB_VERSION', '0.1.0' );
define( 'CALCWEB_FILE', __FILE__ );
define( 'CALCWEB_PATH', plugin_dir_path( __FILE__ ) );
define( 'CALCWEB_URL', plugin_dir_url( __FILE__ ) );
define( 'CALCWEB_BASENAME', plugin_basename( __FILE__ ) );

require_once CALCWEB_PATH . 'includes/Autoloader.php';

CalcWeb\Autoloader::register();

register_activation_hook( __FILE__, array( CalcWeb\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( CalcWeb\Deactivator::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( CalcWeb\Plugin::class, 'boot' ) );
